<?php

declare(strict_types=1);

namespace App\Orchid\Layouts\Data;

use App\Models\Withdrawal;
use App\Orchid\Layouts\AdminVipTable;
use App\Orchid\Support\AdminTable;
use Orchid\Screen\TD;

class FinanceReportWithdrawalListLayout extends AdminVipTable
{
    public $target = 'period_withdrawals';

    protected $title = 'Withdrawals in selected period';

    public function columns(): array
    {
        return [
            TD::make('created_at', __('Date'))->sort()
                ->render(fn (Withdrawal $r) => AdminTable::dateTime($r->created_at)),
            TD::make('user_id', __('Member'))
                ->render(fn (Withdrawal $r) => AdminTable::member(
                    $r->user?->name,
                    $r->user?->email,
                    $r->user?->member_number,
                )),
            TD::make('amount_usd', __('Gross'))->sort()->align(TD::ALIGN_RIGHT)
                ->render(fn (Withdrawal $r) => AdminTable::money($r->amount_usd)),
            TD::make('team_reward_usd', __('Team fee'))->align(TD::ALIGN_RIGHT)
                ->render(fn (Withdrawal $r) => AdminTable::money($r->team_reward_usd ?? $r->fee_usd)),
            TD::make('admin_fee_usd', __('Admin fee'))->align(TD::ALIGN_RIGHT)
                ->render(fn (Withdrawal $r) => AdminTable::money($r->admin_fee_usd)),
            TD::make('paid', __('Paid out'))->align(TD::ALIGN_RIGHT)
                ->render(function (Withdrawal $r): string {
                    $gross = (float) $r->amount_usd;
                    if ($gross <= 0) {
                        return '<span class="rx-tbl-muted">—</span>';
                    }
                    $team = (float) ($r->team_reward_usd ?? $r->fee_usd ?? 0);
                    $admin = (float) ($r->admin_fee_usd ?? 0);
                    $paid = max(0, $gross - $team - $admin);

                    return AdminTable::money($paid);
                }),
            TD::make('status', __('Status'))->sort()
                ->render(fn (Withdrawal $r) => AdminTable::badge(
                    Withdrawal::statusLabels()[$r->status] ?? $r->status,
                    match ($r->status) {
                        Withdrawal::STATUS_COMPLETED => 'success',
                        Withdrawal::STATUS_REJECTED => 'danger',
                        default => 'warning',
                    },
                )),
            TD::make('destination_address', __('Address'))
                ->render(function (Withdrawal $r) {
                    $addr = trim((string) ($r->destination_address ?? ''));
                    if ($addr === '') {
                        return '—';
                    }
                    $short = strlen($addr) > 14 ? substr($addr, 0, 6).'…'.substr($addr, -4) : $addr;

                    return '<code title="'.e($addr).'">'.e($short).'</code>';
                }),
        ];
    }
}