<x-filament-panels::page>
    <style>
        .payroll-sticky { position: sticky; z-index: 10; background-color: #fff; }
        thead .payroll-sticky { z-index: 20; background-color: rgb(var(--gray-50)); }
        tr.bg-gray-50 .payroll-sticky { background-color: rgb(var(--gray-50)); }
        .payroll-sticky-last { box-shadow: inset -2px 0 4px -2px rgba(0, 0, 0, 0.15); }
        /* Nama panjang dibungkus supaya lebar kolom tetap */
        .payroll-sticky .fi-ta-text-item-label { white-space: normal; }

        .dark .payroll-sticky { background-color: rgb(var(--gray-900)); }
        .dark thead .payroll-sticky { background-image: linear-gradient(rgba(255, 255, 255, 0.05), rgba(255, 255, 255, 0.05)); }
        .dark tr.bg-gray-50 .payroll-sticky { background-color: rgb(var(--gray-900)); background-image: linear-gradient(rgba(255, 255, 255, 0.05), rgba(255, 255, 255, 0.05)); }
    </style>

    <div class="space-y-6">
        <x-filament::card>
            {{ $this->infolist }}
        </x-filament::card>

        <x-filament::card>
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-medium text-gray-900">Rincian Payroll</h3>
            </div>
            <div class="p-6">
                {{ $this->table }}
            </div>
        </x-filament::card>
    </div>
</x-filament-panels::page>
