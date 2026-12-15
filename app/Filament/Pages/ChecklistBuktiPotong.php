<?php

namespace App\Filament\Pages;

use App\Models\Invoice;
use App\Services\ChecklistBuktiPotongImportService;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Exceptions\Halt;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ChecklistBuktiPotong extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationIcon = 'heroicon-o-check-circle';

    protected static string $view = 'filament.pages.checklist-bukti-potong';

    protected static ?string $navigationGroup = 'Bagian Keuangan';

    protected static ?string $navigationLabel = 'Checklist Bukti Potong';

    protected static ?string $title = 'Checklist Bukti Potong';

    public ?array $importPreview = null;

    public ?string $importError = null;

    public array $skippedImportInvoiceIds = [];

    public bool $whatsappReportSent = false;

    public string $whatsappTarget = ChecklistBuktiPotongImportService::DEFAULT_WHATSAPP_REPORT_PHONE;

    public function updatedSkippedImportInvoiceIds(): void
    {
        $this->whatsappReportSent = false;
    }

    public function skipDiscrepancyInvoices(): void
    {
        $discrepancyIds = collect($this->importPreview['ready'] ?? [])
            ->where('has_discrepancy', true)
            ->pluck('invoice_id')
            ->map(fn ($id) => (string) $id)
            ->all();

        $this->skippedImportInvoiceIds = array_values(array_unique(array_merge(
            array_map('strval', $this->skippedImportInvoiceIds),
            $discrepancyIds
        )));
        $this->whatsappReportSent = false;
    }

    public function clearSkippedImportInvoices(): void
    {
        $this->skippedImportInvoiceIds = [];
        $this->whatsappReportSent = false;
    }

    public function sendSkippedReportToWhatsapp(): void
    {
        if (empty($this->importPreview)) {
            Notification::make()
                ->title('Belum ada data preview')
                ->warning()
                ->send();

            return;
        }

        $targetPhone = trim((string) ($this->mountedActionsData[0]['whatsapp_target'] ?? $this->whatsappTarget));
        if ($targetPhone === '') {
            $targetPhone = ChecklistBuktiPotongImportService::DEFAULT_WHATSAPP_REPORT_PHONE;
        }

        $result = app(ChecklistBuktiPotongImportService::class)->sendSkippedReportToWhatsapp(
            $this->importPreview,
            $this->skippedImportInvoiceIds,
            $targetPhone
        );

        if ($result['empty']) {
            Notification::make()
                ->title('Tidak ada data untuk dikirim')
                ->body($result['message'])
                ->warning()
                ->send();

            return;
        }

        if ($result['sent']) {
            $this->whatsappReportSent = true;
            Notification::make()
                ->title('Laporan terkirim ke WhatsApp')
                ->body("Daftar invoice yang dilewati / tidak dapat diimport berhasil dikirim ke {$targetPhone}.")
                ->success()
                ->send();
        } else {
            Notification::make()
                ->title('Gagal mengirim ke WhatsApp')
                ->body($result['message'] ?: 'Terjadi kesalahan saat menghubungi WhatsApp Gateway.')
                ->danger()
                ->send();
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('download_template')
                ->label('Download Template')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(fn (ChecklistBuktiPotongImportService $service) => $service->streamTemplate()),

            Action::make('import_excel')
                ->label('Import Excel')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('primary')
                ->modalHeading('Import Excel Checklist Bukti Potong PPh 23')
                ->modalWidth('5xl')
                ->modalSubmitAction(false)
                ->beforeFormFilled(function (): void {
                    $this->importPreview = null;
                    $this->importError = null;
                    $this->skippedImportInvoiceIds = [];
                    $this->whatsappReportSent = false;
                    $this->whatsappTarget = ChecklistBuktiPotongImportService::DEFAULT_WHATSAPP_REPORT_PHONE;
                })
                ->form([
                    Forms\Components\Wizard::make([
                        Forms\Components\Wizard\Step::make('Upload File Excel')
                            ->description('Pilih file Excel (.xlsx/.xls/.csv) format 3 kolom')
                            ->schema([
                                Forms\Components\Placeholder::make('import_rules')
                                    ->hiddenLabel()
                                    ->content(new HtmlString(
                                        '<div class="rounded-lg border border-blue-200 bg-blue-50 p-3 text-xs text-blue-800 dark:border-blue-800 dark:bg-blue-950/40 dark:text-blue-200">'
                                        .'<p class="font-semibold mb-1">Ketentuan Format Excel:</p>'
                                        .'<ul class="list-disc pl-4 space-y-0.5">'
                                        .'<li>Gunakan 3 kolom wajib: <code>tgl_bukti_potong</code>, <code>nominal</code>, dan <code>no_invoice</code> (pada sheet <strong>Rincian Bukti Potong</strong> atau sheet pertama).</li>'
                                        .'<li>Jika ada <code>no_invoice</code> yang sama di beberapa baris, nilai <code>nominal</code> akan otomatis dijumlahkan.</li>'
                                        .'<li>Invoice yang sudah ter-checklist bukti potongnya di sistem akan otomatis dilewati (skip).</li>'
                                        .'</ul>'
                                        .'</div>'
                                    )),
                                Forms\Components\FileUpload::make('file')
                                    ->label('File Excel / CSV')
                                    ->disk('local')
                                    ->directory('temp-imports/pph23')
                                    ->visibility('private')
                                    ->acceptedFileTypes([
                                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                                        'application/vnd.ms-excel',
                                        'text/csv',
                                        'text/plain',
                                        'application/csv',
                                    ])
                                    ->maxSize(5120)
                                    ->required(),
                            ])
                            ->afterValidation(function (Forms\Get $get): void {
                                $filePath = $this->resolveUploadedFilePath($get('file'));

                                if (! $filePath || ! is_file($filePath)) {
                                    $this->importPreview = null;
                                    $this->importError = 'File unggahan tidak dapat diakses.';

                                    Notification::make()
                                        ->title('Gagal membaca file')
                                        ->body($this->importError)
                                        ->danger()
                                        ->send();

                                    throw new Halt;
                                }

                                try {
                                    $this->importPreview = app(ChecklistBuktiPotongImportService::class)->preview($filePath);
                                    $this->importError = null;
                                    $this->skippedImportInvoiceIds = [];
                                    $this->whatsappReportSent = false;
                                } catch (\Throwable $e) {
                                    $this->importPreview = null;
                                    $this->importError = $e->getMessage();
                                    $this->skippedImportInvoiceIds = [];
                                    $this->whatsappReportSent = false;

                                    Notification::make()
                                        ->title('Format Excel tidak valid')
                                        ->body($e->getMessage())
                                        ->danger()
                                        ->send();

                                    throw new Halt;
                                }
                            }),

                        Forms\Components\Wizard\Step::make('Preview & Konfirmasi')
                            ->description('Periksa hasil pencocokan data sebelum disimpan')
                            ->schema([
                                Forms\Components\Placeholder::make('preview_table')
                                    ->hiddenLabel()
                                    ->content(fn () => view('filament.components.checklist-pph23-import-preview', [
                                        'preview' => $this->importPreview,
                                        'error' => $this->importError,
                                        'skippedInvoiceIds' => $this->skippedImportInvoiceIds,
                                        'whatsappReportSent' => $this->whatsappReportSent,
                                        'whatsappTarget' => $this->whatsappTarget,
                                    ])),
                                Forms\Components\Grid::make(2)
                                    ->schema([
                                        Toggle::make('send_whatsapp_report')
                                            ->label('Kirim data dilewati / sudah checklist / gagal ke WhatsApp saat Proses Import')
                                            ->default(true)
                                            ->inline(false),
                                        TextInput::make('whatsapp_target')
                                            ->label('Nomor WhatsApp Tujuan')
                                            ->default(ChecklistBuktiPotongImportService::DEFAULT_WHATSAPP_REPORT_PHONE)
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(function (?string $state): void {
                                                $this->whatsappTarget = trim((string) $state) !== ''
                                                    ? trim((string) $state)
                                                    : ChecklistBuktiPotongImportService::DEFAULT_WHATSAPP_REPORT_PHONE;
                                            }),
                                    ]),
                            ]),
                    ])
                        ->submitAction(new HtmlString(
                            Blade::render('<x-filament::button type="submit" size="sm" color="success">Proses Import</x-filament::button>')
                        )),
                ])
                ->action(function (array $data, ChecklistBuktiPotongImportService $service): void {
                    $storedFile = $data['file'] ?? null;

                    try {
                        $readyItems = $this->importPreview['ready'] ?? [];
                        $alreadySkippedInPreview = (int) ($this->importPreview['summary']['already_checked_count'] ?? 0);
                        $shouldSendWa = (bool) ($data['send_whatsapp_report'] ?? false) && ! $this->whatsappReportSent;
                        $targetPhone = trim((string) ($data['whatsapp_target'] ?? $this->whatsappTarget));
                        if ($targetPhone === '') {
                            $targetPhone = ChecklistBuktiPotongImportService::DEFAULT_WHATSAPP_REPORT_PHONE;
                        }

                        $sendWaReport = function () use ($service, $shouldSendWa, $targetPhone): ?string {
                            if (! $shouldSendWa || empty($this->importPreview)) {
                                return null;
                            }

                            $waResult = $service->sendSkippedReportToWhatsapp(
                                $this->importPreview,
                                $this->skippedImportInvoiceIds,
                                $targetPhone
                            );

                            if ($waResult['empty']) {
                                return null;
                            }

                            if ($waResult['sent']) {
                                return " Laporan WA terkirim ke {$targetPhone}.";
                            }

                            Notification::make()
                                ->title('Gagal mengirim laporan WhatsApp')
                                ->body($waResult['message'] ?: 'Terjadi kesalahan saat menghubungi WhatsApp Gateway.')
                                ->warning()
                                ->send();

                            return null;
                        };

                        if (empty($readyItems)) {
                            $waNote = $sendWaReport() ?? '';
                            Notification::make()
                                ->title('Tidak ada data yang diimport')
                                ->body("Semua invoice yang cocok sudah ter-checklist ({$alreadySkippedInPreview} dilewati) atau tidak ditemukan.{$waNote}")
                                ->warning()
                                ->send();

                            return;
                        }

                        $result = $service->execute($readyItems, $this->skippedImportInvoiceIds);
                        $alreadyTotalSkipped = $alreadySkippedInPreview + $result['skipped_count'];
                        $manualSkippedCount = $result['manual_skipped_count'];
                        $waNote = $sendWaReport() ?? '';

                        if ($result['imported_count'] === 0) {
                            Notification::make()
                                ->title('Tidak ada data yang diimport')
                                ->body("{$manualSkippedCount} invoice ditandai lewati dan {$alreadyTotalSkipped} invoice sudah ter-checklist.{$waNote}")
                                ->warning()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title('Import Checklist Bukti Potong Selesai')
                            ->body(
                                "{$result['imported_count']} invoice berhasil di-checklist (Rp "
                                .number_format($result['imported_nominal'], 0, ',', '.')
                                ."), {$alreadyTotalSkipped} sudah checklist & {$manualSkippedCount} ditandai lewati.{$waNote}"
                            )
                            ->success()
                            ->send();

                        $this->resetTable();
                    } finally {
                        if (is_string($storedFile) && $storedFile !== '') {
                            Storage::disk('local')->delete($storedFile);
                        }
                        $this->importPreview = null;
                        $this->importError = null;
                        $this->skippedImportInvoiceIds = [];
                        $this->whatsappReportSent = false;
                    }
                }),
        ];
    }

    private function resolveUploadedFilePath(mixed $fileState): ?string
    {
        if ($fileState instanceof TemporaryUploadedFile) {
            return $fileState->getRealPath() ?: null;
        }

        if (is_array($fileState)) {
            $first = reset($fileState);

            return $this->resolveUploadedFilePath($first);
        }

        if (is_string($fileState) && $fileState !== '') {
            return Storage::disk('local')->path($fileState);
        }

        return null;
    }

    public static function getBaseQuery(): Builder
    {
        return Invoice::query()
            ->where('invoice_type', 'pt');
    }

    public function getStats(): array
    {
        $year = $this->tableFilters['year']['value'] ?? request('tableFilters.year.value', (string) date('Y'));

        $baseQuery = static::getBaseQuery()
            ->where('is_include_pph23', true)
            ->with('costListInvoices');

        if (! empty($year) && $year !== 'all') {
            $baseQuery->whereYear('invoice_date', (int) $year);
        }

        $records = $baseQuery->get();

        $totalChecked = $records->where('is_pph23_checked', true)->sum(fn ($record) => $record->total_amount) / 98 * 2;
        $totalUnchecked = $records->where(fn ($record) => ! $record->is_pph23_checked)->sum(fn ($record) => $record->total_amount) / 98 * 2;

        return [
            'checked' => $totalChecked,
            'unchecked' => $totalUnchecked,
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(static::getBaseQuery())
            ->columns([
                TextColumn::make('invoice_date')
                    ->label('Tanggal Invoice')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('invoice_number')
                    ->label('No Invoice')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('client_name')
                    ->label('Nama Klien (PT)')
                    ->getStateUsing(fn ($record) => $record->client_name)
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('client', function ($q) use ($search) {
                            $q->where('company_name', 'like', "%{$search}%");
                        })->orWhereHas('mou.client', function ($q) use ($search) {
                            $q->where('company_name', 'like', "%{$search}%");
                        });
                    }),
                TextColumn::make('description')
                    ->label('Deskripsi')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('total_amount')
                    ->label('Nilai Invoice')
                    ->money('IDR', locale: 'id')
                    ->getStateUsing(fn ($record) => $record->total_amount),
                TextColumn::make('nominal_pph23')
                    ->label('Nominal PPh23')
                    ->money('IDR', locale: 'id')
                    ->getStateUsing(fn ($record) => $record->total_amount / 98 * 2),
                TextColumn::make('nominal_bukti_potong_pph23')
                    ->label('Nominal Bukti Potong PPh23')
                    ->money('IDR', locale: 'id')
                    ->getStateUsing(fn ($record) => $record->nominal_bukti_potong_pph23),
                Tables\Columns\ToggleColumn::make('is_include_pph23')
                    ->label('Include PPh23'),
                Tables\Columns\IconColumn::make('is_pph23_checked')
                    ->label('Checklist PPh23')
                    ->boolean()
                    ->action(
                        Tables\Actions\Action::make('toggleChecklist')
                            ->form(fn ($record) => [
                                Toggle::make('is_pph23_checked')
                                    ->label('Sudah Checklist PPh23')
                                    ->default(fn ($record) => $record->is_pph23_checked)
                                    ->reactive(),
                                DatePicker::make('tanggal_bukti_potong_pph23')
                                    ->label('Tanggal Bukti Potong')
                                    ->default(fn ($record) => $record->tanggal_bukti_potong_pph23)
                                    ->visible(fn ($get) => $get('is_pph23_checked') === true)
                                    ->required(),
                                TextInput::make('link_bukti_potong_pph23')
                                    ->label('Link Bukti Potong')
                                    ->url()
                                    ->placeholder('https://...')
                                    ->default(fn ($record) => $record->link_bukti_potong_pph23)
                                    ->visible(fn ($get) => $get('is_pph23_checked') === true),
                                TextInput::make('nominal_bukti_potong_pph23')
                                    ->label('Nominal Bukti Potong')
                                    ->numeric()
                                    ->default(fn ($record) => $record->nominal_bukti_potong_pph23 ?? round($record->total_amount / 98 * 2))
                                    ->visible(fn ($get) => $get('is_pph23_checked') === true),
                            ])
                            ->modalHeading('Checklist PPh23')
                            ->action(function ($record, array $data) {
                                $isChecked = $data['is_pph23_checked'];
                                $record->update([
                                    'is_pph23_checked' => $isChecked,
                                    'tanggal_bukti_potong_pph23' => $isChecked ? $data['tanggal_bukti_potong_pph23'] : null,
                                    'link_bukti_potong_pph23' => $isChecked ? $data['link_bukti_potong_pph23'] : null,
                                    'nominal_bukti_potong_pph23' => $isChecked ? $data['nominal_bukti_potong_pph23'] : null,
                                ]);
                            })
                    )
                    ->sortable(),
                TextColumn::make('tanggal_bukti_potong_pph23')
                    ->label('Tgl Bukti Potong')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('link_bukti_potong_pph23')
                    ->label('Link Bukti Potong')
                    ->formatStateUsing(fn ($state) => $state ? 'View' : null)
                    ->url(fn ($record) => $record->link_bukti_potong_pph23, true)
                    ->color('primary')
                    ->icon('heroicon-m-link')
                    ->placeholder('-'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('year')
                    ->label('Tahun Invoice')
                    ->options(function () {
                        $years = Invoice::query()
                            ->selectRaw('YEAR(invoice_date) as year')
                            ->whereNotNull('invoice_date')
                            ->distinct()
                            ->orderBy('year', 'desc')
                            ->pluck('year', 'year')
                            ->toArray();

                        $currentYear = (int) date('Y');
                        if (! isset($years[$currentYear])) {
                            $years[$currentYear] = (string) $currentYear;
                            krsort($years);
                        }

                        return ['all' => 'Semua Tahun'] + $years;
                    })
                    ->default((string) date('Y'))
                    ->query(function (Builder $query, array $data) {
                        $year = $data['value'] ?? (string) date('Y');
                        if (! empty($year) && $year !== 'all') {
                            $query->whereYear('invoice_date', (int) $year);
                        }
                    }),
                Tables\Filters\Filter::make('belum_checklist')
                    ->label('Belum Checklist')
                    ->query(fn (Builder $query) => $query->where('is_pph23_checked', false))
                    ->toggle(),
            ])
            ->actions([
                Tables\Actions\Action::make('viewDetails')
                    ->label('Detail')
                    ->icon('heroicon-o-eye')
                    ->color('info')
                    ->modalContent(fn ($record) => view('filament.components.invoice-details', ['record' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
                    ->modalHeading('Detail Invoice'),
            ])
            ->bulkActions([]);
    }
}
