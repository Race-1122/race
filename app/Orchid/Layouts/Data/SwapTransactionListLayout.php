<?php

declare(strict_types=1);

namespace App\Orchid\Layouts\Data;

use App\Models\SwapTransaction;
use App\Orchid\Layouts\AdminVipTable;
use App\Orchid\Support\AdminTable;
use Orchid\Screen\TD;

class SwapTransactionListLayout extends AdminVipTable
{
    public $target = 'swap_transactions';

    protected $title = 'Swap transactions';

    public function columns(): array
    {
        return [
            TD::make('id', __('ID'))->sort()->width('72px')
                ->render(fn (SwapTransaction $r) => AdminTable::id($r->id)),
            TD::make('user_id', __('Member ID'))->sort()
                ->render(function (SwapTransaction $r) {
                    $raw = $r->member_number ?? $r->user?->member_number;
                    $memberId = is_numeric($raw) ? (int) $raw : null;
                    $cell = AdminTable::member($r->user?->name, $r->user?->email, $memberId);
                    if ($cell !== '—' || $memberId === null) {
                        return $cell;
                    }

                    return '<span class="rx-admin-code">'.e(\App\Support\MemberCode::format($memberId)).'</span>';
                }),
            TD::make('side', __('Side'))->sort()
                ->render(fn (SwapTransaction $r) => AdminTable::badge(
                    strtoupper((string) $r->side),
                    $r->side === SwapTransaction::SIDE_BUY ? 'success' : 'warning',
                )),
            TD::make('amount_in', __('Amount in'))->sort()->align(TD::ALIGN_RIGHT)
                ->render(fn (SwapTransaction $r) => AdminTable::text(
                    number_format((float) $r->amount_in, 4, '.', ',').' '.e((string) ($r->token_in ?? ''))
                )),
            TD::make('amount_out', __('Amount out'))->sort()->align(TD::ALIGN_RIGHT)
                ->render(fn (SwapTransaction $r) => $r->amount_out !== null
                    ? AdminTable::text(
                        number_format((float) $r->amount_out, 4, '.', ',').' '.e((string) ($r->token_out ?? ''))
                    )
                    : AdminTable::text(null)),
            TD::make('fee_usdt', __('Fee USDT'))->align(TD::ALIGN_RIGHT)
                ->render(fn (SwapTransaction $r) => $r->fee_usdt !== null
                    ? AdminTable::money($r->fee_usdt)
                    : AdminTable::text(null)),
            TD::make('wallet_address', __('Wallet'))
                ->render(function (SwapTransaction $r) {
                    $addr = trim((string) ($r->wallet_address ?? ''));
                    if ($addr === '') {
                        return AdminTable::text(null);
                    }
                    $short = strlen($addr) > 14
                        ? substr($addr, 0, 8).'…'.substr($addr, -4)
                        : $addr;

                    return '<span class="rx-admin-code" title="'.e($addr).'">'.e($short).'</span>';
                }),
            TD::make('tx_hash', __('Tx hash'))
                ->render(function (SwapTransaction $r) {
                    $hash = trim((string) ($r->tx_hash ?? ''));
                    if ($hash === '') {
                        return AdminTable::text(null);
                    }
                    $short = strlen($hash) > 14
                        ? substr($hash, 0, 10).'…'.substr($hash, -6)
                        : $hash;
                    $url = 'https://bscscan.com/tx/'.$hash;

                    return '<a class="rx-admin-code" href="'.e($url).'" target="_blank" rel="noreferrer" title="'.e($hash).'">'
                        .e($short).'</a>';
                }),
            TD::make('status', __('Status'))->sort()
                ->render(fn (SwapTransaction $r) => AdminTable::badge(
                    (string) $r->status,
                    $r->status === SwapTransaction::STATUS_CONFIRMED ? 'success' : 'warning',
                )),
            TD::make('created_at', __('Date'))->sort()
                ->render(fn (SwapTransaction $r) => AdminTable::dateTime($r->created_at)),
        ];
    }
}
