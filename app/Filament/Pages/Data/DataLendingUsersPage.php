<?php

declare(strict_types=1);

namespace App\Filament\Pages\Data;

use App\Models\OnChainLendingPosition;
use App\Models\User;
use App\Services\Lending\LendingUserAccessService;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class DataLendingUsersPage extends DataBridgePage
{
    public ?int $block_user_id = null;

    public string $block_reason = '';

    public ?int $unblock_user_id = null;

    public string $unblock_note = '';

    protected static ?string $slug = 'lending-users';

    protected function orchidView(): string
    {
        return 'filament.partials.lending-users';
    }

    protected function pageData(): array
    {
        $users = User::query()
            ->select('users.*')
            ->selectSub(
                OnChainLendingPosition::query()
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('on_chain_lending_positions.wallet_address', 'users.wallet_address')
                    ->whereIn('status', ['Active', 'ACTIVE', '1']),
                'active_lending_positions',
            )
            ->selectSub(
                OnChainLendingPosition::query()
                    ->selectRaw('COALESCE(SUM(selected_amount), 0)')
                    ->whereColumn('on_chain_lending_positions.wallet_address', 'users.wallet_address'),
                'total_loan_amount',
            )
            ->whereNotNull('wallet_address')
            ->where('wallet_address', '!=', '')
            ->defaultSort('id', 'desc')
            ->paginate(25);

        return ['lending_users' => $users];
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null
            && ($user->hasAccess('lending.user.block') || $user->hasAccess('lending.user.unblock'));
    }

    public function blockLendingUser(Request $request, LendingUserAccessService $service): RedirectResponse
    {
        $validated = $request->validate([
            'block_user_id' => ['required', 'integer', 'exists:users,id'],
            'block_reason' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        $target = User::query()->findOrFail((int) $validated['block_user_id']);

        try {
            $service->block($target, $request->user(), (string) $validated['block_reason']);
        } catch (AuthorizationException|InvalidArgumentException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return redirect(static::getUrl());
        }

        Notification::make()->title(__('Lending ID blocked for user #:id', ['id' => $target->id]))->send();

        return redirect(static::getUrl());
    }

    public function unblockLendingUser(Request $request, LendingUserAccessService $service): RedirectResponse
    {
        $validated = $request->validate([
            'unblock_user_id' => ['required', 'integer', 'exists:users,id'],
            'unblock_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $target = User::query()->findOrFail((int) $validated['unblock_user_id']);

        try {
            $service->unblock($target, $request->user(), $validated['unblock_note'] ?? null);
        } catch (AuthorizationException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return redirect(static::getUrl());
        }

        Notification::make()->title(__('Lending ID unblocked for user #:id', ['id' => $target->id]))->send();

        return redirect(static::getUrl());
    }
}