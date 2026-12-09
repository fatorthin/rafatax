@php
    $summary = $preview['summary'] ?? [];
    $ready = $preview['ready'] ?? [];
    $alreadyChecked = $preview['already_checked'] ?? [];
    $notFound = $preview['not_found'] ?? [];
    $outOfScope = $preview['out_of_scope'] ?? [];
    $ambiguous = $preview['ambiguous'] ?? [];
    $invalidRows = $preview['invalid_rows'] ?? [];
    $unmatchedCount = ($summary['not_found_count'] ?? 0)
        + ($summary['out_of_scope_count'] ?? 0)
        + ($summary['ambiguous_count'] ?? 0)
        + ($summary['invalid_rows_count'] ?? 0);
@endphp

@if (!empty($error))
    <div class="rounded-lg border border-danger-300 bg-danger-50 p-4 text-sm text-danger-800 dark:border-danger-700 dark:bg-danger-950/50 dark:text-danger-200">
        <p class="font-semibold">Gagal membaca file Excel</p>
        <p class="mt-1">{{ $error }}</p>
    </div>
@elseif (empty($preview))
    <div class="rounded-lg border border-gray-200 bg-gray-50 p-4 text-sm text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
        Silakan unggah file Excel terlebih dahulu untuk melihat preview pencocokan data.
    </div>
