<?php

namespace Tests;

use App\Support\IncomeCatalog;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Mockery\MockInterface;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        IncomeCatalog::flushMemos();
    }

    /** RaceCoin mocks used by dashboard + virtual compound (RACE balance path). */
    protected function stubRaceCoinForDashboard(MockInterface $mock, float $priceUsd = 0.55, string $balance = '0'): void
    {
        $formatted = number_format($priceUsd, 4, '.', '');
        $mock->shouldReceive('currentBalance')->andReturn($balance);
        $mock->shouldReceive('priceUsd')->andReturn($priceUsd);
        $mock->shouldReceive('formattedPriceUsd')->andReturn($formatted);
        $mock->shouldReceive('liveSwapPriceUsd')->andReturn($priceUsd);
        $mock->shouldReceive('formattedLiveSwapPriceUsd')->andReturn($formatted);
        $mock->shouldReceive('spendableRaceCoins')->andReturn('0.0000');
        $mock->shouldReceive('syncWalletRaceFromChainIfHigher')->andReturnUsing(static fn ($user) => $user);
    }

    protected function bindRaceCoinForCompoundTests(float $priceUsd = 0.5): MockInterface
    {
        $mock = \Mockery::mock(\App\Services\Income\RaceCoinService::class);
        $mock->shouldReceive('priceUsd')->andReturn($priceUsd);
        $mock->shouldReceive('liveSwapPriceUsd')->andReturn($priceUsd);
        $mock->shouldReceive('spendableRaceCoins')->andReturn('0.0000');
        $mock->shouldReceive('syncWalletRaceFromChainIfHigher')->andReturnUsing(static fn ($user) => $user);
        $this->app->instance(\App\Services\Income\RaceCoinService::class, $mock);

        return $mock;
    }
}
