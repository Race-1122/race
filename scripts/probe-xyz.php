<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$user = App\Models\User::query()->first();
if ($user === null) {
    fwrite(STDERR, "no user\n");
    exit(1);
}

auth()->login($user);
$request = Illuminate\Http\Request::create('/xyz', 'GET');

try {
    $response = $app->handle($request);
    echo 'status: '.$response->getStatusCode()."\n";
    if ($response->getStatusCode() >= 500) {
        echo substr($response->getContent(), 0, 3000)."\n";
    }
} catch (Throwable $e) {
    echo get_class($e).': '.$e->getMessage()."\n";
    echo $e->getFile().':'.$e->getLine()."\n";
}