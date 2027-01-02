<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Vite;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            \App\Services\Blockchain\CompoundTransactionVerifier::class,
            static fn () => \App\Services\Blockchain\CompoundTransactionVerifier::make(),
        );
    }

    public function boot(): void
    {
        if (! $this->app->runningUnitTests()) {
            \App\Support\BlockchainConfigValidator::assertOrThrow();
        }

        Vite::prefetch(concurrency: 3);
    }
}