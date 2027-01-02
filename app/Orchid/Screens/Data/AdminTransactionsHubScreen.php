<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Data;

use App\Models\Withdrawal;
use App\Orchid\Concerns\RequiresPlatformDataPermission;
use App\Support\AdminHubStats;
use Orchid\Screen\Screen;
use Orchid\Support\Facades\Layout;

class AdminTransactionsHubScreen extends Screen
{
    use RequiresPlatformDataPermission;

    public function query(): iterable
    {
        [, $start, $end, $dayLabel] = AdminHubStats::appDayWindow();

        $todayCreated = Withdrawal::query()
            ->where('status', '!=', Withdrawal::STATUS_REJECTED)
            ->whereBetween('created_at', [$start, $end]);
        $todayPaid = Withdrawal::query()
            ->where('status', Withdrawal::STATUS_COMPLETED)
            ->where('amount_usd', '>', 0)
            ->whereBetween('updated_at', [$start, $end]);

        $all = Withdrawal::query()->where('status', '!=', Withdrawal::STATUS_REJECTED);

        return [
            'day_label' => $dayLabel,
            'withdraw_today' => AdminHubStats::withdrawalTotals($todayCreated),
            'withdraw_today_paid' => AdminHubStats::withdrawalTotals($todayPaid),
            'withdraw_total' => AdminHubStats::withdrawalTotals($all),
            'ledger_today' => AdminHubStats::ledgerCount($start),
            'ledger_total' => AdminHubStats::ledgerCount(),
            'pages' => [
                [
                    'title' => __('Withdrawals — today'),
                    'desc' => __('Requests created today + team reward breakdown.'),
                    'route' => 'platform.data.withdrawals',
                    'params' => ['view' => 'today'],
                ],
                [
                    'title' => __('Withdrawals — all'),
                    'desc' => __('Full withdrawal list with search.'),
                    'route' => 'platform.data.withdrawals',
                    'params' => ['view' => 'all'],
                ],
                [
                    'title' => __('Global withdrawals (member block)'),
                    'desc' => __('Admin block / limits per member.'),
                    'route' => 'platform.data.member-withdrawals',
                ],
                [
                    'title' => __('Ledger'),
                    'desc' => __('All ledger entries.'),
                    'route' => 'platform.data.ledger-entries',
                ],
                [
                    'title' => __('Company fund report — OUT'),
                    'desc' => __('Paid withdrawals by date (partner OUT).'),
                    'route' => 'platform.data.monthly-report',
                    'params' => ['tab' => 'withdrawals'],
                ],
            ],
        ];
    }

    public function name(): ?string
    {
        return __('Transactions');
    }

    public function description(): ?string
    {
        return __('Withdrawals today & total, ledger, and related lists.');
    }

    public function commandBar(): iterable
    {
        return [];
    }

    public function layout(): iterable
    {
        return [
            Layout::view('orchid.transactions-hub'),
        ];
    }
}