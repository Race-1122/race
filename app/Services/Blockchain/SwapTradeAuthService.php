<?php

namespace App\Services\Blockchain;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Issues short-lived EIP-712 SwapAuthorization signatures for RaceSwapController.
 * Laravel user id is never part of the on-chain message — only the bound wallet is.
 */
class SwapTradeAuthService
{
    public const ROUTE_INTERNAL = 1;

    public const ROUTE_PANCAKE = 2;

    public const SIDE_BUY = 1;

    public const SIDE_SELL = 2;

    public function configured(): bool
    {
        return trim((string) config('blockchain.contracts.swap_controller', '')) !== ''
            && trim((string) config('blockchain.swap_auth_private_key', '')) !== '';
    }

    /**
     * @return array{
     *   signature: string,
     *   nonce: string,
     *   deadline: int,
     *   route: int,
     *   side: int,
     *   amount: string,
     *   min_out: string,
     *   controller: string,
     *   trading_mode: int|null,
     *   trading_mode_status: string,
     *   auth_epoch: string,
     *   signer: string
     * }
     */
    public function authorize(User $user, int $route, int $side, string $amountWei, string $minOutWei, int $ttlSeconds = 300): array
    {
        if (! $this->configured()) {
            throw new RuntimeException('Swap auth signer is not configured.');
        }

        $wallet = strtolower(trim((string) ($user->wallet_address ?? '')));
        if (! preg_match('/^0x[a-f0-9]{40}$/', $wallet)) {
            throw new RuntimeException('Bind a wallet before requesting swap authorization.');
        }

        // Registered members may buy before activation. Sell stays closed until the Member ID is active.
        if ($user->member_number === null || (string) $user->member_number === '') {
            throw new RuntimeException('Swap is only for members with a system ID.');
        }
        if ($user->is_blocked) {
            throw new RuntimeException('Your account is blocked and cannot swap.');
        }
        $idActivated = $user->id_activated_at !== null || $user->participation_activated_at !== null;
        if (! $idActivated && $side === self::SIDE_SELL) {
            throw new RuntimeException('Sell is available after your Member ID is activated. You can buy RACE now.');
        }

        // Member panel is Internal-only (BSC Internal vault); refuse Pancake auth signatures.
        if ($route !== self::ROUTE_INTERNAL) {
            throw new RuntimeException('Only Internal Swap is enabled.');
        }
        if (! in_array($side, [self::SIDE_BUY, self::SIDE_SELL], true)) {
            throw new RuntimeException('Invalid swap side.');
        }

        $controller = strtolower(trim((string) config('blockchain.contracts.swap_controller')));
        $chainId = (int) config('blockchain.chain_id', 56);
        $ttlSeconds = max(60, min(900, $ttlSeconds));
        $deadline = time() + $ttlSeconds;

        $modeState = $this->readTradingModeState(strtolower(trim((string) config('blockchain.contracts.race_token', ''))));
        if ($modeState['status'] !== 'ok') {
            throw new RuntimeException('Trading mode unavailable. Try again when RPC is healthy.');
        }
        $mode = (int) $modeState['mode'];

        if ($mode === 1 && $route !== self::ROUTE_INTERNAL) {
            throw new RuntimeException('Emergency mode allows Internal Swap only.');
        }
        if ($mode === 2) {
            throw new RuntimeException('Trading is fully paused.');
        }

        $nonce = $this->readAuthNonce($controller, $wallet);
        if ($nonce === null) {
            throw new RuntimeException('Could not read swap auth nonce from chain.');
        }
        $authEpoch = $this->readAuthEpoch($controller);
        if ($authEpoch === null) {
            throw new RuntimeException('Could not read swap auth epoch from chain.');
        }

        $script = base_path('contracts/scripts/sign-swap-auth.js');
        if (! is_file($script)) {
            throw new RuntimeException('Swap auth script missing.');
        }

        $process = new Process(['node', $script], base_path('contracts'), null, null, 60.0);
        $process->setEnv([
            'RACE_SWAP_AUTH_PRIVATE_KEY' => (string) config('blockchain.swap_auth_private_key'),
            'CONTROLLER' => $controller,
            'CHAIN_ID' => (string) $chainId,
            'USER' => $wallet,
            'ROUTE' => (string) $route,
            'SIDE' => (string) $side,
            'AMOUNT' => $amountWei,
            'MIN_OUT' => $minOutWei,
            'NONCE' => $nonce,
            'DEADLINE' => (string) $deadline,
            'AUTH_EPOCH' => $authEpoch,
            'PATH' => getenv('PATH') ?: '',
        ]);
        $process->run();
        $out = trim($process->getOutput());
        $err = trim($process->getErrorOutput());
        if (! $process->isSuccessful()) {
            throw new RuntimeException('Swap auth signing failed: '.($err !== '' ? $err : $out));
        }

        $data = json_decode($out, true);
        if (! is_array($data) || empty($data['signature'])) {
            throw new RuntimeException('Swap auth signature missing.');
        }

        return [
            'signature' => (string) $data['signature'],
            'nonce' => $nonce,
            'deadline' => $deadline,
            'route' => $route,
            'side' => $side,
            'amount' => $amountWei,
            'min_out' => $minOutWei,
            'controller' => $controller,
            'trading_mode' => $mode,
            'trading_mode_status' => 'ok',
            'auth_epoch' => $authEpoch,
            'signer' => strtolower((string) ($data['signer'] ?? '')),
        ];
    }

