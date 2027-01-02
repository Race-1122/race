<?php

declare(strict_types=1);

namespace App\Filament\Pages\Concerns;

use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Log;
use Throwable;

trait RendersFilamentBlade
{
    abstract protected function pageBodyView(): string;

    /**
     * @return array<string, mixed>
     */
    abstract protected function pageBodyData(): array;

    public function content(Schema $schema): Schema
    {
        $view = $this->pageBodyView();

        return $schema
            ->components([
                Html::make(function () use ($view): string {
                    try {
                        return view($view, $this->pageBodyData())->render();
                    } catch (Throwable $e) {
                        Log::error('Filament admin page body failed', [
                            'page' => static::class,
                            'view' => $view,
                            'exception' => $e,
                        ]);

                        return '<div class="fi-section rounded-xl p-4 text-sm text-danger-600">'
                            .e(__('Page could not load: :msg', ['msg' => $e->getMessage()]))
                            .'</div>';
                    }
                })
                    ->key(class_basename(static::class).'-body'),
            ]);
    }
}