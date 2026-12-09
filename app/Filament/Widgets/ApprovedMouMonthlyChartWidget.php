<?php

namespace App\Filament\Widgets;

use App\Models\MoU;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class ApprovedMouMonthlyChartWidget extends BaseMonthlyTypeBarChartWidget
{
    protected static ?string $widgetId = 'approved-mou-monthly-chart';

    protected static ?string $heading = 'Grafik MoU Approved Per Bulan';

    public static function canView(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        if (! $user) {
            return false;
        }

        return $user->hasRole('admin')
            || $user->hasPermission('mou.view')
            || $user->hasPermission('mous.view');
    }

    protected function getBaseQuery(): Builder
    {
        return MoU::query()
            ->where('mou_piutang_lama', false)
            ->where('status', 'approved');
    }

    protected function getDateColumn(): string
    {
        return 'approved_date';
    }

    protected function getTypeColumn(): string
    {
        return 'type';
    }

    protected function getPtDatasetLabel(): string
    {
        return 'MoU PT';
    }

    protected function getKkpDatasetLabel(): string
    {
        return 'MoU KKP';
    }

    protected function formatDescription(int $year, array $summary): string
    {
        return "Jumlah MoU berstatus approved tahun {$year}: Total {$summary['total']} MoU (PT: {$summary['total_pt']}, KKP: {$summary['total_kkp']})";
    }
}
