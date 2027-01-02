<?php

declare(strict_types=1);

namespace App\Filament\Tables\Filters;

use App\Support\AdminDashboardUrls;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;

final class BeforeTodayFilter
{
    public static function make(): Filter
    {
        return Filter::make('before_today_only')
            ->label(__('Before today'))
            ->toggle()
            ->query(function (Builder $query, array $data): void {
                if (! ($data['isActive'] ?? false)) {
                    return;
                }

                $query->where(
                    $query->getModel()->getTable().'.created_at',
                    '<',
                    AdminDashboardUrls::todayStart(),
                );
            });
    }
}