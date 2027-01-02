<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\AdminNavAccess;
use App\Filament\Pages\Concerns\RendersFilamentBlade;
use App\Models\BlockchainParticipation;
use App\Support\AdminContractAddressBook;
use App\Support\AdminHubStats;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Url;

class StakesOverview extends Page
{
    use AdminNavAccess;
    use RendersFilamentBlade;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $navigationLabel = 'Stakes Overview';

    protected static string|\UnitEnum|null $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 15;

    #[Url]
    public string $scope = 'all';

    #[Url]
    public string $search = '';

    protected function pageBodyView(): string
    {
        return 'filament.partials.stakes-hub';
    }

    /**
     * @return array<string, mixed>
     */
    protected function pageBodyData(): array
    {
        [, $start, , $dayLabel] = AdminHubStats::appDayWindow();
        $scope = $this->scope === 'today' ? 'today' : 'all';

        $stakesToday = AdminHubStats::stakeParticipationTotals($start);
        $stakesTotal = AdminHubStats::stakeParticipationTotals();

        if (! Schema::hasTable('blockchain_participations')) {
            return [
                'search' => trim($this->search),
                'scope' => $scope,
                'day_label' => $dayLabel,
                'contracts' => AdminContractAddressBook::stakeRelated(),
                'stakes_today' => $stakesToday,
                'stakes_total' => $stakesTotal,
                'participations' => collect(),
                'page_url' => static::getUrl(),
            ];
        }

        $q = BlockchainParticipation::query()->with('user:id,name,email,member_number');
        if ($scope === 'today') {
            $q->where('synced_at', '>=', $start);
        }

        $search = trim($this->search);
        if ($search !== '') {
            $q->where(function ($query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where('wallet_address', 'like', $like)
                    ->orWhere('tx_hash', 'like', $like)
                    ->orWhere('contract_address', 'like', $like);
            });
        }

        $participations = $q->orderByDesc('id')->limit(100)->get();

        return [
            'search' => $search,
            'scope' => $scope,
            'day_label' => $dayLabel,
            'contracts' => AdminContractAddressBook::stakeRelated(),
            'stakes_today' => $stakesToday,
            'stakes_total' => $stakesTotal,
            'participations' => $participations,
            'page_url' => static::getUrl(),
        ];
    }
}