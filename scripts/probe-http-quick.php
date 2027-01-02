<?php

declare(strict_types=1);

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

$paths = [];
foreach (Illuminate\Support\Facades\Route::getRoutes() as $route) {
    if (! in_array('GET', $route->methods(), true)) {
        continue;
    }
    $uri = $route->uri();
    if (! str_starts_with($uri, 'xyz')) {
        continue;
    }
    if (str_contains($uri, '{')) {
        continue;
    }
    $paths[] = '/'.$uri;
}
$paths = array_unique($paths);
sort($paths);

$paramPaths = [];
$userId = (int) ($user?->id ?? 1);
foreach ([
    "xyz/user-full-data/{$userId}",
    'xyz/users/'.$userId.'/edit',
    'xyz/withdrawals/1',
    'xyz/withdrawals/1/edit',
    'xyz/swap-transactions/1',
    'xyz/investments/1/edit',
    'xyz/ledger-entries/1/edit',
    'xyz/support-tickets/1/edit',
    'xyz/race-coin-swaps/1/edit',
] as $u) {
    $paramPaths[] = '/'.$u;
}

$ok = [];
$slow = [];
$fail = [];

$probe = static function (string $path, int $sec) use ($app, &$ok, &$slow, &$fail): void {
    set_time_limit($sec + 5);
    $t = microtime(true);
    try {
        $response = $app->handle(Illuminate\Http\Request::create($path, 'GET'));
        $status = $response->getStatusCode();
        $body = (string) $response->getContent();
        $dt = microtime(true) - $t;
        $entry = ['path' => $path, 'status' => $status, 'sec' => round($dt, 2)];
        if ($status >= 200 && $status < 400 && ! str_contains($body, 'Page could not load') && ! str_contains($body, 'Internal Server Error')) {
            if ($dt > 8) {
                $slow[] = $entry;
            } else {
                $ok[] = $entry;
            }
        } else {
            $entry['note'] = str_contains($body, 'Page could not load') ? 'render error' : 'bad status/body';
            $fail[] = $entry;
        }
    } catch (Throwable $e) {
        $fail[] = ['path' => $path, 'status' => 'EXC', 'sec' => round(microtime(true) - $t, 2), 'note' => substr($e->getMessage(), 0, 120)];
    }
};

foreach ($paths as $path) {
    $probe($path, 35);
}

foreach ($paramPaths as $path) {
    $probe($path, 35);
}

echo 'STATIC GET routes: '.count($paths)."\n";
echo 'PARAM GET samples: '.count($paramPaths)."\n";
echo 'OK: '.count($ok).' | SLOW(>8s): '.count($slow).' | FAIL: '.count($fail)."\n\n";

foreach ($fail as $f) {
    echo "FAIL\t".($f['status'] ?? '')."\t".($f['sec'] ?? '')."s\t".$f['path']."\t".($f['note'] ?? '')."\n";
}
foreach ($slow as $f) {
    echo "SLOW\t".($f['status'] ?? '')."\t".($f['sec'] ?? '')."s\t".$f['path']."\n";
}