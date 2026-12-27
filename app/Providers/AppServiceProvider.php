<?php

namespace App\Providers;

use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentColor;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Livewire::component('mou-invoices-table', \App\Filament\Widgets\MouInvoicesTable::class);

        RateLimiter::for('daily-report-integration', function (Request $request) {
            $limit = max(1, (int) config('services.daily_report_integration.rate_limit_per_minute', 60));

            return Limit::perMinute($limit)
                ->by('daily-report-integration:' . ($request->ip() ?? 'unknown'))
                ->response(fn () => response()->json([
                    'message' => 'Too many requests.',
                ], 429));
        });

        FilamentColor::register([
            'danger' => Color::Red,
            'gray' => Color::Zinc,
            'info' => Color::Blue,
            'primary' => Color::Amber,
            'success' => Color::Green,
            'warning' => Color::Amber,
            'secondary' => Color::Gray,
        ]);
    }
}
