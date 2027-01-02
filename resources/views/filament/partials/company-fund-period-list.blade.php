@php
    use Illuminate\Contracts\Pagination\LengthAwarePaginator;
    $tz = config('income.claim.timezone', 'Asia/Kolkata');
@endphp

@if ($paginator instanceof LengthAwarePaginator && $paginator->total() === 0)
    <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('No rows for this period and filter.') }}</p>
@elseif ($paginator instanceof LengthAwarePaginator)
    <div class="fi-ta-ctn overflow-x-auto">
        <table class="fi-ta-table w-full divide-y divide-gray-200 dark:divide-white/10 text-sm">
            <thead>
                <tr class="fi-ta-header-row">
                    @foreach ($columns as $col)
                        <th @class([
                            'fi-ta-header-cell px-3 py-2 font-semibold',
                            'text-end' => ($col['align'] ?? '') === 'end',
                            'text-start' => ($col['align'] ?? 'start') === 'start',
                        ])>{{ $col['label'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($paginator as $row)
                    <tr class="fi-ta-row border-t border-gray-100 dark:border-white/5">
                        @foreach ($columns as $col)
                            <td @class([
                                'fi-ta-cell px-3 py-2',
                                'text-end' => ($col['align'] ?? '') === 'end',
                                'font-mono text-xs' => ! empty($col['mono']),
                            ])>
                                @if (isset($col['render']))
                                    {!! $col['render']($row) !!}
                                @else
                                    {{ data_get($row, $col['key']) }}
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if ($paginator->hasPages())
        <div class="mt-4">
            {{ $paginator->withQueryString()->links() }}
        </div>
    @endif
@endif