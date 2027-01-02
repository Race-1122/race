<?php

declare(strict_types=1);

namespace App\Orchid\Layouts\Data;

use App\Models\BlockchainEngineStake;
use App\Orchid\Layouts\AdminVipTable;
use App\Orchid\Support\AdminTable;
use Carbon\Carbon;
use Orchid\Screen\TD;

class FinanceReportStakeListLayout extends AdminVipTable
{
    public $target = 'period_stakes';

    protected $title = 'Stakes in selected period';

    public function columns(): array
    {
        $tz = (string) config('income.claim.timezone', 'Asia/Kolkata');

        return [
            TD::make('created_at', __('Stake time'))
                ->sort()
                ->width('120px')
                ->render(function (BlockchainEngineStake $r) use ($tz): string {
                    if ($r->created_at === null) {
                        return '—';
                    }

                    return e(Carbon::parse($r->created_at)->timezone($tz)->format('d M Y H:i'));
                }),
            TD::make('user_id', __('Member'))
                ->render(fn (BlockchainEngineStake $r) => AdminTable::member(
                    $r->user?->name,
                    $r->user?->email,
                    $r->user?->member_number,
                )),
            TD::make('source_type', __('Channel'))
                ->render(function (BlockchainEngineStake $r) {
                    $src = (string) ($r->source_type ?? '');
                    $label = match ($src) {
                        BlockchainEngineStake::SOURCE_ICO => 'ICO stake',
                        BlockchainEngineStake::SOURCE_WALLET_RACE => 'Swap → stake',
                        default => $src !== '' ? $src : '—',
                    };

                    return AdminTable::badge($label, $src === BlockchainEngineStake::SOURCE_WALLET_RACE ? 'info' : 'default');
                }),
            TD::make('report_fund_usdt', __('Fund IN (USDT)'))->align(TD::ALIGN_RIGHT)
                ->render(function (BlockchainEngineStake $r) {
                    $usd = $r->report_fund_usdt ?? $r->principal_usdt;

                    return AdminTable::money($usd);
                }),
            TD::make('principal_usdt', __('Engine row'))->sort()->align(TD::ALIGN_RIGHT)
                ->render(fn (BlockchainEngineStake $r) => AdminTable::money($r->principal_usdt)),
            TD::make('stake_price_usdt', __('Utility price (USDT/RACE)'))
                ->align(TD::ALIGN_RIGHT)
                ->render(function (BlockchainEngineStake $r): string {
                    $p = $r->stake_price_usdt;
                    if ($p === null || $p === '') {
                        return '<span class="rx-tbl-muted">—</span>';
                    }

                    return '<span class="rx-tbl-money">'.e(number_format((float) $p, 6)).'</span>';
                }),
            TD::make('staked_race', __('RACE'))->sort()->align(TD::ALIGN_RIGHT)
                ->render(fn (BlockchainEngineStake $r) => '<span class="rx-tbl-money">'.e(number_format((float) $r->staked_race, 4)).'</span>'),
            TD::make('lock_seconds', __('Lock'))
                ->render(function (BlockchainEngineStake $r) {
                    $s = (int) $r->lock_seconds;
                    if ($s <= 0) {
                        return AdminTable::badge('Flexible', 'muted');
                    }

                    return AdminTable::badge((string) (int) round($s / 86400).'d', 'default');
                }),
            TD::make('status', __('Status'))->sort()
                ->render(fn (BlockchainEngineStake $r) => AdminTable::badge(
                    (string) ($r->status ?: ($r->withdrawn ? 'withdrawn' : 'active')),
                    $r->withdrawn ? 'muted' : 'success',
                )),
            TD::make('tx_hash', __('Tx'))
                ->render(function (BlockchainEngineStake $r) {
                    $tx = (string) $r->tx_hash;
                    if ($tx === '') {
                        return '—';
                    }
                    $short = substr($tx, 0, 8).'…';

                    return '<code title="'.e($tx).'">'.e($short).'</code>';
                }),
        ];
    }
}