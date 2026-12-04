<?php

namespace App\Filament\Resources\CashReportResource\Pages;

use App\Filament\Resources\CashReportResource;
use Filament\Resources\Pages\Page;

class GeneralLedger extends Page
{
    // InteractsWithForms is inherited from Page
    // HasForms is inherited from Page

    protected static string $resource = CashReportResource::class;

    protected static string $view = 'filament.resources.cash-report-resource.pages.general-ledger';

    protected static ?string $title = 'Buku Besar';

    public function getEntityLabel(?string $entity = null): string
    {
        return match (strtolower((string) ($entity ?? $this->entity ?? 'all'))) {
            'pt' => 'PT',
            'kkp' => 'KKP',
            default => 'Konsolidasi',
        };
    }

    public function getTitle(): string
    {
        return 'Buku Besar ' . $this->getEntityLabel();
    }

    public function getHeading(): string
    {
        return $this->getTitle();
    }

    #[\Livewire\Attributes\Url]
    public ?string $bulan = null;

    #[\Livewire\Attributes\Url]
    public ?string $tahun = null;

    #[\Livewire\Attributes\Url]
    public ?string $cash_reference_id = null;

    #[\Livewire\Attributes\Url]
    public ?string $coa_id = null;

    #[\Livewire\Attributes\Url]
    public ?string $jurnal = null;

    #[\Livewire\Attributes\Url]
    public ?string $entity = 'all';

    public function mount(): void
    {
        $this->form->fill([
            'bulan'             => $this->bulan ?? (string) now()->month,
            'tahun'             => $this->tahun ?? (string) now()->year,
            'cash_reference_id' => $this->cash_reference_id,
            'coa_id'            => $this->coa_id,
            'jurnal'            => $this->jurnal,
            'entity'            => $this->entity ?? 'all',
        ]);
    }

