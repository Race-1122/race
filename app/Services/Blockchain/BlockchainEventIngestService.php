<?php

namespace App\Services\Blockchain;

use App\Models\BlockchainEvent;
use App\Models\IcoPurchase;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Read-only ingest of Engine/ICO/Vault logs into Laravel tables.
 * Never mints RACE or calculates rewards — history / dashboards only.
 */
class BlockchainEventIngestService
{
    /**
     * Pull receipt for one tx and ingest every log from known contracts.
     *
     * @return array{ok: bool, reason?: string, events_indexed: int, event_names: list<string>}
     */
    public function ingestFromTxHash(string $txHash): array
    {
        $txHash = strtolower(trim($txHash));
        if (! preg_match('/^0x[a-f0-9]{64}$/', $txHash)) {
            return ['ok' => false, 'reason' => 'Invalid transaction hash.', 'events_indexed' => 0, 'event_names' => []];
        }

        $rpc = BscJsonRpcClient::fromConfig();
        if ($rpc->assertExpectedChain() === null) {
            return ['ok' => false, 'reason' => 'RPC chain mismatch.', 'events_indexed' => 0, 'event_names' => []];
        }

        $receipt = $rpc->call('eth_getTransactionReceipt', [$txHash]);
        if (! is_array($receipt) || $receipt === []) {
            return ['ok' => false, 'reason' => 'Transaction not found. Wait for confirmations.', 'events_indexed' => 0, 'event_names' => []];
        }

        if (strtolower((string) ($receipt['status'] ?? '')) !== '0x1') {
            return ['ok' => false, 'reason' => 'Transaction failed on-chain.', 'events_indexed' => 0, 'event_names' => []];
        }

        $allowed = $this->allowedContracts();
        $indexed = 0;
        $names = [];

        foreach ($receipt['logs'] ?? [] as $log) {
            if (! is_array($log)) {
                continue;
            }
            $contract = strtolower((string) ($log['address'] ?? ''));
            if ($contract === '' || ($allowed !== [] && ! isset($allowed[$contract]))) {
                continue;
            }
            $before = BlockchainEvent::query()
                ->where('tx_hash', $txHash)
                ->where('log_index', hexdec((string) ($log['logIndex'] ?? '0x0')))
                ->exists();
            $this->storeLog($contract, $log);
            if (! $before) {
                $after = BlockchainEvent::query()
                    ->where('tx_hash', $txHash)
                    ->where('log_index', hexdec((string) ($log['logIndex'] ?? '0x0')))
                    ->exists();
                if ($after) {
                    $indexed++;
                    $topics = $log['topics'] ?? [];
                    $names[] = $this->resolveEventName($topics[0] ?? null);
                }
            }
        }

        $this->ensureIcoPurchaseFromReceipt($receipt, $txHash);

        return [
            'ok' => true,
            'events_indexed' => $indexed,
            'event_names' => array_values(array_unique($names)),
        ];
    }

    /**
     * Stake tx → activate the signed-in member's ID right away, independent of the cron indexer
     * and of the blockchain_events cache (which can already hold the event with user_id = null).
     *
     * Only counts when the stake event's wallet equals the member's linked wallet.
     * Idempotent: no-op when ID + participation are already active.
     */
    public function activateUserFromStakeTx(User $user, string $txHash): bool
    {
        $wallet = strtolower(trim((string) $user->wallet_address));
        if (! preg_match('/^0x[a-f0-9]{40}$/', $wallet)) {
            return false;
        }

        if ($user->id_activated_at !== null && $user->participation_activated_at !== null) {
            return true;
        }

        $receipt = BscJsonRpcClient::fromConfig()->call('eth_getTransactionReceipt', [strtolower(trim($txHash))]);
        if (! is_array($receipt) || strtolower((string) ($receipt['status'] ?? '')) !== '0x1') {
            return false;
        }

        $allowed = $this->allowedContracts();
        // Wallet USDT Engine.participate emits ParticipationPurchased (not StakeOpened).
        $stakeEvents = [
            'StakeOpened',
            'ICOStakeCreated',
            'ICOHoldStakeCreated',
            'RaceMintedToStaking',
            'ParticipationPurchased',
        ];

        foreach ($receipt['logs'] ?? [] as $log) {
            if (! is_array($log)) {
                continue;
            }
            $contract = strtolower((string) ($log['address'] ?? ''));
            if ($contract === '' || ($allowed !== [] && ! isset($allowed[$contract]))) {
                continue;
            }

            $topics = $log['topics'] ?? [];
            $name = $this->resolveEventName($topics[0] ?? null);
            if (! in_array($name, $stakeEvents, true)) {
                continue;
            }

            $walletTopicIndex = $name === 'RaceMintedToStaking' ? 2 : 1;
            $eventWallet = isset($topics[$walletTopicIndex])
                ? '0x'.strtolower(substr((string) $topics[$walletTopicIndex], 26))
                : '';
            if ($eventWallet !== $wallet) {
                continue;
            }

            $user->activateIdAndLockWithdrawalsAfterStake();

            return true;
        }

        return false;
    }

