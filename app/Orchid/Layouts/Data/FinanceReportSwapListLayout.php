<?php

declare(strict_types=1);

namespace App\Orchid\Layouts\Data;

use App\Models\UserFundTransaction;
use App\Orchid\Layouts\AdminVipTable;
use App\Orchid\Support\AdminTable;
use Carbon\Carbon;
use Orchid\Screen\TD;

class FinanceReportSwapListLayout extends AdminVipTable
{
    public $target = 'period_swaps';

    protected $title = 'RACE swaps (USDT → company pool, usually before wallet stake)';

    public function columns(): array
    {
        $tz = (string) config('income.claim.timezone', 'Asia/Kolkata');

        return [
            TD::make('created_at', __('Swap time'))
                ->sort()
                ->render(fn (UserFundTransaction $r) => $r->created_at === null
                    ? '—'
                    : e(Carbon::parse($r->created_at)->timezone($tz)->format('d M Y H:i'))),
            TD::make('user_id', __('Member'))
                ->render(fn (UserFundTransaction $r) => AdminTable::member(
                    $r->user?->name,
                    $r->user?->email,
                    $r->user?->member_number,
                )),
            TD::make('amount_usd', __('USDT IN'))->sort()->align(TD::ALIGN_RIGHT)
                ->render(fn (UserFundTransaction $r) => AdminTable::money($r->amount_usd)),
            TD::make('amount_race', __('RACE credit'))->align(TD::ALIGN_RIGHT)
                ->render(fn (UserFundTransaction $r) => '<span class="rx-tbl-money">'.e(number_format((float) $r->amount_race, 4)).'</span>'),
            TD::make('tx_hash', __('Tx'))
                ->render(function (UserFundTransaction $r) {
                    $tx = trim((string) ($r->tx_hash ?? ''));
                    if ($tx === '') {
                        return '—';
                    }

                    return '<code title="'.e($tx).'">'.e(substr($tx, 0, 10)).'…</code>';
                }),
        ];
    }
}