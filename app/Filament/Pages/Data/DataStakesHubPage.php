<?php

declare(strict_types=1);

namespace App\Filament\Pages\Data;

use App\Filament\Concerns\AdminLivewireListSearch;
use App\Models\BlockchainParticipation;
use App\Support\AdminContractAddressBook;
use App\Support\AdminHubStats;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
class DataStakesHubPage extends DataBridgePage
{
    use AdminLivewireListSearch;

    protected static ?string $slug = 'stakes-hub';

    public function mount(): void
    {
        $this->syncSearchFromRequest();
    }

    protected function orchidView(): string
    {
        return 'orchid.stakes-hub';
    }

protected function pageData(): array
    {
        [, $start, , $dayLabel] = AdminHubStats::appDayWindow();
        $scope = request()->query('scope', 'all') === 'today' ? 'today' : 'all';

        $stakesToday = AdminHubStats::stakeParticipationTotals($start);
        $stakesTotal = AdminHubStats::stakeParticipationTotals();

        if (! Schema::hasTable('blockchain_participations')) {
            return [
                'search' => $this->search,
                'scope' => $scope,
                'day_label' => $dayLabel,
                'contracts' => AdminContractAddressBook::stakeRelated(),
                'stakes_today' => $stakesToday,
                'stakes_total' => $stakesTotal,
                'participations' => BlockchainParticipation::query()->whereRaw('1=0')->paginate(30),
            ];
        }

        $q = BlockchainParticipation::query()->with('user:id,name,email,member_number');
        if ($scope === 'today') {
            $q->where('synced_at', '>=', $start);
        }
        $this->applyAdminSearch($q, $this->search, ['wallet_address', 'tx_hash', 'contract_address']);

        return [
            'search' => $this->search,
            'scope' => $scope,
            'day_label' => $dayLabel,
            'contracts' => AdminContractAddressBook::stakeRelated(),
            'stakes_today' => $stakesToday,
            'stakes_total' => $stakesTotal,
            'participations' => $q->orderByDesc('id')->paginate(30)->withQueryString(),
        ];
    }

}