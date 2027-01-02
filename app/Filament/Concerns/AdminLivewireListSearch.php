<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

trait AdminLivewireListSearch
{
    public string $search = '';

    protected function syncSearchFromRequest(): void
    {
        if (request()->has('search')) {
            $this->search = trim((string) request()->query('search', ''));
        }
    }

  public function searchEntries(): RedirectResponse
    {
        return redirect(static::getUrl(array_filter([
            'search' => trim($this->search) !== '' ? $this->search : null,
        ])));
    }

    /**
     * @param  list<string>  $columns
     * @param  list<string>  $userColumns
     */
    protected function applyAdminSearch(
        Builder $query,
        string $search,
        array $columns = [],
        array $userColumns = ['name', 'email', 'member_number'],
        string $userRelation = 'user',
    ): void {
        if ($search === '') {
            return;
        }

        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';
        $query->where(function (Builder $q) use ($like, $search, $columns, $userColumns, $userRelation): void {
            foreach ($columns as $col) {
                $q->orWhere($col, 'like', $like);
            }
            if (ctype_digit($search)) {
                $q->orWhere($q->getModel()->getQualifiedKeyName(), (int) $search)
                    ->orWhere('user_id', (int) $search);
            }
            if ($userRelation !== '' && $userColumns !== []) {
                $q->orWhereHas($userRelation, function (Builder $uq) use ($like, $userColumns): void {
                    $uq->where(function (Builder $inner) use ($like, $userColumns): void {
                        foreach ($userColumns as $i => $col) {
                            if ($i === 0) {
                                $inner->where($col, 'like', $like);
                            } else {
                                $inner->orWhere($col, 'like', $like);
                            }
                        }
                    });
                });
            }
        });
    }
}