    public function form(\Filament\Forms\Form $form): \Filament\Forms\Form
    {
        return $form
            ->schema([
                \Filament\Forms\Components\Section::make()
                    ->schema([
                        \Filament\Forms\Components\Select::make('bulan')
                            ->label('Bulan')
                            ->options([
                                '1' => 'Januari',
                                '2' => 'Februari',
                                '3' => 'Maret',
                                '4' => 'April',
                                '5' => 'Mei',
                                '6' => 'Juni',
                                '7' => 'Juli',
                                '8' => 'Agustus',
                                '9' => 'September',
                                '10' => 'Oktober',
                                '11' => 'November',
                                '12' => 'Desember',
                            ])
                            ->default((string) now()->month)
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn ($state) => $this->bulan = $state),
                        \Filament\Forms\Components\Select::make('tahun')
                            ->label('Tahun')
                            ->options(function () {
                                $years = \App\Models\CashReport::selectRaw('YEAR(transaction_date) as year')
                                    ->distinct()
                                    ->pluck('year', 'year')
                                    ->toArray();
                                $currentYear = now()->year;
                                if (!isset($years[$currentYear])) {
                                    $years[$currentYear] = $currentYear;
                                }
                                krsort($years);
                                return $years;
                            })
                            ->default((string) now()->year)
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn ($state) => $this->tahun = $state),
                        \Filament\Forms\Components\Select::make('entity')
                            ->label('Entitas')
                            ->options([
                                'all' => 'Semua (Konsolidasi)',
                                'kkp' => 'KKP',
                                'pt'  => 'PT',
                            ])
                            ->default('all')
                            ->live()
                            ->afterStateUpdated(fn ($state) => $this->entity = $state),
                        \Filament\Forms\Components\Select::make('coa_id')
                            ->label('CoA')
                            ->options(function () {
                                $ent = strtolower($this->entity ?? 'all');
                                $tahun = (int) ($this->tahun ?? now()->year);
                                $bulan = (int) ($this->bulan ?? now()->month);
                                $isSeparated = ($tahun > 2026) || ($tahun == 2026 && $bulan >= 4);

                                $query = \App\Models\Coa::query()
                                    ->whereNull('deleted_at');

                                if ($ent === 'pt') {
                                    $query->whereNotIn('code', ['AO-102.2', 'AO-102.3', 'AO-102.5']);
                                } elseif ($ent === 'kkp') {
                                    if ($isSeparated) {
                                        $query->whereNotIn('code', ['AO-102.1', 'AO-102.2', 'AO-102.4', 'AO-102.5']);
                                    } else {
                                        $query->whereNotIn('code', ['AO-102.1', 'AO-102.4']);
                                    }
                                }

                                return $query->orderBy('code')
                                    ->get()
                                    ->mapWithKeys(function ($coa) use ($ent) {
                                        $name = ($ent === 'pt' && $coa->code === 'AO-303') ? 'Saldo Laba Ditahan' : $coa->name;
                                        return [$coa->id => $coa->code . ' - ' . $name];
                                    });
                            })
                            ->searchable()
                            ->placeholder('Semua CoA')
                            ->live()
                            ->afterStateUpdated(fn ($state) => $this->coa_id = $state),
                        \Filament\Forms\Components\Select::make('jurnal')
                            ->label('Jurnal')
                            ->options([
                                'kas_bank'          => 'Kas & Bank',
                                'jurnal_umum'       => 'Jurnal Umum',
                                'aje'               => 'AJE (Jurnal Penyesuaian)',
                                'jurnal_pendapatan' => 'Jurnal Pendapatan',
                                'neraca_awal'       => 'Neraca Awal',
                            ])
                            ->searchable()
                            ->placeholder('Semua Jurnal')
                            ->live()
                            ->afterStateUpdated(fn ($state) => $this->jurnal = $state),
                        \Filament\Forms\Components\Select::make('cash_reference_id')
                            ->label('Kas / Bank')
                            ->options(\App\Models\CashReference::all()->pluck('name', 'id'))
                            ->searchable()
                            ->placeholder('Semua Kas / Bank')
                            ->live()
                            ->afterStateUpdated(fn ($state) => $this->cash_reference_id = $state),
                    ])
                    ->columns(['sm' => 1, 'md' => 2, 'lg' => 6])
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\Action::make('export')
                ->label('Export Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->modalHeading('Export General Ledger ke Excel')
                ->modalDescription('Pilih filter data yang ingin diexport.')
                ->modalSubmitActionLabel('Download Excel')
                ->form([
                    \Filament\Forms\Components\Select::make('bulan')
                        ->label('Bulan')
                        ->options([
                            '1' => 'Januari',
                            '2' => 'Februari',
                            '3' => 'Maret',
                            '4' => 'April',
                            '5' => 'Mei',
                            '6' => 'Juni',
                            '7' => 'Juli',
                            '8' => 'Agustus',
                            '9' => 'September',
                            '10' => 'Oktober',
                            '11' => 'November',
                            '12' => 'Desember',
                        ])
                        ->required(),
                    \Filament\Forms\Components\Select::make('tahun')
                        ->label('Tahun')
                        ->options(function () {
                            $years = \App\Models\CashReport::selectRaw('YEAR(transaction_date) as year')
                                ->distinct()
                                ->pluck('year', 'year')
                                ->toArray();
                            $currentYear = now()->year;
                            if (!isset($years[$currentYear])) {
                                $years[$currentYear] = $currentYear;
                            }
                            krsort($years);
                            return $years;
                        })
                        ->required(),
                    \Filament\Forms\Components\Select::make('entity')
                        ->label('Entitas')
                        ->options([
                            'all' => 'Semua (Konsolidasi)',
                            'kkp' => 'KKP',
                            'pt'  => 'PT',
                        ])
                        ->default('all'),
                    \Filament\Forms\Components\Select::make('coa_id')
                        ->label('CoA')
                        ->options(function () {
                            $ent = strtolower($this->entity ?? 'all');
                            $tahun = (int) ($this->tahun ?? now()->year);
                            $bulan = (int) ($this->bulan ?? now()->month);
                            $isSeparated = ($tahun > 2026) || ($tahun == 2026 && $bulan >= 4);

                            $query = \App\Models\Coa::query()
                                ->whereNull('deleted_at');

                            if ($ent === 'pt') {
                                $query->whereNotIn('code', ['AO-102.2', 'AO-102.3', 'AO-102.5']);
                            } elseif ($ent === 'kkp') {
                                if ($isSeparated) {
                                    $query->whereNotIn('code', ['AO-102.1', 'AO-102.2', 'AO-102.4', 'AO-102.5']);
                                } else {
                                    $query->whereNotIn('code', ['AO-102.1', 'AO-102.4']);
                                }
                            }

                            return $query->orderBy('code')
                                ->get()
                                ->mapWithKeys(function ($coa) use ($ent) {
                                    $name = ($ent === 'pt' && $coa->code === 'AO-303') ? 'Saldo Laba Ditahan' : $coa->name;
                                    return [$coa->id => $coa->code . ' - ' . $name];
                                });
                        })
                        ->searchable()
                        ->placeholder('Semua CoA'),
                    \Filament\Forms\Components\Select::make('jurnal')
                        ->label('Jurnal')
                        ->options([
                            'kas_bank'          => 'Kas & Bank',
                            'jurnal_umum'       => 'Jurnal Umum',
                            'aje'               => 'AJE (Jurnal Penyesuaian)',
                            'jurnal_pendapatan' => 'Jurnal Pendapatan',
                            'neraca_awal'       => 'Neraca Awal',
                        ])
                        ->searchable()
                        ->placeholder('Semua Jurnal'),
                    \Filament\Forms\Components\Select::make('cash_reference_id')
                        ->label('Kas / Bank')
                        ->options(\App\Models\CashReference::all()->pluck('name', 'id'))
                        ->searchable()
                        ->placeholder('Semua Kas / Bank'),
                ])
                ->fillForm(fn () => [
                    'bulan'             => $this->bulan ?? (string) now()->month,
                    'tahun'             => $this->tahun ?? (string) now()->year,
                    'entity'            => $this->entity ?? 'all',
                    'coa_id'            => $this->coa_id,
                    'jurnal'            => $this->jurnal,
                    'cash_reference_id' => $this->cash_reference_id,
                ])
                ->action(function (array $data) {
                    $groupedTransactions = $this->getReports($data);
                    $coas = \App\Models\Coa::whereIn('id', $groupedTransactions->keys())->get()->keyBy('id');
                    $ent = strtolower($data['entity'] ?? $this->entity ?? 'all');
                    if ($ent === 'pt') {
                        foreach ($coas as $c) {
                            if ($c->code === 'AO-303') {
                                $c->name = 'Saldo Laba Ditahan';
                            }
                        }
                    }

                    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
                    $sheet = $spreadsheet->getActiveSheet();

                    $row = 1;

                    // Title
                    $sheet->setCellValue('A' . $row, 'Buku Besar ' . $this->getEntityLabel($ent));
                    $sheet->mergeCells("A{$row}:F{$row}");
                    $sheet->getStyle('A' . $row)->getFont()->setBold(true)->setSize(14);
                    $row++;

                    // Period & Filters info
                    $bulan = $data['bulan'] ?? $this->bulan ?? now()->month;
                    $tahun = $data['tahun'] ?? $this->tahun ?? now()->year;
                    $startDate = \Carbon\Carbon::createFromDate($tahun, $bulan, 1)->startOfMonth()->format('Y-m-d');
                    $endDate = \Carbon\Carbon::createFromDate($tahun, $bulan, 1)->endOfMonth()->format('Y-m-d');

                    $filterInfo = ["Periode: $startDate - $endDate"];
                    if (!empty($data['coa_id'])) {
                        $filteredCoa = \App\Models\Coa::find($data['coa_id']);
                        if ($filteredCoa) {
                            $filterInfo[] = "CoA: {$filteredCoa->code} - {$filteredCoa->name}";
                        }
                    }
                    if (!empty($data['jurnal'])) {
                        $jurnalLabels = [
                            'kas_bank'          => 'Kas & Bank',
                            'jurnal_umum'       => 'Jurnal Umum',
                            'aje'               => 'AJE (Jurnal Penyesuaian)',
                            'jurnal_pendapatan' => 'Jurnal Pendapatan',
                            'neraca_awal'       => 'Neraca Awal',
                        ];
                        $filterInfo[] = "Jurnal: " . ($jurnalLabels[$data['jurnal']] ?? $data['jurnal']);
                    }
                    if (!empty($data['cash_reference_id'])) {
                        $filteredCashRef = \App\Models\CashReference::find($data['cash_reference_id']);
                        if ($filteredCashRef) {
                            $filterInfo[] = "Kas/Bank: {$filteredCashRef->name}";
                        }
                    }

                    $sheet->setCellValue('A' . $row, implode(' | ', $filterInfo));
                    $sheet->mergeCells("A{$row}:F{$row}");
                    $row += 2;

                    foreach ($groupedTransactions as $coaId => $transactions) {
                        $coa = $coas[$coaId] ?? null;
                        if (!$coa) continue;

                        // CoA Header
                        $sheet->setCellValue('A' . $row, "{$coa->code} - {$coa->name} ({$coa->type})");
                        $sheet->mergeCells("A{$row}:F{$row}");
                        $sheet->getStyle('A' . $row)->getFont()->setBold(true);
                        $sheet->getStyle('A' . $row)->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('EEEEEE');
                        $row++;

                        // Headers
                        $sheet->setCellValue('A' . $row, 'Tanggal');
                        $sheet->setCellValue('B' . $row, 'Deskripsi');
                        $sheet->setCellValue('C' . $row, 'Ref');
                        $sheet->setCellValue('D' . $row, 'Debit');
                        $sheet->setCellValue('E' . $row, 'Credit');
                        $sheet->setCellValue('F' . $row, 'Balance');
                        $sheet->getStyle("A{$row}:F{$row}")->getFont()->setBold(true);
                        $row++;

                        $balance = 0;
                        $totalDebit = 0;
                        $totalCredit = 0;

                        foreach ($transactions as $transaction) {
                            $debit = $transaction->display_debit ?? 0;
                            $credit = $transaction->display_credit ?? 0;
                            $balance += ($debit - $credit);
                            $totalDebit += $debit;
                            $totalCredit += $credit;

                            $sheet->setCellValue('A' . $row, \Carbon\Carbon::parse($transaction->transaction_date)->format('d/m/Y'));
                            $sheet->setCellValue('B' . $row, $transaction->description);
                            $sheet->setCellValue('C' . $row, $transaction->source ?? '-');
                            $sheet->setCellValue('D' . $row, $debit);
                            $sheet->setCellValue('E' . $row, $credit);
                            $sheet->setCellValue('F' . $row, $balance);
                            $row++;
                        }

                        // Footer Total
                        $sheet->setCellValue('A' . $row, 'Total');
                        $sheet->mergeCells("A{$row}:C{$row}");
                        $sheet->setCellValue('D' . $row, $totalDebit);
                        $sheet->setCellValue('E' . $row, $totalCredit);
                        $sheet->setCellValue('F' . $row, $balance);
                        $sheet->getStyle("A{$row}:F{$row}")->getFont()->setBold(true);

                        $row += 2; // Space between CoAs
                    }

                    // Auto Size Columns
                    foreach (range('A', 'F') as $col) {
                        $sheet->getColumnDimension($col)->setAutoSize(true);
                    }

                    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);

                    return response()->streamDownload(function () use ($writer) {
                        $writer->save('php://output');
                    }, 'GeneralLedger_' . now()->format('Ymd_His') . '.xlsx');
                }),
        ];
    }

    public function getReports(?array $filters = null)
    {
        $bulan  = $filters['bulan'] ?? $this->bulan ?? now()->month;
        $tahun  = $filters['tahun'] ?? $this->tahun ?? now()->year;
        $entity = strtolower($filters['entity'] ?? $this->entity ?? 'all');
        $isSeparated = ($tahun > 2026) || ($tahun == 2026 && $bulan >= 4);

        $startDate = \Carbon\Carbon::createFromDate($tahun, $bulan, 1)->startOfMonth()->format('Y-m-d');
        $endDate   = \Carbon\Carbon::createFromDate($tahun, $bulan, 1)->endOfMonth()->format('Y-m-d');

        $cashReferenceId = $filters !== null ? ($filters['cash_reference_id'] ?? null) : $this->cash_reference_id;
        $coaId           = $filters !== null ? ($filters['coa_id'] ?? null) : $this->coa_id;
        $jurnal          = $filters !== null ? ($filters['jurnal'] ?? null) : $this->jurnal;

        $cashTransactions       = collect();
        $journalTransactions    = collect();
        $neracaAwalTransactions = collect();
        $dynamicJPActions       = collect();

        // ── 1. Cash Reports (Kas Besar, Kas Kecil, Bank) ────────────────────
        if (!$jurnal || $jurnal === 'kas_bank') {
            $cashQuery = \App\Models\CashReport::query()
                ->select('cash_reports.*')
                ->join('coa', 'cash_reports.coa_id', '=', 'coa.id')
                ->with(['coa', 'cashReference'])
                ->whereBetween('cash_reports.transaction_date', [$startDate, $endDate]);

            if ($cashReferenceId) {
                $cashQuery->where('cash_reports.cash_reference_id', $cashReferenceId);
            } else {
                if ($isSeparated && $entity === 'pt') {
                    $cashQuery->whereIn('cash_reports.cash_reference_id', [1, 4, 9, 10]);
                } elseif ($isSeparated && $entity === 'kkp') {
                    $cashQuery->whereIn('cash_reports.cash_reference_id', [2, 6, 7]);
                } else {
                    if ($tahun == 2026 && $bulan < 4) {
                        $cashQuery->whereIn('cash_reports.cash_reference_id', [1, 2, 3, 4, 6, 7, 9]);
                    } elseif ($tahun >= 2026) {
                        $cashQuery->whereIn('cash_reports.cash_reference_id', [1, 2, 4, 6, 7, 9, 10]);
                    }
                }
            }

            if ($coaId) {
                $cashQuery->where('cash_reports.coa_id', $coaId);
            }

            $cashTransactions = $cashQuery
                ->orderBy('coa.sort_order')
                ->orderBy('cash_reports.transaction_date')
                ->get()
                ->map(function ($t) {
                    $t->source = $t->cashReference->name ?? '-';
                    // Tukar tampilan: nominal debit di DB → tampil di kolom Kredit, dan sebaliknya
                    $t->display_debit  = $t->credit_amount ?? 0;
                    $t->display_credit = $t->debit_amount  ?? 0;
                    return $t;
                });
        }

        // ── 2. Journal Book Reports (Jurnal Umum, AJE) ──
        // Catatan: journal_book_id = 4 (Jurnal Pendapatan) adalah rekap bulanan yang di-generate ke DB.
        // Detail transaksi per invoice/kas/mou sudah dihandle secara rinci di getDynamicJurnalPendapatan()
        // sehingga ID 4 tidak disertakan agar tidak terjadi duplikasi angka rekap di General Ledger.
        $journalLabels = [
            1 => 'Jurnal Umum',
            2 => 'AJE',
        ];

        $allowedJournalBookIds = [];
        if (!$jurnal) {
            if (!$cashReferenceId) {
                $allowedJournalBookIds = [1, 2];
            }
        } elseif ($jurnal === 'jurnal_umum') {
            $allowedJournalBookIds = [1];
        } elseif ($jurnal === 'aje') {
            $allowedJournalBookIds = [2];
        }

        if (!empty($allowedJournalBookIds)) {
            $journalQuery = \App\Models\JournalBookReport::query()
                ->with('coa')
                ->whereIn('journal_book_id', $allowedJournalBookIds)
                ->whereBetween('transaction_date', [$startDate, $endDate]);

            if ($isSeparated && $entity === 'pt') {
                $journalQuery->whereRaw('UPPER(kepemilikan) = ?', ['PT']);
            } elseif ($isSeparated && $entity === 'kkp') {
                $journalQuery->whereRaw('(kepemilikan IS NULL OR UPPER(kepemilikan) = ?)', ['KKP']);
            }

            if ($coaId) {
                $journalQuery->where('coa_id', $coaId);
            }

            $journalTransactions = $journalQuery->get()
                ->map(function ($t) use ($journalLabels) {
                    $t->source = $journalLabels[$t->journal_book_id] ?? 'Jurnal';
                    $t->display_debit  = $t->debit_amount  ?? 0;
                    $t->display_credit = $t->credit_amount ?? 0;
                    return $t;
                });
        }

        // ── 3. Neraca Awal (journal_book_id = 3) dari bulan sebelumnya ──────
        if ((!$jurnal && !$cashReferenceId) || $jurnal === 'neraca_awal') {
            $prevMonthStart = \Carbon\Carbon::parse($startDate)->subMonth()->startOfMonth();
            $prevMonthEnd   = \Carbon\Carbon::parse($startDate)->subMonth()->endOfMonth();

            $neracaAwalQuery = \App\Models\JournalBookReport::query()
                ->with('coa')
                ->where('journal_book_id', 3)
                ->whereBetween('transaction_date', [$prevMonthStart, $prevMonthEnd]);

            if ($isSeparated && $entity === 'pt') {
                $neracaAwalQuery->whereRaw('UPPER(kepemilikan) = ?', ['PT']);
            } elseif ($isSeparated && $entity === 'kkp') {
                $neracaAwalQuery->whereRaw('(kepemilikan IS NULL OR UPPER(kepemilikan) = ?)', ['KKP']);
            }

            if ($coaId) {
                $neracaAwalQuery->where('coa_id', $coaId);
            }

            $neracaAwalTransactions = $neracaAwalQuery->get()
                ->map(function ($t) {
                    $t->source = 'Neraca Awal';
                    $t->display_debit  = $t->debit_amount  ?? 0;
                    $t->display_credit = $t->credit_amount ?? 0;
                    return $t;
                });
        }

        // ── 4. Dynamic Jurnal Pendapatan ────────────────────────────────────
        if ((!$jurnal && !$cashReferenceId) || $jurnal === 'jurnal_pendapatan') {
            $dynamicJPActions = $this->getDynamicJurnalPendapatan($startDate, $endDate, $entity);
            if ($coaId) {
                $dynamicJPActions = $dynamicJPActions->where('coa_id', (int) $coaId);
            }
        }

        // ── 5. Gabungkan & group by coa_id, lalu sort by coa.code ───────────
        $allTransactions = $cashTransactions->toBase()
            ->merge($journalTransactions)
            ->merge($neracaAwalTransactions)
            ->merge($dynamicJPActions)
            ->sortBy('transaction_date');

        if ($coaId) {
            $allTransactions = $allTransactions->where('coa_id', (int) $coaId);
        }

        if ($entity === 'pt') {
            foreach ($allTransactions as $t) {
                if ($t->coa && $t->coa->code === 'AO-303') {
                    $t->coa->name = 'Saldo Laba Ditahan';
                }
            }
        }

        return $allTransactions->groupBy('coa_id')->sortBy(function ($transactions) {
            return $transactions->first()->coa->code ?? '999999';
        });
    }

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

        return 175;
    }

    private function getDynamicJurnalPendapatan(string $startDate, string $endDate, string $entity = 'all'): \Illuminate\Support\Collection
    {
        $transactions = collect();
        $coas = \App\Models\Coa::all()->keyBy('id');
        $map = $this->getPiutangToPendapatanMap();
        $biayaPph23Id = 91; // AO-108.1 PPh 23

        $startCarbon = \Carbon\Carbon::parse($startDate);
        $isSeparated = ($startCarbon->year > 2026) || ($startCarbon->year == 2026 && $startCarbon->month >= 4);
        $ent = strtolower($entity);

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

        // ── 1. Dari Invoice dibuat (cost_list_invoices) ──
        $invoiceQuery = \Illuminate\Support\Facades\DB::table('invoices as inv')
            ->join('cost_list_invoices as cli', 'cli.invoice_id', '=', 'inv.id')
            ->leftJoin('mous as m', 'm.id', '=', 'inv.mou_id')
            ->leftJoin('clients as c_inv', 'c_inv.id', '=', 'inv.client_id')
            ->leftJoin('clients as c_mou', 'c_mou.id', '=', 'm.client_id')
            ->whereNull('inv.deleted_at')
            ->whereNull('cli.deleted_at')
            ->whereNull('inv.memo_id')
            ->whereBetween('inv.invoice_date', [
                $startCarbon->startOfDay()->toDateString(),
                \Carbon\Carbon::parse($endDate)->endOfDay()->toDateString()
            ]);

        if ($isSeparated && $ent === 'pt') {
            $invoiceQuery->where('inv.invoice_type', 'pt');
        } elseif ($isSeparated && $ent === 'kkp') {
            $invoiceQuery->where('inv.invoice_type', 'kkp');
        }

        $invoiceRows = $invoiceQuery->select([
                'cli.coa_id',
                'cli.amount',
                'inv.invoice_date',
                'inv.invoice_number',
                'c_inv.company_name as client_name_inv',
                'c_mou.company_name as client_name_mou',
            ])
            ->get();

        foreach ($invoiceRows as $row) {
            $coaId = $row->coa_id;
            if (isset($revenueToPiutangMap[$coaId])) {
                $piutangCoaId = $revenueToPiutangMap[$coaId];
            } elseif (isset($map[$coaId])) {
                $piutangCoaId = $coaId;
            } else {
                continue;
            }

            $belumDiterimaCoaId = $this->getBelumDiterimaCoaId($piutangCoaId);
            $clientName = $row->client_name_inv ?: ($row->client_name_mou ?: '');
            $desc = "Piutang Invoice No. " . $row->invoice_number . ($clientName ? " - " . $clientName : "");

            $tDebit = new \stdClass();
            $tDebit->coa_id = $piutangCoaId;
            $tDebit->transaction_date = $row->invoice_date;
            $tDebit->description = $desc;
            $tDebit->source = 'Jurnal Pendapatan';
            $tDebit->display_debit = $row->amount;
            $tDebit->display_credit = 0;
            $tDebit->coa = $coas[$piutangCoaId] ?? null;
            $transactions->push($tDebit);

            $tCredit = new \stdClass();
            $tCredit->coa_id = $belumDiterimaCoaId;
            $tCredit->transaction_date = $row->invoice_date;
            $tCredit->description = $desc;
            $tCredit->source = 'Jurnal Pendapatan';
            $tCredit->display_debit = 0;
            $tCredit->display_credit = $row->amount;
            $tCredit->coa = $coas[$belumDiterimaCoaId] ?? null;
            $transactions->push($tCredit);
        }

        // ── 2. Dari cash_reports ──
        if ($isSeparated && $ent === 'pt') {
            $cashReferenceIds = [1, 4, 9, 10];
        } elseif ($isSeparated && $ent === 'kkp') {
            $cashReferenceIds = [2, 6, 7];
        } else {
            $cashReferenceIds = [1, 2, 4, 6, 7, 9, 10];
            if ($startCarbon->year == 2026 && $startCarbon->month < 4) {
                $cashReferenceIds = [1, 2, 3, 4, 6, 7, 9];
            } elseif ($startCarbon->year < 2026) {
                $cashReferenceIds = [1, 2, 3, 4, 5, 6, 7, 9];
            }
        }

        $cashRows = \Illuminate\Support\Facades\DB::table('cash_reports')
            ->whereNull('deleted_at')
            ->whereIn('coa_id', array_keys($map))
            ->whereIn('cash_reference_id', $cashReferenceIds)
            ->whereBetween('transaction_date', [
                $startCarbon->startOfDay(),
                \Carbon\Carbon::parse($endDate)->endOfDay()
            ])
            ->select(['coa_id', 'debit_amount', 'transaction_date', 'description'])
            ->get();

        foreach ($cashRows as $row) {
            $pendapatanCoaId = $map[$row->coa_id] ?? null;
            if (!$pendapatanCoaId) continue;

            $belumDiterimaCoaId = $this->getBelumDiterimaCoaId($row->coa_id);
            $desc = "Penerimaan Piutang - " . ($row->description ?: 'Tanpa Keterangan');

            $tDebit = new \stdClass();
            $tDebit->coa_id = $belumDiterimaCoaId;
            $tDebit->transaction_date = $row->transaction_date;
            $tDebit->description = $desc;
            $tDebit->source = 'Jurnal Pendapatan';
            $tDebit->display_debit = $row->debit_amount;
            $tDebit->display_credit = 0;
            $tDebit->coa = $coas[$belumDiterimaCoaId] ?? null;
            $transactions->push($tDebit);

            $tCredit = new \stdClass();
            $tCredit->coa_id = $pendapatanCoaId;
            $tCredit->transaction_date = $row->transaction_date;
            $tCredit->description = $desc;
            $tCredit->source = 'Jurnal Pendapatan';
            $tCredit->display_debit = 0;
            $tCredit->display_credit = $row->debit_amount;
            $tCredit->coa = $coas[$pendapatanCoaId] ?? null;
            $transactions->push($tCredit);
        }

        // ── 3. Dari PPh23 Invoice PT (Belum Terchecklist) ──
        if (!($isSeparated && $ent === 'kkp')) {
            $includeQuery = \Illuminate\Support\Facades\DB::table('invoices as inv')
                ->join('cost_list_invoices as cli', 'cli.invoice_id', '=', 'inv.id')
                ->leftJoin('mous as m', 'm.id', '=', 'inv.mou_id')
                ->leftJoin('clients as c_inv', 'c_inv.id', '=', 'inv.client_id')
                ->leftJoin('clients as c_mou', 'c_mou.id', '=', 'm.client_id')
                ->leftJoin('memos as mem', 'mem.id', '=', 'inv.memo_id')
                ->whereNull('inv.deleted_at')
                ->whereNull('cli.deleted_at')
                ->where('inv.is_include_pph23', true)
                ->where('inv.invoice_type', 'pt')
                ->whereBetween('inv.invoice_date', [$startCarbon->startOfDay(), \Carbon\Carbon::parse($endDate)->endOfDay()]);

            $includeRows = $includeQuery->select(['inv.invoice_number', 'inv.invoice_date', 'cli.coa_id', 'cli.amount', 'c_inv.company_name as client_name_inv', 'c_mou.company_name as client_name_mou', 'mem.nama_klien as memo_nama', 'mem.instansi_klien as memo_instansi'])
                ->get();

            foreach ($includeRows as $row) {
                $cName = $row->client_name_inv ?? $row->client_name_mou ?? $row->memo_nama ?? $row->memo_instansi ?? '';
                $desc = "PPh23 Invoice No. " . $row->invoice_number . ($cName ? " - " . $cName : "");
                $pph23Amount = ($row->amount / 98) * 2;

                // 1. DEBIT: AO-108.1 PPh 23 (CoA ID 91)
                $tDebit = new \stdClass();
                $tDebit->coa_id = 91;
                $tDebit->transaction_date = $row->invoice_date;
                $tDebit->description = $desc;
                $tDebit->source = 'Jurnal Pendapatan';
                $tDebit->display_debit = $pph23Amount;
                $tDebit->display_credit = 0;
                $tDebit->coa = $coas[91] ?? null;
                $transactions->push($tDebit);

                // 2. KREDIT: AO-208.8 Pendapatan Yang Belum Diterima/Fee PPh 23 (CoA ID 220)
                $tCredit = new \stdClass();
                $tCredit->coa_id = 220;
                $tCredit->transaction_date = $row->invoice_date;
                $tCredit->description = $desc;
                $tCredit->source = 'Jurnal Pendapatan';
                $tCredit->display_debit = 0;
                $tCredit->display_credit = $pph23Amount;
                $tCredit->coa = $coas[220] ?? null;
                $transactions->push($tCredit);
            }
        }

        // ── 4. Dari PPh23 Checklist (Sudah Terchecklist) ──
        if (!($isSeparated && $ent === 'kkp')) {
            $checkedQuery = \Illuminate\Support\Facades\DB::table('invoices as inv')
                ->join('cost_list_invoices as cli', 'cli.invoice_id', '=', 'inv.id')
                ->leftJoin('mous as m', 'm.id', '=', 'inv.mou_id')
                ->leftJoin('clients as c_inv', 'c_inv.id', '=', 'inv.client_id')
                ->leftJoin('clients as c_mou', 'c_mou.id', '=', 'm.client_id')
                ->leftJoin('memos as mem', 'mem.id', '=', 'inv.memo_id')
                ->whereNull('inv.deleted_at')
                ->whereNull('cli.deleted_at')
                ->where('inv.is_pph23_checked', true)
                ->where('inv.invoice_type', 'pt')
                ->whereBetween('inv.tanggal_bukti_potong_pph23', [$startCarbon->startOfDay(), \Carbon\Carbon::parse($endDate)->endOfDay()]);

            $checkedRows = $checkedQuery->select(['inv.id as invoice_id', 'inv.invoice_number', 'inv.tanggal_bukti_potong_pph23', 'inv.nominal_bukti_potong_pph23', 'cli.coa_id', 'cli.amount as item_amount', 'c_inv.company_name as client_name_inv', 'c_mou.company_name as client_name_mou', 'mem.nama_klien as memo_nama', 'mem.instansi_klien as memo_instansi'])
                ->get();

            $checkedInvoiceTotals = [];
            foreach ($checkedRows as $row) {
                $checkedInvoiceTotals[$row->invoice_id] = ($checkedInvoiceTotals[$row->invoice_id] ?? 0) + $row->item_amount;
            }

            foreach ($checkedRows as $row) {
                $cName = $row->client_name_inv ?? $row->client_name_mou ?? $row->memo_nama ?? $row->memo_instansi ?? '';
                $desc = "PPh23 Checklist No. " . $row->invoice_number . ($cName ? " - " . $cName : "");

                $invoiceTotal = $checkedInvoiceTotals[$row->invoice_id] ?? 0;
                $pph23Amount = ($invoiceTotal > 0)
                    ? ($row->item_amount / $invoiceTotal) * $row->nominal_bukti_potong_pph23
                    : (($row->item_amount / 98) * 2);

                // 1. DEBIT: AO-208.8 Pendapatan Yang Belum Diterima/Fee PPh 23 (CoA ID 220)
                $tDebit = new \stdClass();
                $tDebit->coa_id = 220;
                $tDebit->transaction_date = $row->tanggal_bukti_potong_pph23;
                $tDebit->description = $desc;
                $tDebit->source = 'Jurnal Pendapatan';
                $tDebit->display_debit = $pph23Amount;
                $tDebit->display_credit = 0;
                $tDebit->coa = $coas[220] ?? null;
                $transactions->push($tDebit);

                // 2. KREDIT: AO-108.1 PPh 23 (CoA ID 91)
                $tCredit = new \stdClass();
                $tCredit->coa_id = 91;
                $tCredit->transaction_date = $row->tanggal_bukti_potong_pph23;
                $tCredit->description = $desc;
                $tCredit->source = 'Jurnal Pendapatan';
                $tCredit->display_debit = 0;
                $tCredit->display_credit = $pph23Amount;
                $tCredit->coa = $coas[91] ?? null;
                $transactions->push($tCredit);
            }
        }

        // ── 5. Dari MoU Discount (Dinolkan pada konsep piutang berbasis invoice) ──
        // Catatan: Pada konsep piutang berbasis invoice, tagihan/invoice yang diterbitkan
        // sudah bernilai bersih (net of discount) sehingga diskon tidak lagi dijurnal ke AO-420.
        // Bagian ini dinolkan agar Buku Besar sinkron dengan Neraca Lajur Piutang.

        // ── 6. Dari MoU Cancellations ──
        $mouCancelQuery = \Illuminate\Support\Facades\DB::table('mous as m')
            ->leftJoin('clients as c', 'c.id', '=', 'm.client_id')
            ->whereNull('m.deleted_at')
            ->where('m.status', 'approved')
            ->where('m.cancel_mou_amount', '>', 0)
            ->whereNotNull('m.tgl_cancel_mou')
            ->whereBetween('m.tgl_cancel_mou', [
                $startCarbon->startOfDay(),
                \Carbon\Carbon::parse($endDate)->endOfDay()
            ]);

        if ($isSeparated && $ent === 'pt') {
            $mouCancelQuery->where('m.type', 'pt');
        } elseif ($isSeparated && $ent === 'kkp') {
            $mouCancelQuery->where('m.type', 'kkp');
        }

        $mouCancelRows = $mouCancelQuery->select([
                'm.id',
                'm.mou_number',
                'm.cancel_mou_amount',
                'm.tgl_cancel_mou',
                'm.category_mou_id',
                'c.company_name'
            ])
            ->get();

        foreach ($mouCancelRows as $row) {
            $clCoa = \Illuminate\Support\Facades\DB::table('cost_list_mous')
                ->where('mou_id', $row->id)
                ->whereNull('deleted_at')
                ->whereIn('coa_id', array_keys($map))
                ->value('coa_id');

            if ($clCoa) {
                $piutangCoaId = $clCoa;
            } else {
                $piutangCoaId = match ($row->category_mou_id) {
                    1, 2 => 182,
                    3, 4 => 188,
                    5 => 183,
                    6 => 184,
                    7 => 187,
                    8 => 186,
                    default => 188,
                };
            }

            $belumDiterimaCoaId = $this->getBelumDiterimaCoaId($piutangCoaId);
            $cancelAmount = (float) $row->cancel_mou_amount;
            $desc = "Pembatalan MoU No. " . $row->mou_number . ($row->company_name ? " - " . $row->company_name : "");

            // 1. Debit AO-208.x (Pendapatan Belum Diterima: $belumDiterimaCoaId)
            $tDebit208 = new \stdClass();
            $tDebit208->coa_id = $belumDiterimaCoaId;
            $tDebit208->transaction_date = $row->tgl_cancel_mou;
            $tDebit208->description = $desc;
            $tDebit208->source = 'Jurnal Pendapatan';
            $tDebit208->display_debit = $cancelAmount;
            $tDebit208->display_credit = 0;
            $tDebit208->coa = $coas[$belumDiterimaCoaId] ?? null;
            $transactions->push($tDebit208);

            // 2. Kredit AO-103.x (Piutang: $piutangCoaId)
            $tCredit103 = new \stdClass();
            $tCredit103->coa_id = $piutangCoaId;
            $tCredit103->transaction_date = $row->tgl_cancel_mou;
            $tCredit103->description = $desc;
            $tCredit103->source = 'Jurnal Pendapatan';
            $tCredit103->display_debit = 0;
            $tCredit103->display_credit = $cancelAmount;
            $tCredit103->coa = $coas[$piutangCoaId] ?? null;
            $transactions->push($tCredit103);
        }

        return $transactions;
    }

    protected function getViewData(): array
    {
        $groupedTransactions = $this->getReports();
        $coas = \App\Models\Coa::whereIn('id', $groupedTransactions->keys())->get()->keyBy('id');
        $ent = strtolower($this->entity ?? 'all');
        if ($ent === 'pt') {
            foreach ($coas as $c) {
                if ($c->code === 'AO-303') {
                    $c->name = 'Saldo Laba Ditahan';
                }
            }
        }

        return [
            'groupedTransactions' => $groupedTransactions,
            'coas' => $coas,
        ];
    }
}
