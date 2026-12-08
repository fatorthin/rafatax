<?php

namespace App\Filament\Widgets;

use App\Models\Client;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class ClientStats extends BaseWidget
{
    protected function getStats(): array
    {
        return [
            Stat::make('Active Clients', Client::where('status', 'active')->count())
                ->description('Client berstatus aktif')
                ->icon('heroicon-o-check-circle')
                ->color('success'),
            Stat::make('Inactive Clients', Client::where(function ($query) {
                $query->where('status', '!=', 'active')
                    ->orWhereNull('status');
            })->count())
                ->description('Client berstatus non aktif')
                ->icon('heroicon-o-x-circle')
                ->color('danger'),
            Stat::make('New Clients', Client::whereYear('created_at', now()->year)->whereMonth('created_at', now()->month)->count())
                ->description('Client baru bulan ini')
                ->icon('heroicon-o-user-plus')
                ->color('info'),
        ];
    }
}
