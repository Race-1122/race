<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Data;

use App\Models\IncomeWalletTransaction;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Orchid\Concerns\RequiresPlatformDataPermission;
use App\Orchid\Support\AdminTable;
use App\Services\Income\LedgerWriter;
use App\Services\Income\VirtualIncomeWalletService;
use App\Services\Income\WalletBalanceService;
use App\Support\MemberCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Orchid\Screen\Action;
use Orchid\Screen\Actions\Button;
use Orchid\Screen\Fields\Input;
use Orchid\Screen\Fields\TextArea;
use Orchid\Screen\Screen;
use Orchid\Screen\TD;
use Orchid\Support\Facades\Layout;
use Orchid\Support\Facades\Toast;

class AdminDepositScreen extends Screen
{
    use RequiresPlatformDataPermission;

    public function query(): iterable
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

    public function name(): ?string
    {
        return __('Admin deposit');
    }

    public function description(): ?string
    {
        return __('Add deposit to the member income balance they can withdraw or compound. Use member number (1019) or user ID.');
    }

    /**
     * @return Action[]
     */
    public function commandBar(): iterable
    {
        return [
            Button::make(__('Credit deposit'))
                ->icon('bs.plus-circle')
                ->confirm(__('Credit this deposit to the member wallet?'))
                ->method('deposit'),
        ];
    }

    public function layout(): iterable
    {
        return [
            Layout::rows([
                Input::make('member')
                    ->title(__('Member number or user ID'))
                    ->required()
                    ->help(__('Example: 1019 or RC1019. Internal user ID also works.')),
                Input::make('amount_usd')
                    ->title(__('Add deposit amount (USD)'))
                    ->type('number')
                    ->step('0.01')
                    ->required()
                    ->help(__('Credits income balance used for withdraw and compound.')),
                TextArea::make('note')
                    ->title(__('Note (optional)'))
                    ->rows(2)
                    ->maxlength(500)
                    ->help(__('Saved in ledger meta for audit trail.')),
            ])->title(__('New deposit')),

            Layout::table('recent_deposits', [
                TD::make('id', __('ID'))->width('72px')
                    ->render(fn (LedgerEntry $entry) => AdminTable::id($entry->id)),
                TD::make('user_id', __('Member'))
                    ->render(fn (LedgerEntry $entry) => AdminTable::member(
                        $entry->user?->name,
                        $entry->user?->email,
                        $entry->user?->member_number,
                    )),
                TD::make('amount_usd', __('Amount'))->align(TD::ALIGN_RIGHT)
                    ->render(fn (LedgerEntry $entry) => AdminTable::money($entry->amount_usd)),
                TD::make('balance_after_usd', __('Balance after'))->align(TD::ALIGN_RIGHT)
                    ->render(fn (LedgerEntry $entry) => AdminTable::money($entry->balance_after_usd)),
                TD::make('created_at', __('When'))
                    ->render(fn (LedgerEntry $entry) => AdminTable::dateTime($entry->created_at)),
            ])->title(__('Recent admin deposits')),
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
            Toast::error(__('Member not found. Use member number like 1019.'));

            return redirect()->route('platform.data.admin-deposit');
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
            Toast::error(__('Deposit failed: :msg', ['msg' => $e->getMessage()]));

            return redirect()->route('platform.data.admin-deposit');
        }

        $newBalance = $wallets->virtualIncomeBalance($user->fresh());

        Toast::info(__('Old balance $:old + deposit $:added = new balance $:new for :member (:email).', [
            'old' => $oldBalance,
            'added' => $amount,
            'new' => $newBalance,
            'member' => MemberCode::format($user->member_number),
            'email' => $user->email,
        ]));

        return redirect()->route('platform.data.admin-deposit');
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
