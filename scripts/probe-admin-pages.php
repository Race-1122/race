<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$user = App\Models\User::query()->first();
if ($user === null) {
    exit(1);
}
auth()->login($user);

foreach (['/xyz', '/xyz/stakes-overview', '/xyz/watch-panel', '/xyz/company-fund-report'] as $path) {
    $response = $app->handle(Illuminate\Http\Request::create($path, 'GET'));
    echo $path.' → '.$response->getStatusCode()."\n";
    if ($response->getStatusCode() >= 500) {
        echo substr(strip_tags($response->getContent()), 0, 400)."\n";
    }
}