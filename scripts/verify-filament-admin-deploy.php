<?php

/**
 * Run on server after git pull: php scripts/verify-filament-admin-deploy.php
 */
$required = [
    'app/Filament/Pages/AdminDashboard.php',
    'app/Filament/Widgets/DashboardTodayStats.php',
    'app/Filament/Widgets/DashboardTotalStats.php',
    'app/Filament/Pages/Concerns/RendersFilamentBlade.php',
    'app/Filament/Pages/StakesOverview.php',
    'app/Filament/Pages/WatchPanel.php',
    'resources/views/filament/partials/stakes-hub.blade.php',
    'resources/views/filament/pages/stakes-overview.blade.php',
    'resources/views/filament/pages/watch-panel.blade.php',
    'public/vendor/livewire/livewire.min.js',
];

$root = dirname(__DIR__);
$missing = [];
foreach ($required as $rel) {
    if (! is_file($root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $rel))) {
        $missing[] = $rel;
    }
}

if ($missing !== []) {
    fwrite(STDERR, "MISSING (git pull incomplete):\n- ".implode("\n- ", $missing)."\n");
    exit(1);
}

$stakes = file_get_contents($root.'/app/Filament/Pages/StakesOverview.php');
if (! str_contains($stakes, 'HasTable')) {
    fwrite(STDERR, "StakesOverview must use Filament HasTable.\n");
    exit(1);
}

$dash = file_get_contents($root.'/app/Filament/Pages/AdminDashboard.php');
if (! str_contains($dash, 'DashboardTodayStats')) {
    fwrite(STDERR, "AdminDashboard must register Filament dashboard widgets.\n");
    exit(1);
}

$today = file_get_contents($root.'/app/Filament/Widgets/DashboardTodayStats.php');
if (! str_contains($today, 'AdminStatsOverviewWidget')) {
    fwrite(STDERR, "Dashboard widgets must extend AdminStatsOverviewWidget (no wire:poll).\n");
    exit(1);
}

$domain = getenv('SESSION_DOMAIN') ?: '(unset)';
if ($domain === 'null' || str_starts_with((string) $domain, '.')) {
    fwrite(STDERR, "WARN: SESSION_DOMAIN should be empty on racenetwork.live (not \"null\" or .domain).\n");
}

fwrite(STDOUT, "OK — Filament admin dashboard/stakes/watch files present.\n");