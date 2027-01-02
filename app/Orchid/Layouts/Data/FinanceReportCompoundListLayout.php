<?php

declare(strict_types=1);

namespace App\Orchid\Layouts\Data;

use App\Models\VirtualStakeCompound;
use App\Orchid\Layouts\AdminVipTable;
use App\Orchid\Support\AdminTable;
use Carbon\Carbon;
use Orchid\Screen\TD;

class FinanceReportCompoundListLayout extends AdminVipTable
{
    public $target = 'period_compounds';

    protected $title = 'Compounds in selected period (income / RACE re-staked — not new external fund IN)';

    public function columns(): array
    {
        $tz = (string) config('income.claim.timezone', 'Asia/Kolkata');

        return [
            TD::make('created_at', __('Compound time'))
                ->sort()
                ->render(fn (VirtualStakeCompound $r) => $r->created_at === null
                    ? '—'
                    : e(Carbon::parse($r->created_at)->timezone($tz)->format('d M Y H:i'))),
            TD::make('user_id', __('Member'))
                ->render(fn (VirtualStakeCompound $r) => AdminTable::member(
                    $r->user?->name,
                    $r->user?->email,
                    $r->user?->member_number,
                )),
            TD::make('stake_index', __('Stake #'))->sort(),
            TD::make('usdt_amount', __('USDT notion'))->sort()->align(TD::ALIGN_RIGHT)
                ->render(fn (VirtualStakeCompound $r) => AdminTable::money($r->usdt_amount)),
            TD::make('race_amount', __('RACE'))->align(TD::ALIGN_RIGHT)
                ->render(fn (VirtualStakeCompound $r) => '<span class="rx-tbl-money">'.e(number_format((float) $r->race_amount, 4)).'</span>'),
            TD::make('race_price_usdt', __('Price'))->align(TD::ALIGN_RIGHT)
                ->render(fn (VirtualStakeCompound $r) => AdminTable::money($r->race_price_usdt)),
            TD::make('status', __('Status'))->sort()
                ->render(fn (VirtualStakeCompound $r) => AdminTable::badge(
                    (string) ($r->status ?? VirtualStakeCompound::STATUS_PENDING),
                    ($r->status ?? '') === VirtualStakeCompound::STATUS_MINTED ? 'success' : 'warning',
                )),
        ];
    }
}