@else
    <div class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-gray-500 dark:text-gray-400">
            <span>
                Sheet: <strong class="text-gray-800 dark:text-gray-200">{{ $preview['sheet_name'] }}</strong>
                &bull; Total baris data: <strong class="text-gray-800 dark:text-gray-200">{{ number_format($preview['total_data_rows'] ?? 0) }}</strong>
                &bull; Invoice unik: <strong class="text-gray-800 dark:text-gray-200">{{ number_format($preview['unique_invoice_count'] ?? 0) }}</strong>
            </span>
        </div>

        <!-- Summary Cards -->
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 dark:border-emerald-800 dark:bg-emerald-950/40">
                <p class="text-xs font-medium text-emerald-700 dark:text-emerald-300">Siap Diimport</p>
                <p class="mt-1 text-xl font-bold text-emerald-900 dark:text-emerald-100">
                    {{ number_format($summary['ready_count'] ?? 0) }} invoice
                </p>
                <p class="mt-0.5 text-xs text-emerald-700 dark:text-emerald-300">
                    Rp {{ number_format($summary['ready_total_nominal'] ?? 0, 0, ',', '.') }}
                </p>
            </div>

            <div class="rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-800">
                <p class="text-xs font-medium text-gray-600 dark:text-gray-300">Dilewati (Sudah Checklist)</p>
                <p class="mt-1 text-xl font-bold text-gray-900 dark:text-white">
                    {{ number_format($summary['already_checked_count'] ?? 0) }} invoice
                </p>
                <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">Otomatis di-skip</p>
            </div>

            <div class="rounded-lg border border-amber-200 bg-amber-50 p-3 dark:border-amber-800 dark:bg-amber-950/40">
                <p class="text-xs font-medium text-amber-700 dark:text-amber-300">Selisih Nominal (&gt; Rp 10)</p>
                <p class="mt-1 text-xl font-bold text-amber-900 dark:text-amber-100">
                    {{ number_format($summary['discrepancy_count'] ?? 0) }} invoice
                </p>
                <p class="mt-0.5 text-xs text-amber-700 dark:text-amber-300">Tetap pakai nilai Excel</p>
            </div>

            <div class="rounded-lg border border-rose-200 bg-rose-50 p-3 dark:border-rose-800 dark:bg-rose-950/40">
                <p class="text-xs font-medium text-rose-700 dark:text-rose-300">Tidak Cocok / Invalid</p>
                <p class="mt-1 text-xl font-bold text-rose-900 dark:text-rose-100">
                    {{ number_format($unmatchedCount) }} item
                </p>
                <p class="mt-0.5 text-xs text-rose-700 dark:text-rose-300">Tidak diproses</p>
            </div>
        </div>

        @if (($summary['ready_count'] ?? 0) === 0)
            <div class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-200">
                Tidak ada invoice baru yang siap diimport. Semua data yang cocok sudah ter-checklist atau tidak ditemukan di daftar Checklist Bukti Potong PT.
            </div>
        @endif

        <!-- Ready Table -->
        @if (!empty($ready))
            <div>
                <h4 class="mb-2 text-sm font-semibold text-gray-900 dark:text-white">
                    Daftar Invoice Siap Diimport ({{ count($ready) }})
                </h4>
                <div class="max-h-72 overflow-auto rounded-lg border border-gray-200 dark:border-gray-700">
                    <table class="w-full text-left text-xs text-gray-600 dark:text-gray-300">
                        <thead class="sticky top-0 bg-gray-100 text-[11px] uppercase text-gray-700 dark:bg-gray-800 dark:text-gray-200">
                            <tr>
                                <th class="px-3 py-2">No Invoice</th>
                                <th class="px-3 py-2">Klien</th>
                                <th class="px-3 py-2">Tgl Bukti Potong</th>
                                <th class="px-3 py-2 text-right">Nominal Excel</th>
                                <th class="px-3 py-2 text-right">Estimasi (2/98)</th>
                                <th class="px-3 py-2 text-right">Status / Selisih</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                            @foreach ($ready as $item)
                                <tr class="bg-white hover:bg-gray-50 dark:bg-gray-900 dark:hover:bg-gray-800/70">
                                    <td class="px-3 py-2 font-medium text-gray-900 dark:text-white">
                                        <div>{{ $item['invoice_number'] }}</div>
                                        <div class="mt-0.5 flex flex-wrap gap-1">
                                            @if (($item['row_count'] ?? 1) > 1)
                                                <span class="inline-flex items-center rounded bg-blue-50 px-1.5 py-0.5 text-[10px] font-medium text-blue-700 dark:bg-blue-900/50 dark:text-blue-300">
                                                    Gabungan {{ $item['row_count'] }} baris
                                                </span>
                                            @endif
                                            @if (!empty($item['has_multiple_dates']))
                                                <span class="inline-flex items-center rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-medium text-amber-700 dark:bg-amber-900/50 dark:text-amber-300" title="Tanggal ditemukan: {{ implode(', ', $item['dates'] ?? []) }}">
                                                    Multi-tanggal (pakai terbaru)
                                                </span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="px-3 py-2">{{ $item['client_name'] ?: '-' }}</td>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        {{ \Carbon\Carbon::parse($item['tgl_bukti_potong'])->format('d/m/Y') }}
                                    </td>
                                    <td class="px-3 py-2 text-right font-semibold text-gray-900 dark:text-white whitespace-nowrap">
                                        Rp {{ number_format($item['nominal'], 0, ',', '.') }}
                                    </td>
                                    <td class="px-3 py-2 text-right whitespace-nowrap">
                                        Rp {{ number_format($item['estimated_pph23'], 0, ',', '.') }}
                                    </td>
                                    <td class="px-3 py-2 text-right whitespace-nowrap">
                                        @if (!empty($item['has_discrepancy']))
                                            <span class="inline-flex items-center rounded-md bg-amber-50 px-2 py-0.5 text-[11px] font-medium text-amber-800 ring-1 ring-inset ring-amber-600/20 dark:bg-amber-900/40 dark:text-amber-200">
                                                Selisih {{ $item['diff'] > 0 ? '+' : '' }}Rp {{ number_format($item['diff'], 0, ',', '.') }}
                                            </span>
                                        @else
                                            <span class="inline-flex items-center rounded-md bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-700 ring-1 ring-inset ring-emerald-600/20 dark:bg-emerald-900/40 dark:text-emerald-200">
                                                Cocok
                                            </span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <!-- Already Checked (Skipped) -->
        @if (!empty($alreadyChecked))
            <details class="rounded-lg border border-gray-200 dark:border-gray-700">
                <summary class="cursor-pointer bg-gray-50 px-3 py-2 text-xs font-semibold text-gray-700 dark:bg-gray-800 dark:text-gray-200">
                    Dilewati — Sudah Ter-checklist Sebelumnya ({{ count($alreadyChecked) }} invoice)
                </summary>
                <div class="max-h-52 overflow-auto">
                    <table class="w-full text-left text-xs text-gray-600 dark:text-gray-300">
                        <thead class="bg-gray-50 text-[11px] uppercase text-gray-600 dark:bg-gray-800/60 dark:text-gray-300">
                            <tr>
                                <th class="px-3 py-2">No Invoice</th>
                                <th class="px-3 py-2">Klien</th>
                                <th class="px-3 py-2">Tgl di Sistem</th>
                                <th class="px-3 py-2 text-right">Nominal Sistem</th>
                                <th class="px-3 py-2 text-right">Nominal Excel</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                            @foreach ($alreadyChecked as $item)
                                <tr class="bg-white dark:bg-gray-900">
                                    <td class="px-3 py-1.5 font-medium text-gray-900 dark:text-white">{{ $item['invoice_number'] }}</td>
                                    <td class="px-3 py-1.5">{{ $item['client_name'] ?: '-' }}</td>
                                    <td class="px-3 py-1.5 whitespace-nowrap">
                                        {{ !empty($item['db_tanggal_bukti_potong']) ? \Carbon\Carbon::parse($item['db_tanggal_bukti_potong'])->format('d/m/Y') : '-' }}
                                    </td>
                                    <td class="px-3 py-1.5 text-right whitespace-nowrap">
                                        Rp {{ number_format((float) ($item['db_nominal_bukti_potong'] ?? 0), 0, ',', '.') }}
                                    </td>
                                    <td class="px-3 py-1.5 text-right whitespace-nowrap">
                                        Rp {{ number_format($item['nominal'], 0, ',', '.') }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @endif

        <!-- Unmatched / Out of Scope / Ambiguous -->
        @php
            $problemInvoices = array_merge($notFound, $outOfScope, $ambiguous);
        @endphp
        @if (!empty($problemInvoices))
            <details class="rounded-lg border border-rose-200 dark:border-rose-800" open>
                <summary class="cursor-pointer bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-800 dark:bg-rose-950/40 dark:text-rose-200">
                    Tidak Dapat Diimport — Tidak Ditemukan / Di Luar Scope PT ({{ count($problemInvoices) }} invoice)
                </summary>
                <div class="max-h-48 overflow-auto">
                    <table class="w-full text-left text-xs text-gray-600 dark:text-gray-300">
                        <thead class="bg-rose-50/50 text-[11px] uppercase text-gray-700 dark:bg-gray-800 dark:text-gray-300">
                            <tr>
                                <th class="px-3 py-2">No Invoice</th>
                                <th class="px-3 py-2">Tgl Excel</th>
                                <th class="px-3 py-2 text-right">Nominal Excel</th>
                                <th class="px-3 py-2">Keterangan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                            @foreach ($problemInvoices as $item)
                                <tr class="bg-white dark:bg-gray-900">
                                    <td class="px-3 py-1.5 font-medium text-gray-900 dark:text-white">{{ $item['no_invoice'] }}</td>
                                    <td class="px-3 py-1.5 whitespace-nowrap">
                                        {{ \Carbon\Carbon::parse($item['tgl_bukti_potong'])->format('d/m/Y') }}
                                    </td>
                                    <td class="px-3 py-1.5 text-right whitespace-nowrap">
                                        Rp {{ number_format($item['nominal'], 0, ',', '.') }}
                                    </td>
                                    <td class="px-3 py-1.5 text-rose-700 dark:text-rose-300">{{ $item['reason'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @endif

        <!-- Invalid Rows -->
        @if (!empty($invalidRows))
            <details class="rounded-lg border border-rose-200 dark:border-rose-800" open>
                <summary class="cursor-pointer bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-800 dark:bg-rose-950/40 dark:text-rose-200">
                    Baris Excel Tidak Valid ({{ count($invalidRows) }} baris)
                </summary>
                <div class="max-h-48 overflow-auto">
                    <table class="w-full text-left text-xs text-gray-600 dark:text-gray-300">
                        <thead class="bg-rose-50/50 text-[11px] uppercase text-gray-700 dark:bg-gray-800 dark:text-gray-300">
                            <tr>
                                <th class="px-3 py-2">Baris</th>
                                <th class="px-3 py-2">No Invoice</th>
                                <th class="px-3 py-2">Tgl</th>
                                <th class="px-3 py-2">Nominal</th>
                                <th class="px-3 py-2">Alasan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                            @foreach ($invalidRows as $row)
                                <tr class="bg-white dark:bg-gray-900">
                                    <td class="px-3 py-1.5 font-medium">#{{ $row['row'] }}</td>
                                    <td class="px-3 py-1.5">{{ $row['no_invoice'] ?: '-' }}</td>
                                    <td class="px-3 py-1.5">{{ $row['tgl_bukti_potong'] ?: '-' }}</td>
                                    <td class="px-3 py-1.5">{{ $row['nominal'] ?: '-' }}</td>
                                    <td class="px-3 py-1.5 text-rose-700 dark:text-rose-300">{{ $row['reason'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @endif
    </div>
@endif