    /**
     * @return array<string, true>
     */
    public function allowedContracts(): array
    {
        $raceIco = '';
        try {
            $raceIco = \App\Models\SiteSetting::raceIcoContractAddress();
        } catch (\Throwable) {
            $raceIco = (string) config('blockchain.contracts.ico', '');
        }

        $incomeHold = '';
        try {
            $incomeHold = \App\Models\SiteSetting::incomeHoldAddress();
        } catch (\Throwable) {
            $incomeHold = (string) config('blockchain.contracts.income_hold', '');
        }

        $list = array_filter([
            config('blockchain.contracts.community_engine'),
            config('blockchain.contracts.wallet_race_stake'),
            config('blockchain.contracts.reward_vault'),
            config('blockchain.contracts.ico'),
            $raceIco,
            $incomeHold,
            config('income_vault.contract_address'),
            \App\Support\LegacyParticipationGuard::applicationEnabled()
                ? config('blockchain.contracts.participation')
                : null,
        ]);

        $map = [];
        foreach ($list as $addr) {
            $a = strtolower(trim((string) $addr));
            if (preg_match('/^0x[a-f0-9]{40}$/', $a)) {
                $map[$a] = true;
            }
        }

        return $map;
    }

    /**
     * @param  array<string, mixed>  $log
     */
    public function storeLog(string $contract, array $log): void
    {
        $txHash = strtolower((string) ($log['transactionHash'] ?? ''));
        $logIndex = hexdec((string) ($log['logIndex'] ?? '0x0'));
        $blockNumber = hexdec((string) ($log['blockNumber'] ?? '0x0'));

        if ($txHash === '') {
            return;
        }

        $topics = $log['topics'] ?? [];
        $eventName = $this->resolveEventName($topics[0] ?? null);
        $alreadyStored = BlockchainEvent::query()
            ->where('tx_hash', $txHash)
            ->where('log_index', $logIndex)
            ->exists();

        if ($alreadyStored) {
            // The event row was saved earlier but its engine row may have failed then: rewrite it
            // (idempotent, no activation, no lock).
            if ($eventName === 'StakeOpened') {
                try {
                    app(BlockchainEngineStakeIndexer::class)->upsertWalletRaceStakeRow(
                        $topics,
                        (string) ($log['data'] ?? ''),
                        $txHash,
                        $blockNumber,
                        $contract,
                        null,
                    );
                } catch (\Throwable $e) {
                    Log::error('StakeOpened engine row rewrite failed', ['tx' => $txHash, 'error' => $e->getMessage()]);
                }
            }

            if ($eventName === 'ICOPurchased' || $eventName === 'ICOPurchase') {
                $walletTopicIndex = $eventName === 'ICOPurchased' ? 2 : 1;
                $wallet = isset($topics[$walletTopicIndex])
                    ? '0x'.substr((string) $topics[$walletTopicIndex], 26)
                    : '';
                $userId = $wallet !== ''
                    ? User::idByWallet($wallet)
                    : null;
                $this->storeIcoPurchaseFromEvent($eventName, $topics, (string) ($log['data'] ?? ''), $txHash, $blockNumber, $userId);
            }

            // Re-try level-income mirror when first pass missed sponsor wallet → user link.
            if ($eventName === 'CommunityReferralPaid') {
                try {
                    app(CommunityReferralIndexer::class)->ingestFromLog(
                        $topics,
                        (string) ($log['data'] ?? '0x'),
                        $txHash,
                        $blockNumber,
                        $logIndex,
                    );
                } catch (\Throwable $e) {
                    Log::warning('CommunityReferralPaid re-mirror failed', [
                        'tx' => $txHash,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            return;
        }

        $walletTopicIndex = match ($eventName) {
            'ICOPurchased', 'RaceMintedToStaking' => 2,
            'RaceMintedToHold', 'ICOHoldStakeCreated', 'ICOHoldLevelIncomeProcessed' => 1,
            default => 1,
        };
        $wallet = isset($topics[$walletTopicIndex])
            ? '0x'.substr((string) $topics[$walletTopicIndex], 26)
            : '';

        $userId = $wallet !== ''
            ? User::idByWallet($wallet)
            : null;

        BlockchainEvent::query()->create([
            'user_id' => $userId,
            'wallet_address' => strtolower($wallet),
            'contract_address' => $contract,
            'event_name' => $eventName,
            'tx_hash' => $txHash,
            'log_index' => $logIndex,
            'block_number' => $blockNumber,
            'payload' => [
                'topics' => $topics,
                'data' => $log['data'] ?? null,
            ],
            'block_time' => null,
        ]);

        if ($eventName === 'ICOPurchased' || $eventName === 'ICOPurchase') {
            $this->storeIcoPurchaseFromEvent($eventName, $topics, (string) ($log['data'] ?? ''), $txHash, $blockNumber, $userId);
        }

        $stakeIndexer = app(BlockchainEngineStakeIndexer::class);
        if ($eventName === 'ICOHoldStakeCreated' || $eventName === 'RaceMintedToStaking') {
            $this->markIcoPurchaseStaked($topics, $eventName);
            // createStake() must also write blockchain_engine_stakes (not only mark ico_purchases).
            $stakeIndexer->storeFromIcoHoldOrMint(
                $eventName,
                $topics,
                (string) ($log['data'] ?? ''),
                $txHash,
                $blockNumber,
                $userId,
            );
        }
        if ($eventName === 'ICOStakeCreated') {
            $stakeIndexer->storeIcoStakeCreated(
                $topics,
                (string) ($log['data'] ?? ''),
                $txHash,
                $blockNumber,
                $contract,
                $userId,
            );
        }
        if ($eventName === 'StakeOpened') {
            // Event row is already saved above. A failure here must be logged, not silently
            // skipped forever; repairMissingWalletStakeRows() retries it every minute.
            try {
                $stakeIndexer->storeWalletRaceStakeOpened(
                    $topics,
                    (string) ($log['data'] ?? ''),
                    $txHash,
                    $blockNumber,
                    $contract,
                    $userId,
                );
            } catch (\Throwable $e) {
                Log::error('StakeOpened engine write failed', ['tx' => $txHash, 'error' => $e->getMessage()]);
                // The stake is on-chain: activate the member ID anyway.
                try {
                    if ($userId && ($stakeUser = User::query()->find((int) $userId))) {
                        $stakeUser->activateIdAndLockWithdrawalsAfterStake();
                    }
                } catch (\Throwable $e2) {
                    Log::error('StakeOpened fallback activation failed', ['tx' => $txHash, 'error' => $e2->getMessage()]);
                }
            }
        }
        // Engine ParticipationPurchased (ICO openIcoStake / participate): mirror into investments
        // via UI-less path when the wallet is already linked to a user.
        if ($eventName === 'ParticipationPurchased' && $userId) {
            $user = User::query()->find((int) $userId);
            if ($user) {
                try {
                    app(ParticipationOnChainSyncService::class)->syncFromTransaction($user, $txHash);
                } catch (\Throwable $e) {
                    Log::warning('ParticipationPurchased auto-sync failed', [
                        'tx' => $txHash,
                        'user_id' => $userId,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }
        if ($eventName === 'StakeWithdrawn' || $eventName === 'StakeCompleted') {
            $stakeIndexer->markStakeWithdrawn($topics, (string) ($log['data'] ?? ''), $contract);
        }

        if ($eventName === 'CommunityReferralPaid') {
            app(CommunityReferralIndexer::class)->ingestFromLog(
                $topics,
                (string) ($log['data'] ?? '0x'),
                $txHash,
                $blockNumber,
                $logIndex,
            );
        }

        $vaultDecoder = app(IncomeVaultEventDecoder::class);
        $vaultName = $vaultDecoder->resolveName($topics[0] ?? null);
        $vaultContract = strtolower((string) config('income_vault.contract_address'));
        if ($vaultName !== null && $vaultContract !== '' && strtolower($contract) === $vaultContract) {
            $decoded = $vaultDecoder->decode($vaultName, $topics, (string) ($log['data'] ?? '0x'));
            if ($decoded !== null) {
                app(IncomeVaultIndexer::class)->ingestEvent(
                    $vaultName,
                    $decoded,
                    $txHash,
                    $blockNumber,
                    $logIndex,
                    $contract,
                    (int) config('blockchain.chain_id', 56),
                    null,
                    isset($topics[0]) ? strtolower((string) $topics[0]) : null,
                );
            }
        }
    }

    /**
     * Always write ico_purchases from RaceICO buy logs, even if blockchain_events already exist.
     *
     * @param  array<string, mixed>  $receipt
     */
    private function ensureIcoPurchaseFromReceipt(array $receipt, string $txHash): void
    {
        $blockNumber = hexdec((string) ($receipt['blockNumber'] ?? '0x0'));
        foreach ($receipt['logs'] ?? [] as $log) {
            if (! is_array($log)) {
                continue;
            }
            $topics = $log['topics'] ?? [];
            $eventName = $this->resolveEventName($topics[0] ?? null);
            if ($eventName !== 'ICOPurchased' && $eventName !== 'ICOPurchase') {
                continue;
            }
            $walletTopicIndex = $eventName === 'ICOPurchased' ? 2 : 1;
            $wallet = isset($topics[$walletTopicIndex])
                ? '0x'.substr((string) $topics[$walletTopicIndex], 26)
                : '';
            $userId = $wallet !== ''
                ? User::idByWallet($wallet)
                : null;
            $this->storeIcoPurchaseFromEvent(
                $eventName,
                $topics,
                (string) ($log['data'] ?? ''),
                $txHash,
                $blockNumber,
                $userId,
            );
        }
    }

    /**
     * @param  list<string>  $topics
     */
    private function storeIcoPurchaseFromEvent(
        string $eventName,
        array $topics,
        string $data,
        string $txHash,
        int $blockNumber,
        mixed $userId,
    ): void {
        if ($eventName === 'ICOPurchase') {
            $wallet = isset($topics[1]) ? '0x'.substr((string) $topics[1], 26) : '';
            $purchaseId = isset($topics[2]) ? hexdec((string) $topics[2]) : -1;
            $this->storeIcoPurchaseRow($purchaseId, $wallet, $data, $txHash, $blockNumber, $userId);

            return;
        }

        $this->storeIcoPurchase($topics, $data, $txHash, $blockNumber, $userId);
    }

    /**
     * @param  list<string>  $topics
     */
    private function storeIcoPurchase(array $topics, string $data, string $txHash, int $blockNumber, mixed $userId): void
    {
        $purchaseId = isset($topics[1]) ? hexdec((string) $topics[1]) : 0;
        $wallet = isset($topics[2]) ? '0x'.substr((string) $topics[2], 26) : '';
        $this->storeIcoPurchaseRow($purchaseId, $wallet, $data, $txHash, $blockNumber, $userId);
    }

    private function storeIcoPurchaseRow(
        int $purchaseId,
        string $wallet,
        string $data,
        string $txHash,
        int $blockNumber,
        mixed $userId,
    ): void {
        if ($purchaseId < 0 || $wallet === '' || $txHash === '') {
            return;
        }

        if (IcoPurchase::query()->where('tx_hash', $txHash)->where('purchase_id', $purchaseId)->exists()) {
            return;
        }

        $hex = Str::lower(Str::startsWith($data, '0x') ? substr($data, 2) : $data);
        if (strlen($hex) < 256) {
            return;
        }

        $phase = (int) hexdec(substr($hex, 0, 64));
        $usdtWei = $this->hexToDecimalString(substr($hex, 64, 64));
        $raceWei = $this->hexToDecimalString(substr($hex, 128, 64));
        $priceWei = $this->hexToDecimalString(substr($hex, 192, 64));

        IcoPurchase::query()->create([
            'purchase_id' => $purchaseId,
            'user_id' => $userId,
            'wallet_address' => strtolower($wallet),
            'phase' => $phase,
            'usdt_amount' => $this->weiToToken($usdtWei),
            'race_amount' => $this->weiToToken($raceWei),
            'price' => $this->weiToToken($priceWei),
            'tx_hash' => $txHash,
            'block_number' => $blockNumber,
            'status' => 'held',
        ]);
    }

    /**
     * @param  list<string>  $topics
     */
    private function markIcoPurchaseStaked(array $topics, string $eventName): void
    {
        // RaceMintedToStaking(stakingEngine, buyer, purchaseId, ...) — purchaseId topic[2] when indexed last
        // ICOHoldStakeCreated(buyer, purchaseId, ...) — buyer topic[1], purchaseId topic[2]
        // RaceMintedToStaking: indexed stakingEngine[1], buyer[2], purchaseId[3]
        $purchaseId = null;
        if ($eventName === 'ICOHoldStakeCreated' && isset($topics[2])) {
            $purchaseId = hexdec((string) $topics[2]);
        } elseif ($eventName === 'RaceMintedToStaking' && isset($topics[3])) {
            $purchaseId = hexdec((string) $topics[3]);
        }
        if ($purchaseId === null || $purchaseId < 0) {
            return;
        }

        $wallet = '';
        if ($eventName === 'ICOHoldStakeCreated' && isset($topics[1])) {
            $wallet = '0x'.substr((string) $topics[1], 26);
        } elseif ($eventName === 'RaceMintedToStaking' && isset($topics[2])) {
            $wallet = '0x'.substr((string) $topics[2], 26);
        }
        if ($wallet === '') {
            return;
        }

        IcoPurchase::query()
            ->where('purchase_id', $purchaseId)
            ->where('wallet_address', strtolower($wallet))
            ->whereIn('status', ['held', 'confirmed'])
            ->update(['status' => 'staked']);
    }

    private function hexToDecimalString(string $hex64): string
    {
        $hex = ltrim($hex64, '0');
        if ($hex === '') {
            return '0';
        }

        return \App\Support\Hex::wordToDecimal($hex);
    }

    private function weiToToken(string $wei): string
    {
        if (! function_exists('bcdiv')) {
            return number_format(((float) $wei) / 1e18, 18, '.', '');
        }

        return bcdiv($wei, '1000000000000000000', 18);
    }

    public function resolveEventName(?string $topic0): string
    {
        $map = [
            '0x3a5a00ec423040dabe80f57799a58598c7a3b374fe3bcc917901b4867b30c908' => 'MemberRegistered',
            '0x03c7da3f3291325a90614f1f44fb39159b4a0b570c27c7dcad54f0891066d005' => 'MemberRegistered',
            '0xe1ff4f9b8e8b5681c85fcf14e247272f9b4a3526e3207e28547d7419005bf134' => 'MemberActivated',
            '0x37a30c83bfb682c70517a0dfc60043aff2fea05fb7c5c81fa30ca94180ff336c' => 'MemberActivated',
            '0x3cef2b6f76a0f4f96feb02de766f08fcafd52c0677585fad3627da2aa9f2e0d2' => 'ParticipationPurchased',
            '0x771e2f913fe17bca4c8610ec22f97692df4570133fa1f02f726012e653b14e81' => 'ParticipationPurchased',
            '0x16095dd9f69a744798b6add21e5f0b8d9a5aa4d4a65b0a1b37682df0d8c2c5bc' => 'StakeOpened',
            '0x6a1c9812f6d42eaf5c00058b4fc1d00233e24805a4965009d650401f50adc53e' => 'RewardClaimed',
            '0xe54fc68849b79ff873dd338d4d2ff76eef5862d086fd81d0f6eb4390b23f10f8' => 'RewardPaid',
            '0xae4ee54fa5e43b33c459251efe0d9f141e6991f03a684990d560e7222f990966' => 'CommunityReferralPaid',
            '0x3eec240434f7a83d20b6901a0fe01ca173ac56d92f2818c8a3c7557bcba20f8d' => 'LeadershipPaid',
            '0x9b8cfdc21efc4f252a435212cd86fe6adbedeab3f60b321fe48c7d351d653c2a' => 'TeamRewardPaid',
            '0x88d1c46373223a4f1f60db2badc985b05ec9c2b2eab4537f0f8e1291b78b6e37' => 'StakeWithdrawn',
            '0x869505c2a2a7c298cb7155a5b1d54056ef5feae04be0a59d5da3c9f438e2e395' => 'StakeWithdrawn',
            '0x17c51d222f104b66418e7628c6f3411a54578cbb08ad1bee79e626157980d6ed' => 'RankUpdated',
            '0x7f822dd71f32cfb5c893fd7093790736694f76f1a71a757d16e8d23f7eaef963' => 'ICOPurchased',
            '0x1f3dc78e5383429821420268e8c7ab7fa1979caa09b4bc4f9c40d2bdf2c44c5f' => 'ICOPurchase',
            '0x49dfa5eafc5faed8484236c52885a8d1913aceab61263e09f37f0b915b184e26' => 'UsdtTransferredToAdmin',
            '0x3bbaced029028afbe3622c5c505c56f82a87ba3bfd76b003656a0147f83db5ee' => 'ICOStakeCreated',
            '0x172683bc9e168fd8e43e442d0e5392595c48b43230044dee7c406e017e52c510' => 'RewardCompounded',
            '0x3a060e9b2a16c3554bd377e06cdca2024531405e6b5b6dbea7daf919843f9ba0' => 'RaceMintedToStaking',
            '0x793b43ea5f4e3038b42540dc2b18dde24ac5a4210b9c127cec8a2bbb584f78bd' => 'RaceMintedToHold',
            '0xb4a7005a50275606791edb4a5e7a4081452244e06750157198bfee3ab3716c90' => 'ICOHoldStakeCreated',
            '0x0f25b0ab3e53033ae5ef9fbe8439c4c518ff4ac77430425dd2258a7f49ce7e1f' => 'ICOHoldLevelIncomeProcessed',
            '0x0f392fab93032b655a2790a0aa9babb8772dad4d3bf28e0b2f7f3b6a2ae6fae3' => 'StakeCompleted',
            '0x928d734f8511c4d99022a77537725f436b16d1f342edd1a5d66bc28432939580' => 'StakeMatured',
            '0xd6cbeb8fb06a3dc6bbdcb20549e0e06d2c36ce056c6e7c761a90103a6549910b' => 'MaturityFeePaid',
            '0x8c73a49f3f6586364f59cf469ef269547fcedb2de29dd6c3b36991ca934ae4cd' => 'EmiScheduleCreated',
            '0x91cc73c8d39d5d45410514a0b5cc2654f38ea8ea2d107a94d97b380896e38ff1' => 'EmiClaimed',
            '0x4774a7facfda3d9ca77e897b7afd1000b17097d91f0cc049333b3f36b6213e40' => 'EmiClaimed',
            '0x0cb4112864bc0c6ec295623acc6a9ba59fea56470dea9a9c148147e0fcacb7e5' => 'ClaimEnabledUpdated',
            '0xfb35bc3dbd47c90557125dfd782126de55fa2234e0af58ca22cb1fbe2192df71' => 'ClaimCooldownRecorded',
            '0x8610b036ffc63fda2bfc74e682c981f33b2c27bb73410def2ef3999ecfbe7f4f' => 'AdminReleaseExecuted',
            '0x85760b4e4b157977c1bf41625812916882bda38af04241dbaa7e98a053e16256' => 'PayerUpdated',
            '0x4bbbbde586ec8458978ef402a3cb438457683a7728089113fd5f0366e10f0c2a' => 'IncomeHeld',
            '0xf7e53c620d878c87124e60bf2894bd049f0443ef2edaf7c8d52e02571acde561' => 'IncomeWithdrawn',
            '0xab510e8c7328f8e29842e7a2df193ca3a39a24f491c0fb715dd819293344cef3' => 'IncomeWithdrawn',
        ];

        $key = strtolower((string) $topic0);

        return $map[$key] ?? 'Unknown';
    }
}