    /**
     * @return array{mode: int|null, status: string}
     */
    public function readTradingModeState(string $raceToken): array
    {
        if ($raceToken === '' || ! preg_match('/^0x[a-f0-9]{40}$/', $raceToken)) {
            return ['mode' => null, 'status' => 'unconfigured'];
        }
        $result = $this->ethCall($raceToken, '0xf63a2d77');
        if ($result === null) {
            return ['mode' => null, 'status' => 'unavailable'];
        }

        return ['mode' => (int) hexdec(substr($result, -2)), 'status' => 'ok'];
    }

    /** @deprecated Prefer readTradingModeState(); never treat RPC failure as NORMAL. */
    public function readTradingMode(string $raceToken): ?int
    {
        $state = $this->readTradingModeState($raceToken);

        return $state['status'] === 'ok' ? (int) $state['mode'] : null;
    }

    private function readAuthNonce(string $controller, string $wallet): ?string
    {
        // authNonces(address) — ethers.id
        $calldata = '0x9434d9da'.str_pad(substr($wallet, 2), 64, '0', STR_PAD_LEFT);
        $result = $this->ethCall($controller, $calldata);
        if ($result === null || $result === '0x') {
            return null;
        }

        return $this->hexToDec($result);
    }

    private function readAuthEpoch(string $controller): ?string
    {
        // authEpoch() — ethers.id precomputed
        $result = $this->ethCall($controller, '0xccdee525');
        if ($result === null || $result === '0x') {
            return null;
        }

        return $this->hexToDec($result);
    }

    private function ethCall(string $to, string $data): ?string
    {
        $rpc = (string) config('blockchain.rpc_url', '');
        if ($rpc === '') {
            return null;
        }
        try {
            $response = Http::timeout(15)->post($rpc, [
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => 'eth_call',
                'params' => [['to' => $to, 'data' => $data], 'latest'],
            ]);
            $json = $response->json();
            $result = $json['result'] ?? null;

            return is_string($result) ? $result : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function hexToDec(string $hex): string
    {
        $hex = strtolower(str_starts_with($hex, '0x') ? substr($hex, 2) : $hex);
        $dec = '0';
        $len = strlen($hex);
        for ($i = 0; $i < $len; $i++) {
            $dec = bcmul($dec, '16', 0);
            $dec = bcadd($dec, (string) hexdec($hex[$i]), 0);
        }

        return $dec;
    }
}
