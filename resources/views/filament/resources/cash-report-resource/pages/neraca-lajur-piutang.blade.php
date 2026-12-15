<x-filament-panels::page>
    <style>
        /* Perapian Header & Action Buttons */
        .fi-header {
            flex-direction: column !important;
            align-items: flex-start !important;
            gap: 0.875rem !important;
        }
        @media (min-width: 1400px) {
            .fi-header {
                flex-direction: row !important;
                align-items: center !important;
                justify-content: space-between !important;
            }
        }
        .fi-header > div:last-child {
            flex-wrap: wrap !important;
            gap: 0.5rem !important;
        }
        .fi-header-heading {
            white-space: normal !important;
            word-break: normal !important;
            line-height: 1.25 !important;
            font-size: 1.5rem !important;
        }
        @media (min-width: 640px) {
            .fi-header-heading {
                font-size: 1.75rem !important;
            }
        }
    </style>

    <div class="space-y-4">
        {{-- Info banner konsep piutang (Collapsible Accordion) --}}
        <div x-data="{ open: false }" class="rounded-xl border border-blue-200 bg-blue-50/70 p-3.5 dark:border-blue-900/50 dark:bg-blue-950/20 text-xs shadow-sm">
            <button type="button" @click="open = !open" class="w-full flex items-center justify-between text-left text-blue-900 dark:text-blue-200 font-semibold focus:outline-none">
                <div class="flex items-center gap-2">
                    <svg class="h-4 w-4 text-blue-600 dark:text-blue-400 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span>Konsep Jurnal Pendapatan Berbasis Piutang</span>
                </div>
                <span class="text-[11px] text-blue-600 dark:text-blue-400 font-medium hover:underline flex items-center gap-1">
                    <span x-text="open ? 'Sembunyikan Panduan' : 'Lihat Panduan & Aturan Jurnal'"></span>
                    <svg class="w-3.5 h-3.5 transition-transform duration-200" :class="{ 'rotate-180': open }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </span>
            </button>
            <div x-show="open" x-collapse x-cloak class="mt-2.5 pt-2.5 border-t border-blue-200/80 dark:border-blue-900/50 text-blue-800 dark:text-blue-200">
                <ul class="list-disc pl-4 space-y-1">
                    <li><strong>Debit Piutang (AO-103) / Kredit AO-208 (Pendapatan Yang Belum Diterima)</strong>: Invoice dibuat pada bulan berjalan</li>
                    <li><strong>Debit AO-208 / Kredit Piutang (AO-103)</strong>: Invoice KKP paid (realisasi bulan berjalan)</li>
                    <li><strong>Debit Piutang (AO-103) / Kredit AO-208</strong>: Nilai nominal PPh23 (nilai invoice / 98 * 2) dari Invoice PT (include PPh23 = true) yang dibuat pada bulan berjalan. Dialokasikan ke CoA sesuai item invoice (untuk Bulanan/Tahunan dialokasikan ke AO-103.6)</li>
                    <li><strong>Debit AO-208 & Debit AO-108.1 (PPh 23) / Kredit AO-401.x & Kredit AO-103.x</strong>: Nilai nominal PPh23 dari Invoice PT yang status is_pph23_checked = true berdasarkan tanggal bukti potong pada bulan berjalan. Dialokasikan sesuai jenis CoA (untuk Bulanan/Tahunan dialokasikan ke AO-401 & AO-103.6)</li>
                    <li>Memo tidak dimasukkan ke dalam Jurnal Pendapatan karena langsung diakui sebagai pendapatan di kolom Kas & Bank berdasarkan invoice</li>
                </ul>
            </div>
        </div>

        {{-- Entitas Switcher Bar --}}
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 p-3 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm">
            <div class="flex flex-wrap items-center gap-3">
                <span class="text-xs font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">Pilihan Entitas:</span>
                <div class="inline-flex rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 p-1 bg-gray-100 dark:bg-gray-900" role="group">
                    @php
                        $allActive = $entity === 'all';
                        $kkpActive = $entity === 'kkp';
                        $ptActive  = $entity === 'pt';
                    @endphp
                    <a href="{{ static::getUrl(['month' => $month, 'year' => $year, 'entity' => 'all']) }}"
                        class="px-4 py-1.5 text-xs font-bold rounded-md transition-all flex items-center gap-1.5 {{ $allActive ? 'shadow-sm text-white' : 'text-gray-600 hover:text-gray-900 dark:text-gray-400 dark:hover:text-white' }}"
                        style="{{ $allActive ? 'background-color: #2563eb; color: #ffffff;' : '' }}">
                        <span>Semua (Konsolidasi)</span>
                    </a>
                    <a href="{{ static::getUrl(['month' => $month, 'year' => $year, 'entity' => 'kkp']) }}"
                        class="px-4 py-1.5 text-xs font-bold rounded-md transition-all flex items-center gap-1.5 {{ $kkpActive ? 'shadow-sm text-white' : 'text-gray-600 hover:text-gray-900 dark:text-gray-400 dark:hover:text-white' }}"
                        style="{{ $kkpActive ? 'background-color: #059669; color: #ffffff;' : '' }}">
                        <span>🏛️ KKP</span>
                    </a>
                    <a href="{{ static::getUrl(['month' => $month, 'year' => $year, 'entity' => 'pt']) }}"
                        class="px-4 py-1.5 text-xs font-bold rounded-md transition-all flex items-center gap-1.5 {{ $ptActive ? 'shadow-sm text-white' : 'text-gray-600 hover:text-gray-900 dark:text-gray-400 dark:hover:text-white' }}"
                        style="{{ $ptActive ? 'background-color: #4f46e5; color: #ffffff;' : '' }}">
                        <span>🏢 PT</span>
                    </a>
                </div>
            </div>

            @if (($year > 2026) || ($year == 2026 && $month >= 4))
                <div class="inline-flex items-center gap-2 text-xs font-semibold px-3 py-1.5 rounded-full border"
                    style="background-color: #ecfdf5; color: #047857; border-color: #a7f3d0;">
                    <span class="inline-block w-2 h-2 rounded-full" style="background-color: #10b981;"></span>
                    <span>Pemisahan Entitas Aktif (Mulai April 2026)</span>
                </div>
            @else
                <div class="inline-flex items-center gap-2 text-xs font-medium px-3 py-1.5 rounded-full border"
                    style="background-color: #fffbeb; color: #b45309; border-color: #fde68a;">
                    <span class="inline-block w-2 h-2 rounded-full" style="background-color: #f59e0b;"></span>
                    <span>Periode Historis Konsolidasi (&lt; April 2026)</span>
                </div>
            @endif
        </div>

        {{-- Tabel Neraca Lajur --}}
        <div 
            x-data="{
                tableEl: null,
                scrollWidth: 0,
                hasOverflow: false,
                init() {
                    this.$nextTick(() => this.syncScrollbar());
                    Livewire.hook('commit', ({ succeed }) => {
                        succeed(() => {
                            this.$nextTick(() => this.syncScrollbar());
                        });
                    });
                    window.addEventListener('resize', () => this.syncScrollbar());
                },
                syncScrollbar() {
                    const container = this.$refs.tableWrapper.querySelector('.table-container-piutang, .table-container, [class*=\'table-container\']');
                    if (!container) return;
                    this.tableEl = container;
                    this.scrollWidth = container.scrollWidth;
                    this.hasOverflow = container.scrollWidth > container.clientWidth;

                    container.onscroll = () => {
                        if (this.$refs.topScroll && Math.abs(this.$refs.topScroll.scrollLeft - container.scrollLeft) > 1) {
                            this.$refs.topScroll.scrollLeft = container.scrollLeft;
                        }
                    };

                    if (window.ResizeObserver && !this.observer) {
                        this.observer = new ResizeObserver(() => {
                            if (this.tableEl) {
                                this.scrollWidth = this.tableEl.scrollWidth;
                                this.hasOverflow = this.tableEl.scrollWidth > this.tableEl.clientWidth;
                            }
                        });
                        this.observer.observe(container);
                        const table = container.querySelector('table');
                        if (table) this.observer.observe(table);
                    }
                },
                onTopScroll(e) {
                    if (this.tableEl && Math.abs(this.tableEl.scrollLeft - e.target.scrollLeft) > 1) {
                        this.tableEl.scrollLeft = e.target.scrollLeft;
                    }
                }
            }" 
            class="space-y-2"
        >
            <!-- Bilah Scrollbar Horizontal Atas -->
            <div 
                x-ref="topScroll"
                @scroll="onTopScroll"
                x-show="hasOverflow"
                x-cloak
                class="overflow-x-auto overflow-y-hidden rounded-xl bg-gray-100/90 dark:bg-gray-800/80 h-3.5 border border-gray-200/90 dark:border-gray-700 shadow-inner transition-all no-print"
                style="scrollbar-width: thin;"
                title="Geser scroll horizontal tabel"
            >
                <div :style="'width: ' + scrollWidth + 'px; height: 1px;'"></div>
            </div>

            <div x-ref="tableWrapper" class="shadow rounded-lg overflow-hidden">
                @php
                    $data = $this->getTableData();

                $totalNeracaAwalDebit = 0;
                $totalNeracaAwalKredit = 0;
                $totalKasBesarDebit = 0;
                $totalKasBesarKredit = 0;
                $totalKasKecilDebit = 0;
                $totalKasKecilKredit = 0;
                $totalBankDebit = 0;
                $totalBankKredit = 0;
                $totalBmtDebit = 0;
                $totalBmtKredit = 0;
                $totalJurnalPendapatanDebit = 0;
                $totalJurnalPendapatanKredit = 0;
                $totalJurnalUmumDebit = 0;
                $totalJurnalUmumKredit = 0;
                $totalAJEDebit = 0;
                $totalAJEKredit = 0;
                $totalNeracaSebelumAJEDebit = 0;
                $totalNeracaSebelumAJEKredit = 0;
                $totalNeracaSetelahAJEDebit = 0;
                $totalNeracaSetelahAJEKredit = 0;
                $totalNeracaDebit = 0;
                $totalNeracaKredit = 0;
                $totalLabaRugiDebit = 0;
                $totalLabaRugiKredit = 0;
                $totalNeracaAwalBulanDepanDebit = 0;
                $totalNeracaAwalBulanDepanKredit = 0;

                foreach ($data as $row) {
                    $totalNeracaAwalDebit += $row->neraca_awal_debit;
                    $totalNeracaAwalKredit += $row->neraca_awal_kredit;

                    $totalKasBesarDebit += $row->kas_besar_debit;
                    $totalKasBesarKredit += $row->kas_besar_kredit;
                    $totalKasKecilDebit += $row->kas_kecil_debit;
                    $totalKasKecilKredit += $row->kas_kecil_kredit;
                    $totalBankDebit += $row->bank_debit;
                    $totalBankKredit += $row->bank_kredit;
                    $totalBmtDebit += $row->bmt_debit;
                    $totalBmtKredit += $row->bmt_kredit;
                    $totalJurnalPendapatanDebit += $row->jurnal_pendapatan_debit;
                    $totalJurnalPendapatanKredit += $row->jurnal_pendapatan_kredit;
                    $totalJurnalUmumDebit += $row->jurnal_umum_debit;
                    $totalJurnalUmumKredit += $row->jurnal_umum_kredit;
                    $totalAJEDebit += $row->aje_debit;
                    $totalAJEKredit += $row->aje_kredit;
                    $totalNeracaAwalBulanDepanDebit += $row->neraca_awal_bulan_depan_debit;
                    $totalNeracaAwalBulanDepanKredit += $row->neraca_awal_bulan_depan_kredit;

                    $totalDebit =
                        $row->neraca_awal_debit +
                        $row->kas_besar_debit +
                        $row->kas_kecil_debit +
                        $row->bank_debit +
                        $row->bmt_debit +
                        $row->jurnal_pendapatan_debit +
                        $row->jurnal_umum_debit;
                    $totalKredit =
                        $row->neraca_awal_kredit +
                        $row->kas_besar_kredit +
                        $row->kas_kecil_kredit +
                        $row->bank_kredit +
                        $row->bmt_kredit +
                        $row->jurnal_pendapatan_kredit +
                        $row->jurnal_umum_kredit;

                    $selisihSebelumAJE = $totalDebit - $totalKredit;
                    $neracaSebelumAJEDebit = $selisihSebelumAJE > 0 ? $selisihSebelumAJE : 0;
                    $neracaSebelumAJEKredit = $selisihSebelumAJE < 0 ? abs($selisihSebelumAJE) : 0;

                    $totalNeracaSebelumAJEDebit += $neracaSebelumAJEDebit;
                    $totalNeracaSebelumAJEKredit += $neracaSebelumAJEKredit;

                    $selisihSetelahAJE = $selisihSebelumAJE + ($row->aje_debit - $row->aje_kredit);
                    $neracaSetelahAJEDebit = $selisihSetelahAJE > 0 ? $selisihSetelahAJE : 0;
                    $neracaSetelahAJEKredit = $selisihSetelahAJE < 0 ? abs($selisihSetelahAJE) : 0;
                    $totalNeracaSetelahAJEDebit += $neracaSetelahAJEDebit;
                    $totalNeracaSetelahAJEKredit += $neracaSetelahAJEKredit;

                    $showInNeraca = in_array((int) $row->group_coa_id, [10, 11, 12, 20, 21, 30], true);
                    $totalNeracaDebit += $showInNeraca ? $neracaSetelahAJEDebit : 0;
                    $totalNeracaKredit += $showInNeraca ? $neracaSetelahAJEKredit : 0;

                    $showInLabaRugi = in_array((int) $row->group_coa_id, [40, 50, 60, 70], true);
                    $totalLabaRugiDebit += $showInLabaRugi ? $neracaSetelahAJEDebit : 0;
                    $totalLabaRugiKredit += $showInLabaRugi ? $neracaSetelahAJEKredit : 0;
                }
            @endphp

            <style>
                .table-container-piutang {
                    overflow-x: auto;
                    max-width: 100%;
                    position: relative;
                    z-index: 1;
                    isolation: isolate;
                    max-height: 70vh;
                    overflow-y: auto;
                }

                .piutang-table {
                    border-collapse: collapse;
                    width: 100%;
                }

                .piutang-table th,
                .piutang-table td {
                    border: 1px solid #e5e7eb;
                    padding: 8px;
                    white-space: nowrap;
                }

                .piutang-table thead {
                    position: sticky;
                    top: 0;
                    z-index: 10;
                }

                .piutang-table thead tr:first-child,
                .piutang-table thead tr:last-child,
                .piutang-table thead th {
                    background: rgb(195, 193, 193);
                    font-weight: bold;
                    text-align: center;
                }

                /* Highlight Jurnal Pendapatan header */
                .th-piutang-col {
                    background: #bfdbfe !important;
                    color: #1e40af !important;
                }

                .dark .th-piutang-col {
                    background: #1e3a5f !important;
                    color: #93c5fd !important;
                }

                .sticky-col-piutang {
                    position: sticky;
                    left: 0;
                    background: rgb(195, 193, 193);
                    z-index: 5;
                    min-width: 300px;
                }

                thead th.sticky-col-piutang {
                    z-index: 20;
                }

                .piutang-table tbody tr:nth-child(even) {
                    background-color: #f9fafb;
                }

                .piutang-table tbody tr:hover {
                    background-color: #9ab5eb;
                }

                .piutang-table tbody td {
                    background: inherit;
                }

                .piutang-table tbody tr:nth-child(even) td.sticky-col-piutang {
                    background: #f3f4f6;
                }

                .piutang-table tbody tr:nth-child(odd) td.sticky-col-piutang {
                    background: white;
                }

                .piutang-table tbody tr:hover td.sticky-col-piutang {
                    background: #9ab5eb;
                }

                /* highlight cells di kolom jurnal pendapatan (piutang) */
                .piutang-table tbody td.jp-col {
                    background-color: #eff6ff;
                }

                .piutang-table tbody tr:hover td.jp-col {
                    background-color: #9ab5eb;
                }

                .dark .piutang-table tbody td.jp-col {
                    background-color: #1e3a5f40;
                }

                .total-row-piutang td {
                    font-weight: bold;
                    border-top: 2px solid #000;
                    background: rgb(195, 193, 193) !important;
                }

                .dark .piutang-table th,
                .dark .piutang-table td {
                    border-color: #3f3f46;
                    color: #e5e7eb;
                }

                .dark .piutang-table thead tr:first-child,
                .dark .piutang-table thead tr:last-child,
                .dark .piutang-table thead th {
                    background: #3f3f46;
                    color: #f4f4f5;
                }

                .dark .sticky-col-piutang {
                    background: #3f3f46;
                }

                .dark .piutang-table tbody tr:nth-child(even) {
                    background-color: #18181b;
                }

                .dark .piutang-table tbody tr:nth-child(odd) td.sticky-col-piutang {
                    background: #27272a;
                }

                .dark .piutang-table tbody tr:nth-child(even) td.sticky-col-piutang {
                    background: #1f1f23;
                }

                .dark .piutang-table tbody tr:hover {
                    background-color: #334155;
                }

                .dark .piutang-table tbody tr:hover td.sticky-col-piutang {
                    background-color: #334155;
                }

                .dark .total-row-piutang td {
                    background: #3f3f46 !important;
                    border-top-color: #e5e7eb;
                    color: #f4f4f5;
                }

                .separator-row-piutang td {
                    border-bottom: 2px solid #000;
                    height: 2px;
                    padding: 0;
                }

                .text-right {
                    text-align: right;
                }

                .text-center {
                    text-align: center;
                }

                .number-cell {
                    color: inherit;
                }

                .dark .number-cell {
                    color: #e5e7eb;
                }
            </style>

            <div class="table-container-piutang">
                <table class="piutang-table">
                    <thead>
                        <tr>
                            <th class="sticky-col-piutang" rowspan="3">Kode Akun</th>
                            <th colspan="2" class="text-center">Neraca Awal</th>
                            <th colspan="2" class="text-center">Kas Besar</th>
                            <th colspan="2" class="text-center">Kas Kecil</th>
                            <th colspan="2" class="text-center">Bank</th>
                            <th colspan="2" class="text-center">BMT</th>
                            <th colspan="2" class="text-center th-piutang-col">Jurnal
                                Pendapatan<br><small>(MoU/Memo/Invoice)</small></th>
                            <th colspan="2" class="text-center">Jurnal Umum</th>
                            <th colspan="2" class="text-center">Neraca Sebelum AJE</th>
                            <th colspan="2" class="text-center">AJE</th>
                            <th colspan="2" class="text-center">Neraca Setelah AJE</th>
                            <th colspan="2" class="text-center">Neraca</th>
                            <th colspan="2" class="text-center">Laba Rugi</th>
                            <th colspan="2" class="text-center">Neraca Awal Bulan Depan</th>
                        </tr>
                        <tr>
                            <th class="text-center">Debit</th>
                            <th class="text-center">Kredit</th>
                            <th class="text-center">Debit</th>
                            <th class="text-center">Kredit</th>
                            <th class="text-center">Debit</th>
                            <th class="text-center">Kredit</th>
                            <th class="text-center">Debit</th>
                            <th class="text-center">Kredit</th>
                            <th class="text-center">Debit</th>
                            <th class="text-center">Kredit</th>
                            <th class="text-center th-piutang-col">Debit</th>
                            <th class="text-center th-piutang-col">Kredit</th>
                            <th class="text-center">Debit</th>
                            <th class="text-center">Kredit</th>
                            <th class="text-center">Debit</th>
                            <th class="text-center">Kredit</th>
                            <th class="text-center">Debit</th>
                            <th class="text-center">Kredit</th>
                            <th class="text-center">Debit</th>
                            <th class="text-center">Kredit</th>
                            <th class="text-center">Debit</th>
                            <th class="text-center">Kredit</th>
                            <th class="text-center">Debit</th>
                            <th class="text-center">Kredit</th>
                            <th class="text-center">Debit</th>
                            <th class="text-center">Kredit</th>
                        </tr>
                        <tr class="total-row-piutang">
                            <td class="number-cell text-right">{{ number_format($totalNeracaAwalDebit, 0, ',', '.') }}
                            </td>
                            <td class="number-cell text-right">{{ number_format($totalNeracaAwalKredit, 0, ',', '.') }}
                            </td>
                            <td class="number-cell text-right">
                                @if ($totalKasBesarDebit != 0)
                                    <a href="{{ route('neraca-lajur-piutang.detail-kas-besar', ['coa_id' => 'all', 'month' => $this->month, 'year' => $this->year, 'type' => 'debit', 'from' => request()->is('app/*') ? 'app' : 'admin', 'entity' => $this->entity]) }}"
                                       target="_blank"
                                       class="text-blue-700 hover:text-blue-900 dark:text-blue-300 dark:hover:text-blue-200 hover:underline font-bold transition-colors"
                                       title="Klik untuk melihat seluruh transaksi Kas Besar (Debit)">
                                        {{ number_format($totalKasBesarDebit, 0, ',', '.') }}
                                    </a>
                                @else
                                    {{ number_format($totalKasBesarDebit, 0, ',', '.') }}
                                @endif
                            </td>
                            <td class="number-cell text-right">
                                @if ($totalKasBesarKredit != 0)
                                    <a href="{{ route('neraca-lajur-piutang.detail-kas-besar', ['coa_id' => 'all', 'month' => $this->month, 'year' => $this->year, 'type' => 'kredit', 'from' => request()->is('app/*') ? 'app' : 'admin', 'entity' => $this->entity]) }}"
                                       target="_blank"
                                       class="text-blue-700 hover:text-blue-900 dark:text-blue-300 dark:hover:text-blue-200 hover:underline font-bold transition-colors"
                                       title="Klik untuk melihat seluruh transaksi Kas Besar (Kredit)">
                                        {{ number_format($totalKasBesarKredit, 0, ',', '.') }}
                                    </a>
                                @else
                                    {{ number_format($totalKasBesarKredit, 0, ',', '.') }}
                                @endif
                            </td>
                            <td class="number-cell text-right">
                                @if ($totalKasKecilDebit != 0)
                                    <a href="{{ route('neraca-lajur-piutang.detail-kas-kecil', ['coa_id' => 'all', 'month' => $this->month, 'year' => $this->year, 'type' => 'debit', 'from' => request()->is('app/*') ? 'app' : 'admin', 'entity' => $this->entity]) }}"
                                       target="_blank"
                                       class="text-blue-700 hover:text-blue-900 dark:text-blue-300 dark:hover:text-blue-200 hover:underline font-bold transition-colors"
                                       title="Klik untuk melihat seluruh transaksi Kas Kecil (Debit)">
                                        {{ number_format($totalKasKecilDebit, 0, ',', '.') }}
                                    </a>
                                @else
                                    {{ number_format($totalKasKecilDebit, 0, ',', '.') }}
                                @endif
                            </td>
                            <td class="number-cell text-right">
                                @if ($totalKasKecilKredit != 0)
                                    <a href="{{ route('neraca-lajur-piutang.detail-kas-kecil', ['coa_id' => 'all', 'month' => $this->month, 'year' => $this->year, 'type' => 'kredit', 'from' => request()->is('app/*') ? 'app' : 'admin', 'entity' => $this->entity]) }}"
                                       target="_blank"
                                       class="text-blue-700 hover:text-blue-900 dark:text-blue-300 dark:hover:text-blue-200 hover:underline font-bold transition-colors"
                                       title="Klik untuk melihat seluruh transaksi Kas Kecil (Kredit)">
                                        {{ number_format($totalKasKecilKredit, 0, ',', '.') }}
                                    </a>
                                @else
                                    {{ number_format($totalKasKecilKredit, 0, ',', '.') }}
                                @endif
                            </td>
                            <td class="number-cell text-right">
                                @if ($totalBankDebit != 0)
                                    <a href="{{ route('neraca-lajur-piutang.detail-bank', ['coa_id' => 'all', 'month' => $this->month, 'year' => $this->year, 'type' => 'debit', 'from' => request()->is('app/*') ? 'app' : 'admin', 'entity' => $this->entity]) }}"
                                       target="_blank"
                                       class="text-blue-700 hover:text-blue-900 dark:text-blue-300 dark:hover:text-blue-200 hover:underline font-bold transition-colors"
                                       title="Klik untuk melihat seluruh transaksi bank (Debit)">
                                        {{ number_format($totalBankDebit, 0, ',', '.') }}
                                    </a>
                                @else
                                    {{ number_format($totalBankDebit, 0, ',', '.') }}
                                @endif
                            </td>
                            <td class="number-cell text-right">
                                @if ($totalBankKredit != 0)
                                    <a href="{{ route('neraca-lajur-piutang.detail-bank', ['coa_id' => 'all', 'month' => $this->month, 'year' => $this->year, 'type' => 'kredit', 'from' => request()->is('app/*') ? 'app' : 'admin', 'entity' => $this->entity]) }}"
                                       target="_blank"
                                       class="text-blue-700 hover:text-blue-900 dark:text-blue-300 dark:hover:text-blue-200 hover:underline font-bold transition-colors"
                                       title="Klik untuk melihat seluruh transaksi bank (Kredit)">
                                        {{ number_format($totalBankKredit, 0, ',', '.') }}
                                    </a>
                                @else
                                    {{ number_format($totalBankKredit, 0, ',', '.') }}
                                @endif
                            </td>
                            <td class="number-cell text-right">
                                @if ($totalBmtDebit != 0)
                                    <a href="{{ route('neraca-lajur-piutang.detail-bmt', ['coa_id' => 'all', 'month' => $this->month, 'year' => $this->year, 'type' => 'debit', 'from' => request()->is('app/*') ? 'app' : 'admin', 'entity' => $this->entity]) }}"
                                       target="_blank"
                                       class="text-blue-700 hover:text-blue-900 dark:text-blue-300 dark:hover:text-blue-200 hover:underline font-bold transition-colors"
                                       title="Klik untuk melihat seluruh transaksi BMT (Debit)">
                                        {{ number_format($totalBmtDebit, 0, ',', '.') }}
                                    </a>
                                @else
                                    {{ number_format($totalBmtDebit, 0, ',', '.') }}
                                @endif
                            </td>
                            <td class="number-cell text-right">
                                @if ($totalBmtKredit != 0)
                                    <a href="{{ route('neraca-lajur-piutang.detail-bmt', ['coa_id' => 'all', 'month' => $this->month, 'year' => $this->year, 'type' => 'kredit', 'from' => request()->is('app/*') ? 'app' : 'admin', 'entity' => $this->entity]) }}"
                                       target="_blank"
                                       class="text-blue-700 hover:text-blue-900 dark:text-blue-300 dark:hover:text-blue-200 hover:underline font-bold transition-colors"
                                       title="Klik untuk melihat seluruh transaksi BMT (Kredit)">
                                        {{ number_format($totalBmtKredit, 0, ',', '.') }}
                                    </a>
                                @else
                                    {{ number_format($totalBmtKredit, 0, ',', '.') }}
                                @endif
                            </td>
                            <td class="number-cell text-right">
                                @if ($totalJurnalPendapatanDebit != 0)
                                    <a href="{{ route('neraca-lajur-piutang.detail-jurnal-pendapatan', ['coa_id' => 'all', 'month' => $this->month, 'year' => $this->year, 'type' => 'debit', 'from' => request()->is('app/*') ? 'app' : 'admin', 'entity' => $this->entity]) }}"
                                       target="_blank"
                                       class="text-blue-700 hover:text-blue-900 dark:text-blue-300 dark:hover:text-blue-200 hover:underline font-bold transition-colors"
                                       title="Klik untuk melihat seluruh transaksi Jurnal Pendapatan (Debit)">
                                        {{ number_format($totalJurnalPendapatanDebit, 0, ',', '.') }}
                                    </a>
                                @else
                                    {{ number_format($totalJurnalPendapatanDebit, 0, ',', '.') }}
                                @endif
                            </td>
                            <td class="number-cell text-right">
                                @if ($totalJurnalPendapatanKredit != 0)
                                    <a href="{{ route('neraca-lajur-piutang.detail-jurnal-pendapatan', ['coa_id' => 'all', 'month' => $this->month, 'year' => $this->year, 'type' => 'kredit', 'from' => request()->is('app/*') ? 'app' : 'admin', 'entity' => $this->entity]) }}"
                                       target="_blank"
                                       class="text-blue-700 hover:text-blue-900 dark:text-blue-300 dark:hover:text-blue-200 hover:underline font-bold transition-colors"
                                       title="Klik untuk melihat seluruh transaksi Jurnal Pendapatan (Kredit)">
                                        {{ number_format($totalJurnalPendapatanKredit, 0, ',', '.') }}
                                    </a>
                                @else
                                    {{ number_format($totalJurnalPendapatanKredit, 0, ',', '.') }}
                                @endif
                            </td>
                            <td class="number-cell text-right">{{ number_format($totalJurnalUmumDebit, 0, ',', '.') }}
                            </td>
                            <td class="number-cell text-right">{{ number_format($totalJurnalUmumKredit, 0, ',', '.') }}
                            </td>
                            <td class="number-cell text-right">
                                {{ number_format($totalNeracaSebelumAJEDebit, 0, ',', '.') }}</td>
                            <td class="number-cell text-right">
                                {{ number_format($totalNeracaSebelumAJEKredit, 0, ',', '.') }}</td>
                            <td class="number-cell text-right">{{ number_format($totalAJEDebit, 0, ',', '.') }}</td>
                            <td class="number-cell text-right">{{ number_format($totalAJEKredit, 0, ',', '.') }}</td>
                            <td class="number-cell text-right">
                                {{ number_format($totalNeracaSetelahAJEDebit, 0, ',', '.') }}</td>
                            <td class="number-cell text-right">
                                {{ number_format($totalNeracaSetelahAJEKredit, 0, ',', '.') }}</td>
                            <td class="number-cell text-right">{{ number_format($totalNeracaDebit, 0, ',', '.') }}</td>
                            <td class="number-cell text-right">{{ number_format($totalNeracaKredit, 0, ',', '.') }}
                            </td>
                            <td class="number-cell text-right">{{ number_format($totalLabaRugiDebit, 0, ',', '.') }}
                            </td>
                            <td class="number-cell text-right">{{ number_format($totalLabaRugiKredit, 0, ',', '.') }}
                            </td>
                            <td class="number-cell text-right">
                                {{ number_format($totalNeracaAwalBulanDepanDebit, 0, ',', '.') }}</td>
                            <td class="number-cell text-right">
                                {{ number_format($totalNeracaAwalBulanDepanKredit, 0, ',', '.') }}</td>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($data as $row)
                            @php
                                $totalDebit =
                                    $row->neraca_awal_debit +
                                    $row->kas_besar_debit +
                                    $row->kas_kecil_debit +
                                    $row->bank_debit +
                                    $row->bmt_debit +
                                    $row->jurnal_pendapatan_debit +
                                    $row->jurnal_umum_debit;
                                $totalKredit =
                                    $row->neraca_awal_kredit +
                                    $row->kas_besar_kredit +
                                    $row->kas_kecil_kredit +
                                    $row->bank_kredit +
                                    $row->bmt_kredit +
                                    $row->jurnal_pendapatan_kredit +
                                    $row->jurnal_umum_kredit;

                                $selisihSebelumAJE = $totalDebit - $totalKredit;
                                $neracaSebelumAJEDebit = $selisihSebelumAJE > 0 ? $selisihSebelumAJE : 0;
                                $neracaSebelumAJEKredit = $selisihSebelumAJE < 0 ? abs($selisihSebelumAJE) : 0;

                                $selisihSetelahAJE = $selisihSebelumAJE + ($row->aje_debit - $row->aje_kredit);
                                $neracaSetelahAJEDebit = $selisihSetelahAJE > 0 ? $selisihSetelahAJE : 0;
                                $neracaSetelahAJEKredit = $selisihSetelahAJE < 0 ? abs($selisihSetelahAJE) : 0;

                                $showInNeraca = in_array((int) $row->group_coa_id, [10, 11, 12, 20, 21, 30], true);
                                $neracaDebit = $showInNeraca ? $neracaSetelahAJEDebit : 0;
                                $neracaKredit = $showInNeraca ? $neracaSetelahAJEKredit : 0;

                                $showInLabaRugi = in_array((int) $row->group_coa_id, [40, 50, 60, 70], true);
                                $labaRugiDebit = $showInLabaRugi ? $neracaSetelahAJEDebit : 0;
                                $labaRugiKredit = $showInLabaRugi ? $neracaSetelahAJEKredit : 0;

                                // Highlight baris jika COA ini punya nilai di jurnal pendapatan baru
                                $hasJP = $row->jurnal_pendapatan_debit > 0 || $row->jurnal_pendapatan_kredit > 0;
                            @endphp
                            <tr>
                                <td class="sticky-col-piutang {{ $hasJP ? 'font-semibold' : '' }}">
                                    {{ $row->code . ' ' . $row->name }}
                                    @if ($hasJP)
                                        <span
                                            class="ml-1 inline-block rounded-full bg-blue-100 px-1.5 py-0.5 text-xs text-blue-700 dark:bg-blue-900 dark:text-blue-300">JP</span>
                                    @endif
                                </td>
                                <td class="number-cell text-right">
                                    {{ number_format($row->neraca_awal_debit, 0, ',', '.') }}</td>
                                <td class="number-cell text-right">
                                    {{ number_format($row->neraca_awal_kredit, 0, ',', '.') }}</td>
                                <td class="number-cell text-right">
                                    @if ($row->kas_besar_debit != 0)
                                        <a href="{{ route('neraca-lajur-piutang.detail-kas-besar', ['coa_id' => $row->id, 'month' => $this->month, 'year' => $this->year, 'type' => 'debit', 'from' => request()->is('app/*') ? 'app' : 'admin', 'entity' => $this->entity]) }}"
                                           target="_blank"
                                           class="text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300 hover:underline font-semibold transition-colors"
                                           title="Klik untuk melihat detail transaksi Kas Besar (Debit)">
                                            {{ number_format($row->kas_besar_debit, 0, ',', '.') }}
                                        </a>
                                    @else
                                        {{ number_format($row->kas_besar_debit, 0, ',', '.') }}
                                    @endif
                                </td>
                                <td class="number-cell text-right">
                                    @if ($row->kas_besar_kredit != 0)
                                        <a href="{{ route('neraca-lajur-piutang.detail-kas-besar', ['coa_id' => $row->id, 'month' => $this->month, 'year' => $this->year, 'type' => 'kredit', 'from' => request()->is('app/*') ? 'app' : 'admin', 'entity' => $this->entity]) }}"
                                           target="_blank"
                                           class="text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300 hover:underline font-semibold transition-colors"
                                           title="Klik untuk melihat detail transaksi Kas Besar (Kredit)">
                                            {{ number_format($row->kas_besar_kredit, 0, ',', '.') }}
                                        </a>
                                    @else
                                        {{ number_format($row->kas_besar_kredit, 0, ',', '.') }}
                                    @endif
                                </td>
                                <td class="number-cell text-right">
                                    @if ($row->kas_kecil_debit != 0)
                                        <a href="{{ route('neraca-lajur-piutang.detail-kas-kecil', ['coa_id' => $row->id, 'month' => $this->month, 'year' => $this->year, 'type' => 'debit', 'from' => request()->is('app/*') ? 'app' : 'admin', 'entity' => $this->entity]) }}"
                                           target="_blank"
                                           class="text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300 hover:underline font-semibold transition-colors"
                                           title="Klik untuk melihat detail transaksi Kas Kecil (Debit)">
                                            {{ number_format($row->kas_kecil_debit, 0, ',', '.') }}
                                        </a>
                                    @else
                                        {{ number_format($row->kas_kecil_debit, 0, ',', '.') }}
                                    @endif
                                </td>
                                <td class="number-cell text-right">
                                    @if ($row->kas_kecil_kredit != 0)
                                        <a href="{{ route('neraca-lajur-piutang.detail-kas-kecil', ['coa_id' => $row->id, 'month' => $this->month, 'year' => $this->year, 'type' => 'kredit', 'from' => request()->is('app/*') ? 'app' : 'admin', 'entity' => $this->entity]) }}"
                                           target="_blank"
                                           class="text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300 hover:underline font-semibold transition-colors"
                                           title="Klik untuk melihat detail transaksi Kas Kecil (Kredit)">
                                            {{ number_format($row->kas_kecil_kredit, 0, ',', '.') }}
                                        </a>
                                    @else
                                        {{ number_format($row->kas_kecil_kredit, 0, ',', '.') }}
                                    @endif
                                </td>
                                <td class="number-cell text-right">
                                    @if ($row->bank_debit != 0)
                                        <a href="{{ route('neraca-lajur-piutang.detail-bank', ['coa_id' => $row->id, 'month' => $this->month, 'year' => $this->year, 'type' => 'debit', 'from' => request()->is('app/*') ? 'app' : 'admin', 'entity' => $this->entity]) }}"
                                           target="_blank"
                                           class="text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300 hover:underline font-semibold transition-colors"
                                           title="Klik untuk melihat detail transaksi bank (Debit)">
                                            {{ number_format($row->bank_debit, 0, ',', '.') }}
                                        </a>
                                    @else
                                        {{ number_format($row->bank_debit, 0, ',', '.') }}
                                    @endif
                                </td>
                                <td class="number-cell text-right">
                                    @if ($row->bank_kredit != 0)
                                        <a href="{{ route('neraca-lajur-piutang.detail-bank', ['coa_id' => $row->id, 'month' => $this->month, 'year' => $this->year, 'type' => 'kredit', 'from' => request()->is('app/*') ? 'app' : 'admin', 'entity' => $this->entity]) }}"
                                           target="_blank"
                                           class="text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300 hover:underline font-semibold transition-colors"
                                           title="Klik untuk melihat detail transaksi bank (Kredit)">
                                            {{ number_format($row->bank_kredit, 0, ',', '.') }}
                                        </a>
                                    @else
                                        {{ number_format($row->bank_kredit, 0, ',', '.') }}
                                    @endif
                                </td>
                                <td class="number-cell text-right">
                                    @if ($row->bmt_debit != 0)
                                        <a href="{{ route('neraca-lajur-piutang.detail-bmt', ['coa_id' => $row->id, 'month' => $this->month, 'year' => $this->year, 'type' => 'debit', 'from' => request()->is('app/*') ? 'app' : 'admin', 'entity' => $this->entity]) }}"
                                           target="_blank"
                                           class="text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300 hover:underline font-semibold transition-colors"
                                           title="Klik untuk melihat detail transaksi BMT (Debit)">
                                            {{ number_format($row->bmt_debit, 0, ',', '.') }}
                                        </a>
                                    @else
                                        {{ number_format($row->bmt_debit, 0, ',', '.') }}
                                    @endif
                                </td>
                                <td class="number-cell text-right">
                                    @if ($row->bmt_kredit != 0)
                                        <a href="{{ route('neraca-lajur-piutang.detail-bmt', ['coa_id' => $row->id, 'month' => $this->month, 'year' => $this->year, 'type' => 'kredit', 'from' => request()->is('app/*') ? 'app' : 'admin', 'entity' => $this->entity]) }}"
                                           target="_blank"
                                           class="text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300 hover:underline font-semibold transition-colors"
                                           title="Klik untuk melihat detail transaksi BMT (Kredit)">
                                            {{ number_format($row->bmt_kredit, 0, ',', '.') }}
                                        </a>
                                    @else
                                        {{ number_format($row->bmt_kredit, 0, ',', '.') }}
                                    @endif
                                </td>
                                <td class="number-cell text-right jp-col">
                                    @if ($row->jurnal_pendapatan_debit != 0)
                                        <a href="{{ route('neraca-lajur-piutang.detail-jurnal-pendapatan', ['coa_id' => $row->id, 'month' => $this->month, 'year' => $this->year, 'type' => 'debit', 'from' => request()->is('app/*') ? 'app' : 'admin', 'entity' => $this->entity]) }}"
                                           target="_blank"
                                           class="text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300 hover:underline font-semibold transition-colors"
                                           title="Klik untuk melihat detail transaksi Jurnal Pendapatan (Debit)">
                                            {{ number_format($row->jurnal_pendapatan_debit, 0, ',', '.') }}
                                        </a>
                                    @else
                                        {{ number_format($row->jurnal_pendapatan_debit, 0, ',', '.') }}
                                    @endif
                                </td>
                                <td class="number-cell text-right jp-col">
                                    @if ($row->jurnal_pendapatan_kredit != 0)
                                        <a href="{{ route('neraca-lajur-piutang.detail-jurnal-pendapatan', ['coa_id' => $row->id, 'month' => $this->month, 'year' => $this->year, 'type' => 'kredit', 'from' => request()->is('app/*') ? 'app' : 'admin', 'entity' => $this->entity]) }}"
                                           target="_blank"
                                           class="text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300 hover:underline font-semibold transition-colors"
                                           title="Klik untuk melihat detail transaksi Jurnal Pendapatan (Kredit)">
                                            {{ number_format($row->jurnal_pendapatan_kredit, 0, ',', '.') }}
                                        </a>
                                    @else
                                        {{ number_format($row->jurnal_pendapatan_kredit, 0, ',', '.') }}
                                    @endif
                                </td>
                                <td class="number-cell text-right">
                                    {{ number_format($row->jurnal_umum_debit, 0, ',', '.') }}</td>
                                <td class="number-cell text-right">
                                    {{ number_format($row->jurnal_umum_kredit, 0, ',', '.') }}</td>
                                <td class="number-cell text-right">
                                    {{ number_format($neracaSebelumAJEDebit, 0, ',', '.') }}</td>
                                <td class="number-cell text-right">
                                    {{ number_format($neracaSebelumAJEKredit, 0, ',', '.') }}</td>
                                <td class="number-cell text-right">{{ number_format($row->aje_debit, 0, ',', '.') }}
                                </td>
                                <td class="number-cell text-right">{{ number_format($row->aje_kredit, 0, ',', '.') }}
                                </td>
                                <td class="number-cell text-right">
                                    {{ number_format($neracaSetelahAJEDebit, 0, ',', '.') }}</td>
                                <td class="number-cell text-right">
                                    {{ number_format($neracaSetelahAJEKredit, 0, ',', '.') }}</td>
                                <td class="number-cell text-right">{{ number_format($neracaDebit, 0, ',', '.') }}</td>
                                <td class="number-cell text-right">{{ number_format($neracaKredit, 0, ',', '.') }}
                                </td>
                                <td class="number-cell text-right">{{ number_format($labaRugiDebit, 0, ',', '.') }}
                                </td>
                                <td class="number-cell text-right">{{ number_format($labaRugiKredit, 0, ',', '.') }}
                                </td>
                                <td class="number-cell text-right">
                                    {{ number_format($row->neraca_awal_bulan_depan_debit, 0, ',', '.') }}</td>
                                <td class="number-cell text-right">
                                    {{ number_format($row->neraca_awal_bulan_depan_kredit, 0, ',', '.') }}</td>
                            </tr>
                            @if (in_array($row->code, ['AO-108.3', 'AO-113', 'AO-127', 'AO-211', 'AO-305', 'AO-411', 'AO-526', 'AO-604']))
                                <tr class="separator-row-piutang">
                                    <td colspan="27"></td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    </div>
    <x-filament-actions::modals />
</x-filament-panels::page>
