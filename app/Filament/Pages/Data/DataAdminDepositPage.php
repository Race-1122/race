<?php

declare(strict_types=1);

namespace App\Filament\Pages\Data;

use App\Models\IncomeWalletTransaction;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Services\Income\LedgerWriter;
use App\Services\Income\VirtualIncomeWalletService;
use App\Services\Income\WalletBalanceService;
use App\Support\MemberCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Filament\Notifications\Notification;
class DataAdminDepositPage extends DataBridgePage
{
    protected static ?string $slug = 'admin-deposit';

    protected function orchidView(): string
    {
        return 'filament.partials.admin-deposit';
    }

protected function pageData(): array
    {
        return [
            'recent_deposits' => LedgerEntry::query()
                ->where('entry_type', LedgerEntry::TYPE_WALLET_DEPOSIT)
                ->where('reference_type', 'admin_deposit')
                ->with('user:id,name,email,member_number')
                ->latest('id')
                ->limit(25)
                ->get(),
        ];
    }

    public function deposit(Request $request, LedgerWriter $ledger, WalletBalanceService $wallets, VirtualIncomeWalletService $virtual): RedirectResponse
    {
        $validated = $request->validate([
            'member' => ['required', 'string', 'max:32'],
            'amount_usd' => ['required', 'numeric', 'min:0.01'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $this->resolveMember($validated['member']);
        if ($user === null) {
            Notification::make()->title(__('Member not found. Use member number like 1019.'))->send();

            return redirect(static::getUrl());
        }

        $amount = number_format((float) $validated['amount_usd'], 4, '.', '');
        $oldBalance = $wallets->virtualIncomeBalance($user);

        try {
            DB::transaction(function () use ($user, $amount, $validated, $ledger, $virtual, $oldBalance): void {
                $entry = $ledger->record(
                    $user,
                    LedgerEntry::TYPE_WALLET_DEPOSIT,
                    $amount,
                    'admin_deposit',
                    (int) auth()->id(),
                    array_filter([
                        'admin_deposit' => true,
                        'admin_user_id' => auth()->id(),
                        'previous_balance_usd' => $oldBalance,
                        'note' => $validated['note'] ?? null,
                    ]),
                );

                $virtual->credit(
                    $user,
                    IncomeWalletTransaction::TYPE_ADJUSTMENT,
                    $amount,
                    'admin_deposit:'.$entry->id,
                    'admin_deposit:'.$entry->id,
                    [
                        'income_bucket' => VirtualIncomeWalletService::BUCKET_OTHER,
                        'admin_deposit' => true,
                        'ledger_entry_id' => $entry->id,
                        'note' => $validated['note'] ?? null,
                    ],
                );
            });
        } catch (\Throwable $e) {
            report($e);
            Notification::make()->title(__('Deposit failed: :msg', ['msg' => $e->getMessage()]))->send();

            return redirect(static::getUrl());
        }

        $newBalance = $wallets->virtualIncomeBalance($user->fresh());

        Notification::make()->title(__('Old balance $:old + deposit $:added = new balance $:new for :member (:email).', [
            'old' => $oldBalance,
            'added' => $amount,
            'new' => $newBalance,
            'member' => MemberCode::format($user->member_number),
            'email' => $user->email,
        ]))->send();

        return redirect(static::getUrl());
    }

    private function resolveMember(string $raw): ?User
    {
        $raw = trim($raw);
        if (preg_match('/(\d+)/', $raw, $m) !== 1) {
            return null;
        }
        $number = (int) $m[1];

        return User::query()->where('member_number', $number)->first()
            ?? User::query()->whereKey($number)->first();
    }
}
