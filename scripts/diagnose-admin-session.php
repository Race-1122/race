<?php

/**
 * Run on server: php scripts/diagnose-admin-session.php
 *
 * Checks session/CSRF settings that commonly cause Livewire POST 419 on /xyz (Filament).
 */
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$warnings = [];

$url = (string) config('app.url');
$domain = config('session.domain');
$secure = config('session.secure');
$sameSite = config('session.same_site');
$driver = config('session.driver');
$lifetime = config('session.lifetime');

echo "APP_URL={$url}\n";
echo "SESSION_DRIVER={$driver}\n";
echo 'SESSION_DOMAIN='.($domain === null ? '(null — OK for racenetwork.live)' : var_export($domain, true))."\n";
echo 'SESSION_SECURE_COOKIE='.($secure ? 'true' : 'false')."\n";
echo "SESSION_SAME_SITE={$sameSite}\n";
echo "SESSION_LIFETIME={$lifetime} minutes\n";
echo 'TRUSTED_PROXIES='.(env('TRUSTED_PROXIES') ?: '(default *)')."\n";

if ($domain === 'null' || (is_string($domain) && str_starts_with($domain, '.'))) {
    $warnings[] = 'SESSION_DOMAIN must be empty (not "null" or .racenetwork.live) — breaks CSRF in some browsers.';
}

if ($url !== '' && ! str_starts_with($url, 'https://racenetwork.live')) {
    $warnings[] = 'APP_URL should be exactly https://racenetwork.live (no www, no trailing slash).';
}

if ($driver === 'file' && config('app.env') === 'production') {
    $warnings[] = 'SESSION_DRIVER=file on production can cause random 419 if multiple PHP workers share no session path — prefer database or redis.';
}

$dash = @file_get_contents(app_path('Filament/Widgets/DashboardTodayStats.php'));
if ($dash === false || ! str_contains($dash, 'AdminStatsOverviewWidget')) {
    $warnings[] = 'DashboardTodayStats not on AdminStatsOverviewWidget — git pull incomplete (old wire:poll 5s).';
}

if ($warnings === []) {
    fwrite(STDOUT, "OK — no obvious session/Livewire misconfig.\n");
    fwrite(STDOUT, "If 419 persists: php artisan optimize:clear, hard refresh, re-login; check storage/logs/laravel.log at 419 time.\n");
    exit(0);
}

fwrite(STDERR, "WARNINGS:\n- ".implode("\n- ", $warnings)."\n");
fwrite(STDERR, "Then: php artisan optimize:clear && re-login to /xyz\n");
exit(1);