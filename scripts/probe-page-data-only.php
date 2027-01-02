<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\PlatformRole;
use App\Models\User;
use App\Support\PlatformPermissions;
use Filament\Facades\Filament;

$user = User::query()->first();
$role = PlatformRole::query()->firstOrCreate(
    ['slug' => 'probe-super-admin'],
    ['name' => 'Probe', 'permissions' => PlatformPermissions::allGranted()],
);
$user?->roles()->syncWithoutDetaching([$role->id]);
auth()->login($user);

$ok = [];
$fail = [];
$panel = Filament::getPanel('race');
foreach ($panel->getPages() as $pageClass) {
    $name = class_basename($pageClass);
    set_time_limit(120);
    try {
        if (method_exists($pageClass, 'canAccess') && ! $pageClass::canAccess()) {
            $fail[$name] = 'canAccess false';
            continue;
        }
        /** @var \Livewire\Component $page */
        $page = app($pageClass);
        if ($name === 'DataUserFullDataShowPage' && $user) {
            $page->mount($user->id);
        } elseif (method_exists($page, 'mount')) {
            $ref = new ReflectionMethod($page, 'mount');
            if ($ref->getNumberOfParameters() === 0) {
                $page->mount();
            }
        }
        foreach (['pageData', 'getViewData'] as $method) {
            if (! method_exists($page, $method)) {
                continue;
            }
            $m = new ReflectionMethod($page, $method);
            $m->setAccessible(true);
            $m->invoke($page);
            break;
        }
        $ok[] = $name;
        echo "OK\t{$name}\n";
    } catch (Throwable $e) {
        $fail[$name] = substr($e->getMessage(), 0, 200);
        echo "FAIL\t{$name}\t".$fail[$name]."\n";
    }
}

echo "\npageData/getViewData: OK=".count($ok).' FAIL='.count($fail).' TOTAL='.count($ok + $fail)."\n";