<?php

namespace App\Helpers;

use App\Models\CaseProject;
use App\Models\CaseProjectDetail;
use App\Models\PayrollBonus;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RekapPayrollBonusExporter
{
    public const MONTHS = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    private const CURRENCY_FORMAT = '#,##0;(#,##0);"-"';

    /**
     * Build the Filament header action for exporting monthly Payroll Bonus recap to Excel.
     */
    public static function makeHeaderAction(): Action
    {
        return Action::make('export_rekap_bulanan')
            ->label('Rekap Bulanan (Excel)')
            ->icon('heroicon-o-arrow-down-tray')
            ->color('success')
            ->modalHeading('Export Rekap Payroll Bonus Per Bulan')
            ->modalDescription('Pilih tahun dan bulan untuk mengunduh rekap payroll bonus dalam format Excel (.xlsx).')
            ->modalSubmitActionLabel('Unduh Excel')
            ->form([
                Select::make('tahun')
                    ->label('Tahun')
                    ->options(fn () => static::getAvailableYears())
                    ->default(fn () => static::getDefaultYear())
                    ->required(),
                Select::make('bulan')
                    ->label('Bulan')
                    ->options(['all' => 'Semua Bulan (Rekap Jan - Des)'] + self::MONTHS)
                    ->default('all')
                    ->helperText("Pilih 'Semua Bulan' untuk matriks rekap Jan–Des per bulan, atau pilih bulan tertentu untuk rincian lengkap bulan tersebut.")
                    ->required(),
            ])
            ->action(function (array $data) {
                $year = (int) ($data['tahun'] ?? now()->year);
                $bulanInput = $data['bulan'] ?? 'all';
                $month = $bulanInput === 'all' ? null : (int) $bulanInput;

                return static::export($year, $month);
            });
    }

    /**
     * Return available years from PayrollBonus records (plus current year), sorted descending.
     */
    public static function getAvailableYears(): array
    {
        return PayrollBonus::query()
            ->pluck('payroll_date')
            ->filter()
            ->map(fn ($date) => Carbon::parse($date)->year)
            ->push(now()->year)
            ->unique()
            ->sortDesc()
            ->mapWithKeys(fn (int $year) => [$year => (string) $year])
            ->all();
    }

    /**
     * Default year to the latest PayrollBonus record's year, falling back to current year.
     */
    public static function getDefaultYear(): int
    {
        $latestDate = PayrollBonus::query()
            ->orderBy('payroll_date', 'desc')
            ->value('payroll_date');

        return $latestDate ? Carbon::parse($latestDate)->year : (int) now()->year;
    }

    /**
     * Query PayrollBonus records with related details and staff for a given year and optional month.
     */
    public static function queryForPeriod(int $year, ?int $month = null): Collection
    {
        $query = PayrollBonus::query()
            ->with([
                'details' => fn ($q) => $q->orderBy('id'),
                'details.staff' => fn ($q) => $q->withTrashed(),
                'details.staff.positionReference' => fn ($q) => $q->withTrashed(),
                'details.staff.departmentReference' => fn ($q) => $q->withTrashed(),
            ])
            ->whereYear('payroll_date', $year);

        if ($month !== null) {
            $query->whereMonth('payroll_date', $month);
        }

        return $query
            ->orderBy('payroll_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * Export Payroll Bonus recap for a given year (and optional month) as a streamed .xlsx response.
     */
    public static function export(int $year, ?int $month = null): ?StreamedResponse
    {
        if ($month !== null && ! isset(self::MONTHS[$month])) {
            $month = null;
        }

        $payrollBonuses = static::queryForPeriod($year, $month);

        if ($payrollBonuses->isEmpty()) {
            $periodLabel = $month !== null
                ? self::MONTHS[$month].' '.$year
                : "Tahun {$year}";

            Notification::make()
                ->title('Data Kosong')
                ->warning()
                ->body("Tidak ada data payroll bonus untuk periode {$periodLabel}.")
                ->send();

            return null;
        }

        $spreadsheet = $month !== null
            ? static::buildMonthlySpreadsheet($payrollBonuses, $year, $month)
            : static::buildYearlySpreadsheet($payrollBonuses, $year);

        $timestamp = now()->format('Y-m-d_H-i-s');
        $filename = $month !== null
            ? 'Rekap_Payroll_Bonus_'.self::MONTHS[$month]."_{$year}_{$timestamp}.xlsx"
            : "Rekap_Payroll_Bonus_Bulanan_{$year}_{$timestamp}.xlsx";

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    /**
     * Build a 3-sheet Excel workbook for a single month's Payroll Bonus recap.
     */
    public static function buildMonthlySpreadsheet(Collection $payrollBonuses, int $year, int $month): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getDefaultStyle()->getFont()->setName('Calibri')->setSize(10);

        $monthName = self::MONTHS[$month];
        $subtitle = "Periode: {$monthName} {$year} | Jumlah Batch Payroll: {$payrollBonuses->count()} | Diunduh pada: ".now()->format('d/m/Y H:i');

        $preloaded = static::preloadCaseData($payrollBonuses);

        // Sheet 1: Rekap Per Staff
        $sheet1 = $spreadsheet->getActiveSheet();
        $sheet1->setTitle('Rekap Per Staff');
        static::populateMonthlyStaffSheet($sheet1, $payrollBonuses, $monthName, $year, $subtitle);

        // Sheet 2: Rekap Payroll & Case
        $sheet2 = $spreadsheet->createSheet();
        $sheet2->setTitle('Rekap Payroll & Case');
        static::populateMonthlyCaseSheet($sheet2, $payrollBonuses, $preloaded, $monthName, $year, $subtitle);

        // Sheet 3: Rincian Staff & Case
        $sheet3 = $spreadsheet->createSheet();
        $sheet3->setTitle('Rincian Staff & Case');
        static::populateMonthlyDetailSheet($sheet3, $payrollBonuses, $preloaded, $monthName, $year, $subtitle);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /**
     * Build a 3-sheet Excel workbook for a full year broken down per month (Jan - Dec).
     */
    public static function buildYearlySpreadsheet(Collection $payrollBonuses, int $year): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getDefaultStyle()->getFont()->setName('Calibri')->setSize(10);

        $subtitle = "Periode: Januari - Desember {$year} | Jumlah Batch Payroll: {$payrollBonuses->count()} | Diunduh pada: ".now()->format('d/m/Y H:i');

        // Sheet 1: Rekap Per Staff (Bulanan Jan - Des)
        $sheet1 = $spreadsheet->getActiveSheet();
        $sheet1->setTitle('Rekap Per Staff (Bulanan)');
        static::populateYearlyStaffMatrixSheet($sheet1, $payrollBonuses, $year, $subtitle);

        // Sheet 2: Ringkasan Per Bulan
        $sheet2 = $spreadsheet->createSheet();
        $sheet2->setTitle('Ringkasan Per Bulan');
        static::populateYearlyMonthSummarySheet($sheet2, $payrollBonuses, $year, $subtitle);

        // Sheet 3: Daftar Batch Payroll
        $sheet3 = $spreadsheet->createSheet();
        $sheet3->setTitle('Daftar Batch Payroll');
        static::populateYearlyBatchListSheet($sheet3, $payrollBonuses, $year, $subtitle);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /**
     * Populate Sheet 1 (Monthly): Recap aggregated by Staff for the chosen month.
     */
    private static function populateMonthlyStaffSheet(
        Worksheet $sheet,
        Collection $payrollBonuses,
        string $monthName,
        int $year,
        string $subtitle
    ): void {
        $multiBatch = $payrollBonuses->count() > 1;
        $headers = ['No', 'Nama Staff', 'Jabatan', 'Departemen', 'Jumlah Case'];

        if ($multiBatch) {
            foreach ($payrollBonuses as $pb) {
                $dateLabel = Carbon::parse($pb->payroll_date)->format('d/m/Y');
                $headers[] = "{$pb->description} ({$dateLabel})";
            }
        }
        $headers[] = 'Total Bonus (Rp)';

        $lastCol = Coordinate::stringFromColumnIndex(count($headers));
        static::writeTitleBlock(
            $sheet,
            'REKAP PAYROLL BONUS PER STAFF - '.strtoupper($monthName)." {$year}",
            $subtitle,
            $lastCol
        );

        $headerRow = 4;
        static::writeTableHeaders($sheet, $headers, $headerRow);

        // Aggregate per staff across all PayrollBonus batches in the selected month
        $staffRows = [];
        foreach ($payrollBonuses as $pb) {
            foreach ($pb->details as $detail) {
                $staffId = (int) $detail->staff_id;
                if (! isset($staffRows[$staffId])) {
                    $staffRows[$staffId] = [
                        'name' => $detail->staff?->name ?? "Staff #{$staffId}",
                        'position' => $detail->staff?->positionReference?->name ?? '-',
                        'department' => $detail->staff?->departmentReference?->name ?? '-',
                        'case_count' => 0,
                        'by_batch' => [],
                        'total' => 0.0,
                    ];
                }

                $detailIds = static::decodeIds($detail->case_project_detail_ids);
                $staffRows[$staffId]['case_count'] += count($detailIds);
                $staffRows[$staffId]['by_batch'][$pb->id] = ($staffRows[$staffId]['by_batch'][$pb->id] ?? 0.0) + (float) $detail->amount;
                $staffRows[$staffId]['total'] += (float) $detail->amount;
            }
        }

        uasort($staffRows, fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

        $startRow = 5;
        $row = $startRow;
        $no = 1;

        foreach ($staffRows as $staffData) {
            $colIdx = 1;
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIdx++).$row, $no);
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIdx++).$row, $staffData['name']);
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIdx++).$row, $staffData['position']);
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIdx++).$row, $staffData['department']);
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIdx++).$row, $staffData['case_count']);

            if ($multiBatch) {
                $firstBatchCol = Coordinate::stringFromColumnIndex($colIdx);
                foreach ($payrollBonuses as $pb) {
                    $colLetter = Coordinate::stringFromColumnIndex($colIdx++);
                    $sheet->setCellValue($colLetter.$row, $staffData['by_batch'][$pb->id] ?? 0.0);
                    $sheet->getStyle($colLetter.$row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    $sheet->getStyle($colLetter.$row)->getNumberFormat()->setFormatCode(self::CURRENCY_FORMAT);
                }
                $lastBatchCol = Coordinate::stringFromColumnIndex($colIdx - 1);
                $totalCol = Coordinate::stringFromColumnIndex($colIdx);
                $sheet->setCellValue($totalCol.$row, "=SUM({$firstBatchCol}{$row}:{$lastBatchCol}{$row})");
            } else {
                $totalCol = Coordinate::stringFromColumnIndex($colIdx);
                $sheet->setCellValue($totalCol.$row, $staffData['total']);
            }

            $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("B{$row}:D{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $sheet->getStyle("E{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("{$totalCol}{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("{$totalCol}{$row}")->getNumberFormat()->setFormatCode(self::CURRENCY_FORMAT);
            $sheet->getStyle("{$totalCol}{$row}")->getFont()->setBold(true);

            static::styleDataRow($sheet, $row, $lastCol, $no % 2 === 0);
            $row++;
            $no++;
        }

        $lastDataRow = $row - 1;
        if ($lastDataRow >= $startRow) {
            $sheet->setCellValue("A{$row}", 'TOTAL');
            $sheet->mergeCells("A{$row}:D{$row}");
            $sheet->getStyle("A{$row}:D{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $sheet->setCellValue("E{$row}", "=SUM(E{$startRow}:E{$lastDataRow})");
            $sheet->getStyle("E{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $totalColsStart = 6;
            $totalColsEnd = count($headers);
            for ($c = $totalColsStart; $c <= $totalColsEnd; $c++) {
                $colLetter = Coordinate::stringFromColumnIndex($c);
                $sheet->setCellValue("{$colLetter}{$row}", "=SUM({$colLetter}{$startRow}:{$colLetter}{$lastDataRow})");
                $sheet->getStyle("{$colLetter}{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("{$colLetter}{$row}")->getNumberFormat()->setFormatCode(self::CURRENCY_FORMAT);
            }

            static::styleTotalRow($sheet, $row, $lastCol);
        }

        $minWidths = [
            'A' => 6,
            'B' => 28,
            'C' => 22,
            'D' => 20,
            'E' => 14,
        ];
        for ($c = 6; $c <= count($headers); $c++) {
            $minWidths[Coordinate::stringFromColumnIndex($c)] = 20;
        }
        static::applyColumnWidths($sheet, $minWidths);
        $sheet->freezePane('A5');
    }

    /**
     * Populate Sheet 2 (Monthly): List of PayrollBonus batches and their Case Projects.
     */
    private static function populateMonthlyCaseSheet(
        Worksheet $sheet,
        Collection $payrollBonuses,
        array $preloaded,
        string $monthName,
        int $year,
        string $subtitle
    ): void {
        $headers = [
            'No',
            'Tanggal Payroll',
            'Deskripsi Payroll',
            'Tanggal Case',
            'PT / KKP',
            'Case Type',
            'Nama Perusahaan Klien',
            'No. MoU / Memo',
            'Deskripsi Case',
            'Total Bonus Case (Rp)',
        ];

        $lastCol = Coordinate::stringFromColumnIndex(count($headers));
        static::writeTitleBlock(
            $sheet,
            'DAFTAR PAYROLL & CASE PROJECT - '.strtoupper($monthName)." {$year}",
            $subtitle,
            $lastCol
        );

        $headerRow = 4;
        static::writeTableHeaders($sheet, $headers, $headerRow);

        $caseProjects = $preloaded['caseProjects'];
        $bonusPerCase = $preloaded['bonusPerCase'];

        $startRow = 5;
        $row = $startRow;
        $no = 1;

        foreach ($payrollBonuses as $pb) {
            $payrollDate = Carbon::parse($pb->payroll_date)->format('d/m/Y');
            $caseIds = static::decodeIds($pb->case_project_ids);

            if (empty($caseIds)) {
                continue;
            }

            $cases = collect($caseIds)
                ->map(fn (int $id) => $caseProjects->get($id))
                ->filter()
                ->sortBy('case_date');

            foreach ($cases as $case) {
                $clientType = $case->client?->type ? strtoupper($case->client->type) : '-';
                $companyName = $case->client?->company_name ?? $case->client_name ?? '-';
                $refNumber = $case->mou?->mou_number ?? $case->memo?->no_memo ?? '-';
                $caseDate = $case->case_date ? Carbon::parse($case->case_date)->format('d/m/Y') : '-';
                $totalBonus = (float) ($bonusPerCase[$case->id] ?? 0);

                $sheet->setCellValue("A{$row}", $no);
                $sheet->setCellValue("B{$row}", $payrollDate);
                $sheet->setCellValue("C{$row}", $pb->description);
                $sheet->setCellValue("D{$row}", $caseDate);
                $sheet->setCellValue("E{$row}", $clientType);
                $sheet->setCellValue("F{$row}", $case->case_type ?? '-');
                $sheet->setCellValue("G{$row}", $companyName);
                $sheet->setCellValue("H{$row}", $refNumber);
                $sheet->setCellValue("I{$row}", $case->description ?? '-');
                $sheet->setCellValue("J{$row}", $totalBonus);

                $sheet->getStyle("A{$row}:B{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("C{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
                $sheet->getStyle("D{$row}:F{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("G{$row}:I{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
                $sheet->getStyle("J{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("J{$row}")->getNumberFormat()->setFormatCode(self::CURRENCY_FORMAT);

                static::styleDataRow($sheet, $row, $lastCol, $no % 2 === 0);
                $row++;
                $no++;
            }
        }

        $lastDataRow = $row - 1;
        if ($lastDataRow >= $startRow) {
            $sheet->setCellValue("A{$row}", 'TOTAL');
            $sheet->mergeCells("A{$row}:I{$row}");
            $sheet->getStyle("A{$row}:I{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->setCellValue("J{$row}", "=SUM(J{$startRow}:J{$lastDataRow})");
            $sheet->getStyle("J{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("J{$row}")->getNumberFormat()->setFormatCode(self::CURRENCY_FORMAT);

            static::styleTotalRow($sheet, $row, $lastCol);
        }

        static::applyColumnWidths($sheet, [
            'A' => 6,
            'B' => 15,
            'C' => 26,
            'D' => 15,
            'E' => 12,
            'F' => 16,
            'G' => 28,
            'H' => 20,
            'I' => 32,
            'J' => 20,
        ]);
        $sheet->freezePane('A5');
    }

    /**
     * Populate Sheet 3 (Monthly): Granular breakdown per Staff and Case Project Detail.
     */
    private static function populateMonthlyDetailSheet(
        Worksheet $sheet,
        Collection $payrollBonuses,
        array $preloaded,
        string $monthName,
        int $year,
        string $subtitle
    ): void {
        $headers = [
            'No',
            'Tanggal Payroll',
            'Deskripsi Payroll',
            'Nama Staff',
            'Nama Perusahaan Klien',
            'No. MoU / Memo',
            'Deskripsi Case',
            'Nominal Bonus (Rp)',
        ];

        $lastCol = Coordinate::stringFromColumnIndex(count($headers));
        static::writeTitleBlock(
            $sheet,
            'RINCIAN BONUS PER STAFF & CASE - '.strtoupper($monthName)." {$year}",
            $subtitle,
            $lastCol
        );

        $headerRow = 4;
        static::writeTableHeaders($sheet, $headers, $headerRow);

        $caseProjectDetails = $preloaded['caseProjectDetails'];

        $startRow = 5;
        $row = $startRow;
        $no = 1;

        foreach ($payrollBonuses as $pb) {
            $payrollDate = Carbon::parse($pb->payroll_date)->format('d/m/Y');
            $details = $pb->details->sortBy(fn ($d) => $d->staff?->name ?? '');

            foreach ($details as $detail) {
                $staffName = $detail->staff?->name ?? "Staff #{$detail->staff_id}";
                $cpDetailIds = static::decodeIds($detail->case_project_detail_ids);

                $matchedItems = collect($cpDetailIds)
                    ->map(fn (int $id) => $caseProjectDetails->get($id))
                    ->filter();

                if ($matchedItems->isEmpty()) {
                    $sheet->setCellValue("A{$row}", $no);
                    $sheet->setCellValue("B{$row}", $payrollDate);
                    $sheet->setCellValue("C{$row}", $pb->description);
                    $sheet->setCellValue("D{$row}", $staffName);
                    $sheet->setCellValue("E{$row}", '-');
                    $sheet->setCellValue("F{$row}", '-');
                    $sheet->setCellValue("G{$row}", '-');
                    $sheet->setCellValue("H{$row}", (float) $detail->amount);

                    static::formatMonthlyDetailRow($sheet, $row, $lastCol, $no);
                    $row++;
                    $no++;

                    continue;
                }

                foreach ($matchedItems as $cpDetail) {
                    $case = $cpDetail->caseProject;
                    $companyName = $case?->client?->company_name ?? $case?->client_name ?? '-';
                    $refNumber = $case?->mou?->mou_number ?? $case?->memo?->no_memo ?? '-';

                    $sheet->setCellValue("A{$row}", $no);
                    $sheet->setCellValue("B{$row}", $payrollDate);
                    $sheet->setCellValue("C{$row}", $pb->description);
                    $sheet->setCellValue("D{$row}", $staffName);
                    $sheet->setCellValue("E{$row}", $companyName);
                    $sheet->setCellValue("F{$row}", $refNumber);
                    $sheet->setCellValue("G{$row}", $case?->description ?? '-');
                    $sheet->setCellValue("H{$row}", (float) $cpDetail->bonus);

                    static::formatMonthlyDetailRow($sheet, $row, $lastCol, $no);
                    $row++;
                    $no++;
                }
            }
        }

        $lastDataRow = $row - 1;
        if ($lastDataRow >= $startRow) {
            $sheet->setCellValue("A{$row}", 'TOTAL');
            $sheet->mergeCells("A{$row}:G{$row}");
            $sheet->getStyle("A{$row}:G{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->setCellValue("H{$row}", "=SUM(H{$startRow}:H{$lastDataRow})");
            $sheet->getStyle("H{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("H{$row}")->getNumberFormat()->setFormatCode(self::CURRENCY_FORMAT);

            static::styleTotalRow($sheet, $row, $lastCol);
        }

        static::applyColumnWidths($sheet, [
            'A' => 6,
            'B' => 15,
            'C' => 26,
            'D' => 24,
            'E' => 28,
            'F' => 20,
            'G' => 32,
            'H' => 20,
        ]);
        $sheet->freezePane('A5');
    }

    private static function formatMonthlyDetailRow(Worksheet $sheet, int $row, string $lastCol, int $no): void
    {
        $sheet->getStyle("A{$row}:B{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("C{$row}:G{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $sheet->getStyle("H{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle("H{$row}")->getNumberFormat()->setFormatCode(self::CURRENCY_FORMAT);

        static::styleDataRow($sheet, $row, $lastCol, $no % 2 === 0);
    }

    /**
     * Populate Sheet 1 (Yearly): Staff x 12-Month matrix (Jan - Dec + Total).
     */
    private static function populateYearlyStaffMatrixSheet(
        Worksheet $sheet,
        Collection $payrollBonuses,
        int $year,
        string $subtitle
    ): void {
        $headers = array_merge(
            ['No', 'Nama Staff', 'Jabatan'],
            array_values(self::MONTHS),
            ['Total Tahun (Rp)']
        );

        $lastCol = Coordinate::stringFromColumnIndex(count($headers)); // P (16 columns)
        static::writeTitleBlock(
            $sheet,
            "REKAP PAYROLL BONUS PER BULAN (PER STAFF) - TAHUN {$year}",
            $subtitle,
            $lastCol
        );

        $headerRow = 4;
        static::writeTableHeaders($sheet, $headers, $headerRow);

        $staffMatrix = [];
        foreach ($payrollBonuses as $pb) {
            $monthNum = (int) Carbon::parse($pb->payroll_date)->month;
            foreach ($pb->details as $detail) {
                $staffId = (int) $detail->staff_id;
                if (! isset($staffMatrix[$staffId])) {
                    $staffMatrix[$staffId] = [
                        'name' => $detail->staff?->name ?? "Staff #{$staffId}",
                        'position' => $detail->staff?->positionReference?->name ?? '-',
                        'months' => array_fill(1, 12, 0.0),
                    ];
                }
                $staffMatrix[$staffId]['months'][$monthNum] += (float) $detail->amount;
            }
        }

        uasort($staffMatrix, fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

        $startRow = 5;
        $row = $startRow;
        $no = 1;

        foreach ($staffMatrix as $staffData) {
            $sheet->setCellValue("A{$row}", $no);
            $sheet->setCellValue("B{$row}", $staffData['name']);
            $sheet->setCellValue("C{$row}", $staffData['position']);

            $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("B{$row}:C{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

            for ($m = 1; $m <= 12; $m++) {
                $colLetter = Coordinate::stringFromColumnIndex($m + 3); // D..O
                $sheet->setCellValue("{$colLetter}{$row}", $staffData['months'][$m]);
                $sheet->getStyle("{$colLetter}{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("{$colLetter}{$row}")->getNumberFormat()->setFormatCode(self::CURRENCY_FORMAT);
            }

            $sheet->setCellValue("P{$row}", "=SUM(D{$row}:O{$row})");
            $sheet->getStyle("P{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("P{$row}")->getNumberFormat()->setFormatCode(self::CURRENCY_FORMAT);
            $sheet->getStyle("P{$row}")->getFont()->setBold(true);

            static::styleDataRow($sheet, $row, $lastCol, $no % 2 === 0);
            $row++;
            $no++;
        }

        $lastDataRow = $row - 1;
        if ($lastDataRow >= $startRow) {
            $sheet->setCellValue("A{$row}", 'TOTAL PER BULAN');
            $sheet->mergeCells("A{$row}:C{$row}");
            $sheet->getStyle("A{$row}:C{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            for ($c = 4; $c <= 16; $c++) {
                $colLetter = Coordinate::stringFromColumnIndex($c);
                $sheet->setCellValue("{$colLetter}{$row}", "=SUM({$colLetter}{$startRow}:{$colLetter}{$lastDataRow})");
                $sheet->getStyle("{$colLetter}{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("{$colLetter}{$row}")->getNumberFormat()->setFormatCode(self::CURRENCY_FORMAT);
            }

            static::styleTotalRow($sheet, $row, $lastCol);
        }

        $minWidths = [
            'A' => 6,
            'B' => 28,
            'C' => 22,
            'P' => 20,
        ];
        for ($c = 4; $c <= 15; $c++) {
            $minWidths[Coordinate::stringFromColumnIndex($c)] = 15;
        }
        static::applyColumnWidths($sheet, $minWidths);
        $sheet->freezePane('D5');
    }

    /**
     * Populate Sheet 2 (Yearly): Monthly summary table (Jan - Dec).
     */
    private static function populateYearlyMonthSummarySheet(
        Worksheet $sheet,
        Collection $payrollBonuses,
        int $year,
        string $subtitle
    ): void {
        $headers = [
            'No',
            'Bulan',
            'Jumlah Batch Payroll',
            'Jumlah Staff Penerima',
            'Jumlah Case Project',
            'Total Payroll Bonus (Rp)',
        ];

        $lastCol = Coordinate::stringFromColumnIndex(count($headers));
        static::writeTitleBlock(
            $sheet,
            "RINGKASAN PAYROLL BONUS PER BULAN - TAHUN {$year}",
            $subtitle,
            $lastCol
        );

        $headerRow = 4;
        static::writeTableHeaders($sheet, $headers, $headerRow);

        $byMonth = $payrollBonuses->groupBy(fn ($pb) => (int) Carbon::parse($pb->payroll_date)->month);

        $startRow = 5;
        $row = $startRow;
        $yearlyUniqueStaff = [];
        $yearlyUniqueCases = [];

        foreach (self::MONTHS as $monthNum => $monthName) {
            $batches = $byMonth->get($monthNum, collect());
            $staffIds = [];
            $caseIds = [];
            $totalAmount = 0.0;

            foreach ($batches as $pb) {
                foreach ($pb->details as $detail) {
                    $staffIds[$detail->staff_id] = true;
                    $yearlyUniqueStaff[$detail->staff_id] = true;
                    $totalAmount += (float) $detail->amount;
                }
                foreach (static::decodeIds($pb->case_project_ids) as $cid) {
                    $caseIds[$cid] = true;
                    $yearlyUniqueCases[$cid] = true;
                }
            }

            $sheet->setCellValue("A{$row}", $monthNum);
            $sheet->setCellValue("B{$row}", $monthName);
            $sheet->setCellValue("C{$row}", $batches->count());
            $sheet->setCellValue("D{$row}", count($staffIds));
            $sheet->setCellValue("E{$row}", count($caseIds));
            $sheet->setCellValue("F{$row}", $totalAmount);

            $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("B{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $sheet->getStyle("C{$row}:E{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("F{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("F{$row}")->getNumberFormat()->setFormatCode(self::CURRENCY_FORMAT);

            static::styleDataRow($sheet, $row, $lastCol, $monthNum % 2 === 0);
            $row++;
        }

        $lastDataRow = $row - 1;
        $sheet->setCellValue("A{$row}", "TOTAL TAHUN {$year}");
        $sheet->mergeCells("A{$row}:B{$row}");
        $sheet->getStyle("A{$row}:B{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->setCellValue("C{$row}", "=SUM(C{$startRow}:C{$lastDataRow})");
        $sheet->setCellValue("D{$row}", count($yearlyUniqueStaff).' (unik)');
        $sheet->setCellValue("E{$row}", count($yearlyUniqueCases).' (unik)');
        $sheet->setCellValue("F{$row}", "=SUM(F{$startRow}:F{$lastDataRow})");

        $sheet->getStyle("C{$row}:E{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("F{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle("F{$row}")->getNumberFormat()->setFormatCode(self::CURRENCY_FORMAT);

        static::styleTotalRow($sheet, $row, $lastCol);

        static::applyColumnWidths($sheet, [
            'A' => 6,
            'B' => 18,
            'C' => 22,
            'D' => 22,
            'E' => 22,
            'F' => 24,
        ]);
        $sheet->freezePane('A5');
    }

    /**
     * Populate Sheet 3 (Yearly): List of all PayrollBonus batches in the year.
     */
    private static function populateYearlyBatchListSheet(
        Worksheet $sheet,
        Collection $payrollBonuses,
        int $year,
        string $subtitle
    ): void {
        $headers = [
            'No',
            'Bulan',
            'Tanggal Payroll',
            'Deskripsi Payroll',
            'Jumlah Staff',
            'Jumlah Case Project',
            'Total Bonus (Rp)',
        ];

        $lastCol = Coordinate::stringFromColumnIndex(count($headers));
        static::writeTitleBlock(
            $sheet,
            "DAFTAR BATCH PAYROLL BONUS - TAHUN {$year}",
            $subtitle,
            $lastCol
        );

        $headerRow = 4;
        static::writeTableHeaders($sheet, $headers, $headerRow);

        $startRow = 5;
        $row = $startRow;
        $no = 1;

        foreach ($payrollBonuses as $pb) {
            $parsedDate = Carbon::parse($pb->payroll_date);
            $monthName = self::MONTHS[(int) $parsedDate->month] ?? '-';
            $caseCount = count(static::decodeIds($pb->case_project_ids));
            $staffCount = $pb->details->count();
            $totalBonus = (float) $pb->details->sum('amount');

            $sheet->setCellValue("A{$row}", $no);
            $sheet->setCellValue("B{$row}", $monthName);
            $sheet->setCellValue("C{$row}", $parsedDate->format('d/m/Y'));
            $sheet->setCellValue("D{$row}", $pb->description);
            $sheet->setCellValue("E{$row}", $staffCount);
            $sheet->setCellValue("F{$row}", $caseCount);
            $sheet->setCellValue("G{$row}", $totalBonus);

            $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("B{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $sheet->getStyle("C{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("D{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $sheet->getStyle("E{$row}:F{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("G{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("G{$row}")->getNumberFormat()->setFormatCode(self::CURRENCY_FORMAT);

            static::styleDataRow($sheet, $row, $lastCol, $no % 2 === 0);
            $row++;
            $no++;
        }

        $lastDataRow = $row - 1;
        if ($lastDataRow >= $startRow) {
            $sheet->setCellValue("A{$row}", 'TOTAL');
            $sheet->mergeCells("A{$row}:D{$row}");
            $sheet->getStyle("A{$row}:D{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->setCellValue("E{$row}", "=SUM(E{$startRow}:E{$lastDataRow})");
            $sheet->setCellValue("F{$row}", "=SUM(F{$startRow}:F{$lastDataRow})");
            $sheet->setCellValue("G{$row}", "=SUM(G{$startRow}:G{$lastDataRow})");

            $sheet->getStyle("E{$row}:F{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("G{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("G{$row}")->getNumberFormat()->setFormatCode(self::CURRENCY_FORMAT);

            static::styleTotalRow($sheet, $row, $lastCol);
        }

        static::applyColumnWidths($sheet, [
            'A' => 6,
            'B' => 16,
            'C' => 16,
            'D' => 34,
            'E' => 16,
            'F' => 20,
            'G' => 22,
        ]);
        $sheet->freezePane('A5');
    }

    /**
     * Preload CaseProject, CaseProjectDetail, and per-case bonus totals to avoid N+1 queries.
     *
     * @return array{caseProjects: Collection, caseProjectDetails: Collection, bonusPerCase: Collection}
     */
    private static function preloadCaseData(Collection $payrollBonuses): array
    {
        $allCaseProjectIds = [];
        $allCaseDetailIds = [];

        foreach ($payrollBonuses as $pb) {
            foreach (static::decodeIds($pb->case_project_ids) as $cid) {
                $allCaseProjectIds[$cid] = $cid;
            }
            foreach ($pb->details as $detail) {
                foreach (static::decodeIds($detail->case_project_detail_ids) as $cdid) {
                    $allCaseDetailIds[$cdid] = $cdid;
                }
            }
        }

        $caseProjects = ! empty($allCaseProjectIds)
            ? CaseProject::withTrashed()
                ->with([
                    'client' => fn ($q) => $q->withTrashed(),
                    'mou' => fn ($q) => $q->withTrashed(),
                    'memo' => fn ($q) => $q->withTrashed(),
                ])
                ->whereIn('id', array_values($allCaseProjectIds))
                ->get()
                ->keyBy('id')
            : collect();

        $caseProjectDetails = ! empty($allCaseDetailIds)
            ? CaseProjectDetail::withTrashed()
                ->with([
                    'caseProject' => fn ($q) => $q->withTrashed(),
                    'caseProject.client' => fn ($q) => $q->withTrashed(),
                    'caseProject.mou' => fn ($q) => $q->withTrashed(),
                    'caseProject.memo' => fn ($q) => $q->withTrashed(),
                ])
                ->whereIn('id', array_values($allCaseDetailIds))
                ->get()
                ->keyBy('id')
            : collect();

        $bonusPerCase = ! empty($allCaseProjectIds)
            ? CaseProjectDetail::withTrashed()
                ->whereIn('case_project_id', array_values($allCaseProjectIds))
                ->selectRaw('case_project_id, SUM(bonus) as total_bonus')
                ->groupBy('case_project_id')
                ->pluck('total_bonus', 'case_project_id')
            : collect();

        return [
            'caseProjects' => $caseProjects,
            'caseProjectDetails' => $caseProjectDetails,
            'bonusPerCase' => $bonusPerCase,
        ];
    }

    /**
     * Normalize an array or JSON-encoded array of integer IDs.
     *
     * @return int[]
     */
    private static function decodeIds(mixed $value): array
    {
        if (is_array($value)) {
            return array_values(array_filter(array_map('intval', $value)));
        }

        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);

            return is_array($decoded)
                ? array_values(array_filter(array_map('intval', $decoded)))
                : [];
        }

        return [];
    }

    private static function writeTitleBlock(Worksheet $sheet, string $title, string $subtitle, string $lastCol): void
    {
        $sheet->setCellValue('A1', $title);
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)->setColor(new Color('0F172A'));
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->setCellValue('A2', $subtitle);
        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(9)->setColor(new Color('64748B'));
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    }

    private static function writeTableHeaders(Worksheet $sheet, array $headers, int $headerRow): void
    {
        foreach (array_values($headers) as $index => $label) {
            $colLetter = Coordinate::stringFromColumnIndex($index + 1);
            $sheet->setCellValue("{$colLetter}{$headerRow}", $label);
        }

        $lastCol = Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle("A{$headerRow}:{$lastCol}{$headerRow}")->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF'],
                'size' => 10,
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '1E293B'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => '334155'],
                ],
            ],
        ]);
        $sheet->getRowDimension($headerRow)->setRowHeight(28);
    }

    private static function styleDataRow(Worksheet $sheet, int $row, string $lastCol, bool $isEvenRow): void
    {
        if ($isEvenRow) {
            $sheet->getStyle("A{$row}:{$lastCol}{$row}")->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setRGB('F8FAFC');
        }

        $sheet->getStyle("A{$row}:{$lastCol}{$row}")->getBorders()->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN)
            ->getColor()->setRGB('E2E8F0');
        $sheet->getStyle("A{$row}:{$lastCol}{$row}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getRowDimension($row)->setRowHeight(20);
    }

    private static function styleTotalRow(Worksheet $sheet, int $row, string $lastCol): void
    {
        $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => '0F172A'],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'E2E8F0'],
            ],
            'alignment' => [
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'top' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => '94A3B8'],
                ],
                'bottom' => [
                    'borderStyle' => Border::BORDER_DOUBLE,
                    'color' => ['rgb' => '0F172A'],
                ],
                'left' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => 'CBD5E1'],
                ],
                'right' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => 'CBD5E1'],
                ],
                'vertical' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => 'CBD5E1'],
                ],
            ],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(24);
    }

    private static function applyColumnWidths(Worksheet $sheet, array $minWidths): void
    {
        foreach (array_keys($minWidths) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $sheet->calculateColumnWidths();

        foreach ($minWidths as $col => $minWidth) {
            if ($sheet->getColumnDimension($col)->getWidth() < $minWidth) {
                $sheet->getColumnDimension($col)->setAutoSize(false);
                $sheet->getColumnDimension($col)->setWidth($minWidth);
            }
        }
    }
}
