<?php

namespace App\Filament\Resources\CashReportResource\Pages;

use App\Filament\Resources\CashReportResource;
use App\Models\Coa;
use Filament\Resources\Pages\Page;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Neraca Lajur Bulanan (Konsep Piutang)
 *
 * Kolom Jurnal Pendapatan pada halaman ini menggunakan sumber data dari cash_reports:
 *  - Jika di kolom kas/bank terdapat CoA Piutang (AO-103.x), maka:
 *      Kredit Jurnal Pendapatan : COA Pendapatan (AO-401.x) = nilai piutang per COA
 *      Debit  Jurnal Pendapatan : AO-208 (Pendapatan Yang Belum Diterima) = total nilai piutang
 *
 * Konsep jurnal:
 *   Saat ada penerimaan piutang di kas/bank (cash_reports dengan coa_id piutang AO-103.x):
 *     Kredit : COA Pendapatan AO-401.x = nilai piutang per sub-COA
 *     Debit  : AO-208 (Pendapatan Yang Belum Diterima) = total nilai pendapatan (sebagai pengurang)
 */
class NeracaLajurPiutang extends Page implements HasTable
{
    use InteractsWithTable;

    private const NERACA_GROUP_IDS = [10, 11, 12, 20, 21, 30];
    private const LABA_RUGI_GROUP_IDS = [40, 50, 60, 70];
    private const LABA_RUGI_PENDAPATAN_GROUP_IDS = [40, 60];

    // COA ID untuk Piutang Usaha (AO-103)
    private const COA_PIUTANG_USAHA_ID = 179;

    // COA ID untuk Pendapatan Yang Belum Diterima (AO-208)
    private const COA_PENDAPATAN_BELUM_DITERIMA_ID = 175;

    protected static string $resource = CashReportResource::class;
    protected static string $view = 'filament.resources.cash-report-resource.pages.neraca-lajur-piutang';

    protected static ?string $title = 'Neraca Lajur (Konsep Piutang)';

    public ?int $month = null;
    public ?int $year = null;
    public string $entity = 'all';

