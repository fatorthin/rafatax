<?php

namespace App\Filament\Widgets;

use App\Models\Client;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class NewClientMonthlyChartWidget extends BaseMonthlyTypeBarChartWidget
{
    protected static ?string $widgetId = 'new-client-monthly-chart';

    protected static ?string $heading = 'Grafik Klien Baru Per Bulan';

    public static function canView(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        if (! $user) {
            return false;
        }

        return $user->hasRole('admin')
            || $user->hasPermission('client.view')
            || $user->hasPermission('clients.view');
    }

    protected function getBaseQuery(): Builder
    {
        return Client::query();
    }

    protected function getDateColumn(): string
    {
        return 'created_at';
    }

    protected function getTypeColumn(): string
    {
        return 'type';
    }

    protected function getPtDatasetLabel(): string
    {
        return 'Client PT';
    }

    protected function getKkpDatasetLabel(): string
    {
        return 'Client KKP';
    }

    protected function formatDescription(int $year, array $summary): string
    {
        return "Jumlah klien baru tahun {$year}: Total {$summary['total']} klien (PT: {$summary['total_pt']}, KKP: {$summary['total_kkp']})";
    }
}
