<?php

declare(strict_types=1);

namespace App\Filament\Pages\Data;

use App\Models\SiteSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Filament\Notifications\Notification;
class DataMemberPopupPage extends DataBridgePage
{
    protected static ?string $slug = 'member-popup';

    protected function orchidView(): string
    {
        return 'filament.partials.member-popup';
    }

protected function pageData(): array
    {
        return [
            'enabled' => in_array(strtolower((string) SiteSetting::get(SiteSetting::KEY_MEMBER_POPUP_ENABLED, '0')), ['1', 'true', 'yes', 'on'], true),
            'title' => SiteSetting::get(SiteSetting::KEY_MEMBER_POPUP_TITLE, ''),
            'message' => SiteSetting::get(SiteSetting::KEY_MEMBER_POPUP_MESSAGE, ''),
        ];
    }

    public function save(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'title' => ['nullable', 'string', 'max:120'],
            'message' => ['nullable', 'string', 'max:5000'],
        ]);

        SiteSetting::set(
            SiteSetting::KEY_MEMBER_POPUP_ENABLED,
            ($data['enabled'] ?? false) ? '1' : '0',
        );
        SiteSetting::set(
            SiteSetting::KEY_MEMBER_POPUP_TITLE,
            isset($data['title']) ? (string) $data['title'] : null,
        );
        SiteSetting::set(
            SiteSetting::KEY_MEMBER_POPUP_MESSAGE,
            isset($data['message']) ? (string) $data['message'] : null,
        );

        Notification::make()->title(__('Popup settings saved.'))->send();

        return redirect(static::getUrl());
    }
}

