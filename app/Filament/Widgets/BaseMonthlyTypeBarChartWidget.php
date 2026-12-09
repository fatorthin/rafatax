<?php

namespace App\Filament\Widgets;

use Carbon\Carbon;
use Filament\Widgets\ChartWidget;
use Illuminate\Database\Eloquent\Builder;

abstract class BaseMonthlyTypeBarChartWidget extends ChartWidget
{
    protected static ?string $maxHeight = '350px';

    protected static ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    abstract protected function getBaseQuery(): Builder;

    abstract protected function getDateColumn(): string;

    abstract protected function getTypeColumn(): string;

    abstract protected function getPtDatasetLabel(): string;

    abstract protected function getKkpDatasetLabel(): string;

    abstract protected function formatDescription(int $year, array $summary): string;

    public function mount(): void
    {
        $this->filter ??= (string) now()->year;

        parent::mount();
    }

    protected function getFilters(): ?array
    {
        $currentYear = (int) now()->year;
        $dateColumn = $this->getDateColumn();

        $years = $this->getBaseQuery()
            ->whereNotNull($dateColumn)
            ->select($dateColumn)
            ->distinct()
            ->pluck($dateColumn)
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

        return $this->formatDescription($year, $summary);
    }

    protected function getType(): string
    {
        return 'bar';
    }

    public function getMonthlyChartData(int $year): array
    {
        $ptCounts = array_fill(1, 12, 0);
        $kkpCounts = array_fill(1, 12, 0);

        $dateColumn = $this->getDateColumn();
        $typeColumn = $this->getTypeColumn();

        $rows = $this->getBaseQuery()
            ->whereNotNull($dateColumn)
            ->whereBetween($dateColumn, ["{$year}-01-01", "{$year}-12-31"])
            ->select([$dateColumn, $typeColumn])
            ->get();

        foreach ($rows as $row) {
            try {
                $month = Carbon::parse($row->{$dateColumn})->month;
            } catch (\Throwable) {
                continue;
            }

            if ($month < 1 || $month > 12) {
                continue;
            }

            $type = strtolower(trim((string) $row->{$typeColumn}));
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
                    'label' => $this->getPtDatasetLabel(),
                    'data' => $chartData['pt'],
                    'backgroundColor' => '#0ea5e9',
                    'borderRadius' => 4,
                    'stack' => 'monthly_type',
                ],
                [
                    'label' => $this->getKkpDatasetLabel(),
                    'data' => $chartData['kkp'],
                    'backgroundColor' => '#10b981',
                    'borderRadius' => 4,
                    'stack' => 'monthly_type',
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

    protected function getSelectedYear(): int
    {
        $year = (int) ($this->filter ?: now()->year);

        return $year > 0 ? $year : (int) now()->year;
    }
}
