<div class="bg-white rounded shadow-sm p-4 mb-3">
    <h5 class="mb-3">{{ $contracts_title ?? __('Contracts & addresses') }}</h5>
    <div class="table-responsive">
        <table class="table table-sm table-striped mb-0">
            <thead>
            <tr>
                <th>{{ __('Name') }}</th>
                <th>{{ __('Address') }}</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($contracts as $row)
                <tr>
                    <td class="small">{{ $row['label'] }}</td>
                    <td class="small">
                        @if ($row['address'] !== '')
                            <code class="user-select-all">{{ $row['address'] }}</code>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>