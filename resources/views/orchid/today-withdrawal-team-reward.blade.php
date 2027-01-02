<div class="mb-3">
    <h5 class="mb-1">{{ __('Today') }} · {{ $today_label }}</h5>
    <p class="mb-2 text-muted">
        {{ __(':users members · :count withdrawals · gross $:gross · team reward 10% $:reward', [
            'users' => $today_user_count,
            'count' => $today_withdrawal_count,
            'gross' => $today_gross_usd,
            'reward' => $today_team_reward_usd,
        ]) }}
    </p>
    @if ((float) $today_unallocated_usd > 0)
        <p class="mb-2">{{ __('Unallocated team reward (no qualified upline) kept by admin: $:amount', ['amount' => $today_unallocated_usd]) }}</p>
    @endif
    <p class="small text-muted">{{ __('A new withdrawal is listed here as soon as the member submits it. Reload this page to see it.') }}</p>

    <h6 class="mb-2">{{ __('Withdrawals today') }}</h6>
    <div class="table-responsive rx-admin-table-wrap mb-3">
        <table class="table rx-admin-table table-sm mb-0">
            <thead>
                <tr>
                    <th>{{ __('Member ID') }}</th>
                    <th>{{ __('Name') }}</th>
                    <th class="text-end">{{ __('Amount') }}</th>
                    <th class="text-end">{{ __('Team reward 10%') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th>{{ __('Time') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($today_withdrawals as $row)
                    <tr>
                        <td class="text-nowrap">{{ $row->user?->member_code ?? '—' }}</td>
                        <td>{{ $row->user?->name ?? '—' }}</td>
                        <td class="text-end text-nowrap">${{ number_format((float) $row->amount_usd, 2, '.', '') }}</td>
                        <td class="text-end text-nowrap">${{ $row->teamRewardUsd() }}</td>
                        <td>{{ \App\Models\Withdrawal::statusLabels()[$row->status] ?? $row->status }}</td>
                        <td class="text-nowrap">{{ $row->created_at?->timezone(config('income.claim.timezone', 'Asia/Kolkata'))->format('H:i') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">{{ __('No withdrawals yet today.') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <h6 class="mb-2">{{ __('Team reward 10% — who received it') }}</h6>
    <div class="table-responsive rx-admin-table-wrap mb-3">
        <table class="table rx-admin-table table-sm mb-0">
            <thead>
                <tr>
                    <th>{{ __('Member ID') }}</th>
                    <th>{{ __('Name') }}</th>
                    <th>{{ __('Level') }}</th>
                    <th class="text-end">{{ __('Received') }}</th>
                    <th>{{ __('From member') }}</th>
                    <th class="text-end">{{ __('Their withdrawal') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($today_team_rewards as $reward)
                    <tr>
                        <td class="text-nowrap">{{ $reward['member_code'] }}</td>
                        <td>{{ $reward['name'] }}</td>
                        <td>L{{ $reward['level'] }}</td>
                        <td class="text-end text-nowrap">${{ $reward['amount_usd'] }}</td>
                        <td class="text-nowrap">{{ $reward['from_code'] }}</td>
                        <td class="text-end text-nowrap">${{ $reward['from_gross'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">{{ __('No team reward was paid today.') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