    public function mount(): void
    {
        $this->month  = (int) request('month', now()->month);
        $this->year   = (int) request('year', now()->year);
        $this->entity = strtolower(request('entity', 'all'));
        if (!in_array($this->entity, ['all', 'kkp', 'pt'], true)) {
            $this->entity = 'all';
        }

        // Pastikan Jurnal Pendapatan di journal_book_reports tersinkronisasi untuk bulan ini
        \App\Services\JurnalPendapatanService::syncMonth($this->year, $this->month, $this->entity);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('filter')
                ->label('Filter Periode & Entitas')
                ->icon('heroicon-o-funnel')
                ->form([
                    Select::make('period')
                        ->label('Periode')
                        ->options([
                            '2026-1'  => 'Januari 2026',
                            '2026-2'  => 'Februari 2026',
                            '2026-3'  => 'Maret 2026',
                            '2026-4'  => 'April 2026',
                            '2026-5'  => 'Mei 2026',
                            '2026-6'  => 'Juni 2026',
                            '2026-7'  => 'Juli 2026',
                            '2026-8'  => 'Agustus 2026',
                            '2026-9'  => 'September 2026',
                            '2026-10' => 'Oktober 2026',
                            '2026-11' => 'November 2026',
                            '2026-12' => 'Desember 2026',
                        ])
                        ->default($this->year . '-' . $this->month)
                        ->required(),
                    Select::make('entity')
                        ->label('Entitas')
                        ->options([
                            'all' => 'Semua (Konsolidasi)',
                            'kkp' => 'KKP',
                            'pt'  => 'PT',
                        ])
                        ->default($this->entity)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $parts = explode('-', $data['period']);
                    $this->year   = (int) $parts[0];
                    $this->month  = (int) $parts[1];
                    $this->entity = $data['entity'] ?? 'all';
                    $this->redirect(static::getUrl([
                        'month'  => $this->month,
                        'year'   => $this->year,
                        'entity' => $this->entity,
                    ]));
                }),
            Action::make('cutOffNeraca')
                ->label(fn() => match ($this->entity) {
                    'pt'    => 'Cut Off Neraca (PT)',
                    'kkp'   => 'Cut Off Neraca (KKP)',
                    default => 'Cut Off Neraca (Konsolidasi)',
                })
                ->icon('heroicon-o-lock-closed')
                ->color('danger')
                ->modalHeading(function () {
                    $mNames = [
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
                    $mName = $mNames[$this->month] ?? $this->month;
                    $entLabel = match ($this->entity) {
                        'pt'    => 'PT',
                        'kkp'   => 'KKP',
                        default => 'Konsolidasi',
                    };
                    return "Konfirmasi Cut Off Neraca {$entLabel} - {$mName} {$this->year}";
                })
                ->modalDescription(function () {
                    $isSeparated = ($this->year > 2026) || ($this->year == 2026 && $this->month >= 4);
                    $status = \App\Services\NeracaLajurCutOffService::getCutOffStatus($this->year, $this->month, $this->entity);
                    $statusText = $status['is_cutoff']
                        ? "⚠️ PERHATIAN: Periode ini sudah pernah di-cut off ({$status['count']} akun). Melakukan cut off kembali akan memperbarui (overwrite) saldo tersebut."
                        : "ℹ️ Periode ini belum pernah di-cut off.";

                    if ($this->entity === 'pt') {
                        return "Tindakan ini akan mengunci dan menyimpan saldo akhir Neraca PT ke dalam Jurnal Neraca Bulanan (journal_book_id = 3, kepemilikan PT). Saldo ini otomatis menjadi Neraca Awal PT pada bulan berikutnya.\n\n{$statusText}";
                    } elseif ($this->entity === 'kkp') {
                        return "Tindakan ini akan mengunci dan menyimpan saldo akhir Neraca KKP ke dalam Jurnal Neraca Bulanan (journal_book_id = 3, kepemilikan KKP). Saldo ini otomatis menjadi Neraca Awal KKP pada bulan berikutnya.\n\n{$statusText}";
                    } elseif ($isSeparated) {
                        return "Periode ini berada dalam pemisahan entitas aktif (PT & KKP). Cut Off Neraca Konsolidasi akan mengunci saldo akhir untuk kedua entitas sehingga masing-masing entitas dan neraca konsolidasi memiliki saldo awal yang akurat pada bulan berikutnya.\n\n{$statusText}";
                    } else {
                        return "Tindakan ini akan mengunci dan menyimpan saldo akhir Neraca Konsolidasi ke dalam Jurnal Neraca Bulanan (journal_book_id = 3). Saldo ini otomatis menjadi Neraca Awal pada bulan berikutnya.\n\n{$statusText}";
                    }
                })
                ->form(function () {
                    $isSeparated = ($this->year > 2026) || ($this->year == 2026 && $this->month >= 4);
                    if ($this->entity === 'all' && $isSeparated) {
                        return [
                            Select::make('target_mode')
                                ->label('Pilihan Pemrosesan Cut Off')
                                ->options([
                                    'both' => 'Kedua Entitas (PT & KKP) - Konsolidasi Lengkap (Direkomendasikan)',
                                    'pt'   => 'Hanya Entitas PT',
                                    'kkp'  => 'Hanya Entitas KKP',
                                ])
                                ->default('both')
                                ->required()
                                ->helperText('Pilih entitas yang ingin di-cut off. Memproses kedua entitas sekaligus akan memastikan Neraca Konsolidasi dan Neraca masing-masing entitas pada bulan berikutnya sinkron.'),
                        ];
                    }
                    return [];
                })
                ->modalSubmitActionLabel('Ya, Jalankan Cut Off')
                ->action(function (array $data = []): void {
                    try {
                        $targetMode = $data['target_mode'] ?? null;
                        $result = \App\Services\NeracaLajurCutOffService::cutOff(
                            $this->year,
                            $this->month,
                            $this->entity,
                            $targetMode
                        );

                        Notification::make()
                            ->success()
                            ->title('Cut Off Neraca Berhasil!')
                            ->body($result['message'])
                            ->persistent()
                            ->send();

                        $this->redirect(static::getUrl([
                            'month'  => $this->month,
                            'year'   => $this->year,
                            'entity' => $this->entity,
                        ]));
                    } catch (\Throwable $e) {
                        Notification::make()
                            ->danger()
                            ->title('Gagal Melakukan Cut Off Neraca')
                            ->body($e->getMessage())
                            ->persistent()
                            ->send();
                    }
                }),
            ActionGroup::make([
                Action::make('export')
                    ->label('Export Neraca Lajur')
                    ->icon('heroicon-o-table-cells')
                    ->url(fn() => url('/neraca-lajur-piutang/export?month=' . $this->month . '&year=' . $this->year . '&entity=' . $this->entity))
                    ->openUrlInNewTab(false),
                Action::make('exportDetailJP')
                    ->label('Export Detail Jurnal Pendapatan')
                    ->icon('heroicon-o-document-magnifying-glass')
                    ->url(fn() => url('/neraca-lajur-piutang/export-detail-jp?month=' . $this->month . '&year=' . $this->year . '&entity=' . $this->entity))
                    ->openUrlInNewTab(false),
            ])
                ->label('Export')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->button(),
            ActionGroup::make([
                Action::make('kelolaSaldoAwal')
                    ->label('Kelola Saldo Awal Entitas')
                    ->icon('heroicon-o-scale')
                    ->url(fn() => static::getResource()::getUrl('kelola-saldo-awal', [
                        'year'   => $this->year,
                        'month'  => $this->month,
                        'entity' => in_array($this->entity, ['pt', 'kkp'], true) ? $this->entity : 'pt',
                    ])),
                Action::make('viewOld')
                    ->label('Lihat Neraca Lajur (Lama)')
                    ->icon('heroicon-o-arrow-left-circle')
                    ->url(fn() => static::getResource()::getUrl('neraca-lajur', [
                        'month' => $this->month,
                        'year'  => $this->year,
                    ])),
            ])
                ->label('Menu Lainnya')
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->button(),
            Action::make('back')
                ->label('Kembali')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->url(fn() => static::getResource()::getUrl('index')),
        ];
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Helpers: Jurnal Pendapatan (JP)
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Mapping CoA Piutang (AO-103.x) ke CoA Pendapatan (AO-401.x).
     */
    private function getPiutangToPendapatanMap(): array
    {
        return [
            180 => 181, // AO-103.5  -> AO-411   (Piutang Lama)
            188 => 119, // AO-103.6  -> AO-401   (Fee Bulanan)
            182 => 120, // AO-103.7  -> AO-401.1 (Fee SPT)
            183 => 121, // AO-103.8  -> AO-401.2 (Fee SP2DK)
            184 => 122, // AO-103.9  -> AO-401.3 (Fee Pembetulan)
            185 => 123, // AO-103.10 -> AO-401.4 (Fee Internal)
            186 => 124, // AO-103.11 -> AO-401.5 (Fee Restitusi)
            187 => 125, // AO-103.12 -> AO-401.6 (Fee Pemeriksaan)
        ];
    }

    /**
     * Mapping CoA Pendapatan (AO-401.x) ke CoA Piutang (AO-103.x).
     */
    private function getRevenueToPiutangMap(): array
    {
        return [
            181 => 180, // AO-411   -> AO-103.5  (Piutang Lama)
            119 => 188, // AO-401   -> AO-103.6  (Fee Bulanan)
            120 => 182, // AO-401.1 -> AO-103.7  (Fee SPT)
            121 => 183, // AO-401.2 -> AO-103.8  (Fee SP2DK)
            122 => 184, // AO-401.3 -> AO-103.9  (Fee Pembetulan)
            123 => 185, // AO-401.4 -> AO-103.10 (Fee Internal)
            124 => 186, // AO-401.5 -> AO-103.11 (Fee Restitusi)
            125 => 187, // AO-401.6 -> AO-103.12 (Fee Pemeriksaan)
        ];
    }

    /**
     * Mapping CoA Piutang (AO-103.x) ke CoA Pendapatan Belum Diterima (AO-208.x).
     */
    private function getPiutangToBelumDiterimaMap(): array
    {
        return [
            180 => 207, // AO-103.5  -> AO-208.7 (Fee Piutang Lama)
            188 => 175, // AO-103.6  -> AO-208   (Fee Bulanan)
            182 => 193, // AO-103.7  -> AO-208.1 (Fee SPT)
            183 => 194, // AO-103.8  -> AO-208.2 (Fee SP2DK)
            184 => 195, // AO-103.9  -> AO-208.3 (Fee Pembetulan)
            185 => 196, // AO-103.10 -> AO-208.4 (Fee Internal)
            186 => 197, // AO-103.11 -> AO-208.5 (Fee Restitusi)
            187 => 198, // AO-103.12 -> AO-208.6 (Fee Pemeriksaan)
        ];
    }

    /**
     * Mapping CoA Pendapatan (AO-401.x) ke CoA Pendapatan Belum Diterima (AO-208.x).
     */
    private function getRevenueToBelumDiterimaMap(): array
    {
        return [
            181 => 207, // AO-411   -> AO-208.7 (Fee Piutang Lama)
            119 => 175, // AO-401   -> AO-208   (Fee Bulanan)
            120 => 193, // AO-401.1 -> AO-208.1 (Fee SPT)
            121 => 194, // AO-401.2 -> AO-208.2 (Fee SP2DK)
            122 => 195, // AO-401.3 -> AO-208.3 (Fee Pembetulan)
            123 => 196, // AO-401.4 -> AO-208.4 (Fee Internal)
            124 => 197, // AO-401.5 -> AO-208.5 (Fee Restitusi)
            125 => 198, // AO-401.6 -> AO-208.6 (Fee Pemeriksaan)
        ];
    }

    /**
     * Dapatkan ID CoA AO-208.x berdasarkan CoA ID (Piutang / Pendapatan / AO-208).
     */
    private function getBelumDiterimaCoaId(int $coaId): int
    {
        $piutangMap = $this->getPiutangToBelumDiterimaMap();
        if (isset($piutangMap[$coaId])) {
            return $piutangMap[$coaId];
        }

        $revenueMap = $this->getRevenueToBelumDiterimaMap();
        if (isset($revenueMap[$coaId])) {
            return $revenueMap[$coaId];
        }

        if (in_array($coaId, array_values($piutangMap), true)) {
            return $coaId;
        }

        return self::COA_PENDAPATAN_BELUM_DITERIMA_ID;
    }

    /**
     * Sumber 1 — invoices & cost_list_invoices (Invoice dibuat pada bulan berjalan).
     *
     * Entri JP yang dihasilkan:
     *   JP DEBIT  : AO-103.x (piutang) = nilai per CoA dari Invoice
     *   JP KREDIT : AO-208.x (Pendapatan Belum Diterima) = nilai per case CoA
     *
     * Return:
     *   - by_piutang_coa        : [ piutang_coa_id => total ]        -> JP DEBIT  AO-103.x
     *   - by_belum_diterima_coa : [ belum_diterima_coa_id => total ] -> JP KREDIT AO-208.x
     *   - total                 : grand total
     */
    private function getInvoicePiutangForJP(string $startOfMonth, string $endOfMonth): array
    {
        $isSeparated = ($this->year > 2026) || ($this->year == 2026 && $this->month >= 4);
        $entity = $isSeparated ? $this->entity : 'all';
        return \App\Services\JurnalPendapatanService::getInvoicePiutangForJP($startOfMonth, $endOfMonth, $entity);
    }

    /**
     * Backward-compatible alias for getInvoicePiutangForJP.
     */
    private function getMouPiutangForJP(string $startOfMonth, string $endOfMonth): array
    {
        return $this->getInvoicePiutangForJP($startOfMonth, $endOfMonth);
    }

    /**
     * Sumber 2 — cash_reports (CoA AO-103.x yang muncul di kolom kas/bank).
     *
     * Ketika piutang diterima di kas/bank, dua entri JP dihasilkan:
     *   JP DEBIT  : AO-208.x (Pendapatan Belum Diterima) = nilai per CoA kas diterima (pengurang accrual)
     *   JP KREDIT : AO-401.x (Pendapatan)              = nilai per CoA (pengakuan pendapatan aktual)
     *
     * Return:
     *   - by_pendapatan_coa    : [ pendapatan_coa_id => total ]     -> JP KREDIT AO-401.x
     *   - by_belum_diterima_coa : [ belum_diterima_coa_id => total ] -> JP DEBIT  AO-208.x
     *   - total                : grand total kas diterima
     */
    private function getCashReportPiutangForJP(string $startOfMonth, string $endOfMonth): array
    {
        $isSeparated = ($this->year > 2026) || ($this->year == 2026 && $this->month >= 4);
        $entity = $isSeparated ? $this->entity : 'all';
        return \App\Services\JurnalPendapatanService::getCashReportPiutangForJP($startOfMonth, $endOfMonth, $entity);
    }

    /**
     * Sumber 3 — Invoices PT PPh 23 (belum terchecklist / saat invoice dibuat).
     *
     * Entri JP yang dihasilkan:
     *   JP DEBIT  : AO-108.1 (PPh 23)
     *   JP KREDIT : AO-208.8 (Pendapatan Yang Belum Diterima/Fee PPh 23)
     */
    private function getInvoicePph23ForJP(string $startOfMonth, string $endOfMonth): array
    {
        $isSeparated = ($this->year > 2026) || ($this->year == 2026 && $this->month >= 4);
        $entity = $isSeparated ? $this->entity : 'all';
        return \App\Services\JurnalPendapatanService::getInvoicePph23ForJP($startOfMonth, $endOfMonth, $entity);
    }

    /**
     * Sumber 4 — Invoices PT PPh 23 yang sudah terchecklist bukti potongnya.
     *
     * Entri JP yang dihasilkan:
     *   JP DEBIT  : AO-208.8 (Pendapatan Yang Belum Diterima/Fee PPh 23)
     *   JP KREDIT : AO-108.1 (PPh 23)
     */
    private function getInvoicePphCheckedForJP(string $startOfMonth, string $endOfMonth): array
    {
        $isSeparated = ($this->year > 2026) || ($this->year == 2026 && $this->month >= 4);
        $entity = $isSeparated ? $this->entity : 'all';
        return \App\Services\JurnalPendapatanService::getInvoicePphCheckedForJP($startOfMonth, $endOfMonth, $entity);
    }

    /**
     * Sumber 5 — MoU discounts (discount_amount > 0 && tgl_discount jatuh pada bulan berjalan).
     */
    private function getMouDiscountForJP(string $startOfMonth, string $endOfMonth): array
    {
        $isSeparated = ($this->year > 2026) || ($this->year == 2026 && $this->month >= 4);
        $entity = $isSeparated ? $this->entity : 'all';
        return \App\Services\JurnalPendapatanService::getMouDiscountForJP($startOfMonth, $endOfMonth, $entity);
    }

    /**
     * Sumber 6 — MoU cancellations (cancel_mou_amount > 0 && tgl_cancel_mou jatuh pada bulan berjalan).
     */
    private function getMouCancellationForJP(string $startOfMonth, string $endOfMonth): array
    {
        $isSeparated = ($this->year > 2026) || ($this->year == 2026 && $this->month >= 4);
        $entity = $isSeparated ? $this->entity : 'all';
        return \App\Services\JurnalPendapatanService::getMouCancellationForJP($startOfMonth, $endOfMonth, $entity);
    }


    // ──────────────────────────────────────────────────────────────────────────
    // Data untuk laba rugi summary (header)
    // ──────────────────────────────────────────────────────────────────────────

    public function getLabaRugiData(): array
    {
        $data = $this->getTableData();
        $labaRugiData   = [];
        $totalPendapatan = 0;
        $totalBeban      = 0;

        foreach ($data as $row) {
            $totalDebit  = $row->neraca_awal_debit + $row->kas_besar_debit +
                $row->kas_kecil_debit + $row->bank_debit + $row->bmt_debit +
                $row->jurnal_pendapatan_debit + $row->jurnal_umum_debit;

            $totalKredit = $row->neraca_awal_kredit + $row->kas_besar_kredit +
                $row->kas_kecil_kredit + $row->bank_kredit + $row->bmt_kredit +
                $row->jurnal_pendapatan_kredit + $row->jurnal_umum_kredit;

            $selisihSebelumAJE = $totalDebit - $totalKredit;
            $selisihSetelahAJE = $selisihSebelumAJE + ($row->aje_debit - $row->aje_kredit);

            if (in_array($row->group_coa_id, self::LABA_RUGI_GROUP_IDS, true)) {
                $amount = $selisihSetelahAJE;
                if (in_array($row->group_coa_id, self::LABA_RUGI_PENDAPATAN_GROUP_IDS, true)) {
                    $totalPendapatan += $amount;
                    $category = 'Pendapatan';
                } else {
                    $totalBeban += $amount;
                    $category = 'Beban';
                }
                $labaRugiData[] = [
                    'code'     => $row->code,
                    'name'     => $row->name,
                    'category' => $category,
                    'amount'   => abs($amount),
                    'is_debit' => $amount > 0,
                ];
            }
        }

        return [
            'items'          => $labaRugiData,
            'totalPendapatan' => abs($totalPendapatan),
            'totalBeban'      => abs($totalBeban),
            'labaRugiBersih'  => abs($totalPendapatan) - abs($totalBeban),
        ];
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Query utama
    // ──────────────────────────────────────────────────────────────────────────

    public function getTableData()
    {
        $data = $this->getTableQuery()->get();
        if ($this->entity === 'pt') {
            foreach ($data as $item) {
                if ($item->code === 'AO-303') {
                    $item->name = 'Saldo Laba Ditahan';
                }
            }
        }
        return $data;
    }

    protected function getTableQuery(): Builder
    {
        $startOfPreviousMonth = Carbon::create($this->year, $this->month, 1)->subMonth()->startOfMonth();
        $endOfPreviousMonth   = Carbon::create($this->year, $this->month, 1)->subMonth()->endOfMonth();
        $startOfCurrentMonth  = Carbon::create($this->year, $this->month, 1)->startOfMonth();
        $endOfCurrentMonth    = Carbon::create($this->year, $this->month, 1)->endOfMonth();

        $jpDebits = [];
        $jpKredits = [];

        $coaBelumDiterimaId = self::COA_PENDAPATAN_BELUM_DITERIMA_ID;
        $biayaPph23Id       = 91; // AO-108.1 PPh 23

        // ── Sumber 1: Invoice dibuat (cost_list_invoices) ──
        // JP DEBIT  AO-103.x = piutang per CoA dari Invoice
        // JP KREDIT AO-208.x = per sub-CoA Pendapatan Belum Diterima
        $invoiceJP = $this->getInvoicePiutangForJP($startOfCurrentMonth, $endOfCurrentMonth);
        foreach ($invoiceJP['by_piutang_coa'] as $coaId => $total) {
            $jpDebits[$coaId] = ($jpDebits[$coaId] ?? 0) + $total;
        }
        foreach ($invoiceJP['by_belum_diterima_coa'] as $coaId => $total) {
            $jpKredits[$coaId] = ($jpKredits[$coaId] ?? 0) + $total;
        }

        // ── Sumber 2: cash_reports (CoA AO-103.x di kas/bank) ──
        // JP DEBIT  AO-208.x = penerimaan kas per sub-CoA (pengurang accrual Pendapatan Belum Diterima)
        // JP KREDIT AO-401.x = nilai penerimaan per CoA (pengakuan pendapatan aktual)
        $cashJP = $this->getCashReportPiutangForJP($startOfCurrentMonth, $endOfCurrentMonth);
        foreach ($cashJP['by_pendapatan_coa'] as $coaId => $total) {
            $jpKredits[$coaId] = ($jpKredits[$coaId] ?? 0) + $total;
        }
        foreach ($cashJP['by_belum_diterima_coa'] as $coaId => $total) {
            $jpDebits[$coaId] = ($jpDebits[$coaId] ?? 0) + $total;
        }

        // ── Sumber 3: PPh 23 Invoice PT (Belum Terchecklist) ──
        // JP DEBIT  AO-108.1 = nilai PPh 23
        // JP KREDIT AO-208.8 = nilai PPh 23
        $pph23JP = $this->getInvoicePph23ForJP($startOfCurrentMonth, $endOfCurrentMonth);
        if (($pph23JP['total'] ?? 0) > 0) {
            $jpDebits[91]   = ($jpDebits[91] ?? 0) + (float) $pph23JP['total'];
            $jpKredits[220] = ($jpKredits[220] ?? 0) + (float) $pph23JP['total'];
        }

        // ── Sumber 4: PPh 23 Checklist (Sudah Terchecklist) ──
        // JP DEBIT  AO-208.8 = nilai PPh 23 Checklist
        // JP KREDIT AO-108.1 = nilai PPh 23 Checklist
        $pphCheckedJP = $this->getInvoicePphCheckedForJP($startOfCurrentMonth, $endOfCurrentMonth);
        if (($pphCheckedJP['total'] ?? 0) > 0) {
            $jpDebits[220] = ($jpDebits[220] ?? 0) + (float) $pphCheckedJP['total'];
            $jpKredits[91] = ($jpKredits[91] ?? 0) + (float) $pphCheckedJP['total'];
        }

        // ── Sumber 5: Diskon dari MoU ──
        $mouDiscountJP = $this->getMouDiscountForJP($startOfCurrentMonth, $endOfCurrentMonth);
        foreach ($mouDiscountJP['debits'] as $coaId => $total) {
            $jpDebits[$coaId] = ($jpDebits[$coaId] ?? 0) + $total;
        }
        foreach ($mouDiscountJP['kredits'] as $coaId => $total) {
            $jpKredits[$coaId] = ($jpKredits[$coaId] ?? 0) + $total;
        }

        // ── Sumber 6: Cancel dari MoU ──
        $mouCancelJP = $this->getMouCancellationForJP($startOfCurrentMonth, $endOfCurrentMonth);
        foreach ($mouCancelJP['debits'] as $coaId => $total) {
            $jpDebits[$coaId] = ($jpDebits[$coaId] ?? 0) + $total;
        }
        foreach ($mouCancelJP['kredits'] as $coaId => $total) {
            $jpKredits[$coaId] = ($jpKredits[$coaId] ?? 0) + $total;
        }

        // Build CASE expression untuk DEBIT Jurnal Pendapatan:
        $debitCases = "CASE coa.id";
        if (empty($jpDebits)) {
            $debitCases .= " WHEN 0 THEN 0";
        } else {
            foreach ($jpDebits as $coaId => $total) {
                $debitCases .= " WHEN {$coaId} THEN {$total}";
            }
        }
        $debitCases .= ' ELSE 0 END';

        // Build CASE expression untuk KREDIT Jurnal Pendapatan:
        $kreditCases = "CASE coa.id";
        if (empty($jpKredits)) {
            $kreditCases .= " WHEN 0 THEN 0";
        } else {
            foreach ($jpKredits as $coaId => $total) {
                $kreditCases .= " WHEN {$coaId} THEN {$total}";
            }
        }
        $kreditCases .= ' ELSE 0 END';

        $isSeparated = ($this->year > 2026) || ($this->year == 2026 && $this->month >= 4);
        $targetEnt = strtoupper($this->entity);

        if ($isSeparated && $this->entity === 'pt') {
            $bankCashReferenceIds = [1, 4]; // BCA PT, BCA 436
        } elseif ($isSeparated && $this->entity === 'kkp') {
            $bankCashReferenceIds = [2]; // BCA 425
        } else {
            if ($this->year == 2026 && $this->month < 4) {
                // Sebelum cut-off April 2026: BCA 140 (3) masih aktif & ada transaksi, Mandiri (5) sudah diexclude
                $bankCashReferenceIds = [1, 2, 3, 4];
            } elseif ($this->year < 2026) {
                $bankCashReferenceIds = [1, 2, 3, 4, 5];
            } else {
                // Mulai April 2026 konsolidasi: BCA 140 (3) dan Mandiri (5) sudah non-aktif
                $bankCashReferenceIds = [1, 2, 4]; // BCA PT, BCA 425, BCA 436
            }
        }
        $bankIdsString = implode(',', $bankCashReferenceIds);
        $mandiriIncluded = in_array(5, $bankCashReferenceIds);
        $mandiriKreditSql = $mandiriIncluded
            ? "(SELECT COALESCE(SUM(credit_amount),0) FROM cash_reports WHERE cash_reference_id=5 AND transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}' AND deleted_at IS NULL)"
            : "0";
        $mandiriDebitSql = $mandiriIncluded
            ? "(SELECT COALESCE(SUM(debit_amount),0) FROM cash_reports WHERE cash_reference_id=5 AND transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}' AND deleted_at IS NULL)"
            : "0";

        if ($isSeparated && $this->entity === 'pt') {
            $bmtCashReferenceIds = [11]; // BMT TUMANG
        } elseif ($isSeparated && $this->entity === 'kkp') {
            $bmtCashReferenceIds = [12]; // BMT MM
        } else {
            $bmtCashReferenceIds = $isSeparated ? [11, 12] : [];
        }
        $bmtIdsString = !empty($bmtCashReferenceIds) ? implode(',', $bmtCashReferenceIds) : '0';
        $bmtTumangIncluded = in_array(11, $bmtCashReferenceIds);
        $bmtTumangKreditSql = $bmtTumangIncluded
            ? "(SELECT COALESCE(SUM(credit_amount),0) FROM cash_reports WHERE cash_reference_id=11 AND transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}' AND deleted_at IS NULL)"
            : "0";
        $bmtTumangDebitSql = $bmtTumangIncluded
            ? "(SELECT COALESCE(SUM(debit_amount),0) FROM cash_reports WHERE cash_reference_id=11 AND transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}' AND deleted_at IS NULL)"
            : "0";
        $bmtMmIncluded = in_array(12, $bmtCashReferenceIds);
        $bmtMmKreditSql = $bmtMmIncluded
            ? "(SELECT COALESCE(SUM(credit_amount),0) FROM cash_reports WHERE cash_reference_id=12 AND transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}' AND deleted_at IS NULL)"
            : "0";
        $bmtMmDebitSql = $bmtMmIncluded
            ? "(SELECT COALESCE(SUM(debit_amount),0) FROM cash_reports WHERE cash_reference_id=12 AND transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}' AND deleted_at IS NULL)"
            : "0";

        $query = Coa::query()
            ->select([
                'coa.id',
                'coa.code',
                $this->entity === 'pt'
                    ? DB::raw("CASE WHEN coa.code = 'AO-303' THEN 'Saldo Laba Ditahan' ELSE coa.name END as name")
                    : 'coa.name',
                'coa.type',
                'coa.group_coa_id',
                DB::raw('COALESCE(journal_data.neraca_awal_debit, 0) as neraca_awal_debit'),
                DB::raw('COALESCE(journal_data.neraca_awal_kredit, 0) as neraca_awal_kredit'),
                DB::raw('COALESCE(kas_besar_data.kas_besar_debit, 0) as kas_besar_debit'),
                DB::raw('COALESCE(kas_besar_data.kas_besar_kredit, 0) as kas_besar_kredit'),
                DB::raw('COALESCE(kas_kecil_data.kas_kecil_debit, 0) as kas_kecil_debit'),
                DB::raw('COALESCE(kas_kecil_data.kas_kecil_kredit, 0) as kas_kecil_kredit'),
                DB::raw('COALESCE(bank_data.bank_debit, 0) as bank_debit'),
                DB::raw('COALESCE(bank_data.bank_kredit, 0) as bank_kredit'),
                DB::raw('COALESCE(bmt_data.bmt_debit, 0) as bmt_debit'),
                DB::raw('COALESCE(bmt_data.bmt_kredit, 0) as bmt_kredit'),
                // Jurnal Pendapatan: dari MoU/Memo/Invoice (bukan journal_book_reports)
                DB::raw("({$debitCases}) as jurnal_pendapatan_debit"),
                DB::raw("({$kreditCases}) as jurnal_pendapatan_kredit"),
                DB::raw('COALESCE(jurnal_umum_data.jurnal_umum_debit, 0) as jurnal_umum_debit'),
                DB::raw('COALESCE(jurnal_umum_data.jurnal_umum_kredit, 0) as jurnal_umum_kredit'),
                DB::raw('COALESCE(aje_data.aje_debit, 0) as aje_debit'),
                DB::raw('COALESCE(aje_data.aje_kredit, 0) as aje_kredit'),
                DB::raw('COALESCE(neraca_awal_bulan_depan.neraca_awal_bulan_depan_debit, 0) as neraca_awal_bulan_depan_debit'),
                DB::raw('COALESCE(neraca_awal_bulan_depan.neraca_awal_bulan_depan_kredit, 0) as neraca_awal_bulan_depan_kredit'),
            ])
            ->leftJoin(
                DB::raw("(
                    SELECT
                        coa_id,
                        SUM(debit_amount) as neraca_awal_debit,
                        SUM(credit_amount) as neraca_awal_kredit
                    FROM journal_book_reports
                    WHERE transaction_date BETWEEN '{$startOfPreviousMonth}' AND '{$endOfPreviousMonth}'
                    AND deleted_at IS NULL
                    AND journal_book_id = 3
                    " . ($isSeparated && in_array($this->entity, ['pt', 'kkp'], true) ? "AND UPPER(kepemilikan) = '{$targetEnt}'" : "") . "
                    GROUP BY coa_id
                ) as journal_data"),
                'coa.id',
                '=',
                'journal_data.coa_id'
            )
            ->leftJoin(
                DB::raw("(
                    SELECT
                        coa_id,
                        debit_amount as kas_besar_kredit,
                        credit_amount as kas_besar_debit
                    FROM (
                        SELECT
                            coa_id,
                            SUM(debit_amount) as debit_amount,
                            SUM(credit_amount) as credit_amount
                        FROM cash_reports
                        WHERE " . ($isSeparated ? ($this->entity === 'pt' ? "cash_reference_id = 10" : ($this->entity === 'kkp' ? "cash_reference_id = 6" : "cash_reference_id IN (6, 10)")) : "cash_reference_id = 6") . "
                        AND transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}'
                        AND deleted_at IS NULL
                        AND coa_id != 76
                        GROUP BY coa_id

                        UNION ALL

                        SELECT
                            76 as coa_id,
                            SUM(credit_amount) as debit_amount,
                            SUM(debit_amount) as credit_amount
                        FROM cash_reports
                        WHERE " . ($isSeparated ? ($this->entity === 'pt' ? "cash_reference_id = 10" : ($this->entity === 'kkp' ? "cash_reference_id = 6" : "cash_reference_id IN (6, 10)")) : "cash_reference_id = 6") . "
                        AND transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}'
                        AND deleted_at IS NULL
                    ) as combined_data
                ) as kas_besar_data"),
                'coa.id',
                '=',
                'kas_besar_data.coa_id'
            )
            ->leftJoin(
                DB::raw("(
                    SELECT
                        coa_id,
                        debit_amount as kas_kecil_debit,
                        credit_amount as kas_kecil_kredit
                    FROM (
                        SELECT
                            coa_id,
                            SUM(credit_amount) as debit_amount,
                            SUM(debit_amount) as credit_amount
                        FROM cash_reports
                        WHERE cash_reference_id IN (" . ($isSeparated && $this->entity === 'pt' ? "9" : ($isSeparated && $this->entity === 'kkp' ? "7" : "7, 9")) . ")
                        AND transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}'
                        AND deleted_at IS NULL
                        AND coa_id != 77
                        GROUP BY coa_id

                        UNION ALL

                        SELECT
                            77 as coa_id,
                            SUM(debit_amount) as debit_amount,
                            SUM(credit_amount) as credit_amount
                        FROM cash_reports
                        WHERE cash_reference_id IN (" . ($isSeparated && $this->entity === 'pt' ? "9" : ($isSeparated && $this->entity === 'kkp' ? "7" : "7, 9")) . ")
                        AND transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}'
                        AND deleted_at IS NULL
                    ) as combined_data
                ) as kas_kecil_data"),
                'coa.id',
                '=',
                'kas_kecil_data.coa_id'
            )
            ->leftJoin(
                DB::raw("(
                    SELECT
                        c.id as coa_id,
                        CASE
                            WHEN c.code = 'AO-1010' THEN (
                                SELECT COALESCE(SUM(debit_amount), 0) FROM cash_reports cr
                                INNER JOIN cash_references cref ON cr.cash_reference_id = cref.id
                                WHERE cref.id IN ({$bankIdsString}) AND cr.deleted_at IS NULL AND cref.deleted_at IS NULL
                                AND cr.coa_id = 162 AND cr.transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}'
                            )
                            WHEN c.code = 'AO-101.2' THEN (
                                SELECT COALESCE(SUM(debit_amount), 0) FROM cash_reports cr
                                INNER JOIN cash_references cref ON cr.cash_reference_id = cref.id
                                WHERE cref.id IN ({$bankIdsString}) AND cr.deleted_at IS NULL AND cref.deleted_at IS NULL
                                AND cr.coa_id IN (78) AND cr.transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}'
                            )
                            WHEN c.code = 'AO-102.1' THEN (SELECT COALESCE(SUM(credit_amount),0) FROM cash_reports WHERE cash_reference_id=1 AND transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}' AND deleted_at IS NULL)
                            WHEN c.code = 'AO-102.2' THEN (SELECT COALESCE(SUM(credit_amount),0) FROM cash_reports WHERE cash_reference_id=3 AND transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}' AND deleted_at IS NULL)
                            WHEN c.code = 'AO-102.3' THEN (SELECT COALESCE(SUM(credit_amount),0) FROM cash_reports WHERE cash_reference_id=2 AND transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}' AND deleted_at IS NULL)
                            WHEN c.code = 'AO-102.4' THEN (SELECT COALESCE(SUM(credit_amount),0) FROM cash_reports WHERE cash_reference_id=4 AND transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}' AND deleted_at IS NULL)
                            WHEN c.code = 'AO-102.5' THEN {$mandiriKreditSql}
                            ELSE (SELECT COALESCE(SUM(debit_amount),0) FROM cash_reports WHERE coa_id=c.id AND cash_reference_id IN ({$bankIdsString}) AND transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}' AND deleted_at IS NULL)
                        END as bank_kredit,
                        CASE
                            WHEN c.code = 'AO-1010' THEN (
                                SELECT COALESCE(SUM(credit_amount), 0) FROM cash_reports cr
                                INNER JOIN cash_references cref ON cr.cash_reference_id = cref.id
                                WHERE cref.id IN ({$bankIdsString}) AND cr.deleted_at IS NULL AND cref.deleted_at IS NULL
                                AND cr.coa_id = 162 AND cr.transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}'
                            )
                            WHEN c.code = 'AO-101.2' THEN (
                                SELECT COALESCE(SUM(credit_amount), 0) FROM cash_reports cr
                                INNER JOIN cash_references cref ON cr.cash_reference_id = cref.id
                                WHERE cref.id IN ({$bankIdsString}) AND cr.deleted_at IS NULL AND cref.deleted_at IS NULL
                                AND cr.coa_id IN (78) AND cr.transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}'
                            )
                            WHEN c.code = 'AO-102.1' THEN (SELECT COALESCE(SUM(debit_amount),0) FROM cash_reports WHERE cash_reference_id=1 AND transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}' AND deleted_at IS NULL)
                            WHEN c.code = 'AO-102.2' THEN (SELECT COALESCE(SUM(debit_amount),0) FROM cash_reports WHERE cash_reference_id=3 AND transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}' AND deleted_at IS NULL)
                            WHEN c.code = 'AO-102.3' THEN (SELECT COALESCE(SUM(debit_amount),0) FROM cash_reports WHERE cash_reference_id=2 AND transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}' AND deleted_at IS NULL)
                            WHEN c.code = 'AO-102.4' THEN (SELECT COALESCE(SUM(debit_amount),0) FROM cash_reports WHERE cash_reference_id=4 AND transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}' AND deleted_at IS NULL)
                            WHEN c.code = 'AO-102.5' THEN {$mandiriDebitSql}
                            ELSE (SELECT COALESCE(SUM(credit_amount),0) FROM cash_reports WHERE coa_id=c.id AND cash_reference_id IN ({$bankIdsString}) AND transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}' AND deleted_at IS NULL)
                        END as bank_debit
                    FROM coa c
                ) as bank_data"),
                'coa.id',
                '=',
                'bank_data.coa_id'
            )
            ->leftJoin(
                DB::raw("(
                    SELECT
                        c.id as coa_id,
                        CASE
                            WHEN c.code = 'AO-102.6' THEN {$bmtTumangKreditSql}
                            WHEN c.code = 'AO-102.7' THEN {$bmtMmKreditSql}
                            ELSE (SELECT COALESCE(SUM(debit_amount),0) FROM cash_reports WHERE coa_id=c.id AND cash_reference_id IN ({$bmtIdsString}) AND transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}' AND deleted_at IS NULL)
                        END as bmt_kredit,
                        CASE
                            WHEN c.code = 'AO-102.6' THEN {$bmtTumangDebitSql}
                            WHEN c.code = 'AO-102.7' THEN {$bmtMmDebitSql}
                            ELSE (SELECT COALESCE(SUM(credit_amount),0) FROM cash_reports WHERE coa_id=c.id AND cash_reference_id IN ({$bmtIdsString}) AND transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}' AND deleted_at IS NULL)
                        END as bmt_debit
                    FROM coa c
                ) as bmt_data"),
                'coa.id',
                '=',
                'bmt_data.coa_id'
            )
            ->leftJoin(
                DB::raw("(
                    SELECT
                        coa_id,
                        SUM(debit_amount) as jurnal_umum_debit,
                        SUM(credit_amount) as jurnal_umum_kredit
                    FROM journal_book_reports
                    WHERE journal_book_id = 1
                    AND transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}'
                    AND deleted_at IS NULL
                    " . ($isSeparated && in_array($this->entity, ['pt', 'kkp'], true) ? "AND UPPER(kepemilikan) = '{$targetEnt}'" : "") . "
                    GROUP BY coa_id
                ) as jurnal_umum_data"),
                'coa.id',
                '=',
                'jurnal_umum_data.coa_id'
            )
            ->leftJoin(
                DB::raw("(
                    SELECT
                        coa_id,
                        SUM(debit_amount) as aje_debit,
                        SUM(credit_amount) as aje_kredit
                    FROM journal_book_reports
                    WHERE journal_book_id = 2
                    AND transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}'
                    AND deleted_at IS NULL
                    " . ($isSeparated && in_array($this->entity, ['pt', 'kkp'], true) ? "AND UPPER(kepemilikan) = '{$targetEnt}'" : "") . "
                    GROUP BY coa_id
                ) as aje_data"),
                'coa.id',
                '=',
                'aje_data.coa_id'
            )
            ->leftJoin(
                DB::raw("(
                    SELECT
                        coa_id,
                        SUM(debit_amount) as neraca_awal_bulan_depan_debit,
                        SUM(credit_amount) as neraca_awal_bulan_depan_kredit
                    FROM journal_book_reports
                    WHERE transaction_date BETWEEN '{$startOfCurrentMonth}' AND '{$endOfCurrentMonth}'
                    AND deleted_at IS NULL
                    AND journal_book_id = 3
                    " . ($isSeparated && in_array($this->entity, ['pt', 'kkp'], true) ? "AND UPPER(kepemilikan) = '{$targetEnt}'" : "") . "
                    GROUP BY coa_id
                ) as neraca_awal_bulan_depan"),
                'coa.id',
                '=',
                'neraca_awal_bulan_depan.coa_id'
            )
            ->where('coa.deleted_at', null)
            ->whereIn('coa.type', ['kkp', 'pt']);

        // Filter CoA Bank per entitas berdasarkan kepemilikan:
        // PT: tampilkan AO-102.1 (BCA PT), AO-102.4 (BCA 436), AO-102.6 (BMT TUMANG)
        //     sembunyikan AO-102.2 (BCA 140), AO-102.3 (BCA 425), AO-102.5 (Mandiri), AO-102.7 (BMT MM)
        // KKP: per April (isSeparated), tampilkan AO-102.3 (BCA 425), AO-102.7 (BMT MM)
        //      sembunyikan AO-102.1, AO-102.2, AO-102.4, AO-102.5, AO-102.6
        if ($this->entity === 'pt') {
            $query->whereNotIn('coa.code', ['AO-102.2', 'AO-102.3', 'AO-102.5', 'AO-102.7']);
        } elseif ($this->entity === 'kkp') {
            if ($isSeparated) {
                $query->whereNotIn('coa.code', ['AO-102.1', 'AO-102.2', 'AO-102.4', 'AO-102.5', 'AO-102.6']);
            } else {
                $query->whereNotIn('coa.code', ['AO-102.1', 'AO-102.4', 'AO-102.6']);
            }
        }

        $query->orderBy('coa.group_coa_id')
            ->orderBy('coa.sort_order');

        return $query;
    }

    public function getBreadcrumbs(): array
    {
        return [
            CashReportResource::getUrl('index') => 'Cash Report',
            'Neraca Lajur',
        ];
    }

    public function getEntityLabel(): string
    {
        return match (strtolower((string) ($this->entity ?? 'all'))) {
            'pt' => 'PT',
            'kkp' => 'KKP',
            default => 'Konsolidasi',
        };
    }

    public function getHeading(): string
    {
        $monthName = [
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
        $m = $monthName[$this->month] ?? $this->month;
        return "Neraca Lajur Bulanan {$this->getEntityLabel()} - {$m} {$this->year}";
    }

    public function getTitle(): string
    {
        $monthName = [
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
        return 'Neraca Lajur Bulanan ' . $this->getEntityLabel() . ' - ' . ($monthName[$this->month] ?? $this->month) . ' ' . $this->year;
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Export Detail Jurnal Pendapatan (MoU / Memo / Invoice)
    // ──────────────────────────────────────────────────────────────────────────

    public function exportDetailJurnalPendapatan()
    {
        ini_set('memory_limit', '1024M');
        set_time_limit(600);

        $startOfMonth = Carbon::create($this->year, $this->month, 1)->startOfMonth();
        $endOfMonth   = Carbon::create($this->year, $this->month, 1)->endOfMonth();

        $monthNames = [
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
        $periodeLabel = $monthNames[$this->month] . ' ' . $this->year;

        $headerStyle = [
            'font'      => ['bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'BDD7EE']],
        ];
        $totalStyle = [
            'font'    => ['bold' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            'fill'    => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FCE4D6']],
        ];
        $numberFmt = '#,##0';

        $spreadsheet = new Spreadsheet();

        // ──────────────────────────────────────────────────────────────────────
        // SHEET 1: RINGKASAN per COA
        // ──────────────────────────────────────────────────────────────────────
        $sheetSum = $spreadsheet->getActiveSheet();
        $sheetSum->setTitle('Ringkasan JP');

        $sheetSum->setCellValue('A1', 'DETAIL JURNAL PENDAPATAN (KONSEP PIUTANG) - ' . strtoupper($periodeLabel));
        $sheetSum->mergeCells('A1:E1');
        $sheetSum->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheetSum->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheetSum->setCellValue('A3', 'Kode COA');
        $sheetSum->setCellValue('B3', 'Nama COA');
        $sheetSum->setCellValue('C3', 'Sumber');
        $sheetSum->setCellValue('D3', 'Nominal');
        $sheetSum->setCellValue('E3', 'JP Debit');
        $sheetSum->setCellValue('F3', 'JP Kredit');
        $sheetSum->mergeCells('A1:F1');
        $sheetSum->getStyle('A3:F3')->applyFromArray($headerStyle);

        $piutangMap        = $this->getPiutangToPendapatanMap();
        $piutangCoaIds     = array_keys($piutangMap);
        $pendapatanCoaIds  = array_values($piutangMap);
        $pendapatanCoaList = DB::table('coa')->whereIn('id', $pendapatanCoaIds)->get()->keyBy('id');
        $piutangCoaList    = DB::table('coa')->whereIn('id', $piutangCoaIds)->get()->keyBy('id');
        $coaBelumDiterima  = DB::table('coa')->where('id', self::COA_PENDAPATAN_BELUM_DITERIMA_ID)->first();

        // ── Bagian 1: Invoice (DR AO-103.x / CR AO-208.x) ──
        $invoiceJP         = $this->getInvoicePiutangForJP($startOfMonth, $endOfMonth);
        $byInvoiceCoa      = $invoiceJP['by_piutang_coa'];
        $byInvoiceBelumCoa = $invoiceJP['by_belum_diterima_coa'];
        $invoiceTotal      = $invoiceJP['total'];

        $sumRow = 4;

        // Label sub-header bagian 1
        $sheetSum->setCellValue('A' . $sumRow, '─── BAGIAN 1: Invoice Dibuat (Pengakuan Piutang) ───');
        $sheetSum->mergeCells('A' . $sumRow . ':F' . $sumRow);
        $sheetSum->getStyle('A' . $sumRow . ':F' . $sumRow)->getFont()->setBold(true)->setItalic(true);
        $sumRow++;

        foreach ($byInvoiceCoa as $coaId => $total) {
            $piutangCoa = $piutangCoaList->get($coaId) ?? DB::table('coa')->where('id', $coaId)->first();
            // DR AO-103.x
            $sheetSum->setCellValue('A' . $sumRow, $piutangCoa ? $piutangCoa->code : $coaId);
            $sheetSum->setCellValue('B' . $sumRow, $piutangCoa ? $piutangCoa->name : '-');
            $sheetSum->setCellValue('C' . $sumRow, 'Invoice Dibuat');
            $sheetSum->setCellValue('D' . $sumRow, $total ?: '');
            $sheetSum->setCellValue('E' . $sumRow, $total ?: ''); // Debit
            $sheetSum->setCellValue('F' . $sumRow, '');
            $sheetSum->getStyle('D' . $sumRow . ':F' . $sumRow)->getNumberFormat()->setFormatCode($numberFmt);
            $sumRow++;
        }
        // CR AO-208.x per case CoA
        foreach ($byInvoiceBelumCoa as $coaId => $total) {
            $bCoa = DB::table('coa')->where('id', $coaId)->first();
            $sheetSum->setCellValue('A' . $sumRow, $bCoa ? $bCoa->code : 'AO-208');
            $sheetSum->setCellValue('B' . $sumRow, $bCoa ? $bCoa->name : 'Pendapatan Yang Belum Diterima');
            $sheetSum->setCellValue('C' . $sumRow, 'Invoice Dibuat');
            $sheetSum->setCellValue('D' . $sumRow, $total ?: '');
            $sheetSum->setCellValue('E' . $sumRow, '');
            $sheetSum->setCellValue('F' . $sumRow, $total ?: ''); // Kredit
            $sheetSum->getStyle('D' . $sumRow . ':F' . $sumRow)->getNumberFormat()->setFormatCode($numberFmt);
            $sumRow++;
        }

        // ── Bagian 2: Penerimaan Kas (CR AO-401.x / DR AO-208.x) ──
        $cashJP              = $this->getCashReportPiutangForJP($startOfMonth, $endOfMonth);
        $byCashPendapatan    = $cashJP['by_pendapatan_coa'];
        $byCashBelumDiterima = $cashJP['by_belum_diterima_coa'];
        $cashTotal           = $cashJP['total'];

        $sheetSum->setCellValue('A' . $sumRow, '─── BAGIAN 2: Penerimaan Kas (Pengakuan Pendapatan) ───');
        $sheetSum->mergeCells('A' . $sumRow . ':F' . $sumRow);
        $sheetSum->getStyle('A' . $sumRow . ':F' . $sumRow)->getFont()->setBold(true)->setItalic(true);
        $sumRow++;

        foreach ($byCashPendapatan as $coaId => $total) {
            $pendapatanCoa = $pendapatanCoaList->get($coaId) ?? DB::table('coa')->where('id', $coaId)->first();
            // CR AO-401.x
            $sheetSum->setCellValue('A' . $sumRow, $pendapatanCoa ? $pendapatanCoa->code : '-');
            $sheetSum->setCellValue('B' . $sumRow, $pendapatanCoa ? $pendapatanCoa->name : '-');
            $sheetSum->setCellValue('C' . $sumRow, 'Penerimaan Kas');
            $sheetSum->setCellValue('D' . $sumRow, $total ?: '');
            $sheetSum->setCellValue('E' . $sumRow, '');
            $sheetSum->setCellValue('F' . $sumRow, $total ?: ''); // Kredit
            $sheetSum->getStyle('D' . $sumRow . ':F' . $sumRow)->getNumberFormat()->setFormatCode($numberFmt);
            $sumRow++;
        }
        // DR AO-208.x per case CoA
        foreach ($byCashBelumDiterima as $coaId => $total) {
            $bCoa = DB::table('coa')->where('id', $coaId)->first();
            $sheetSum->setCellValue('A' . $sumRow, $bCoa ? $bCoa->code : 'AO-208');
            $sheetSum->setCellValue('B' . $sumRow, $bCoa ? $bCoa->name : 'Pendapatan Yang Belum Diterima');
            $sheetSum->setCellValue('C' . $sumRow, 'Penerimaan Kas');
            $sheetSum->setCellValue('D' . $sumRow, $total ?: '');
            $sheetSum->setCellValue('E' . $sumRow, $total ?: ''); // Debit
            $sheetSum->setCellValue('F' . $sumRow, '');
            $sheetSum->getStyle('D' . $sumRow . ':F' . $sumRow)->getNumberFormat()->setFormatCode($numberFmt);
            $sumRow++;
        }

        // ── Bagian 3: PPh 23 Invoice PT (Belum Terchecklist) ──
        $pph23JP    = $this->getInvoicePph23ForJP($startOfMonth, $endOfMonth);
        $pph23Total = $pph23JP['total'] ?? 0;

        $sheetSum->setCellValue('A' . $sumRow, '─── BAGIAN 3: PPh 23 Invoice PT (Belum Terchecklist) ───');
        $sheetSum->mergeCells('A' . $sumRow . ':F' . $sumRow);
        $sheetSum->getStyle('A' . $sumRow . ':F' . $sumRow)->getFont()->setBold(true)->setItalic(true);
        $sumRow++;

        if ($pph23Total > 0) {
            $coa108 = DB::table('coa')->where('id', 91)->first();
            $coa208_8 = DB::table('coa')->where('id', 220)->first();

            // DR AO-108.1 PPh 23
            $sheetSum->setCellValue('A' . $sumRow, $coa108 ? $coa108->code : 'AO-108.1');
            $sheetSum->setCellValue('B' . $sumRow, $coa108 ? $coa108->name : 'PPh 23');
            $sheetSum->setCellValue('C' . $sumRow, 'PPh 23 Invoice PT (Belum Terchecklist)');
            $sheetSum->setCellValue('D' . $sumRow, $pph23Total ?: '');
            $sheetSum->setCellValue('E' . $sumRow, $pph23Total ?: ''); // Debit
            $sheetSum->setCellValue('F' . $sumRow, '');
            $sheetSum->getStyle('D' . $sumRow . ':F' . $sumRow)->getNumberFormat()->setFormatCode($numberFmt);
            $sumRow++;

            // CR AO-208.8 Pendapatan Yang Belum Diterima/Fee PPh 23
            $sheetSum->setCellValue('A' . $sumRow, $coa208_8 ? $coa208_8->code : 'AO-208.8');
            $sheetSum->setCellValue('B' . $sumRow, $coa208_8 ? $coa208_8->name : 'Pendapatan Yang Belum Diterima/Fee PPh 23');
            $sheetSum->setCellValue('C' . $sumRow, 'PPh 23 Invoice PT (Belum Terchecklist)');
            $sheetSum->setCellValue('D' . $sumRow, $pph23Total ?: '');
            $sheetSum->setCellValue('E' . $sumRow, '');
            $sheetSum->setCellValue('F' . $sumRow, $pph23Total ?: ''); // Kredit
            $sheetSum->getStyle('D' . $sumRow . ':F' . $sumRow)->getNumberFormat()->setFormatCode($numberFmt);
            $sumRow++;
        }

        // ── Bagian 4: PPh 23 Checklist (Sudah Terchecklist) ──
        $pphCheckedJP    = $this->getInvoicePphCheckedForJP($startOfMonth, $endOfMonth);
        $pphCheckedTotal = $pphCheckedJP['total'] ?? 0;

        $sheetSum->setCellValue('A' . $sumRow, '─── BAGIAN 4: PPh 23 Checklist (Sudah Terchecklist) ───');
        $sheetSum->mergeCells('A' . $sumRow . ':F' . $sumRow);
        $sheetSum->getStyle('A' . $sumRow . ':F' . $sumRow)->getFont()->setBold(true)->setItalic(true);
        $sumRow++;

        if ($pphCheckedTotal > 0) {
            $coa108 = DB::table('coa')->where('id', 91)->first();
            $coa208_8 = DB::table('coa')->where('id', 220)->first();

            // DR AO-208.8 Pendapatan Yang Belum Diterima/Fee PPh 23
            $sheetSum->setCellValue('A' . $sumRow, $coa208_8 ? $coa208_8->code : 'AO-208.8');
            $sheetSum->setCellValue('B' . $sumRow, $coa208_8 ? $coa208_8->name : 'Pendapatan Yang Belum Diterima/Fee PPh 23');
            $sheetSum->setCellValue('C' . $sumRow, 'PPh 23 Checklist');
            $sheetSum->setCellValue('D' . $sumRow, $pphCheckedTotal ?: '');
            $sheetSum->setCellValue('E' . $sumRow, $pphCheckedTotal ?: ''); // Debit
            $sheetSum->setCellValue('F' . $sumRow, '');
            $sheetSum->getStyle('D' . $sumRow . ':F' . $sumRow)->getNumberFormat()->setFormatCode($numberFmt);
            $sumRow++;

            // CR AO-108.1 PPh 23
            $sheetSum->setCellValue('A' . $sumRow, $coa108 ? $coa108->code : 'AO-108.1');
            $sheetSum->setCellValue('B' . $sumRow, $coa108 ? $coa108->name : 'PPh 23');
            $sheetSum->setCellValue('C' . $sumRow, 'PPh 23 Checklist');
            $sheetSum->setCellValue('D' . $sumRow, $pphCheckedTotal ?: '');
            $sheetSum->setCellValue('E' . $sumRow, '');
            $sheetSum->setCellValue('F' . $sumRow, $pphCheckedTotal ?: ''); // Kredit
            $sheetSum->getStyle('D' . $sumRow . ':F' . $sumRow)->getNumberFormat()->setFormatCode($numberFmt);
            $sumRow++;
        }

        // ── Bagian 5: MoU Discounts (Dinolkan pada konsep piutang berbasis invoice) ──
        $mouDiscountJP = $this->getMouDiscountForJP($startOfMonth, $endOfMonth);
        $discountDebits = $mouDiscountJP['debits'];
        $discountKredits = $mouDiscountJP['kredits'];

        $sheetSum->setCellValue('A' . $sumRow, '─── BAGIAN 5: MoU Discounts (Diskon MoU) - Dinolkan (Piutang Berbasis Invoice) ───');
        $sheetSum->mergeCells('A' . $sumRow . ':F' . $sumRow);
        $sheetSum->getStyle('A' . $sumRow . ':F' . $sumRow)->getFont()->setBold(true)->setItalic(true);
        $sumRow++;

        if (empty($discountDebits) && empty($discountKredits)) {
            $sheetSum->setCellValue('A' . $sumRow, '-');
            $sheetSum->setCellValue('B' . $sumRow, 'Dinolkan (invoice diterbitkan sudah net diskon)');
            $sheetSum->setCellValue('C' . $sumRow, 'MoU Discount');
            $sheetSum->setCellValue('D' . $sumRow, 0);
            $sheetSum->setCellValue('E' . $sumRow, 0);
            $sheetSum->setCellValue('F' . $sumRow, 0);
            $sheetSum->getStyle('D' . $sumRow . ':F' . $sumRow)->getNumberFormat()->setFormatCode($numberFmt);
            $sumRow++;
        }

        $discountTotalDebits = 0;
        foreach ($discountDebits as $coaId => $total) {
            $coaRecord = DB::table('coa')->where('id', $coaId)->first();
            $sheetSum->setCellValue('A' . $sumRow, $coaRecord ? $coaRecord->code : $coaId);
            $sheetSum->setCellValue('B' . $sumRow, $coaRecord ? $coaRecord->name : '-');
            $sheetSum->setCellValue('C' . $sumRow, 'MoU Discount');
            $sheetSum->setCellValue('D' . $sumRow, $total ?: '');
            $sheetSum->setCellValue('E' . $sumRow, $total ?: ''); // Debit
            $sheetSum->setCellValue('F' . $sumRow, '');
            $sheetSum->getStyle('D' . $sumRow . ':F' . $sumRow)->getNumberFormat()->setFormatCode($numberFmt);
            $discountTotalDebits += $total;
            $sumRow++;
        }

        $discountTotalKredits = 0;
        foreach ($discountKredits as $coaId => $total) {
            $coaRecord = DB::table('coa')->where('id', $coaId)->first();
            $sheetSum->setCellValue('A' . $sumRow, $coaRecord ? $coaRecord->code : $coaId);
            $sheetSum->setCellValue('B' . $sumRow, $coaRecord ? $coaRecord->name : '-');
            $sheetSum->setCellValue('C' . $sumRow, 'MoU Discount');
            $sheetSum->setCellValue('D' . $sumRow, $total ?: '');
            $sheetSum->setCellValue('E' . $sumRow, '');
            $sheetSum->setCellValue('F' . $sumRow, $total ?: ''); // Kredit
            $sheetSum->getStyle('D' . $sumRow . ':F' . $sumRow)->getNumberFormat()->setFormatCode($numberFmt);
            $discountTotalKredits += $total;
            $sumRow++;
        }

        // ── Bagian 6: MoU Cancellations (DR AO-208 / CR AO-103.x) ──
        $mouCancelJP = $this->getMouCancellationForJP($startOfMonth, $endOfMonth);
        $cancelDebits = $mouCancelJP['debits'];
        $cancelKredits = $mouCancelJP['kredits'];

        $sheetSum->setCellValue('A' . $sumRow, '─── BAGIAN 6: MoU Cancellations (Pembatalan MoU) ───');
        $sheetSum->mergeCells('A' . $sumRow . ':F' . $sumRow);
        $sheetSum->getStyle('A' . $sumRow . ':F' . $sumRow)->getFont()->setBold(true)->setItalic(true);
        $sumRow++;

        $cancelTotalDebits = 0;
        foreach ($cancelDebits as $coaId => $total) {
            $coaRecord = DB::table('coa')->where('id', $coaId)->first();
            $sheetSum->setCellValue('A' . $sumRow, $coaRecord ? $coaRecord->code : $coaId);
            $sheetSum->setCellValue('B' . $sumRow, $coaRecord ? $coaRecord->name : '-');
            $sheetSum->setCellValue('C' . $sumRow, 'MoU Cancellation');
            $sheetSum->setCellValue('D' . $sumRow, $total ?: '');
            $sheetSum->setCellValue('E' . $sumRow, $total ?: ''); // Debit
            $sheetSum->setCellValue('F' . $sumRow, '');
            $sheetSum->getStyle('D' . $sumRow . ':F' . $sumRow)->getNumberFormat()->setFormatCode($numberFmt);
            $cancelTotalDebits += $total;
            $sumRow++;
        }

        $cancelTotalKredits = 0;
        foreach ($cancelKredits as $coaId => $total) {
            $coaRecord = DB::table('coa')->where('id', $coaId)->first();
            $sheetSum->setCellValue('A' . $sumRow, $coaRecord ? $coaRecord->code : $coaId);
            $sheetSum->setCellValue('B' . $sumRow, $coaRecord ? $coaRecord->name : '-');
            $sheetSum->setCellValue('C' . $sumRow, 'MoU Cancellation');
            $sheetSum->setCellValue('D' . $sumRow, $total ?: '');
            $sheetSum->setCellValue('E' . $sumRow, '');
            $sheetSum->setCellValue('F' . $sumRow, $total ?: ''); // Kredit
            $sheetSum->getStyle('D' . $sumRow . ':F' . $sumRow)->getNumberFormat()->setFormatCode($numberFmt);
            $cancelTotalKredits += $total;
            $sumRow++;
        }

        // Baris Grand Total
        $jpDebitTotal  = $invoiceTotal + $cashTotal + $pph23Total + $pphCheckedTotal + $discountTotalDebits + $cancelTotalDebits;
        $jpKreditTotal = $invoiceTotal + $cashTotal + $pph23Total + $pphCheckedTotal + $discountTotalKredits + $cancelTotalKredits;
        $sheetSum->setCellValue('A' . $sumRow, 'TOTAL');
        $sheetSum->mergeCells('A' . $sumRow . ':C' . $sumRow);
        $sheetSum->setCellValue('D' . $sumRow, '');
        $sheetSum->setCellValue('E' . $sumRow, $jpDebitTotal ?: '');
        $sheetSum->setCellValue('F' . $sumRow, $jpKreditTotal ?: '');
        $sheetSum->getStyle('A' . $sumRow . ':F' . $sumRow)->applyFromArray($totalStyle);
        $sheetSum->getStyle('D' . $sumRow . ':F' . $sumRow)->getNumberFormat()->setFormatCode($numberFmt);

        $sheetSum->getStyle('A3:F' . $sumRow)->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]
        ]);
        foreach (range('A', 'F') as $col) {
            $sheetSum->getColumnDimension($col)->setAutoSize(true);
        }

        // ──────────────────────────────────────────────────────────────────────
        // SHEET 2: DETAIL INVOICE PIUTANG
        // ──────────────────────────────────────────────────────────────────────
        $sheetInv = $spreadsheet->createSheet();
        $sheetInv->setTitle('Detail Invoice Piutang');

        $sheetInv->setCellValue('A1', 'DETAIL INVOICE (PENGAKUAN PIUTANG) - ' . strtoupper($periodeLabel));
        $sheetInv->mergeCells('A1:G1');
        $sheetInv->getStyle('A1')->getFont()->setBold(true)->setSize(12);
        $sheetInv->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $inv_headers = [
            'A3' => 'No Invoice',
            'B3' => 'Tanggal Invoice',
            'C3' => 'Nama Klien',
            'D3' => 'Deskripsi',
            'E3' => 'Nilai Invoice',
            'F3' => 'Kode CoA Piutang',
            'G3' => 'Nama CoA Piutang',
        ];
        foreach ($inv_headers as $cell => $label) {
            $sheetInv->setCellValue($cell, $label);
        }
        $sheetInv->getStyle('A3:G3')->applyFromArray($headerStyle);

        $invoiceDetailRows = DB::table('invoices as inv')
            ->join('cost_list_invoices as cli', 'cli.invoice_id', '=', 'inv.id')
            ->leftJoin('mous as m', 'm.id', '=', 'inv.mou_id')
            ->leftJoin('clients as c_inv', 'c_inv.id', '=', 'inv.client_id')
            ->leftJoin('clients as c_mou', 'c_mou.id', '=', 'm.client_id')
            ->whereNull('inv.deleted_at')
            ->whereNull('cli.deleted_at')
            ->whereNull('inv.memo_id')
            ->whereBetween('inv.invoice_date', [$startOfMonth, $endOfMonth])
            ->selectRaw('
                inv.invoice_number,
                inv.invoice_date,
                inv.client_id,
                inv.mou_id,
                cli.description,
                cli.amount,
                cli.coa_id,
                c_inv.company_name as client_name_inv,
                c_mou.company_name as client_name_mou
            ')
            ->orderBy('inv.invoice_date')
            ->get();

        $invRow          = 4;
        $invGrand        = 0;
        $revToPiutangMap = $this->getRevenueToPiutangMap();

        foreach ($invoiceDetailRows as $item) {
            $cName = $item->client_name_inv ?: ($item->client_name_mou ?: '-');

            $mappedCoaId = $item->coa_id;
            if (isset($revToPiutangMap[$mappedCoaId])) {
                $mappedCoaId = $revToPiutangMap[$mappedCoaId];
            } elseif (!isset($piutangMap[$mappedCoaId])) {
                continue;
            }

            $piutangCoa = $piutangCoaList->get($mappedCoaId) ?? DB::table('coa')->where('id', $mappedCoaId)->first();

            $sheetInv->setCellValue('A' . $invRow, $item->invoice_number);
            $sheetInv->setCellValue('B' . $invRow, $item->invoice_date);
            $sheetInv->setCellValue('C' . $invRow, $cName);
            $sheetInv->setCellValue('D' . $invRow, $item->description);
            $sheetInv->setCellValue('E' . $invRow, $item->amount ?: '');
            $sheetInv->setCellValue('F' . $invRow, $piutangCoa ? $piutangCoa->code : $mappedCoaId);
            $sheetInv->setCellValue('G' . $invRow, $piutangCoa ? $piutangCoa->name : '-');

            $sheetInv->getStyle('E' . $invRow)->getNumberFormat()->setFormatCode($numberFmt);
            $invGrand += $item->amount;
            $invRow++;
        }

        $sheetInv->setCellValue('D' . $invRow, 'TOTAL');
        $sheetInv->setCellValue('E' . $invRow, $invGrand);
        $sheetInv->getStyle('A' . $invRow . ':G' . $invRow)->applyFromArray($totalStyle);
        $sheetInv->getStyle('E' . $invRow)->getNumberFormat()->setFormatCode($numberFmt);
        $sheetInv->getStyle('A3:G' . $invRow)->applyFromArray(['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]]);

        foreach (range('A', 'G') as $col) {
            $sheetInv->getColumnDimension($col)->setAutoSize(true);
        }

        // ──────────────────────────────────────────────────────────────────────
        // SHEET 3: DETAIL TRANSAKSI PIUTANG DI KAS/BANK
        // ──────────────────────────────────────────────────────────────────────
        $sheetDetail = $spreadsheet->createSheet();
        $sheetDetail->setTitle('Detail Piutang Kas Bank');

        $sheetDetail->setCellValue('A1', 'DETAIL PIUTANG (AO-103.x) DI KAS/BANK - ' . strtoupper($periodeLabel));
        $sheetDetail->mergeCells('A1:I1');
        $sheetDetail->getStyle('A1')->getFont()->setBold(true)->setSize(12);
        $sheetDetail->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $detail_headers = [
            'A3' => 'Tgl Transaksi',
            'B3' => 'Referensi Kas',
            'C3' => 'Kode COA Piutang',
            'D3' => 'Nama COA Piutang',
            'E3' => 'Kode COA Pendapatan',
            'F3' => 'Nama COA Pendapatan',
            'G3' => 'Debit',
            'H3' => 'Kredit',
            'I3' => 'Keterangan',
        ];
        foreach ($detail_headers as $cell => $label) {
            $sheetDetail->setCellValue($cell, $label);
        }
        $sheetDetail->getStyle('A3:I3')->applyFromArray($headerStyle);

        $isSeparated = ($this->year > 2026) || ($this->year == 2026 && $this->month >= 4);
        if ($isSeparated && $this->entity === 'pt') {
            $detailCashReferenceIds = [1, 4, 9, 10, 11];
        } elseif ($isSeparated && $this->entity === 'kkp') {
            $detailCashReferenceIds = [2, 6, 7, 12];
        } else {
            if ($this->year == 2026 && $this->month < 4) {
                $detailCashReferenceIds = [1, 2, 3, 4, 6, 7, 9];
            } elseif ($this->year < 2026) {
                $detailCashReferenceIds = [1, 2, 3, 4, 5, 6, 7, 9];
            } else {
                $detailCashReferenceIds = [1, 2, 4, 6, 7, 9, 10, 11, 12];
            }
        }

        $detailRows = DB::table('cash_reports as cr')
            ->join('coa as c_piutang', 'c_piutang.id', '=', 'cr.coa_id')
            ->join('cash_references as cref', 'cref.id', '=', 'cr.cash_reference_id')
            ->whereNull('cr.deleted_at')
            ->whereIn('cr.coa_id', $piutangCoaIds)
            ->whereIn('cr.cash_reference_id', $detailCashReferenceIds)
            ->whereBetween('cr.transaction_date', [$startOfMonth, $endOfMonth])
            ->orderBy('cr.transaction_date')
            ->orderBy('cr.id')
            ->selectRaw('
                cr.transaction_date,
                cref.name as ref_name,
                c_piutang.code as piutang_code,
                c_piutang.name as piutang_name,
                cr.coa_id as piutang_coa_id,
                cr.debit_amount,
                cr.credit_amount,
                cr.description
            ')
            ->get();

        $detailRow   = 4;
        $detailGrand = 0;
        foreach ($detailRows as $dr) {
            $pendapatanCoaId = $piutangMap[$dr->piutang_coa_id] ?? null;
            $pendapatanCoa   = $pendapatanCoaId ? $pendapatanCoaList->get($pendapatanCoaId) : null;

            $sheetDetail->setCellValue('A' . $detailRow, $dr->transaction_date);
            $sheetDetail->setCellValue('B' . $detailRow, $dr->ref_name);
            $sheetDetail->setCellValue('C' . $detailRow, $dr->piutang_code);
            $sheetDetail->setCellValue('D' . $detailRow, $dr->piutang_name);
            $sheetDetail->setCellValue('E' . $detailRow, $pendapatanCoa ? $pendapatanCoa->code : '-');
            $sheetDetail->setCellValue('F' . $detailRow, $pendapatanCoa ? $pendapatanCoa->name : '-');
            $sheetDetail->setCellValue('G' . $detailRow, $dr->debit_amount ?: '');
            $sheetDetail->setCellValue('H' . $detailRow, $dr->credit_amount ?: '');
            $sheetDetail->setCellValue('I' . $detailRow, $dr->description);
            $sheetDetail->getStyle('G' . $detailRow . ':H' . $detailRow)->getNumberFormat()->setFormatCode($numberFmt);
            $detailGrand += $dr->debit_amount;
            $detailRow++;
        }
        $sheetDetail->setCellValue('F' . $detailRow, 'TOTAL');
        $sheetDetail->setCellValue('G' . $detailRow, $detailGrand);
        $sheetDetail->getStyle('A' . $detailRow . ':I' . $detailRow)->applyFromArray($totalStyle);
        $sheetDetail->getStyle('G' . $detailRow)->getNumberFormat()->setFormatCode($numberFmt);
        $sheetDetail->getStyle('A3:I' . $detailRow)->applyFromArray(['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]]);
        foreach (range('A', 'I') as $col) {
            $sheetDetail->getColumnDimension($col)->setAutoSize(true);
        }

        // ──────────────────────────────────────────────────────────────────────
        // SHEET 3: DETAIL PPh23 INVOICE
        // ──────────────────────────────────────────────────────────────────────
        $sheetPph = $spreadsheet->createSheet();
        $sheetPph->setTitle('Detail PPh23 Invoice');

        $sheetPph->setCellValue('A1', 'DETAIL PPh23 INVOICE - ' . strtoupper($periodeLabel));
        $sheetPph->mergeCells('A1:G1');
        $sheetPph->getStyle('A1')->getFont()->setBold(true)->setSize(12);
        $sheetPph->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $pph_headers = [
            'A3' => 'No Invoice',
            'B3' => 'Tanggal Invoice',
            'C3' => 'Nama Klien',
            'D3' => 'Deskripsi',
            'E3' => 'Nilai Invoice',
            'F3' => 'Nominal PPh23',
            'G3' => 'CoA Terpetakan',
        ];
        foreach ($pph_headers as $cell => $label) {
            $sheetPph->setCellValue($cell, $label);
        }
        $sheetPph->getStyle('A3:G3')->applyFromArray($headerStyle);

        // Fetch invoice items with their mapped CoA
        $invoiceItems = DB::table('invoices as inv')
            ->join('cost_list_invoices as cli', 'cli.invoice_id', '=', 'inv.id')
            ->leftJoin('mous as m', 'm.id', '=', 'inv.mou_id')
            ->leftJoin('clients as c_inv', 'c_inv.id', '=', 'inv.client_id')
            ->leftJoin('clients as c_mou', 'c_mou.id', '=', 'm.client_id')
            ->leftJoin('memos as mem', 'mem.id', '=', 'inv.memo_id')
            ->whereNull('inv.deleted_at')
            ->whereNull('cli.deleted_at')
            ->where('inv.is_include_pph23', true)
            ->where('inv.invoice_type', 'pt')
            ->whereBetween('inv.invoice_date', [$startOfMonth, $endOfMonth])
            ->selectRaw('
                inv.invoice_number,
                inv.invoice_date,
                inv.client_id,
                inv.mou_id,
                inv.memo_id,
                cli.description,
                cli.amount,
                cli.coa_id,
                c_inv.company_name as client_name_inv,
                c_mou.company_name as client_name_mou,
                mem.nama_klien as memo_nama,
                mem.instansi_klien as memo_instansi
            ')
            ->orderBy('inv.invoice_date')
            ->get();

        $pphRow = 4;
        $pphGrand = 0;

        $revenueToPiutangMap = [
            181 => 180, // Fee Piutang Lama
            119 => 188, // Fee Bulanan
            120 => 182, // Fee SPT
            121 => 183, // Fee SP2DK
            122 => 184, // Fee Pembetulan
            123 => 185, // Fee Internal
            124 => 186, // Fee Restitusi
            125 => 187, // Fee Pemeriksaan
        ];

        foreach ($invoiceItems as $item) {
            // Determine client name
            $cName = '';
            if ($item->client_name_inv) {
                $cName = $item->client_name_inv;
            } elseif ($item->client_name_mou) {
                $cName = $item->client_name_mou;
            } elseif ($item->memo_nama || $item->memo_instansi) {
                $cName = $item->memo_nama ?? $item->memo_instansi ?? '';
            }

            // Determine coa mapping
            $mappedCoaId = $item->coa_id;
            if (isset($revenueToPiutangMap[$mappedCoaId])) {
                $mappedCoaId = $revenueToPiutangMap[$mappedCoaId];
            }
            if ($mappedCoaId == 188 || $mappedCoaId == 182) {
                $mappedCoaId = 188;
            }

            $coaRecord = $piutangCoaList->get($mappedCoaId) ?? DB::table('coa')->where('id', $mappedCoaId)->first();
            $coaLabel = $coaRecord ? ($coaRecord->code . ' - ' . $coaRecord->name) : $mappedCoaId;

            $pphAmount = ($item->amount / 98) * 2;

            $sheetPph->setCellValue('A' . $pphRow, $item->invoice_number);
            $sheetPph->setCellValue('B' . $pphRow, $item->invoice_date);
            $sheetPph->setCellValue('C' . $pphRow, $cName);
            $sheetPph->setCellValue('D' . $pphRow, $item->description);
            $sheetPph->setCellValue('E' . $pphRow, $item->amount ?: '');
            $sheetPph->setCellValue('F' . $pphRow, $pphAmount ?: '');
            $sheetPph->setCellValue('G' . $pphRow, $coaLabel);

            $sheetPph->getStyle('E' . $pphRow . ':F' . $pphRow)->getNumberFormat()->setFormatCode($numberFmt);
            $pphGrand += $pphAmount;
            $pphRow++;
        }

        $sheetPph->setCellValue('D' . $pphRow, 'TOTAL');
        $sheetPph->setCellValue('F' . $pphRow, $pphGrand);
        $sheetPph->getStyle('A' . $pphRow . ':G' . $pphRow)->applyFromArray($totalStyle);
        $sheetPph->getStyle('F' . $pphRow)->getNumberFormat()->setFormatCode($numberFmt);
        $sheetPph->getStyle('A3:G' . $pphRow)->applyFromArray(['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]]);

        foreach (range('A', 'G') as $col) {
            $sheetPph->getColumnDimension($col)->setAutoSize(true);
        }

        // ──────────────────────────────────────────────────────────────────────
        // SHEET 4: DETAIL PPh23 CHECKLIST
        // ──────────────────────────────────────────────────────────────────────
        $sheetPphChecked = $spreadsheet->createSheet();
        $sheetPphChecked->setTitle('Detail PPh23 Checked');

        $sheetPphChecked->setCellValue('A1', 'DETAIL PPh23 CHECKLIST - ' . strtoupper($periodeLabel));
        $sheetPphChecked->mergeCells('A1:H1');
        $sheetPphChecked->getStyle('A1')->getFont()->setBold(true)->setSize(12);
        $sheetPphChecked->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $pph_checked_headers = [
            'A3' => 'No Invoice',
            'B3' => 'Tanggal Bukti Potong',
            'C3' => 'Nama Klien',
            'D3' => 'Deskripsi',
            'E3' => 'Nilai Invoice',
            'F3' => 'Nominal PPh23',
            'G3' => 'Debit CoA',
            'H3' => 'Kredit CoA',
        ];
        foreach ($pph_checked_headers as $cell => $label) {
            $sheetPphChecked->setCellValue($cell, $label);
        }
        $sheetPphChecked->getStyle('A3:H3')->applyFromArray($headerStyle);

        // Fetch checked invoice items
        $checkedItems = DB::table('invoices as inv')
            ->join('cost_list_invoices as cli', 'cli.invoice_id', '=', 'inv.id')
            ->leftJoin('mous as m', 'm.id', '=', 'inv.mou_id')
            ->leftJoin('clients as c_inv', 'c_inv.id', '=', 'inv.client_id')
            ->leftJoin('clients as c_mou', 'c_mou.id', '=', 'm.client_id')
            ->leftJoin('memos as mem', 'mem.id', '=', 'inv.memo_id')
            ->whereNull('inv.deleted_at')
            ->whereNull('cli.deleted_at')
            ->where('inv.is_pph23_checked', true)
            ->where('inv.invoice_type', 'pt')
            ->whereBetween('inv.tanggal_bukti_potong_pph23', [$startOfMonth, $endOfMonth])
            // Tarik data invoice yang dicocokkan dengan tanggal bukti potong
            ->selectRaw('
                inv.id as invoice_id,
                inv.invoice_number,
                inv.tanggal_bukti_potong_pph23,
                inv.client_id,
                inv.mou_id,
                inv.memo_id,
                inv.nominal_bukti_potong_pph23,
                cli.description,
                cli.amount as item_amount,
                cli.coa_id,
                c_inv.company_name as client_name_inv,
                c_mou.company_name as client_name_mou,
                mem.nama_klien as memo_nama,
                mem.instansi_klien as memo_instansi
            ')
            ->orderBy('inv.tanggal_bukti_potong_pph23')
            ->get();

        $checkedInvoiceTotals = [];
        foreach ($checkedItems as $item) {
            $checkedInvoiceTotals[$item->invoice_id] = ($checkedInvoiceTotals[$item->invoice_id] ?? 0) + $item->item_amount;
        }

        $cRow = 4;
        $cGrand = 0;

        $piutangToPendapatanMap = [
            180 => 181, // AO-103.5  -> AO-411   (Fee Piutang Lama)
            188 => 119, // AO-103.6  -> AO-401   (Fee Bulanan)
            182 => 120, // AO-103.7  -> AO-401.1 (Fee SPT)
            183 => 121, // AO-103.8  -> AO-401.2 (Fee SP2DK)
            184 => 122, // AO-103.9  -> AO-401.3 (Fee Pembetulan)
            185 => 123, // AO-103.10 -> AO-401.4 (Fee Internal)
            186 => 124, // AO-103.11 -> AO-401.5 (Fee Restitusi)
            187 => 125, // AO-103.12 -> AO-401.6 (Fee Pemeriksaan)
        ];

        foreach ($checkedItems as $item) {
            $cName = '';
            if ($item->client_name_inv) {
                $cName = $item->client_name_inv;
            } elseif ($item->client_name_mou) {
                $cName = $item->client_name_mou;
            } elseif ($item->memo_nama || $item->memo_instansi) {
                $cName = $item->memo_nama ?? $item->memo_instansi ?? '';
            }

            $mappedCoaId = $item->coa_id;
            if (isset($revenueToPiutangMap[$mappedCoaId])) {
                $pendapatanCoaId = $mappedCoaId;
                $piutangCoaId = $revenueToPiutangMap[$mappedCoaId];
            } elseif (isset($piutangToPendapatanMap[$mappedCoaId])) {
                $piutangCoaId = $mappedCoaId;
                $pendapatanCoaId = $piutangToPendapatanMap[$mappedCoaId];
            } else {
                $piutangCoaId = $mappedCoaId;
                $pendapatanCoaId = $mappedCoaId;
            }

            if ($piutangCoaId == 188 || $piutangCoaId == 182) {
                $piutangCoaId = 188;
                $pendapatanCoaId = 119;
            }

            $piutangCoaRecord = $piutangCoaList->get($piutangCoaId) ?? DB::table('coa')->where('id', $piutangCoaId)->first();
            $piutangLabel = $piutangCoaRecord ? ($piutangCoaRecord->code . ' - ' . $piutangCoaRecord->name) : $piutangCoaId;

            $pendapatanCoaRecord = DB::table('coa')->where('id', $pendapatanCoaId)->first();
            $pendapatanLabel = $pendapatanCoaRecord ? ($pendapatanCoaRecord->code . ' - ' . $pendapatanCoaRecord->name) : $pendapatanCoaId;

            $invoiceTotal = $checkedInvoiceTotals[$item->invoice_id] ?? 0;
            $pphAmount = ($invoiceTotal > 0) ? ($item->item_amount / $invoiceTotal) * $item->nominal_bukti_potong_pph23 : 0;

            $sheetPphChecked->setCellValue('A' . $cRow, $item->invoice_number);
            $sheetPphChecked->setCellValue('B' . $cRow, $item->tanggal_bukti_potong_pph23);
            $sheetPphChecked->setCellValue('C' . $cRow, $cName);
            $sheetPphChecked->setCellValue('D' . $cRow, $item->description);
            $sheetPphChecked->setCellValue('E' . $cRow, $item->item_amount ?: '');
            $sheetPphChecked->setCellValue('F' . $cRow, $pphAmount ?: '');
            $sheetPphChecked->setCellValue('G' . $cRow, 'AO-208.8 - Pendapatan Yang Belum Diterima/Fee PPh 23');
            $sheetPphChecked->setCellValue('H' . $cRow, 'AO-108.1 - PPh 23');

            $sheetPphChecked->getStyle('E' . $cRow . ':F' . $cRow)->getNumberFormat()->setFormatCode($numberFmt);
            $cGrand += $pphAmount;
            $cRow++;
        }

        $sheetPphChecked->setCellValue('D' . $cRow, 'TOTAL');
        $sheetPphChecked->setCellValue('F' . $cRow, $cGrand);
        $sheetPphChecked->getStyle('A' . $cRow . ':H' . $cRow)->applyFromArray($totalStyle);
        $sheetPphChecked->getStyle('F' . $cRow)->getNumberFormat()->setFormatCode($numberFmt);
        $sheetPphChecked->getStyle('A3:H' . $cRow)->applyFromArray(['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]]);

        foreach (range('A', 'H') as $col) {
            $sheetPphChecked->getColumnDimension($col)->setAutoSize(true);
        }

        // Set active sheet ke ringkasan
        $spreadsheet->setActiveSheetIndex(0);

        $filename = 'detail-jp-piutang-' . strtolower(Carbon::create($this->year, $this->month, 1)->format('F-Y')) . '.xlsx';

        while (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $filename . '"');
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Export Excel (Neraca Lajur)
    // ──────────────────────────────────────────────────────────────────────────

    public function exportToExcel()
    {
        ini_set('memory_limit', '1024M');
        set_time_limit(600);

        $spreadsheet = new Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();

        $sheet->setCellValue('A1', $this->getTitle());
        $sheet->mergeCells('A1:Y1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->setCellValue('A3', 'Kode Akun');
        $headers = [
            'B3' => 'Neraca Awal',
            'D3' => 'Kas Besar',
            'F3' => 'Kas Kecil',
            'H3' => 'Bank',
            'J3' => 'BMT',
            'L3' => 'Jurnal Pendapatan (Piutang)',
            'N3' => 'Jurnal Umum',
            'P3' => 'Neraca Sebelum AJE',
            'R3' => 'AJE',
            'T3' => 'Neraca Setelah AJE',
            'V3' => 'Neraca',
            'X3' => 'Laba Rugi'
        ];
        foreach ($headers as $cell => $label) {
            $sheet->setCellValue($cell, $label);
        }

        $cols = ['B', 'D', 'F', 'H', 'J', 'L', 'N', 'P', 'R', 'T', 'V', 'X'];
        foreach ($cols as $col) {
            $sheet->setCellValue($col . '4', 'Debit');
            $sheet->setCellValue(chr(ord($col) + 1) . '4', 'Kredit');
        }

        $sheet->mergeCells('A3:A4');
        foreach ($cols as $col) {
            $sheet->mergeCells($col . '3:' . chr(ord($col) + 1) . '3');
        }

        $headerStyle = [
            'font'      => ['bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'C3C1C1']],
        ];
        $sheet->getStyle('A3:Y4')->applyFromArray($headerStyle);

        $data = $this->getTableData();
        $row  = 5;

        foreach ($data as $item) {

            $totalDebit  = $item->neraca_awal_debit + $item->kas_besar_debit + $item->kas_kecil_debit +
                $item->bank_debit + $item->bmt_debit + $item->jurnal_pendapatan_debit + $item->jurnal_umum_debit;
            $totalKredit = $item->neraca_awal_kredit + $item->kas_besar_kredit + $item->kas_kecil_kredit +
                $item->bank_kredit + $item->bmt_kredit + $item->jurnal_pendapatan_kredit + $item->jurnal_umum_kredit;

            $selisihSebelumAJE    = $totalDebit - $totalKredit;
            $neracaSebelumAJEDebit  = max(0, $selisihSebelumAJE);
            $neracaSebelumAJEKredit = max(0, -$selisihSebelumAJE);

            $selisihSetelahAJE    = $selisihSebelumAJE + ($item->aje_debit - $item->aje_kredit);
            $neracaSetelahAJEDebit  = max(0, $selisihSetelahAJE);
            $neracaSetelahAJEKredit = max(0, -$selisihSetelahAJE);

            $showInNeraca  = in_array($item->group_coa_id, self::NERACA_GROUP_IDS, true);
            $neracaDebit   = $showInNeraca ? $neracaSetelahAJEDebit : 0;
            $neracaKredit  = $showInNeraca ? $neracaSetelahAJEKredit : 0;

            $showInLabaRugi = in_array($item->group_coa_id, self::LABA_RUGI_GROUP_IDS, true);
            $labaRugiDebit  = $showInLabaRugi ? $neracaSetelahAJEDebit : 0;
            $labaRugiKredit = $showInLabaRugi ? $neracaSetelahAJEKredit : 0;

            $sheet->setCellValue('A' . $row, $item->code . ' ' . $item->name);
            $sheet->setCellValue('B' . $row, $item->neraca_awal_debit);
            $sheet->setCellValue('C' . $row, $item->neraca_awal_kredit);
            $sheet->setCellValue('D' . $row, $item->kas_besar_debit);
            $sheet->setCellValue('E' . $row, $item->kas_besar_kredit);
            $sheet->setCellValue('F' . $row, $item->kas_kecil_debit);
            $sheet->setCellValue('G' . $row, $item->kas_kecil_kredit);
            $sheet->setCellValue('H' . $row, $item->bank_debit);
            $sheet->setCellValue('I' . $row, $item->bank_kredit);
            $sheet->setCellValue('J' . $row, $item->bmt_debit);
            $sheet->setCellValue('K' . $row, $item->bmt_kredit);
            $sheet->setCellValue('L' . $row, $item->jurnal_pendapatan_debit);
            $sheet->setCellValue('M' . $row, $item->jurnal_pendapatan_kredit);
            $sheet->setCellValue('N' . $row, $item->jurnal_umum_debit);
            $sheet->setCellValue('O' . $row, $item->jurnal_umum_kredit);
            $sheet->setCellValue('P' . $row, $neracaSebelumAJEDebit);
            $sheet->setCellValue('Q' . $row, $neracaSebelumAJEKredit);
            $sheet->setCellValue('R' . $row, $item->aje_debit);
            $sheet->setCellValue('S' . $row, $item->aje_kredit);
            $sheet->setCellValue('T' . $row, $neracaSetelahAJEDebit);
            $sheet->setCellValue('U' . $row, $neracaSetelahAJEKredit);
            $sheet->setCellValue('V' . $row, $neracaDebit);
            $sheet->setCellValue('W' . $row, $neracaKredit);
            $sheet->setCellValue('X' . $row, $labaRugiDebit);
            $sheet->setCellValue('Y' . $row, $labaRugiKredit);
            $row++;
        }

        $totalRow = $row;
        $sheet->setCellValue('A' . $totalRow, 'Total');
        $sheet->getStyle('A' . $totalRow . ':Y' . $totalRow)->applyFromArray($headerStyle);
        $columns = range('B', 'Y');
        foreach ($columns as $col) {
            $sheet->setCellValue($col . $totalRow, '=SUM(' . $col . '5:' . $col . ($totalRow - 1) . ')');
        }
        $sheet->getStyle('A5:Y' . ($totalRow - 1))->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);
        $sheet->getStyle('B5:Y' . $totalRow)->getNumberFormat()->setFormatCode('#,##0');

        foreach (range('A', 'Y') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $filename = 'neraca-lajur-piutang-' . strtolower(Carbon::create($this->year, $this->month, 1)->format('F-Y')) . '.xlsx';

        while (ob_get_level()) {
            ob_end_clean();
        }

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $filename . '"');
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }
}
