<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ClientResource;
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
                ->color('success')
                ->url(ClientResource::getUrl('index', [
                    'tableFilters' => [
                        'status' => ['value' => 'active'],
                    ],
                ])),
            Stat::make('Inactive Clients', Client::where(function ($query) {
                $query->where('status', '!=', 'active')
                    ->orWhereNull('status');
            })->count())
                ->description('Client berstatus non aktif')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->url(ClientResource::getUrl('index', [
                    'tableFilters' => [
                        'status' => ['value' => 'inactive'],
                    ],
                ])),
            Stat::make('New Clients', Client::whereYear('created_at', now()->year)->whereMonth('created_at', now()->month)->count())
                ->description('Client baru bulan ini')
                ->icon('heroicon-o-user-plus')
                ->color('info')
                ->url(ClientResource::getUrl('index', [
                    'tableFilters' => [
                        'new_this_month' => ['isActive' => true],
                    ],
                ])),
        ];
    }
}
