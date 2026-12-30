<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Transaksi Jurnal Pendapatan: {{ $coa ? $coa->code . ' - ' . $coa->name : 'Semua Akun' }} ({{ $monthName }} {{ $year }})</title>
    <link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">
    <link rel="shortcut icon" href="{{ asset('images/favicon.png') }}" type="image/png">

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Plus Jakarta Sans', 'Outfit', 'sans-serif'],
                        heading: ['Outfit', 'sans-serif'],
                    },
                    colors: {
                        primary: {
                            50: '#eff6ff',
                            100: '#dbeafe',
                            200: '#bfdbfe',
                            300: '#93c5fd',
                            400: '#60a5fa',
                            500: '#3b82f6',
                            600: '#2563eb',
                            700: '#1d4ed8',
                            800: '#1e40af',
                            900: '#1e3a8a',
                        }
                    }
                }
            }
        };
    </script>

    <script>
        (function() {
            try {
                const savedTheme = localStorage.getItem('theme') || localStorage.getItem('cashReferenceTheme');
                const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
                const theme = savedTheme || (prefersDark ? 'dark' : 'light');

                if (theme === 'dark') {
                    document.documentElement.classList.add('dark');
                } else {
                    document.documentElement.classList.remove('dark');
                }
            } catch (e) {
                document.documentElement.classList.remove('dark');
            }
        })();

        function toggleTheme() {
            const isDark = document.documentElement.classList.toggle('dark');
            localStorage.setItem('theme', isDark ? 'dark' : 'light');
            localStorage.setItem('cashReferenceTheme', isDark ? 'dark' : 'light');
        }
    </script>

    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            transition: background-color 0.2s ease, color 0.2s ease;
        }

        .font-heading {
            font-family: 'Outfit', sans-serif;
        }

        .dark body {
            background-color: #0b0f19;
            color: #f3f4f6;
        }

        ::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }
        ::-webkit-scrollbar-track {
            background: rgba(0, 0, 0, 0.05);
        }
        .dark ::-webkit-scrollbar-track {
            background: rgba(255, 255, 255, 0.05);
        }
        ::-webkit-scrollbar-thumb {
            background: rgba(0, 0, 0, 0.2);
            border-radius: 4px;
        }
        .dark ::-webkit-scrollbar-thumb {
            background: rgba(255, 255, 255, 0.2);
        }
        ::-webkit-scrollbar-thumb:hover {
            background: rgba(0, 0, 0, 0.3);
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(6px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .animate-fade-in {
            animation: fadeIn 0.3s cubic-bezier(0.16, 1, 0.3, 1) forwards;
        }
    </style>
</head>

<body class="bg-slate-50 text-slate-800 antialiased min-h-screen">
    @php
        $isAdminRoute = request()->is('admin/*') || $from === 'admin';
        $entityParam = (!empty($entity) && $entity !== 'all') ? '&entity=' . $entity : '';
        $backUrl = url('/admin/cash-reports/neraca-lajur-piutang?month=' . $month . '&year=' . $year . $entityParam);
        if (!$isAdminRoute && $from === 'app') {
            $backUrl = url('/app/neraca-lajur-piutang?month=' . $month . '&year=' . $year . $entityParam);
        }

        $transactions = collect($transactions)->values();
        $summaryBySource = collect($summaryBySource)->all();

        $totalAmount = $transactions->sum('amount');
        $totalCount = $transactions->count();
    @endphp

    <!-- Top Navigation Bar -->
    <header class="sticky top-0 z-40 bg-white/80 dark:bg-slate-900/80 backdrop-blur-md border-b border-slate-200 dark:border-slate-800 shadow-sm transition-colors">
        <div class="w-full px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-16">
                <!-- Left: Back Button & Title -->
                <div class="flex items-center gap-3">
                    <a href="{{ $backUrl }}" 
                       class="inline-flex items-center justify-center w-9 h-9 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 transition-colors shadow-sm"
                       title="Kembali ke Neraca Lajur">
                        <i class="fa-solid fa-arrow-left text-sm"></i>
                    </a>
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold {{ $type === 'kredit' ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300 border border-amber-200 dark:border-amber-800' : 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900/40 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800' }}">
                                Kolom Jurnal Pendapatan {{ strtoupper($type) }}
                            </span>
                            @if(!empty($entity) && $entity !== 'all')
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold {{ $entity === 'pt' ? 'bg-purple-100 text-purple-800 dark:bg-purple-900/40 dark:text-purple-300 border border-purple-200 dark:border-purple-800' : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800' }}">
                                    Entitas: {{ strtoupper($entity) }}
                                </span>
                            @endif
                            <span class="text-xs text-slate-400 dark:text-slate-500">•</span>
                            <span class="text-xs font-medium text-slate-500 dark:text-slate-400">
                                {{ $monthName }} {{ $year }}
                            </span>
                        </div>
                        <h1 class="font-heading text-lg font-bold text-slate-900 dark:text-white leading-tight">
                            Detail Jurnal Pendapatan
                        </h1>
                    </div>
                </div>

                <!-- Right: Action Buttons -->
                <div class="flex items-center gap-2">
                    <!-- Export Excel -->
                    <a href="{{ route('neraca-lajur-piutang.detail-jurnal-pendapatan.export', request()->all()) }}"
                       class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold shadow-sm shadow-emerald-500/20 transition-all hover:scale-[1.02] active:scale-[0.98]">
                        <i class="fa-solid fa-file-excel text-sm"></i>
                        <span class="hidden sm:inline">Export Excel</span>
                    </a>

                    <!-- Kembali button -->
                    <a href="{{ $backUrl }}"
                       class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700/80 text-slate-700 dark:text-slate-200 text-xs font-medium transition-colors shadow-sm">
                        <i class="fa-solid fa-table-cells text-xs text-slate-400"></i>
                        <span class="hidden sm:inline">Neraca Lajur</span>
                    </a>

                    <!-- Theme Toggle -->
                    <button onclick="toggleTheme()" 
                            type="button"
                            class="inline-flex items-center justify-center w-9 h-9 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors shadow-sm"
                            title="Toggle Dark / Light Mode">
                        <i class="fa-solid fa-moon hidden dark:inline text-sm text-yellow-400"></i>
                        <i class="fa-solid fa-sun dark:hidden text-sm text-amber-500"></i>
                    </button>
                </div>
            </div>
        </div>
    </header>

    <!-- Main Container -->
    <main class="w-full px-4 sm:px-6 lg:px-8 py-6 space-y-6">
        
        <!-- Account Info Banner -->
        <div class="relative overflow-hidden rounded-2xl bg-gradient-to-r from-indigo-900 via-purple-900 to-slate-900 p-6 text-white shadow-xl">
            <div class="absolute -right-10 -bottom-10 w-64 h-64 bg-indigo-500/10 rounded-full blur-3xl pointer-events-none"></div>
            <div class="absolute right-40 -top-10 w-48 h-48 bg-purple-500/20 rounded-full blur-2xl pointer-events-none"></div>

            <div class="relative z-10 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2 mb-1">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium bg-indigo-500/20 border border-indigo-400/30 text-indigo-200">
                            <i class="fa-solid fa-hashtag text-[10px]"></i>
                            Kode Akun: {{ $coa ? $coa->code : 'Semua CoA' }}
                        </span>
                        @if($coa && $coa->groupCoa)
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-white/10 text-slate-300">
                                {{ $coa->groupCoa->name }}
                            </span>
                        @endif
                    </div>
                    <h2 class="font-heading text-2xl sm:text-3xl font-extrabold tracking-tight text-white">
                        {{ $coa ? $coa->name : 'Rekapitulasi Seluruh Transaksi Jurnal Pendapatan' }}
                    </h2>
                    <p class="text-sm text-indigo-200/80 mt-1 flex items-center gap-2">
                        <span><i class="fa-regular fa-calendar-days mr-1"></i> Periode {{ $monthName }} {{ $year }}</span>
                        <span>•</span>
                        <span><i class="fa-solid fa-book-open mr-1"></i> Jurnal Pendapatan Konsep Piutang (Invoice, Kas/Bank, PPh 23)</span>
                    </p>
                </div>

                <!-- Total Amount Pill -->
                <div class="flex flex-col sm:items-end justify-center bg-white/10 backdrop-blur-md rounded-xl p-4 border border-white/15 shadow-inner">
                    <span class="text-xs uppercase tracking-wider font-semibold text-indigo-200">
                        Total di Jurnal Pendapatan ({{ strtoupper($type) }})
                    </span>
                    <span class="font-heading text-2xl sm:text-3xl font-extrabold text-white tracking-tight mt-0.5">
                        Rp {{ number_format($totalAmount, 0, ',', '.') }}
                    </span>
                    <span class="text-xs text-indigo-200/80 mt-1">
                        dari total <strong class="text-white">{{ $totalCount }}</strong> transaksi
                    </span>
                </div>
            </div>
        </div>

        <!-- Section: Breakdown per Sumber -->
        @if(count($summaryBySource) > 0)
        <div>
            <div class="flex items-center justify-between mb-3">
                <div class="flex items-center gap-2">
                    <i class="fa-solid fa-chart-pie text-indigo-600 dark:text-indigo-400"></i>
                    <h3 class="font-heading text-base font-bold text-slate-900 dark:text-white">
                        Rincian Sumber Transaksi
                    </h3>
                    <span class="text-xs text-slate-400">({{ count($summaryBySource) }} Sumber Terlibat)</span>
                </div>
                <span class="text-xs text-slate-500 dark:text-slate-400">
                    Klik kartu untuk memfilter tabel
                </span>
            </div>

            <!-- Cards Grid -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-3.5">
                <!-- Card: Semua Sumber -->
                <div onclick="filterBySource(null)" 
                     id="card-source-all"
                     class="source-card active group cursor-pointer relative overflow-hidden rounded-xl border border-indigo-500 bg-indigo-50/70 dark:bg-indigo-950/40 p-4 transition-all duration-200 hover:shadow-md hover:-translate-y-0.5">
                    <div class="flex items-start justify-between">
                        <div>
                            <span class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 uppercase tracking-wider">Semua Sumber</span>
                            <div class="font-heading text-lg font-bold text-slate-900 dark:text-white mt-1">
                                Rp {{ number_format($totalAmount, 0, ',', '.') }}
                            </div>
                        </div>
                        <div class="w-8 h-8 rounded-lg bg-indigo-500 text-white flex items-center justify-center shadow-sm">
                            <i class="fa-solid fa-layer-group text-xs"></i>
                        </div>
                    </div>
                    <div class="mt-2 pt-2 border-t border-indigo-200/60 dark:border-indigo-900/60 flex items-center justify-between text-xs text-slate-500 dark:text-slate-400">
                        <span>{{ $totalCount }} transaksi</span>
                        <span class="font-semibold text-indigo-600 dark:text-indigo-400">100%</span>
                    </div>
                </div>

                <!-- Individual Source Cards -->
                @foreach($summaryBySource as $sKey => $sData)
                    @php
                        $percent = $totalAmount > 0 ? round(($sData['total_amount'] / $totalAmount) * 100, 1) : 0;
                        
                        $iconClass = match($sKey) {
                            'invoice'       => 'fa-file-invoice',
                            'cash_receipt'  => 'fa-money-bill-wave',
                            'pph23_invoice' => 'fa-receipt',
                            'pph23_checked' => 'fa-clipboard-check',
                            'mou_cancel'    => 'fa-ban',
                            default         => 'fa-tag'
                        };

                        $badgeBg = match($sKey) {
                            'invoice'       => 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-300',
                            'cash_receipt'  => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300',
                            'pph23_invoice' => 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
                            'pph23_checked' => 'bg-purple-100 text-purple-800 dark:bg-purple-900/40 dark:text-purple-300',
                            'mou_cancel'    => 'bg-rose-100 text-rose-800 dark:bg-rose-900/40 dark:text-rose-300',
                            default         => 'bg-slate-100 text-slate-800 dark:bg-slate-800 dark:text-slate-300'
                        };
                    @endphp
                    <div onclick="filterBySource('{{ $sKey }}')" 
                         id="card-source-{{ $sKey }}"
                         class="source-card cursor-pointer group relative overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-4 transition-all duration-200 hover:border-indigo-400 hover:shadow-md hover:-translate-y-0.5">
                        <div class="flex items-start justify-between">
                            <div class="truncate pr-2">
                                <span class="text-xs font-bold text-slate-800 dark:text-slate-200 truncate block">
                                    {{ $sData['name'] }}
                                </span>
                                <div class="font-heading text-lg font-bold text-slate-900 dark:text-white mt-1">
                                    Rp {{ number_format($sData['total_amount'], 0, ',', '.') }}
                                </div>
                            </div>
                            <div class="w-8 h-8 rounded-lg {{ $badgeBg }} flex items-center justify-center flex-shrink-0 shadow-sm">
                                <i class="fa-solid {{ $iconClass }} text-xs"></i>
                            </div>
                        </div>
                        <div class="mt-2 pt-2 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between text-xs text-slate-500 dark:text-slate-400">
                            <span>{{ $sData['count'] }} data</span>
                            <span class="font-semibold text-slate-700 dark:text-slate-300">{{ $percent }}%</span>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
        @endif

        <!-- Section: Detail Transactions Table -->
        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden transition-colors">
            
            <!-- Table Header Controls -->
            <div class="p-4 sm:p-5 border-b border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/50">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    
                    <!-- Search input -->
                    <div class="relative flex-1 max-w-lg">
                        <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400 dark:text-slate-500">
                            <i class="fa-solid fa-magnifying-glass text-xs"></i>
                        </div>
                        <input type="text" 
                               id="tableSearch" 
                               onkeyup="handleSearch()"
                               placeholder="Cari transaksi (keterangan, no invoice, klien, akun, nominal)..." 
                               class="w-full pl-9 pr-8 py-2 rounded-xl text-xs border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-200 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 dark:focus:ring-indigo-400 transition-all shadow-sm">
                        <button id="clearSearchBtn" onclick="clearSearch()" class="hidden absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 hover:text-slate-600">
                            <i class="fa-solid fa-circle-xmark text-xs"></i>
                        </button>
                    </div>

                    <!-- Right Info / Counters -->
                    <div class="flex items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
                        <span id="filteredCounter" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 font-medium">
                            <i class="fa-solid fa-list-check text-indigo-500"></i>
                            <span>Menampilkan <strong id="visibleCount" class="text-slate-800 dark:text-white">{{ $totalCount }}</strong> dari {{ $totalCount }} data</span>
                        </span>
                        <span class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-indigo-50 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-800 text-indigo-700 dark:text-indigo-300 font-semibold">
                            Total: <span id="visibleTotal">Rp {{ number_format($totalAmount, 0, ',', '.') }}</span>
                        </span>
                    </div>
                </div>
            </div>

            <!-- Table Container -->
            <div class="overflow-x-auto max-h-[650px] relative">
                <table class="w-full text-left border-collapse text-xs">
                    <thead class="sticky top-0 z-20 bg-slate-100/95 dark:bg-slate-800/95 backdrop-blur text-slate-700 dark:text-slate-200 border-b border-slate-200 dark:border-slate-700 font-bold uppercase tracking-wider text-[11px]">
                        <tr>
                            <th class="py-3 px-3 text-center w-12">No</th>
                            <th class="py-3 px-3 text-center w-28">Tanggal</th>
                            <th class="py-3 px-3 text-center w-36">Sumber</th>
                            <th class="py-3 px-3 w-40">No. Ref / Invoice</th>
                            <th class="py-3 px-3 w-56">Klien / Perusahaan</th>
                            <th class="py-3 px-3">Keterangan / Deskripsi</th>
                            <th class="py-3 px-3 text-center w-48">Akun Lawan (DR/CR)</th>
                            <th class="py-3 px-4 text-right w-40">Nominal (Rp)</th>
                        </tr>
                    </thead>
                    <tbody id="transactionTableBody" class="divide-y divide-slate-100 dark:divide-slate-800/60 font-normal">
                        @forelse($transactions as $index => $trx)
                            @php
                                $sourceKey = $trx['source'];
                                $searchData = strtolower(implode(' ', [
                                    $trx['source_label'],
                                    $trx['ref_number'] ?? '',
                                    $trx['client_name'] ?? '',
                                    $trx['description'] ?? '',
                                    $trx['debit_coa_code'] ?? '',
                                    $trx['credit_coa_code'] ?? '',
                                    \Carbon\Carbon::parse($trx['transaction_date'])->format('d/m/Y'),
                                    number_format($trx['amount'], 0, '', ''),
                                    number_format($trx['amount'], 0, ',', '.')
                                ]));
                                
                                $badgeColor = match($sourceKey) {
                                    'invoice'       => 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-300 border-blue-200 dark:border-blue-800',
                                    'cash_receipt'  => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800',
                                    'pph23_invoice' => 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300 border-amber-200 dark:border-amber-800',
                                    'pph23_checked' => 'bg-purple-100 text-purple-800 dark:bg-purple-900/40 dark:text-purple-300 border-purple-200 dark:border-purple-800',
                                    'mou_cancel'    => 'bg-rose-100 text-rose-800 dark:bg-rose-900/40 dark:text-rose-300',
                                    default         => 'bg-slate-100 text-slate-800 dark:bg-slate-800 dark:text-slate-300 border-slate-200 dark:border-slate-700'
                                };
                            @endphp
                            <tr class="trx-row hover:bg-indigo-50/50 dark:hover:bg-slate-800/60 transition-colors"
                                data-source-key="{{ $sourceKey }}"
                                data-amount="{{ $trx['amount'] }}"
                                data-search="{{ $searchData }}">
                                <td class="py-2.5 px-3 text-center text-slate-400 dark:text-slate-500 font-mono text-[11px] row-num">
                                    {{ $index + 1 }}
                                </td>
                                <td class="py-2.5 px-3 text-center whitespace-nowrap font-medium text-slate-600 dark:text-slate-300">
                                    {{ \Carbon\Carbon::parse($trx['transaction_date'])->format('d M Y') }}
                                </td>
                                <td class="py-2.5 px-3 text-center whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border {{ $badgeColor }}">
                                        {{ $trx['source_label'] }}
                                    </span>
                                </td>
                                <td class="py-2.5 px-3 whitespace-nowrap">
                                    @if($trx['ref_number'])
                                        <span class="inline-flex items-center gap-1 font-mono font-medium text-indigo-600 dark:text-indigo-400">
                                            <i class="fa-regular fa-file-lines text-[10px]"></i>
                                            {{ $trx['ref_number'] }}
                                        </span>
                                    @else
                                        <span class="text-slate-400 italic text-[11px]">-</span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3">
                                    @if($trx['client_name'])
                                        <span class="font-medium text-slate-800 dark:text-slate-200 line-clamp-1" title="{{ $trx['client_name'] }}">
                                            {{ $trx['client_name'] }}
                                        </span>
                                    @else
                                        <span class="text-slate-400 italic text-[11px]">-</span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3 text-slate-700 dark:text-slate-300">
                                    <div class="line-clamp-2" title="{{ $trx['description'] }}">
                                        {{ $trx['description'] }}
                                    </div>
                                </td>
                                <td class="py-2.5 px-3 text-center whitespace-nowrap font-mono text-[10px] text-slate-500 dark:text-slate-400">
                                    <span class="font-bold text-blue-600 dark:text-blue-400" title="{{ $trx['debit_coa_name'] }}">DR: {{ $trx['debit_coa_code'] }}</span>
                                    <span class="text-slate-300 dark:text-slate-600 mx-0.5">/</span>
                                    <span class="font-bold text-emerald-600 dark:text-emerald-400" title="{{ $trx['credit_coa_name'] }}">CR: {{ $trx['credit_coa_code'] }}</span>
                                </td>
                                <td class="py-2.5 px-4 text-right whitespace-nowrap font-mono font-bold text-slate-900 dark:text-white">
                                    Rp {{ number_format($trx['amount'], 0, ',', '.') }}
                                </td>
                            </tr>
                        @empty
                            <tr id="emptyInitialRow">
                                <td colspan="8" class="py-12 text-center text-slate-400 dark:text-slate-500">
                                    <i class="fa-regular fa-folder-open text-3xl mb-2 block"></i>
                                    Tidak ada transaksi jurnal pendapatan yang tercatat untuk akun ini pada periode {{ $monthName }} {{ $year }}.
                                </td>
                            </tr>
                        @endforelse

                        <!-- Empty state when filtered out -->
                        <tr id="noResultsRow" class="hidden">
                            <td colspan="8" class="py-12 text-center text-slate-400 dark:text-slate-500">
                                <i class="fa-solid fa-magnifying-glass text-3xl mb-2 text-slate-300 dark:text-slate-600 block"></i>
                                Tidak ditemukan transaksi yang cocok dengan kata kunci atau filter yang dipilih.
                                <div class="mt-2">
                                    <button onclick="resetFilters()" class="text-xs text-indigo-600 dark:text-indigo-400 hover:underline font-semibold">
                                        Reset Filter & Pencarian
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>

                    <!-- Table Footer Total -->
                    <tfoot class="sticky bottom-0 z-10 bg-slate-100/95 dark:bg-slate-800/95 backdrop-blur font-bold border-t-2 border-slate-300 dark:border-slate-700">
                        <tr>
                            <td colspan="7" class="py-3 px-4 text-right uppercase tracking-wider text-slate-700 dark:text-slate-300">
                                Total Transaksi Terfilter:
                            </td>
                            <td id="footerTotal" class="py-3 px-4 text-right font-mono text-sm text-slate-900 dark:text-white font-extrabold whitespace-nowrap">
                                Rp {{ number_format($totalAmount, 0, ',', '.') }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <!-- Back to Neraca Lajur Footer link -->
        <div class="flex items-center justify-between text-xs text-slate-500 dark:text-slate-400 pt-2">
            <div>
                Data bersumber dari Jurnal Pendapatan berbasis konsep Piutang (Invoice, Kas/Bank, PPh 23) pada modul Keuangan Rafatax.
            </div>
            <a href="{{ $backUrl }}" class="inline-flex items-center gap-1.5 text-indigo-600 dark:text-indigo-400 hover:underline font-medium">
                <i class="fa-solid fa-arrow-left text-[10px]"></i>
                Kembali ke Neraca Lajur (Konsep Piutang)
            </a>
        </div>
    </main>

    <!-- Client-side Interactive Filter & Search Script -->
    <script>
        let selectedSourceKey = null;

        function filterBySource(sourceKey) {
            selectedSourceKey = sourceKey;

            document.querySelectorAll('.source-card').forEach(card => {
                card.classList.remove('border-indigo-500', 'bg-indigo-50/70', 'dark:bg-indigo-950/40', 'ring-2', 'ring-indigo-400');
                card.classList.add('border-slate-200', 'dark:border-slate-800');
            });

            const activeCardId = sourceKey === null ? 'card-source-all' : 'card-source-' + sourceKey;
            const activeCard = document.getElementById(activeCardId);
            if (activeCard) {
                activeCard.classList.remove('border-slate-200', 'dark:border-slate-800');
                activeCard.classList.add('border-indigo-500', 'bg-indigo-50/70', 'dark:bg-indigo-950/40', 'ring-2', 'ring-indigo-400');
            }

            applyFilters();
        }

        function handleSearch() {
            const searchInput = document.getElementById('tableSearch');
            const clearBtn = document.getElementById('clearSearchBtn');
            if (searchInput.value.trim() !== '') {
                clearBtn.classList.remove('hidden');
            } else {
                clearBtn.classList.add('hidden');
            }
            applyFilters();
        }

        function clearSearch() {
            const searchInput = document.getElementById('tableSearch');
            searchInput.value = '';
            document.getElementById('clearSearchBtn').classList.add('hidden');
            applyFilters();
            searchInput.focus();
        }

        function resetFilters() {
            document.getElementById('tableSearch').value = '';
            document.getElementById('clearSearchBtn').classList.add('hidden');
            filterBySource(null);
        }

        function applyFilters() {
            const searchTerm = (document.getElementById('tableSearch').value || '').trim().toLowerCase();
            const rows = document.querySelectorAll('.trx-row');
            let visibleCount = 0;
            let visibleSum = 0;

            rows.forEach(row => {
                const rowSourceKey = row.getAttribute('data-source-key');
                const rowAmount = parseFloat(row.getAttribute('data-amount') || 0);
                const rowSearchData = row.getAttribute('data-search') || '';

                const matchesSource = (selectedSourceKey === null) || (String(rowSourceKey) === String(selectedSourceKey));
                const matchesSearch = !searchTerm || rowSearchData.includes(searchTerm);

                if (matchesSource && matchesSearch) {
                    row.style.display = '';
                    visibleCount++;
                    visibleSum += rowAmount;
                    
                    const numCell = row.querySelector('.row-num');
                    if (numCell) {
                        numCell.innerText = visibleCount;
                    }
                } else {
                    row.style.display = 'none';
                }
            });

            document.getElementById('visibleCount').innerText = visibleCount;
            const formattedTotal = 'Rp ' + new Intl.NumberFormat('id-ID').format(visibleSum);
            document.getElementById('visibleTotal').innerText = formattedTotal;
            document.getElementById('footerTotal').innerText = formattedTotal;

            const noResultsRow = document.getElementById('noResultsRow');
            if (noResultsRow) {
                if (visibleCount === 0 && rows.length > 0) {
                    noResultsRow.classList.remove('hidden');
                } else {
                    noResultsRow.classList.add('hidden');
                }
            }
        }
    </script>
</body>

</html>

