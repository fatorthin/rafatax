<?php

namespace App\Filament\Widgets;

use App\Models\MoU;
use App\Models\User;
use Carbon\Carbon;
use Filament\Widgets\ChartWidget;

class ApprovedMouMonthlyChartWidget extends ChartWidget
{
    protected static ?string $widgetId = 'approved-mou-monthly-chart';

    protected static ?string $heading = 'Grafik MoU Approved Per Bulan';

    protected static ?string $maxHeight = '350px';

    protected static ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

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

    public function mount(): void
    {
        $this->filter ??= (string) now()->year;

        parent::mount();
    }

    protected function getFilters(): ?array
    {
        $currentYear = (int) now()->year;

        $years = MoU::query()
            ->where('mou_piutang_lama', false)
            ->where('status', 'approved')
            ->whereNotNull('approved_date')
            ->select('approved_date')
            ->distinct()
            ->pluck('approved_date')
            ->map(function ($date) {
                try {
                    return Carbon::parse($date)->year;
                } catch (\Throwable) {
                    return null;
                }
            })
            ->filter()
            ->push($currentYear)
            ->unique()
            ->sortDesc()
            ->values();

        $options = [];
        foreach ($years as $year) {
            $options[(string) $year] = 'Tahun ' . $year;
        }

        return $options;
    }

    public function getDescription(): ?string
    {
        $year = $this->getSelectedYear();
        $summary = $this->getMonthlyChartData($year);

        return "Jumlah MoU berstatus approved tahun {$year}: Total {$summary['total']} MoU (PT: {$summary['total_pt']}, KKP: {$summary['total_kkp']})";
    }

    protected function getType(): string
    {
        return 'bar';
    }

    public function getMonthlyChartData(int $year): array
    {
        $ptCounts = array_fill(1, 12, 0);
        $kkpCounts = array_fill(1, 12, 0);

        $rows = MoU::query()
            ->where('mou_piutang_lama', false)
            ->where('status', 'approved')
            ->whereNotNull('approved_date')
            ->whereBetween('approved_date', ["{$year}-01-01", "{$year}-12-31"])
            ->select(['approved_date', 'type'])
            ->get();

        foreach ($rows as $row) {
            try {
                $month = Carbon::parse($row->approved_date)->month;
            } catch (\Throwable) {
                continue;
            }

            if ($month < 1 || $month > 12) {
                continue;
            }

            $type = strtolower(trim((string) $row->type));
            if ($type === 'pt') {
                $ptCounts[$month]++;
            } elseif ($type === 'kkp') {
                $kkpCounts[$month]++;
            }
        }

        $ptData = array_values($ptCounts);
        $kkpData = array_values($kkpCounts);

        return [
            'labels' => ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'],
            'pt' => $ptData,
            'kkp' => $kkpData,
            'total_pt' => array_sum($ptData),
            'total_kkp' => array_sum($kkpData),
            'total' => array_sum($ptData) + array_sum($kkpData),
        ];
    }

    protected function getData(): array
    {
        $chartData = $this->getMonthlyChartData($this->getSelectedYear());

        return [
            'datasets' => [
                [
                    'label' => 'MoU PT',
                    'data' => $chartData['pt'],
                    'backgroundColor' => '#0ea5e9',
                    'borderRadius' => 4,
                    'stack' => 'mou',
                ],
                [
                    'label' => 'MoU KKP',
                    'data' => $chartData['kkp'],
                    'backgroundColor' => '#10b981',
                    'borderRadius' => 4,
                    'stack' => 'mou',
                ],
            ],
            'labels' => $chartData['labels'],
        ];
    }

    protected function getOptions(): array
    {
        return [
            'responsive' => true,
            'maintainAspectRatio' => false,
            'categoryPercentage' => 0.7,
            'barPercentage' => 0.85,
            'maxBarThickness' => 36,
            'interaction' => [
                'mode' => 'index',
                'intersect' => false,
            ],
            'plugins' => [
                'legend' => [
                    'position' => 'top',
                ],
            ],
            'scales' => [
                'x' => [
                    'stacked' => true,
                    'grid' => ['display' => false],
                ],
                'y' => [
                    'stacked' => true,
                    'beginAtZero' => true,
                    'ticks' => [
                        'precision' => 0,
                    ],
                ],
            ],
        ];
    }

    private function getSelectedYear(): int
    {
        $year = (int) ($this->filter ?: now()->year);

        return $year > 0 ? $year : (int) now()->year;
    }
}
