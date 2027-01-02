<?php

declare(strict_types=1);

$path = $argv[1] ?? '';
if ($path === '' || ! str_starts_with($path, '/xyz')) {
    fwrite(STDERR, "usage: php probe-one-admin-route.php /xyz/foo\n");
    exit(2);
}

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\PlatformRole;
use App\Models\User;
use App\Support\PlatformPermissions;

$user = User::query()->first();
$role = PlatformRole::query()->firstOrCreate(
    ['slug' => 'probe-super-admin'],
    ['name' => 'Probe', 'permissions' => PlatformPermissions::allGranted()],
);
$user?->roles()->syncWithoutDetaching([$role->id]);
auth()->login($user);

set_time_limit(180);
$t = microtime(true);
try {
    $response = $app->handle(Illuminate\Http\Request::create($path, 'GET'));
    $status = $response->getStatusCode();
    $body = (string) $response->getContent();
    $dt = round(microtime(true) - $t, 2);
    if ($status >= 200 && $status < 400 && ! str_contains($body, 'Page could not load')) {
        echo "OK\t{$status}\t{$dt}\t{$path}\n";
        exit(0);
    }
    $note = str_contains($body, 'Page could not load') ? 'render_error' : 'http_'.$status;
    echo "FAIL\t{$status}\t{$dt}\t{$path}\t{$note}\n";
    exit(1);
} catch (Throwable $e) {
    $dt = round(microtime(true) - $t, 2);
    echo "FAIL\tEXC\t{$dt}\t{$path}\t".str_replace(["\t", "\n"], ' ', substr($e->getMessage(), 0, 150))."\n";
    exit(1);
}