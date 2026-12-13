<?php

namespace Tests\Unit;

use App\Services\Blockchain\SwapTradeAuthService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SwapTradeAuthServiceTest extends TestCase
{
    public function test_trading_mode_state_is_unavailable_when_rpc_fails(): void
    {
        config([
            'blockchain.rpc_url' => 'https://rpc.example.test',
        ]);

        Http::fake([
            'https://rpc.example.test' => Http::response(['jsonrpc' => '2.0', 'id' => 1, 'error' => ['message' => 'down']], 500),
        ]);

        $state = app(SwapTradeAuthService::class)->readTradingModeState(
            '0x1111111111111111111111111111111111111111'
        );

        $this->assertSame('unavailable', $state['status']);
        $this->assertNull($state['mode']);
        $this->assertNull(app(SwapTradeAuthService::class)->readTradingMode(
            '0x1111111111111111111111111111111111111111'
        ));
    }

    public function test_trading_mode_state_never_defaults_to_normal_on_empty_rpc(): void
    {
        config([
            'blockchain.rpc_url' => '',
        ]);

        $state = app(SwapTradeAuthService::class)->readTradingModeState(
            '0x1111111111111111111111111111111111111111'
        );

        $this->assertSame('unavailable', $state['status']);
        $this->assertNull($state['mode']);
    }

    public function test_trading_mode_state_ok_when_rpc_returns_mode(): void
    {
        config([
            'blockchain.rpc_url' => 'https://rpc.example.test',
        ]);

        Http::fake([
            'https://rpc.example.test' => Http::response([
                'jsonrpc' => '2.0',
                'id' => 1,
                'result' => '0x0000000000000000000000000000000000000000000000000000000000000001',
            ], 200),
        ]);

        $state = app(SwapTradeAuthService::class)->readTradingModeState(
            '0x1111111111111111111111111111111111111111'
        );

        $this->assertSame('ok', $state['status']);
        $this->assertSame(1, $state['mode']);
    }

    public function test_unconfigured_token_is_not_treated_as_normal(): void
    {
        $state = app(SwapTradeAuthService::class)->readTradingModeState('');

        $this->assertSame('unconfigured', $state['status']);
        $this->assertNull($state['mode']);
    }
}
