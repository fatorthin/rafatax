<?php

namespace App\Filament\Widgets;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class CreatedInvoiceMonthlyChartWidget extends BaseMonthlyTypeBarChartWidget
{
    protected static ?string $widgetId = 'created-invoice-monthly-chart';

    protected static ?string $heading = 'Grafik Invoice Dibuat Per Bulan';

    public static function canView(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        if (! $user) {
            return false;
        }

        return $user->hasRole('admin')
            || $user->hasPermission('invoice.view')
            || $user->hasPermission('invoices.view');
    }

    protected function getBaseQuery(): Builder
    {
        return Invoice::query();
    }

    protected function getDateColumn(): string
    {
        return 'invoice_date';
    }

    protected function getTypeColumn(): string
    {
        return 'invoice_type';
    }

    protected function getPtDatasetLabel(): string
    {
        return 'Invoice PT';
    }

    protected function getKkpDatasetLabel(): string
    {
        return 'Invoice KKP';
    }

    protected function formatDescription(int $year, array $summary): string
    {
        return "Jumlah invoice dibuat tahun {$year}: Total {$summary['total']} invoice (PT: {$summary['total_pt']}, KKP: {$summary['total_kkp']})";
    }
}
