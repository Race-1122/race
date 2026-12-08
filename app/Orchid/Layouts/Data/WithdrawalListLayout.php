<?php

declare(strict_types=1);

namespace App\Orchid\Layouts\Data;

use App\Models\Withdrawal;
use App\Orchid\Layouts\AdminVipTable;
use App\Orchid\Support\AdminTable;
use Orchid\Screen\Actions\Link;
use Orchid\Screen\TD;

class WithdrawalListLayout extends AdminVipTable
{
    public $target = 'withdrawals';

    protected $title = 'Withdrawals';

    public function columns(): array
    {
        return [
            TD::make('id', __('ID'))->sort()->width('72px')->class('text-nowrap')
                ->render(fn (Withdrawal $r) => AdminTable::id($r->id)),
            TD::make('user_id', __('Member ID'))->sort()->class('text-nowrap')
                ->render(fn (Withdrawal $r) => AdminTable::member(
                    $r->user?->name,
                    $r->user?->email,
                    $r->user?->member_number,
                )),
            TD::make('amount_usd', __('Gross'))->sort()->align(TD::ALIGN_RIGHT)->class('text-nowrap')
                ->render(fn (Withdrawal $r) => AdminTable::money($r->amount_usd)),
            TD::make('net_usd', __('Net'))->align(TD::ALIGN_RIGHT)->class('text-nowrap')
                ->render(fn (Withdrawal $r) => AdminTable::money($r->net_usd)),
            TD::make('race_amount', __('RACE'))->align(TD::ALIGN_RIGHT)->class('text-nowrap')
                ->render(fn (Withdrawal $r) => $r->race_amount !== null
                    ? AdminTable::text(number_format((float) $r->race_amount, 4, '.', ',').' RACE')
                    : AdminTable::text(null)),
            TD::make('race_tx_hash', __('Tx'))->class('text-nowrap')
                ->render(function (Withdrawal $r) {
                    $hash = trim((string) ($r->race_tx_hash ?? ''));
                    if ($hash === '') {
                        return AdminTable::text(null);
                    }
                    $short = strlen($hash) > 14
                        ? substr($hash, 0, 8).'…'.substr($hash, -4)
                        : $hash;

                    return '<a class="rx-admin-code" href="https://bscscan.com/tx/'.e($hash).'" target="_blank" rel="noreferrer" title="'.e($hash).'">'
                        .e($short).'</a>';
                }),
            TD::make('destination_address', __('Address'))->class('text-nowrap')
                ->render(function (Withdrawal $r) {
                    $addr = trim((string) ($r->destination_address ?? ''));
                    if ($addr === '') {
                        return AdminTable::text(null);
                    }
                    $short = strlen($addr) > 14
                        ? substr($addr, 0, 6).'…'.substr($addr, -4)
                        : $addr;

                    return '<a class="rx-admin-code" href="https://bscscan.com/address/'.e($addr).'" target="_blank" rel="noreferrer" title="'.e($addr).'">'
                        .e($short).'</a>';
                }),
            TD::make('status', __('Status'))->sort()->class('text-nowrap')
                ->render(fn (Withdrawal $r) => AdminTable::badge(
                    Withdrawal::statusLabels()[$r->status] ?? $r->status,
                    match ($r->status) {
                        Withdrawal::STATUS_COMPLETED => 'success',
                        Withdrawal::STATUS_REJECTED => 'danger',
                        default => 'warning',
                    },
                )),
            TD::make('created_at', __('Date'))->sort()->class('text-nowrap')
                ->render(fn (Withdrawal $r) => AdminTable::dateTime($r->created_at)),
            TD::make(__('Actions'))->align(TD::ALIGN_RIGHT)->class('text-nowrap')
                ->render(fn (Withdrawal $r) => Link::make(__('Edit'))
                    ->route('platform.data.withdrawals.edit', $r)
                    ->icon('bs.pencil-square')),
        ];
    }
}
