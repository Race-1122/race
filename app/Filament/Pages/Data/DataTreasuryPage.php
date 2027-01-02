<?php

declare(strict_types=1);

namespace App\Filament\Pages\Data;

use App\Models\SiteSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Filament\Notifications\Notification;
class DataTreasuryPage extends DataBridgePage
{
    protected static ?string $slug = 'treasury';

    protected function orchidView(): string
    {
        return 'filament.partials.treasury-settings';
    }

protected function pageData(): array
    {
        $fromDb = SiteSetting::get(SiteSetting::KEY_ADDRESS);
        $networkFromDb = SiteSetting::get(SiteSetting::KEY_NETWORK_LABEL);

        return [
            'address' => SiteSetting::treasuryAddress(),
            'network_label' => SiteSetting::treasuryNetworkLabel(),
            'using_env_fallback' => ! is_string($fromDb) || trim($fromDb) === '',
            'using_env_network_fallback' => ! is_string($networkFromDb) || trim($networkFromDb) === '',
        ];
    }

    public function save(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'address' => ['required', 'string', 'max:255', 'regex:/^0x[a-fA-F0-9]{40}$/'],
            'network_label' => ['required', 'string', 'max:120'],
        ]);

        SiteSetting::set(
            SiteSetting::KEY_ADDRESS,
            trim((string) $data['address']),
        );
        SiteSetting::set(
            SiteSetting::KEY_NETWORK_LABEL,
            trim((string) $data['network_label']),
        );

        Notification::make()->title(__('Treasury settings saved. Deposit page will use the new address from the database.'))->send();

        return redirect(static::getUrl());
    }
}
