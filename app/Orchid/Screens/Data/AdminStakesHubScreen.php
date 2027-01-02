<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Data;

use App\Models\BlockchainParticipation;
use App\Orchid\Concerns\HasAdminListSearch;
use App\Orchid\Concerns\RequiresPlatformDataPermission;
use App\Orchid\Layouts\Data\AdminListSearchLayout;
use App\Orchid\Layouts\Data\StakesHubParticipationListLayout;
use App\Support\AdminContractAddressBook;
use App\Support\AdminHubStats;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Orchid\Screen\Actions\Link;
use Orchid\Screen\Screen;
use Orchid\Support\Facades\Layout;

class AdminStakesHubScreen extends Screen
{
    use HasAdminListSearch;
    use RequiresPlatformDataPermission;

    public function query(): iterable
    {
        $this->loadSearchFromRequest();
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
            'pages' => [
                [
                    'title' => __('Engine stakes (indexed)'),
                    'desc' => __('On-chain Engine stake rows with search.'),
                    'route' => 'platform.data.blockchain-stakes',
                ],
                [
                    'title' => __('Investments (app)'),
                    'desc' => __('Laravel investment records.'),
                    'route' => 'platform.data.investments',
                ],
                [
                    'title' => __('Company fund report — Stakes'),
                    'desc' => __('Partner fund IN stakes by date.'),
                    'route' => 'platform.data.monthly-report',
                    'params' => ['tab' => 'stakes', 'stake_scope' => 'pure'],
                ],
            ],
        ];
    }

    public function name(): ?string
    {
        return __('Stakes');
    }

    public function description(): ?string
    {
        return __('New stakes today, all indexed stakes, and contract addresses.');
    }

    public function commandBar(): iterable
    {
        $scope = request()->query('scope', 'all') === 'today' ? 'today' : 'all';
        $search = $this->search;
        $qs = static fn (string $s) => array_filter([
            'scope' => $s,
            'search' => $search !== '' ? $search : null,
        ]);

        return array_merge($this->searchCommandBar('platform.data.stakes-hub'), [
            Link::make(__('Today'))->icon('bs.sun')->route('platform.data.stakes-hub', $qs('today'))
                ->class($scope === 'today' ? 'btn btn-primary' : 'btn btn-link'),
            Link::make(__('All'))->icon('bs.list-ul')->route('platform.data.stakes-hub', $qs('all'))
                ->class($scope === 'all' ? 'btn btn-primary' : 'btn btn-link'),
        ]);
    }

    public function search(Request $request): RedirectResponse
    {
        $search = trim((string) $request->input('search', ''));

        return redirect()->route('platform.data.stakes-hub', array_filter([
            'search' => $search !== '' ? $search : null,
            'scope' => request()->query('scope') === 'today' ? 'today' : null,
        ]));
    }

    public function layout(): iterable
    {
        return [
            Layout::view('orchid.stakes-hub'),
            AdminListSearchLayout::class,
            StakesHubParticipationListLayout::class,
        ];
    }

    protected function searchRedirectRoute(): string
    {
        return 'platform.data.stakes-hub';
    }
}