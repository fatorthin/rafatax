<?php

namespace App\Services;

use App\Filament\Pages\ChecklistBuktiPotong;
use App\Models\Invoice;
use App\Services\WhatsAppGatewayService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ChecklistBuktiPotongImportService
{
    public const TARGET_SHEET_NAME = 'Rincian Bukti Potong';

    public const DISCREPANCY_THRESHOLD = 10;

    public const DEFAULT_WHATSAPP_REPORT_PHONE = '+62 819-9269-0202';

    /**
     * Parse and aggregate rows from an uploaded Excel/CSV file.
     *
     * @return array{
     *     sheet_name: string,
     *     total_data_rows: int,
     *     grouped_items: array<string, array{
     *         key: string,
     *         no_invoice: string,
     *         nominal: float,
     *         tgl_bukti_potong: string,
     *         dates: array<int, string>,
     *         has_multiple_dates: bool,
     *         row_count: int,
     *         excel_rows: array<int, int>
     *     }>,
     *     invalid_rows: array<int, array{
     *         row: int,
     *         no_invoice: string,
     *         tgl_bukti_potong: string,
     *         nominal: string,
     *         reason: string
     *     }>
     * }
     */
    public function parseFile(string $filePath): array
    {
        if (!is_file($filePath)) {
            throw new InvalidArgumentException('File import tidak ditemukan.');
        }

        $spreadsheet = IOFactory::load($filePath);
        $sheet = $spreadsheet->getSheetByName(self::TARGET_SHEET_NAME) ?? $spreadsheet->getActiveSheet();

        $highestRow = $sheet->getHighestDataRow();
        $highestColumnIndex = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString(
            $sheet->getHighestDataColumn()
        );

        [$headerRow, $columnMap] = $this->detectHeaderRow($sheet, $highestRow, $highestColumnIndex);

        $grouped = [];
        $invalidRows = [];
        $totalDataRows = 0;

        for ($row = $headerRow + 1; $row <= $highestRow; $row++) {
            // Fetch & parse one cell at a time: PhpSpreadsheet reuses the active Cell flyweight across getCell() calls
            $invoiceCell = $sheet->getCell([$columnMap['no_invoice'], $row]);
            $rawInvoice = trim((string) $invoiceCell->getFormattedValue());

            $dateCell = $sheet->getCell([$columnMap['tgl_bukti_potong'], $row]);
            $rawDate = trim((string) $dateCell->getFormattedValue());
            $parsedDate = $this->parseDateCell($dateCell);

            $nominalCell = $sheet->getCell([$columnMap['nominal'], $row]);
            $rawNominal = trim((string) $nominalCell->getFormattedValue());
            $parsedNominal = $this->parseNominalCell($nominalCell);

            if ($rawInvoice === '' && $rawDate === '' && $rawNominal === '') {
                continue;
            }

            $totalDataRows++;

            $errors = [];
            if ($rawInvoice === '') {
                $errors[] = 'No invoice kosong';
            }

            if ($parsedDate === null) {
                $errors[] = 'Format tgl_bukti_potong tidak valid';
            }

            if ($parsedNominal === null || $parsedNominal <= 0) {
                $errors[] = 'Nominal tidak valid atau <= 0';
            }

            if (!empty($errors)) {
                $invalidRows[] = [
                    'row' => $row,
                    'no_invoice' => $rawInvoice,
                    'tgl_bukti_potong' => $rawDate,
                    'nominal' => $rawNominal,
                    'reason' => implode(', ', $errors),
                ];
                continue;
            }

            $key = mb_strtolower($rawInvoice);

            if (!isset($grouped[$key])) {
                $grouped[$key] = [
                    'key' => $key,
                    'no_invoice' => $rawInvoice,
                    'nominal' => 0.0,
                    'tgl_bukti_potong' => $parsedDate,
                    'dates' => [$parsedDate],
                    'has_multiple_dates' => false,
                    'row_count' => 0,
                    'excel_rows' => [],
                ];
            }

            $grouped[$key]['nominal'] = round($grouped[$key]['nominal'] + $parsedNominal, 2);
            $grouped[$key]['row_count']++;
            $grouped[$key]['excel_rows'][] = $row;

            if (!in_array($parsedDate, $grouped[$key]['dates'], true)) {
                $grouped[$key]['dates'][] = $parsedDate;
                sort($grouped[$key]['dates']);
                $grouped[$key]['has_multiple_dates'] = true;
                $grouped[$key]['tgl_bukti_potong'] = end($grouped[$key]['dates']);
            }
        }

        if ($totalDataRows === 0) {
            throw new InvalidArgumentException('File Excel tidak memiliki baris data untuk diimport.');
        }

        return [
            'sheet_name' => $sheet->getTitle(),
            'total_data_rows' => $totalDataRows,
            'grouped_items' => $grouped,
            'invalid_rows' => $invalidRows,
        ];
    }

    /**
     * Match parsed Excel rows against database invoices without persisting changes.
     */
    public function preview(string $filePath): array
    {
        $parsed = $this->parseFile($filePath);
        $grouped = $parsed['grouped_items'];

        $ready = [];
        $alreadyChecked = [];
        $notFound = [];
        $outOfScope = [];
        $ambiguous = [];

        if (!empty($grouped)) {
            $lowerKeys = array_keys($grouped);
            $placeholders = implode(',', array_fill(0, count($lowerKeys), '?'));

            $ptInvoices = ChecklistBuktiPotong::getBaseQuery()
                ->with(['costListInvoices', 'client', 'mou.client'])
                ->whereRaw("LOWER(invoice_number) IN ({$placeholders})", $lowerKeys)
                ->get()
                ->groupBy(fn (Invoice $inv) => mb_strtolower(trim((string) $inv->invoice_number)));

            $missingKeys = array_values(array_diff($lowerKeys, $ptInvoices->keys()->all()));
            $allInvoices = collect();

            if (!empty($missingKeys)) {
                $missingPlaceholders = implode(',', array_fill(0, count($missingKeys), '?'));
                $allInvoices = Invoice::query()
                    ->with(['client', 'mou.client', 'memo'])
                    ->whereRaw("LOWER(invoice_number) IN ({$missingPlaceholders})", $missingKeys)
                    ->get()
                    ->groupBy(fn (Invoice $inv) => mb_strtolower(trim((string) $inv->invoice_number)));
            }

            foreach ($grouped as $key => $item) {
                $ptMatches = $ptInvoices->get($key);

                if (!$ptMatches || $ptMatches->isEmpty()) {
                    $otherMatches = $allInvoices->get($key);
                    if ($otherMatches && $otherMatches->isNotEmpty()) {
                        $inv = $otherMatches->first();
                        $outOfScope[] = array_merge($item, [
                            'invoice_id' => $inv->id,
                            'client_name' => $inv->client_name,
                            'invoice_type' => $inv->invoice_type,
                            'reason' => 'Invoice ditemukan di database, tetapi tipe invoice bukan PT (' . strtoupper((string) $inv->invoice_type) . ')',
                        ]);
                    } else {
                        $notFound[] = array_merge($item, [
                            'reason' => 'No invoice tidak ditemukan di database',
                        ]);
                    }
                    continue;
                }

                if ($ptMatches->count() > 1) {
                    $ambiguous[] = array_merge($item, [
                        'reason' => "Ditemukan {$ptMatches->count()} invoice aktif dengan nomor yang sama",
                    ]);
                    continue;
                }

                /** @var Invoice $invoice */
                $invoice = $ptMatches->first();
                $invoiceTotal = (float) $invoice->total_amount;
                $estimatedPph23 = (float) round($invoiceTotal / 98 * 2);
                $diff = round($item['nominal'] - $estimatedPph23, 2);
                $hasDiscrepancy = abs($diff) > self::DISCREPANCY_THRESHOLD;

                $enriched = array_merge($item, [
                    'invoice_id' => $invoice->id,
                    'invoice_number' => $invoice->invoice_number,
                    'client_name' => $invoice->client_name,
                    'invoice_date' => $invoice->invoice_date,
                    'invoice_total' => $invoiceTotal,
                    'estimated_pph23' => $estimatedPph23,
                    'diff' => $diff,
                    'has_discrepancy' => $hasDiscrepancy,
                ]);

                if ((bool) $invoice->is_pph23_checked) {
                    $alreadyChecked[] = array_merge($enriched, [
                        'db_tanggal_bukti_potong' => $invoice->tanggal_bukti_potong_pph23,
                        'db_nominal_bukti_potong' => $invoice->nominal_bukti_potong_pph23,
                    ]);
                } else {
                    $ready[] = $enriched;
                }
            }
        }

        $discrepancyCount = collect($ready)->where('has_discrepancy', true)->count();
        $readyTotalNominal = (float) collect($ready)->sum('nominal');

        return [
            'sheet_name' => $parsed['sheet_name'],
            'total_data_rows' => $parsed['total_data_rows'],
            'unique_invoice_count' => count($grouped),
            'ready' => $ready,
            'already_checked' => $alreadyChecked,
            'not_found' => $notFound,
            'out_of_scope' => $outOfScope,
            'ambiguous' => $ambiguous,
            'invalid_rows' => $parsed['invalid_rows'],
            'summary' => [
                'ready_count' => count($ready),
                'ready_total_nominal' => $readyTotalNominal,
                'already_checked_count' => count($alreadyChecked),
                'not_found_count' => count($notFound),
                'out_of_scope_count' => count($outOfScope),
                'ambiguous_count' => count($ambiguous),
                'invalid_rows_count' => count($parsed['invalid_rows']),
                'discrepancy_count' => $discrepancyCount,
            ],
        ];
    }

    /**
     * Persist ready items to the database in a single transaction.
     * Already-checked invoices and manually skipped invoice IDs are always skipped.
     *
     * @param array<int, array{invoice_id: int, nominal: float, tgl_bukti_potong: string}> $readyItems
     * @param array<int, int|string> $skipInvoiceIds
     * @return array{imported_count: int, skipped_count: int, manual_skipped_count: int, imported_nominal: float}
     */
    public function execute(array $readyItems, array $skipInvoiceIds = []): array
    {
        $skipLookup = [];
        foreach ($skipInvoiceIds as $id) {
            $intId = (int) $id;
            if ($intId > 0) {
                $skipLookup[$intId] = true;
            }
        }

        $itemsToProcess = [];
        $manualSkippedCount = 0;

        foreach ($readyItems as $item) {
            $invoiceId = (int) ($item['invoice_id'] ?? 0);
            if ($invoiceId > 0 && isset($skipLookup[$invoiceId])) {
                $manualSkippedCount++;
                continue;
            }
            $itemsToProcess[] = $item;
        }

        if (empty($itemsToProcess)) {
            return [
                'imported_count' => 0,
                'skipped_count' => 0,
                'manual_skipped_count' => $manualSkippedCount,
                'imported_nominal' => 0.0,
            ];
        }

        return DB::transaction(function () use ($itemsToProcess, $manualSkippedCount) {
            $invoiceIds = collect($itemsToProcess)->pluck('invoice_id')->unique()->values()->all();

            $invoices = Invoice::query()
                ->whereIn('id', $invoiceIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $importedCount = 0;
            $skippedCount = 0;
            $importedNominal = 0.0;

            foreach ($itemsToProcess as $item) {
                /** @var Invoice|null $invoice */
                $invoice = $invoices->get($item['invoice_id']);

                if (!$invoice || (bool) $invoice->is_pph23_checked) {
                    $skippedCount++;
                    continue;
                }

                $invoice->update([
                    'is_pph23_checked' => true,
                    'tanggal_bukti_potong_pph23' => $item['tgl_bukti_potong'],
                    'nominal_bukti_potong_pph23' => $item['nominal'],
                ]);

                $importedCount++;
                $importedNominal += (float) $item['nominal'];
            }

            return [
                'imported_count' => $importedCount,
                'skipped_count' => $skippedCount,
                'manual_skipped_count' => $manualSkippedCount,
                'imported_nominal' => $importedNominal,
            ];
        });
    }

    /**
     * Build a plain-text WhatsApp message listing manually skipped, already-checked,
     * and unimportable items from a preview result. Returns null when nothing to report.
     *
     * @param array<int, int|string> $skipInvoiceIds
     */
    public function buildWhatsappSkippedReport(array $preview, array $skipInvoiceIds = []): ?string
    {
        $skipLookup = array_flip(array_map('intval', $skipInvoiceIds));

        $manualSkipped = array_values(array_filter(
            $preview['ready'] ?? [],
            fn ($item) => isset($skipLookup[(int) ($item['invoice_id'] ?? 0)])
        ));
        $alreadyChecked = $preview['already_checked'] ?? [];
        $problemInvoices = array_merge(
            $preview['not_found'] ?? [],
            $preview['out_of_scope'] ?? [],
            $preview['ambiguous'] ?? []
        );
        $invalidRows = $preview['invalid_rows'] ?? [];

        if (empty($manualSkipped) && empty($alreadyChecked) && empty($problemInvoices) && empty($invalidRows)) {
            return null;
        }

        $lines = [
            '*Laporan Data Dilewati - Checklist Bukti Potong PPh 23*',
            'Waktu: ' . now()->format('d/m/Y H:i'),
            'Sheet: ' . ($preview['sheet_name'] ?? self::TARGET_SHEET_NAME),
        ];

        if (!empty($manualSkipped)) {
            $lines[] = '';
            $lines[] = '*1. Ditandai Lewati (Perlu Konfirmasi) - ' . count($manualSkipped) . ' invoice:*';
            foreach ($manualSkipped as $item) {
                $tgl = !empty($item['tgl_bukti_potong'])
                    ? Carbon::parse($item['tgl_bukti_potong'])->format('d/m/Y')
                    : '-';
                $nominal = number_format((float) ($item['nominal'] ?? 0), 0, ',', '.');
                $client = $item['client_name'] ?: '-';
                $line = "- {$item['invoice_number']} | {$client} | Tgl: {$tgl} | Excel: Rp {$nominal}";

                if (!empty($item['has_discrepancy'])) {
                    $est = number_format((float) ($item['estimated_pph23'] ?? 0), 0, ',', '.');
                    $diffVal = (float) ($item['diff'] ?? 0);
                    $diffPrefix = $diffVal > 0 ? '+' : '-';
                    $diffFormatted = number_format(abs($diffVal), 0, ',', '.');
                    $line .= " (Est: Rp {$est}, Selisih: {$diffPrefix}Rp {$diffFormatted})";
                }

                $lines[] = $line;
            }
        }

        if (!empty($alreadyChecked)) {
            $lines[] = '';
            $lines[] = '*2. Sudah Ter-checklist Sebelumnya - ' . count($alreadyChecked) . ' invoice:*';
            foreach ($alreadyChecked as $item) {
                $client = $item['client_name'] ?: '-';
                $dbTgl = !empty($item['db_tanggal_bukti_potong'])
                    ? Carbon::parse($item['db_tanggal_bukti_potong'])->format('d/m/Y')
                    : '-';
                $dbNom = number_format((float) ($item['db_nominal_bukti_potong'] ?? 0), 0, ',', '.');
                $excelTgl = !empty($item['tgl_bukti_potong'])
                    ? Carbon::parse($item['tgl_bukti_potong'])->format('d/m/Y')
                    : '-';
                $excelNom = number_format((float) ($item['nominal'] ?? 0), 0, ',', '.');

                $lines[] = "- {$item['invoice_number']} | {$client} | Sistem: {$dbTgl} (Rp {$dbNom}) | Excel: {$excelTgl} (Rp {$excelNom})";
            }
        }

        $unimportableCount = count($problemInvoices) + count($invalidRows);
        if ($unimportableCount > 0) {
            $lines[] = '';
            $lines[] = "*3. Tidak Dapat Diimport - {$unimportableCount} item:*";

            foreach ($problemInvoices as $item) {
                $tgl = !empty($item['tgl_bukti_potong'])
                    ? Carbon::parse($item['tgl_bukti_potong'])->format('d/m/Y')
                    : '-';
                $nominal = number_format((float) ($item['nominal'] ?? 0), 0, ',', '.');
                $lines[] = "- {$item['no_invoice']} | Tgl: {$tgl} | Rp {$nominal} ({$item['reason']})";
            }

            foreach ($invalidRows as $row) {
                $noInv = $row['no_invoice'] ?: '-';
                $lines[] = "- Baris #{$row['row']} | {$noInv} ({$row['reason']})";
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Send the skipped/already-checked/unimportable summary via WhatsAppGatewayService.
     *
     * @param array<int, int|string> $skipInvoiceIds
     * @return array{sent: bool, empty: bool, message: string, text?: string}
     */
    public function sendSkippedReportToWhatsapp(
        array $preview,
        array $skipInvoiceIds = [],
        string $phone = self::DEFAULT_WHATSAPP_REPORT_PHONE,
        ?WhatsAppGatewayService $gateway = null
    ): array {
        $message = $this->buildWhatsappSkippedReport($preview, $skipInvoiceIds);

        if ($message === null) {
            return [
                'sent' => false,
                'empty' => true,
                'message' => 'Tidak ada data yang dilewati, sudah checklist, atau gagal import untuk dikirim.',
            ];
        }

        $targetPhone = trim($phone) !== '' ? $phone : self::DEFAULT_WHATSAPP_REPORT_PHONE;
        $wa = $gateway ?? app(WhatsAppGatewayService::class);
        $response = $wa->sendMessage($targetPhone, $message);

        return [
            'sent' => (bool) ($response['success'] ?? false),
            'empty' => false,
            'message' => (string) ($response['message'] ?? ''),
            'text' => $message,
        ];
    }

    /**
     * Stream an .xlsx template matching the 3-column Excel format.
     */
    public function streamTemplate(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle(self::TARGET_SHEET_NAME);

            $sheet->setCellValue('A1', 'tgl_bukti_potong');
            $sheet->setCellValue('B1', 'nominal');
            $sheet->setCellValue('C1', 'no_invoice');

            $sheet->getStyle('A1:C1')->applyFromArray([
                'font' => ['bold' => true],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'E5E7EB'],
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_LEFT,
                ],
            ]);

            // Sample rows demonstrating multi-row aggregation for same invoice number
            $sampleRows = [
                ['2026-06-01', 25510, 'INV/001/PT/BTH/V/2026'],
                ['2026-06-11', 46939, 'INV/002/PT/BTH/V/2026'],
                ['2026-06-11', 46939, 'INV/002/PT/BTH/V/2026'],
            ];

            foreach ($sampleRows as $index => $sample) {
                $rowNum = $index + 2;
                $sheet->setCellValue("A{$rowNum}", ExcelDate::PHPToExcel(new \DateTime($sample[0])));
                $sheet->getStyle("A{$rowNum}")->getNumberFormat()->setFormatCode('M/D/YYYY');

                $sheet->setCellValue("B{$rowNum}", $sample[1]);
                $sheet->getStyle("B{$rowNum}")->getNumberFormat()->setFormatCode('#,##0');

                $sheet->setCellValue("C{$rowNum}", $sample[2]);
            }

            foreach (['A', 'B', 'C'] as $col) {
                $sheet->getColumnDimension($col)->setAutoSize(true);
            }

            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, 'template-import-checklist-pph23.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Detect the header row and column indices for the 3 required columns.
     *
     * @return array{0: int, 1: array{tgl_bukti_potong: int, nominal: int, no_invoice: int}}
     */
    private function detectHeaderRow(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet, int $highestRow, int $highestColumnIndex): array
    {
        $maxScanRow = min($highestRow, 10);
        $aliases = [
            'tgl_bukti_potong' => ['tgl_bukti_potong', 'tanggal_bukti_potong', 'tgl_potong', 'tanggal'],
            'nominal' => ['nominal', 'pph23', 'nominal_pph23', 'pph_23', 'nominal_bukti_potong'],
            'no_invoice' => ['no_invoice', 'invoice_number', 'nomor_invoice', 'no_inv'],
        ];

        $bestFound = [];

        for ($row = 1; $row <= $maxScanRow; $row++) {
            $found = [];
            for ($col = 1; $col <= $highestColumnIndex; $col++) {
                $raw = (string) $sheet->getCell([$col, $row])->getFormattedValue();
                $normalized = strtolower(trim(preg_replace('/[\s\-]+/', '_', $raw)));

                foreach ($aliases as $target => $names) {
                    if (!isset($found[$target]) && in_array($normalized, $names, true)) {
                        $found[$target] = $col;
                    }
                }
            }

            if (count($found) === 3) {
                return [$row, $found];
            }

            if (count($found) > count($bestFound)) {
                $bestFound = $found;
            }
        }

        $missing = array_diff(['tgl_bukti_potong', 'nominal', 'no_invoice'], array_keys($bestFound));

        throw new InvalidArgumentException(
            'Header Excel tidak sesuai. Kolom wajib yang tidak ditemukan: ' . implode(', ', $missing) . '.'
        );
    }

    private function parseDateCell(Cell $cell): ?string
    {
        $rawValue = $cell->isFormula() ? $cell->getCalculatedValue() : $cell->getValue();

        if (is_numeric($rawValue) && (float) $rawValue > 0 && ExcelDate::isDateTime($cell)) {
            try {
                return ExcelDate::excelToDateTimeObject((float) $rawValue)->format('Y-m-d');
            } catch (\Throwable) {
                return null;
            }
        }

        $formatted = trim((string) $cell->getFormattedValue());
        if ($formatted === '') {
            return null;
        }

        // Prioritize M/D/YYYY (Excel default format in user workbook), then Y-m-d and D/M/YYYY fallbacks
        $formats = ['Y-m-d', 'n/j/Y', 'm/d/Y', 'Y/m/d', 'j/n/Y', 'd/m/Y', 'd-m-Y', 'j-n-Y'];
        foreach ($formats as $format) {
            try {
                $dt = Carbon::createFromFormat("!{$format}", $formatted);
                if ($dt && $dt->format($format) === $formatted) {
                    return $dt->format('Y-m-d');
                }
            } catch (\Throwable) {
                // Try next format
            }
        }

        // Handle zero-padded vs non-zero-padded variations like 06/01/2026 or 6/1/2026
        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $formatted, $matches)) {
            $first = (int) $matches[1];
            $second = (int) $matches[2];
            $year = (int) $matches[3];

            if ($first <= 12 && checkdate($first, $second, $year)) {
                return sprintf('%04d-%02d-%02d', $year, $first, $second);
            }
            if ($second <= 12 && checkdate($second, $first, $year)) {
                return sprintf('%04d-%02d-%02d', $year, $second, $first);
            }
        }

        return null;
    }

    private function parseNominalCell(Cell $cell): ?float
    {
        $rawValue = $cell->isFormula() ? $cell->getCalculatedValue() : $cell->getValue();

        if (is_int($rawValue) || is_float($rawValue)) {
            return (float) $rawValue;
        }

        if (is_string($rawValue) && is_numeric(trim($rawValue))) {
            return (float) trim($rawValue);
        }

        $formatted = trim((string) $cell->getFormattedValue());
        if ($formatted === '' || $formatted === '-') {
            return null;
        }

        $cleaned = preg_replace('/^(Rp\.?|IDR)\s*/i', '', $formatted);
        $cleaned = str_replace([' ', "\xc2\xa0"], '', trim($cleaned));

        if ($cleaned === '' || $cleaned === '-') {
            return null;
        }

        // e.g. 25,510 or 1,250,510.50
        if (preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $cleaned)) {
            return (float) str_replace(',', '', $cleaned);
        }

        // e.g. 25.510 or 1.250.510,50
        if (preg_match('/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $cleaned)) {
            $normalized = str_replace(['.', ','], ['', '.'], $cleaned);
            return (float) $normalized;
        }

        // e.g. 25510,50
        if (preg_match('/^-?\d+,\d{1,2}$/', $cleaned)) {
            return (float) str_replace(',', '.', $cleaned);
        }

        if (is_numeric($cleaned)) {
            return (float) $cleaned;
        }

        return null;
    }
}
