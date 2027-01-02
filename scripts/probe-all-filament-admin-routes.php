<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\PlatformRole;
use App\Models\User;
use App\Support\AdminMenuCatalog;
use App\Support\PlatformPermissions;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Route;

$panelPath = PlatformPermissions::panelPath() ?: 'xyz';
$httpProbe = ! in_array('--no-http', $argv ?? [], true);
$httpLimit = 45;

function grantAdmin(User $user): void
{
    $role = PlatformRole::query()->firstOrCreate(
        ['slug' => 'probe-super-admin'],
        ['name' => 'Probe Super Admin', 'permissions' => PlatformPermissions::allGranted()],
    );
    if ($role->permissions !== PlatformPermissions::allGranted()) {
        $role->permissions = PlatformPermissions::allGranted();
        $role->save();
    }
    $user->roles()->syncWithoutDetaching([$role->id]);
    $user->load('roles');
}

$user = User::query()->whereHas('roles')->orderBy('id')->first()
    ?? User::query()->orderBy('id')->first();

if ($user === null) {
    fwrite(STDERR, "No users in DB.\n");
    exit(1);
}

grantAdmin($user);
auth()->login($user);

$labels = [];
$paths = [];

$add = static function (string $path, string $label) use (&$paths, &$labels): void {
    $path = '/'.trim(str_replace('\\', '/', $path), '/');
    if ($path === '/' || $path === '') {
        return;
    }
    if (! isset($labels[$path])) {
        $labels[$path] = $label;
        $paths[] = $path;
    }
};

// Registered Laravel routes
$prefix = '/'.$panelPath;
foreach (Route::getRoutes() as $route) {
    $uri = $route->uri();
    if (! str_starts_with($uri, trim($prefix, '/'))) {
        if (! str_starts_with('/'.$uri, $prefix)) {
            continue;
        }
    }
    if (! in_array('GET', $route->methods(), true)) {
        continue;
    }
    $add('/'.ltrim($uri, '/'), $route->getName() ?? $uri);
}

// Catalog URLs (catch mistakes)
foreach (AdminMenuCatalog::sections() as $section) {
    foreach ($section['items'] ?? [] as $item) {
        $url = $item['url'] ?? null;
        if (is_string($url) && $url !== '') {
            $add(parse_url($url, PHP_URL_PATH) ?: $url, 'catalog:'.($item['label'] ?? ''));
        }
    }
}

// Page class smoke (pageData / canAccess)
$pageSmokeOk = [];
$pageSmokeFail = [];
try {
    $panel = Filament::getPanel('race');
    foreach ($panel->getPages() as $pageClass) {
        $name = class_basename($pageClass);
        try {
            if (method_exists($pageClass, 'canAccess') && ! $pageClass::canAccess()) {
                $pageSmokeFail[$name] = 'canAccess() false for probe user';
                continue;
            }
            $page = app($pageClass);
            if (method_exists($page, 'mount')) {
                $ref = new ReflectionMethod($page, 'mount');
                $params = $ref->getParameters();
                if ($params === []) {
                    $page->mount();
                } elseif ($params[0]->getName() === 'user' && $user instanceof User) {
                    $type = $params[0]->getType();
                    $page->mount($type && $type->getName() === User::class ? $user : $user->id);
                }
            }
            if (method_exists($page, 'pageData')) {
                $m = new ReflectionMethod($page, 'pageData');
                $m->setAccessible(true);
                $m->invoke($page);
                $pageSmokeOk[$name] = 'pageData OK';
            } elseif (method_exists($page, 'getViewData')) {
                $page->getViewData();
                $pageSmokeOk[$name] = 'getViewData OK';
            } else {
                $pageSmokeOk[$name] = 'no pageData hook';
            }
        } catch (Throwable $e) {
            $pageSmokeFail[$name] = substr($e->getMessage(), 0, 180);
        }
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Page smoke: '.$e->getMessage()."\n");
}

$httpOk = [];
$httpFail = [];

if ($httpProbe) {
    $n = 0;
    foreach ($paths as $path) {
        if ($n >= $httpLimit) {
            $httpFail[$path] = ['status' => 'SKIP', 'note' => 'http limit '.$httpLimit.' (use without --no-http after raising limit)'];
            continue;
        }
        $n++;
        set_time_limit(30);
        try {
            $response = $app->handle(Illuminate\Http\Request::create($path, 'GET'));
            $status = $response->getStatusCode();
            $body = (string) $response->getContent();
            if ($status >= 200 && $status < 400 && ! str_contains($body, 'Page could not load') && ! str_contains($body, 'Internal Server Error')) {
                $httpOk[$path] = (string) $status;
            } else {
                $httpFail[$path] = ['status' => (string) $status, 'note' => str_contains($body, 'Page could not load') ? 'render error' : substr(strip_tags($body), 0, 80)];
            }
        } catch (Throwable $e) {
            $httpFail[$path] = ['status' => 'EXC', 'note' => substr($e->getMessage(), 0, 120)];
        }
    }
}

echo "Panel: /{$panelPath}\n";
echo 'Routes listed: '.count($paths)."\n";
echo 'Page smoke OK: '.count($pageSmokeOk).' | FAIL: '.count($pageSmokeFail)."\n";
if ($httpProbe) {
    echo 'HTTP sampled: '.min(count($paths), $httpLimit).' → OK '.count($httpOk).' | FAIL '.count(array_filter($httpFail, fn ($f) => ($f['status'] ?? '') !== 'SKIP'))."\n";
}

if ($pageSmokeFail !== []) {
    echo "\n=== pageData / access FAIL ===\n";
    foreach ($pageSmokeFail as $class => $msg) {
        echo "{$class}\t{$msg}\n";
    }
}

if ($httpFail !== []) {
    echo "\n=== HTTP FAIL / SKIP ===\n";
    foreach ($httpFail as $path => $info) {
        echo ($info['status'] ?? '?')."\t{$path}\t".($labels[$path] ?? '')."\t".($info['note'] ?? '')."\n";
    }
}

exit(($pageSmokeFail === [] && count(array_filter($httpFail, fn ($f) => ($f['status'] ?? '') !== 'SKIP')) === 0) ? 0 : 1);