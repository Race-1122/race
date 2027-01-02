<?php

declare(strict_types=1);

namespace App\Orchid\Layouts\Data;

use App\Models\BlockchainParticipation;
use App\Orchid\Layouts\AdminVipTable;
use App\Orchid\Support\AdminTable;
use Orchid\Screen\TD;

class StakesHubParticipationListLayout extends AdminVipTable
{
    public $target = 'participations';

    protected $title = 'Indexed stakes';

    public function columns(): array
    {
        return [
            TD::make('id', __('ID'))->width('72px')
                ->render(fn (BlockchainParticipation $row) => AdminTable::id($row->id)),
            TD::make('member', __('Member'))
                ->render(fn (BlockchainParticipation $row) => AdminTable::text(
                    $row->user?->member_code ?? ($row->user_id ? '#'.$row->user_id : null),
                )),
            TD::make('wallet_address', __('Wallet'))
                ->render(fn (BlockchainParticipation $row) => $this->shortCode($row->wallet_address)),
            TD::make('principal_usdt', __('Principal'))->align(TD::ALIGN_RIGHT)
                ->render(fn (BlockchainParticipation $row) => AdminTable::money($row->principal_usdt, 'USDT ')),
            TD::make('contract_address', __('Contract'))
                ->render(fn (BlockchainParticipation $row) => $this->shortCode($row->contract_address)),
            TD::make('tx_hash', __('Tx'))
                ->render(fn (BlockchainParticipation $row) => $this->shortCode($row->tx_hash)),
            TD::make('synced_at', __('Synced'))
                ->render(fn (BlockchainParticipation $row) => AdminTable::dateTime($row->synced_at)),
        ];
    }

    private function shortCode(?string $value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return AdminTable::text(null);
        }

        $short = strlen($value) > 18
            ? substr($value, 0, 10).'...'.substr($value, -6)
            : $value;

        return '<span class="rx-admin-code" title="'.e($value).'">'.e($short).'</span>';
    }
}