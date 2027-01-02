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
    public const PERIOD_TODAY = 'today';

    public const PERIOD_BEFORE_TODAY = 'before_today';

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
    public static function periodFilter(string $period): array
    {
        return match ($period) {
            self::PERIOD_TODAY => ['today_only' => ['isActive' => true]],
            self::PERIOD_BEFORE_TODAY => ['before_today_only' => ['isActive' => true]],
            default => [],
        };
    }

    public static function users(?string $period = null): string
    {
        return self::list(UserResource::class, self::periodFilter($period ?? ''));
    }

    public static function deposits(?string $period = null): string
    {
        $filters = [
            'entry_type' => ['value' => LedgerEntry::TYPE_WALLET_DEPOSIT],
            ...self::periodFilter($period ?? ''),
        ];

        return self::list(LedgerEntryResource::class, $filters);
    }

    public static function withdrawals(?string $period = null): string
    {
        return self::list(WithdrawalResource::class, self::periodFilter($period ?? ''));
    }

    public static function swaps(?string $period = null): string
    {
        return self::list(SwapTransactionResource::class, self::periodFilter($period ?? ''));
    }

    public static function investments(?string $period = null): string
    {
        return self::list(InvestmentResource::class, self::periodFilter($period ?? ''));
    }

    public static function stakes(?string $period = null): string
    {
        $scope = match ($period) {
            self::PERIOD_TODAY => 'today',
            self::PERIOD_BEFORE_TODAY => 'before_today',
            default => 'all',
        };

        return StakesOverview::getUrl(['scope' => $scope]);
    }
}