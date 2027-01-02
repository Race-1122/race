<?php

declare(strict_types=1);

namespace App\Filament\Pages\Data;

use App\Models\BlockchainEngineStake;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
/**
 * Indexed Engine stakes (blockchain ingest) — who staked how much, with search.
 */
class DataBlockchainStakesPage extends DataBridgePage
{
    protected static ?string $slug = 'blockchain-stakes';

    protected function orchidView(): string
    {
        return 'orchid.blockchain-stakes-summary';
    }

public string $search = '';

    protected function pageData(): array
    {
        $this->search = trim((string) request()->query('search', ''));

        if (! Schema::hasTable((new BlockchainEngineStake)->getTable())) {
            return [
                'search' => $this->search,
                'stakes' => BlockchainEngineStake::query()->whereRaw('1=0')->paginate(25),
                'summary' => [
                    'users' => 0,
                    'rows' => 0,
                    'usdt' => '0',
                    'race' => '0',
                ],
            ];
        }

        $base = BlockchainEngineStake::query()->with(['user:id,name,email,member_number']);

        if ($this->search !== '') {
            $this->applySearch($base, $this->search);
        }

        $summaryQ = clone $base;
        $active = (clone $summaryQ)->where('withdrawn', false);

        return [
            'search' => $this->search,
            'stakes' => $base->orderByDesc('id')->paginate(30)->withQueryString(),
            'summary' => [
                'users' => (int) (clone $active)->distinct('wallet_address')->count('wallet_address'),
                'rows' => (int) (clone $active)->count(),
                'usdt' => (string) ((clone $active)->sum('principal_usdt') ?: '0'),
                'race' => (string) ((clone $active)->sum('staked_race') ?: '0'),
            ],
        ];
    }

    public function search(Request $request): RedirectResponse
    {
        $search = trim((string) $request->input('search', ''));

        return redirect(static::getUrl(array_filter([
            'search' => $search !== '' ? $search : null,
        ])));
    }

    private function applySearch(Builder $query, string $search): void
    {
        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';
        $query->where(function (Builder $q) use ($like, $search): void {
            $q->where('wallet_address', 'like', $like)
                ->orWhere('tx_hash', 'like', $like)
                ->orWhere('contract_address', 'like', $like)
                ->orWhere('source_type', 'like', $like)
                ->orWhere('status', 'like', $like);
            if (ctype_digit($search)) {
                $q->orWhere('id', (int) $search)
                    ->orWhere('user_id', (int) $search)
                    ->orWhere('stake_index', (int) $search)
                    ->orWhere('ico_purchase_id', (int) $search);
            }
            $q->orWhereHas('user', function (Builder $uq) use ($like): void {
                $uq->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('member_number', 'like', $like);
            });
        });
    }
}
