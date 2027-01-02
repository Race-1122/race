<?php

declare(strict_types=1);

namespace App\Support;

use App\Filament\Pages\StakesOverview;
use App\Filament\Resources\Investments\InvestmentResource;
use App\Filament\Resources\LedgerEntries\LedgerEntryResource;
use App\Filament\Resources\SwapTransactions\SwapTransactionResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\Withdrawals\WithdrawalResource;
use App\Models\LedgerEntry;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

final class AdminDashboardUrls
{
    public static function todayStart(): CarbonInterface
    {
        return Carbon::now((string) config('income.claim.timezone', 'Asia/Kolkata'))
            ->startOfDay()
            ->utc();
    }

    /**
     * @param  array<string, array<string, mixed>>  $tableFilters
     */
    public static function list(string $resourceClass, array $tableFilters = []): string
    {
        if ($tableFilters === []) {
            return $resourceClass::getUrl('index');
        }

        return $resourceClass::getUrl('index', [
            'tableFilters' => $tableFilters,
        ]);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function todayFilterActive(): array
    {
        return ['today_only' => ['isActive' => true]];
    }

    public static function users(bool $todayOnly = false): string
    {
        return self::list(UserResource::class, $todayOnly ? self::todayFilterActive() : []);
    }

    public static function deposits(bool $todayOnly = false): string
    {
        $filters = [
            'entry_type' => ['value' => LedgerEntry::TYPE_WALLET_DEPOSIT],
        ];
        if ($todayOnly) {
            $filters['today_only'] = ['isActive' => true];
        }

        return self::list(LedgerEntryResource::class, $filters);
    }

    public static function withdrawals(bool $todayOnly = false): string
    {
        return self::list(
            WithdrawalResource::class,
            $todayOnly ? self::todayFilterActive() : [],
        );
    }

    public static function swaps(bool $todayOnly = false): string
    {
        return self::list(
            SwapTransactionResource::class,
            $todayOnly ? self::todayFilterActive() : [],
        );
    }

    public static function investments(bool $todayOnly = false): string
    {
        return self::list(
            InvestmentResource::class,
            $todayOnly ? self::todayFilterActive() : [],
        );
    }

    public static function stakes(bool $todayOnly = false): string
    {
        if (! $todayOnly) {
            return StakesOverview::getUrl();
        }

        return StakesOverview::getUrl(['scope' => 'today']);
    }
}