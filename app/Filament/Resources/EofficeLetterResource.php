<?php

namespace App\Filament\Resources;

use App\Filament\Resources\EofficeLetterResource\Pages;
use App\Models\Client;
use App\Models\EofficeLetter;
use App\Models\EofficeLetterTemplate;
use App\Services\EofficeNumberGenerator;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Enums\ActionsPosition;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class EofficeLetterResource extends Resource
{
    protected static ?string $model = EofficeLetter::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationGroup = 'E-Office';

    protected static ?string $navigationLabel = 'Surat Keluar / Tanda Terima';

    protected static ?string $modelLabel = 'Surat E-Office';

    protected static ?string $pluralModelLabel = 'Daftar Surat E-Office';

    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form
            ->schema(self::getFormSchema());
    }

    public static function getFormSchema(): array
    {
        $defaultTemplate = self::getDefaultTemplate();

        return [
            Forms\Components\Section::make('Identitas & Jenis Surat')
                ->columns(2)
                ->schema([
                    Forms\Components\Select::make('letter_template_id')
                        ->label('Jenis / Template Surat')
                        ->options(fn () => EofficeLetterTemplate::query()
                            ->where('is_active', true)
                            ->orderBy('sort_order')
                            ->orderBy('name')
                            ->pluck('name', 'id'))
                        ->default($defaultTemplate?->id)
                        ->required()
                        ->searchable()
                        ->preload()
                        ->live()
                        ->afterStateUpdated(function ($state, Forms\Get $get, Forms\Set $set, string $operation) {
                            $template = $state ? EofficeLetterTemplate::find($state) : null;
                            if (! $template) {
                                return;
                            }

                            $newTitleOptions = $template->getTitleOptions();
                            $currentTitle = trim((string) ($get('document_title') ?? ''));

                            if (
                                $operation === 'create'
                                || $currentTitle === ''
                                || (count($newTitleOptions) > 1 && ! array_key_exists($currentTitle, $newTitleOptions))
                            ) {
                                $set('document_title', $template->document_title ?: 'TANDA TERIMA');
                            }

                            if ($operation === 'create') {
                                $set('letter_city', $template->default_city ?: 'Sukoharjo');

                                if (in_array($template->company_type, ['pt', 'kkp'], true)) {
                                    $set('company_type', $template->company_type);
                                }

                                if (! empty($template->default_signatures)) {
                                    $set('signatures', $template->default_signatures);
                                }

                                if ($template->form_type === EofficeLetterTemplate::FORM_RICH_TEXT) {
                                    $set('payload.body_html', $template->body_template ?? '');
                                }
                            }

                            self::refreshLetterNumber($get, $set, forceNew: $operation === 'create');
                        }),

                    Forms\Components\Radio::make('document_title')
                        ->label('Judul Cetak Surat')
                        ->options(fn (Forms\Get $get, ?string $state): array => self::getDocumentTitleOptions($get, $state))
                        ->default(fn () => $defaultTemplate?->document_title ?: 'TANDA TERIMA')
                        ->inline()
                        ->required(fn (Forms\Get $get): bool => self::hasMultipleTitleOptions($get))
                        ->visible(fn (Forms\Get $get): bool => self::hasMultipleTitleOptions($get))
                        ->dehydrated(fn (Forms\Get $get): bool => self::hasMultipleTitleOptions($get))
                        ->afterStateHydrated(function (Forms\Components\Radio $component, $state, ?EofficeLetter $record) {
                            if (blank($state) && $record) {
                                $component->state($record->resolved_document_title);
                            }
                        })
                        ->helperText('Pilih judul yang akan tercetak pada bagian atas surat.'),

                    Forms\Components\TextInput::make('document_title')
                        ->label('Judul Cetak Surat')
                        ->default(fn () => $defaultTemplate?->document_title ?: 'TANDA TERIMA')
                        ->maxLength(255)
                        ->required(fn (Forms\Get $get): bool => ! self::hasMultipleTitleOptions($get))
                        ->visible(fn (Forms\Get $get): bool => ! self::hasMultipleTitleOptions($get))
                        ->dehydrated(fn (Forms\Get $get): bool => ! self::hasMultipleTitleOptions($get))
                        ->afterStateHydrated(function (Forms\Components\TextInput $component, $state, ?EofficeLetter $record) {
                            if (blank($state) && $record) {
                                $component->state($record->resolved_document_title);
                            }
                        }),

                    Forms\Components\Radio::make('company_type')
                        ->label('Kop Surat & Format Perusahaan')
                        ->options(function (Forms\Get $get) {
                            $template = self::resolveTemplate($get('letter_template_id'));
                            $all = [
                                'pt' => 'PT Aghnia Oasis Konsultindo',
                                'kkp' => 'KKP Antin Okfitasari',
                            ];

                            if ($template && in_array($template->company_type, ['pt', 'kkp'], true)) {
                                return [$template->company_type => $all[$template->company_type]];
                            }

                            return $all;
                        })
                        ->default(fn () => $defaultTemplate?->resolveDefaultCompanyType('pt') ?? 'pt')
                        ->inline()
                        ->required()
                        ->live()
                        ->afterStateUpdated(function (Forms\Get $get, Forms\Set $set) {
                            self::refreshLetterNumber($get, $set);
                        }),

                    Forms\Components\TextInput::make('letter_number')
                        ->label('Nomor Surat')
                        ->required()
                        ->maxLength(255)
                        ->default(function () use ($defaultTemplate) {
                            if (! $defaultTemplate) {
                                return null;
                            }

                            $companyType = $defaultTemplate->resolveDefaultCompanyType('pt');

                            return EofficeNumberGenerator::generate($defaultTemplate, $companyType, now());
                        })
                        ->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule) => $rule->whereNull('deleted_at'))
                        ->helperText('Otomatis mengikuti format PT.AOK / KKP.AO, dan tetap dapat diubah manual bila diperlukan.')
                        ->suffixAction(
                            Forms\Components\Actions\Action::make('regenerate_letter_number')
                                ->label('Generate Ulang')
                                ->icon('heroicon-m-arrow-path')
                                ->tooltip('Generate ulang nomor urut otomatis')
                                ->action(function (Forms\Get $get, Forms\Set $set) {
                                    self::refreshLetterNumber($get, $set, forceNew: true);
                                })
                        ),

                    Forms\Components\TextInput::make('letter_city')
                        ->label('Tempat / Kota')
                        ->default($defaultTemplate?->default_city ?: 'Sukoharjo')
                        ->required()
                        ->maxLength(100),

                    Forms\Components\DatePicker::make('letter_date')
                        ->label('Tanggal Surat')
                        ->native(false)
                        ->displayFormat('d F Y')
                        ->default(now()->format('Y-m-d'))
                        ->required()
                        ->live()
                        ->afterStateUpdated(function (Forms\Get $get, Forms\Set $set) {
                            self::refreshLetterNumber($get, $set);
                        }),
                ]),

            Forms\Components\Section::make('Data Klien')
                ->columns(2)
                ->schema([
                    Forms\Components\Radio::make('client_input_type')
                        ->label('Sumber Data Klien')
                        ->options([
                            'database' => 'Pilih dari Sistem (Database Klien)',
                            'manual' => 'Input Manual',
                        ])
                        ->default('database')
                        ->inline()
                        ->live()
                        ->afterStateUpdated(function ($state, Forms\Set $set) {
                            if ($state === 'manual') {
                                $set('client_id', null);
                            }
                        })
                        ->columnSpanFull(),

                    Forms\Components\Select::make('client_id')
                        ->label('Pilih Klien')
                        ->searchable()
                        ->preload()
                        ->options(fn () => Client::query()
                            ->orderBy('company_name')
                            ->get()
                            ->mapWithKeys(fn (Client $client) => [
                                $client->id => trim(sprintf(
                                    '%s (%s) — %s',
                                    $client->company_name ?: $client->owner_name,
                                    $client->code ?: '-',
                                    strtoupper((string) ($client->type ?: 'PT'))
                                )),
                            ]))
                        ->visible(fn (Forms\Get $get): bool => ($get('client_input_type') ?? 'database') === 'database')
                        ->required(fn (Forms\Get $get): bool => ($get('client_input_type') ?? 'database') === 'database')
                        ->live()
                        ->dehydrateStateUsing(fn ($state, Forms\Get $get) => ($get('client_input_type') ?? 'database') === 'database' ? $state : null)
                        ->afterStateUpdated(function ($state, Forms\Get $get, Forms\Set $set) {
                            if (! $state) {
                                return;
                            }

                            $client = Client::find($state);
                            if (! $client) {
                                return;
                            }

                            $clientName = $client->company_name ?: ($client->owner_name ?? '');
                            $set('client_name', $clientName);
                            $set('client_npwp', $client->npwp ?? '');
                            $set('client_address', $client->address ?? '');

                            $template = self::resolveTemplate($get('letter_template_id'));
                            if (in_array($client->type, ['pt', 'kkp'], true)) {
                                if (! $template || $template->company_type === 'both' || $template->company_type === $client->type) {
                                    $set('company_type', $client->type);
                                }
                            }

                            self::prefillHandoverFirstItem($get, $set, $clientName);
                            self::refreshLetterNumber($get, $set);
                        })
                        ->columnSpanFull(),

                    Forms\Components\TextInput::make('client_name')
                        ->label('Nama Klien / Perusahaan')
                        ->required()
                        ->maxLength(255)
                        ->placeholder('Contoh: SUNWOO GARMENT INDONESIA PT'),

                    Forms\Components\TextInput::make('client_npwp')
                        ->label('NPWP')
                        ->maxLength(50)
                        ->placeholder('Contoh: 0742910524532000'),

                    Forms\Components\Textarea::make('client_address')
                        ->label('Alamat Klien (Opsional)')
                        ->rows(2)
                        ->visible(fn (Forms\Get $get): bool => ! self::isHandoverTemplate($get))
                        ->columnSpanFull(),
                ]),

            Forms\Components\Section::make('Isi Surat Tanda Terima')
                ->visible(fn (Forms\Get $get): bool => self::isHandoverTemplate($get))
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('payload.purpose')
                        ->label('Berkaitan Dengan (Keperluan)')
                        ->default('administrasi perpajakan')
                        ->required(fn (Forms\Get $get): bool => self::isHandoverTemplate($get))
                        ->placeholder('Contoh: administrasi perpajakan')
                        ->helperText('Akan tampil pada kalimat: "Disampaikan beberapa data berkaitan dengan [isian ini] dalam bentuk ..."'),

                    Forms\Components\TextInput::make('payload.delivery_type')
                        ->label('Bentuk Data')
                        ->default('hardfile')
                        ->required(fn (Forms\Get $get): bool => self::isHandoverTemplate($get))
                        ->placeholder('Contoh: hardfile / softfile / hardfile & softfile'),

                    Forms\Components\Repeater::make('payload.items')
                        ->label('Daftar Data / Dokumen (Poin 1, 2, ... dan Sub-item a, b, ...)')
                        ->schema([
                            Forms\Components\TextInput::make('title')
                                ->label('Judul Poin Utama (1, 2, 3, ...)')
                                ->required()
                                ->placeholder('Contoh: Data Hardfile Sunwoo Garment Indonesia PT, meliputi:'),

                            Forms\Components\Repeater::make('sub_items')
                                ->label('Rincian Sub-Item (a, b, c, ...)')
                                ->schema([
                                    Forms\Components\TextInput::make('text')
                                        ->label('Keterangan Item')
                                        ->required()
                                        ->placeholder('Contoh: File BPJS Ketenegakerjaan dan Kesehatan Tahun 2018-2019'),
                                ])
                                ->default([['text' => '']])
                                ->addActionLabel('Tambah Sub-Item')
                                ->reorderable()
                                ->collapsible(false),
                        ])
                        ->default([
                            [
                                'title' => '',
                                'sub_items' => [
                                    ['text' => ''],
                                ],
                            ],
                        ])
                        ->minItems(1)
                        ->addActionLabel('Tambah Poin Utama')
                        ->reorderable()
                        ->collapsible()
                        ->itemLabel(fn (array $state): ?string => filled($state['title'] ?? null) ? $state['title'] : 'Poin Data Baru')
                        ->columnSpanFull(),
                ]),

            Forms\Components\Section::make('Isi Surat')
                ->visible(fn (Forms\Get $get): bool => ! self::isHandoverTemplate($get))
                ->schema([
                    Forms\Components\TextInput::make('subject')
                        ->label('Perihal / Subjek')
                        ->maxLength(255)
                        ->placeholder('Contoh: Surat Keterangan / Pemberitahuan'),

                    Forms\Components\RichEditor::make('payload.body_html')
                        ->label('Konten Isi Surat')
                        ->required(fn (Forms\Get $get): bool => ! self::isHandoverTemplate($get))
                        ->helperText('Anda dapat memakai placeholder: {NOMOR_SURAT}, {NAMA_KLIEN}, {NPWP_KLIEN}, {ALAMAT_KLIEN}, {KOTA}, {TANGGAL}, {PERIHAL}, {PERUSAHAAN_PENGIRIM}')
                        ->toolbarButtons([
                            'bold',
                            'italic',
                            'underline',
                            'strike',
                            'bulletList',
                            'orderedList',
                            'h2',
                            'h3',
                            'redo',
                            'undo',
                        ])
                        ->columnSpanFull(),
                ]),

            Forms\Components\Section::make('Tanda Tangan (Penanda Tangan)')
                ->description('Default 2 pihak (Penerima Data & Pemberi Data). Anda dapat menambah beberapa penanda tangan sesuai kebutuhan. Kosongkan Nama Terang jika ingin dicetak sebagai "(                    )".')
                ->schema([
                    Forms\Components\Repeater::make('signatures')
                        ->label('Daftar Penanda Tangan')
                        ->schema([
                            Forms\Components\TextInput::make('role')
                                ->label('Peran / Keterangan')
                                ->required()
                                ->placeholder('Contoh: Penerima Data, / Pemberi Data / Mengetahui,')
                                ->columnSpan(4),
                            Forms\Components\TextInput::make('name')
                                ->label('Nama Terang (Opsional)')
                                ->placeholder('Kosongkan untuk tampil (          )')
                                ->columnSpan(4),
                            Forms\Components\TextInput::make('position')
                                ->label('Jabatan (Opsional)')
                                ->placeholder('Contoh: Direktur / Admin')
                                ->columnSpan(4),
                        ])
                        ->columns(12)
                        ->default($defaultTemplate?->default_signatures ?? [
                            ['role' => 'Penerima Data,', 'name' => '', 'position' => ''],
                            ['role' => 'Pemberi Data', 'name' => '', 'position' => ''],
                        ])
                        ->minItems(1)
                        ->addActionLabel('Tambah Penanda Tangan')
                        ->reorderable()
                        ->collapsible()
                        ->itemLabel(function (array $state): ?string {
                            $role = $state['role'] ?? 'Penanda Tangan';
                            $name = $state['name'] ?? '';

                            return filled($name) ? "{$role} ({$name})" : "{$role} (kosong)";
                        })
                        ->columnSpanFull(),
                ]),
        ];
    }

    public static function table(Table $table): Table
    {
        return self::configureTable($table, static::class);
    }

    public static function configureTable(Table $table, string $resourceClass = self::class): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('letter_number')
                    ->label('Nomor Surat')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->copyable(),
                Tables\Columns\TextColumn::make('template.name')
                    ->label('Jenis Surat')
                    ->badge()
                    ->color('info')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('document_title')
                    ->label('Judul Surat')
                    ->getStateUsing(fn (EofficeLetter $record): string => $record->resolved_document_title)
                    ->badge()
                    ->color(fn (string $state): string => str_contains(strtoupper($state), 'SERAH TERIMA') ? 'success' : 'gray')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('company_type')
                    ->label('Kop')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => strtoupper($state))
                    ->color(fn (string $state): string => $state === 'kkp' ? 'warning' : 'primary')
                    ->sortable(),
                Tables\Columns\TextColumn::make('client_name')
                    ->label('Nama Klien')
                    ->searchable()
                    ->sortable()
                    ->wrap(),
                Tables\Columns\TextColumn::make('client_npwp')
                    ->label('NPWP')
                    ->searchable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('letter_date')
                    ->label('Tanggal Surat')
                    ->date('d M Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('creator.name')
                    ->label('Dibuat Oleh')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('letter_template_id')
                    ->label('Jenis / Template Surat')
                    ->relationship('template', 'name'),
                Tables\Filters\SelectFilter::make('company_type')
                    ->label('Kop Surat')
                    ->options([
                        'pt' => 'PT Aghnia Oasis Konsultindo',
                        'kkp' => 'KKP Antin Okfitasari',
                    ]),
                Tables\Filters\Filter::make('period')
                    ->form([
                        Forms\Components\Select::make('month')
                            ->label('Bulan')
                            ->options([
                                '01' => 'Januari',
                                '02' => 'Februari',
                                '03' => 'Maret',
                                '04' => 'April',
                                '05' => 'Mei',
                                '06' => 'Juni',
                                '07' => 'Juli',
                                '08' => 'Agustus',
                                '09' => 'September',
                                '10' => 'Oktober',
                                '11' => 'November',
                                '12' => 'Desember',
                            ]),
                        Forms\Components\Select::make('year')
                            ->label('Tahun')
                            ->options(function () {
                                $years = range(date('Y') - 5, date('Y') + 5);

                                return array_combine($years, $years);
                            }),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['month'] ?? null,
                                fn (Builder $q, $month) => $q->whereMonth('letter_date', $month)
                            )
                            ->when(
                                $data['year'] ?? null,
                                fn (Builder $q, $year) => $q->whereYear('letter_date', $year)
                            );
                    }),
                Tables\Filters\TrashedFilter::make(),
            ])
            ->actions([
                Tables\Actions\Action::make('preview_pdf')
                    ->label('Preview')
                    ->icon('heroicon-o-eye')
                    ->color('info')
                    ->url(fn (EofficeLetter $record): string => route('eoffice.letters.preview', $record))
                    ->openUrlInNewTab(),
                Tables\Actions\Action::make('download_pdf')
                    ->label('PDF')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('success')
                    ->url(fn (EofficeLetter $record): string => route('eoffice.letters.download', $record))
                    ->openUrlInNewTab(),
                Tables\Actions\Action::make('duplicate')
                    ->label('Duplikat')
                    ->icon('heroicon-o-document-duplicate')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalHeading('Duplikat Surat?')
                    ->modalDescription('Membuat salinan surat ini dengan nomor surat otomatis baru dan tanggal hari ini.')
                    ->action(function (EofficeLetter $record, $livewire) {
                        $template = $record->template;
                        $newNumber = $template
                            ? EofficeNumberGenerator::generate($template, $record->company_type, now(), null, null, true)
                            : $record->letter_number . '-COPY';

                        $copy = $record->replicate(['letter_number', 'letter_date', 'created_by']);
                        $copy->letter_number = $newNumber;
                        $copy->letter_date = now()->format('Y-m-d');
                        $copy->created_by = auth()->id();
                        $copy->save();

                        Notification::make()
                            ->title('Surat berhasil diduplikat')
                            ->body("Nomor surat baru: {$copy->letter_number}")
                            ->success()
                            ->send();

                        return redirect($resourceClass::getUrl('edit', ['record' => $copy]));
                    }),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
                Tables\Actions\RestoreAction::make(),
            ], position: ActionsPosition::BeforeCells)
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                    Tables\Actions\RestoreBulkAction::make(),
                ]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEofficeLetters::route('/'),
            'create' => Pages\CreateEofficeLetter::route('/create'),
            'edit' => Pages\EditEofficeLetter::route('/{record}/edit'),
        ];
    }

    protected static function getDefaultTemplate(): ?EofficeLetterTemplate
    {
        try {
            return EofficeLetterTemplate::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->first();
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected static function resolveTemplate(mixed $templateId): ?EofficeLetterTemplate
    {
        if (! $templateId) {
            return self::getDefaultTemplate();
        }

        return EofficeLetterTemplate::find($templateId);
    }

    protected static function isHandoverTemplate(Forms\Get $get): bool
    {
        $template = self::resolveTemplate($get('letter_template_id'));

        if (! $template) {
            return true;
        }

        return $template->form_type === EofficeLetterTemplate::FORM_HANDOVER_RECEIPT;
    }

    protected static function hasMultipleTitleOptions(Forms\Get $get): bool
    {
        $template = self::resolveTemplate($get('letter_template_id'));

        if (! $template) {
            return false;
        }

        return count($template->getTitleOptions()) > 1;
    }

    /**
     * @return array<string, string>
     */
    protected static function getDocumentTitleOptions(Forms\Get $get, ?string $currentState = null): array
    {
        $template = self::resolveTemplate($get('letter_template_id'));
        $options = $template ? $template->getTitleOptions() : [];

        $current = trim((string) ($currentState ?? $get('document_title') ?? ''));
        if ($current !== '' && ! empty($options) && ! array_key_exists($current, $options)) {
            $options[$current] = $current;
        }

        return $options;
    }

    protected static function refreshLetterNumber(Forms\Get $get, Forms\Set $set, bool $forceNew = false): void
    {
        $template = self::resolveTemplate($get('letter_template_id'));
        if (! $template) {
            return;
        }

        $companyType = $get('company_type') ?: $template->resolveDefaultCompanyType('pt');
        $letterDate = $get('letter_date') ?: now();
        $recordId = $get('id');
        $currentNumber = $get('letter_number');

        $generated = EofficeNumberGenerator::generate(
            template: $template,
            companyType: $companyType,
            date: $letterDate,
            ignoreLetterId: is_numeric($recordId) ? (int) $recordId : null,
            currentNumber: $currentNumber,
            forceNew: $forceNew
        );

        $set('letter_number', $generated);
    }

    protected static function prefillHandoverFirstItem(Forms\Get $get, Forms\Set $set, string $clientName): void
    {
        if (! self::isHandoverTemplate($get) || $clientName === '') {
            return;
        }

        $items = $get('payload.items');
        if (! is_array($items) || empty($items)) {
            return;
        }

        $firstKey = array_key_first($items);
        $currentTitle = trim((string) ($items[$firstKey]['title'] ?? ''));

        if ($currentTitle === '' || preg_match('/^Data\s+.+,\s+meliputi:$/i', $currentTitle)) {
            $deliveryType = trim((string) ($get('payload.delivery_type') ?: 'Hardfile'));
            $deliveryLabel = ucfirst($deliveryType);
            $items[$firstKey]['title'] = "Data {$deliveryLabel} {$clientName}, meliputi:";
            $set('payload.items', $items);
        }
    }
}
