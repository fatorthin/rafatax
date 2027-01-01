<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ClientResource\Pages;
use App\Models\Client;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\HtmlString;

class ClientResource extends Resource
{
    protected static ?string $model = Client::class;

    protected static ?string $navigationGroup = 'Bagian Keuangan';

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $navigationLabel = 'Daftar Klien';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('code')
                    ->label('Kode Klien')
                    ->required()
                    ->readOnly()
                    ->helperText('Kode akan otomatis dibuat setelah memilih Jenis Klien.')
                    ->unique(ignoreRecord: true)
                    ->suffixAction(
                        Forms\Components\Actions\Action::make('regenerateCode')
                            ->icon('heroicon-m-arrow-path')
                            ->color('info')
                            ->tooltip('Regenerate Code')
                            ->action(function (Forms\Get $get, Forms\Set $set) {
                                $type = $get('type');
                                if (! $type) {
                                    return;
                                }

                                $prefix = match ($type) {
                                    'pt' => 'PT',
                                    'kkp' => 'AO',
                                    default => null,
                                };

                                if (! $prefix) {
                                    return;
                                }

                                $lastClient = Client::withTrashed()
                                    ->where('type', $type)
                                    ->where('code', 'like', "{$prefix}-%")
                                    ->orderByRaw("CAST(SUBSTRING_INDEX(code, '-', -1) AS UNSIGNED) DESC")
                                    ->first();

                                $number = 1;

                                if ($lastClient) {
                                    $parts = explode('-', $lastClient->code);
                                    $lastNumber = (int) end($parts);
                                    $number = $lastNumber + 1;
                                }

                                $set('code', sprintf('%s-%03d', $prefix, $number));
                            })
                    ), // Ignore current record on edit
                Forms\Components\TextInput::make('company_name')
                    ->label('Nama Perusahaan')
                    ->required()
                    ->unique(ignoreRecord: true), // Ignore current record on edit
                Forms\Components\Textarea::make('address')
                    ->label('Alamat Perusahaan')
                    ->rows(3),
                Forms\Components\TextInput::make('contact_person')->required()
                    ->label('Contact Person'),
                Forms\Components\TextInput::make('phone')
                    ->label('No WA Contact Person')
                    ->tel()
                    ->required(),
                Forms\Components\TextInput::make('owner_name')
                    ->label('Nama Pimpinan')
                    ->required(),
                Forms\Components\TextInput::make('owner_role')
                    ->label('Jabatan Pimpinan')
                    ->required(),
                Forms\Components\TextInput::make('npwp')
                    ->label('No NPWP')
                    ->numeric()
                    ->required(),
                Forms\Components\Select::make('grade')
                    ->options(fn(?Client $record) => Client::getGradeOptions($record?->grade)),
                Forms\Components\Select::make('jenis_wp')
                    ->label('Jenis WP')
                    ->options([
                        'perseorangan' => 'Perseorangan',
                        'badan' => 'Badan',
                    ])
                    ->required(),
                Forms\Components\Select::make('type')
                    ->label('Jenis Klien')
                    ->options([
                        'pt' => 'PT',
                        'kkp' => 'KKP',
                    ])
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (Forms\Set $set, ?string $state) {
                        if (! $state) {
                            return;
                        }

                        $prefix = match ($state) {
                            'pt' => 'PT',
                            'kkp' => 'AO',
                            default => null,
                        };

                        if (! $prefix) {
                            return;
                        }

                        $lastClient = Client::withTrashed()
                            ->where('type', $state)
                            ->where('code', 'like', "{$prefix}-%")
                            ->orderByRaw("CAST(SUBSTRING_INDEX(code, '-', -1) AS UNSIGNED) DESC")
                            ->first();

                        $number = 1;

                        if ($lastClient) {
                            $parts = explode('-', $lastClient->code);
                            $lastNumber = (int) end($parts);
                            $number = $lastNumber + 1;
                        }

                        $set('code', sprintf('%s-%03d', $prefix, $number));
                    }),
                ...static::statusFormFields(),
                Forms\Components\Select::make('staff')
                    ->label('Staff Penanggung Jawab')
                    ->relationship('staff', 'name') // 'staff' adalah nama relasi, 'name' adalah kolom yang ditampilkan
                    ->multiple() // Memungkinkan pemilihan banyak staff
                    ->preload() // Opsional: memuat semua opsi di awal
                    ->searchable(), // Opsional: memungkinkan pencarian staff
                Forms\Components\Fieldset::make('Reporting')
                    ->label('Reporting Options')
                    ->columns(3) // Atur jumlah kolom sesuai kebutuhan
                    ->schema([
                        Forms\Components\Toggle::make('pph_25_reporting')
                            ->default(false)
                            ->label('PPh Pasal 25 Reporting'),
                        Forms\Components\Toggle::make('pph_23_reporting')
                            ->default(false)
                            ->label('PPh Pasal 23 Reporting'),
                        Forms\Components\Toggle::make('pph_21_reporting')
                            ->default(false)
                            ->label('PPh Pasal 21/Basil Reporting'),
                        Forms\Components\Toggle::make('pph_4_reporting')
                            ->default(false)
                            ->label('PPh Final Unifikasi Reporting'),
                        Forms\Components\Toggle::make('pph_final_omset_reporting')
                            ->default(false)
                            ->label('PPh Final Omset Reporting'),
                        Forms\Components\Toggle::make('pph_final_lainnya_reporting')
                            ->default(false)
                            ->label('PPh Final Lainnya Reporting'),
                        Forms\Components\Toggle::make('pph_22_reporting')
                            ->default(false)
                            ->label('PPh Pasal 22 Reporting'),
                        Forms\Components\Toggle::make('ppn_reporting')
                            ->default(false)
                            ->label('PPN Reporting'),
                        Forms\Components\Toggle::make('spt_reporting')
                            ->default(false)
                            ->label('SPT Tahunan Reporting'),
                        Forms\Components\Toggle::make('case_reporting')
                            ->default(false)
                            ->label('Case Reporting'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->description(new HtmlString('<style>.fi-ta-content { max-height: 75vh; overflow: auto !important; } .fi-ta-table thead { position: sticky; top: 0; z-index: 20; } .fi-ta-table thead th { background-color: #f9fafb; } .dark .fi-ta-table thead th { background-color: #18181b; }</style>'))
            ->columns([
                Tables\Columns\TextColumn::make('code')
                    ->searchable()
                    ->extraHeaderAttributes([
                        'style' => 'position: sticky; left: 0; z-index: 30; background-color: inherit;',
                        'class' => 'w-[100px] min-w-[100px]',
                    ])
                    ->extraAttributes([
                        'style' => 'position: sticky; left: 0; z-index: 10;',
                        'class' => 'bg-white dark:bg-gray-900 w-[100px] min-w-[100px]',
                    ]),
                Tables\Columns\TextColumn::make('company_name')
                    ->searchable()
                    ->extraHeaderAttributes([
                        'style' => 'position: sticky; left: 100px; z-index: 30; background-color: inherit; box-shadow: inset -2px 0 4px -2px rgba(0,0,0,0.1);',
                        'class' => 'w-[250px] min-w-[250px]',
                    ])
                    ->extraAttributes([
                        'style' => 'position: sticky; left: 100px; z-index: 10; font-weight: 500; box-shadow: inset -2px 0 4px -2px rgba(0,0,0,0.1);',
                        'class' => 'bg-white dark:bg-gray-900 w-[250px] min-w-[250px]',
                    ]),
                Tables\Columns\TextColumn::make('address')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('phone')
                    ->searchable(),
                Tables\Columns\TextColumn::make('owner_name')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('owner_role')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('contact_person')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('npwp')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('jenis_wp')
                    ->label('Jenis WP')
                    ->formatStateUsing(fn($state) => $state === 'perseorangan' ? 'Perseorangan' : 'Badan')
                    ->searchable(),
                Tables\Columns\TextColumn::make('grade')
                    ->searchable()
                    ->alignCenter(),
                Tables\Columns\TextColumn::make('type')
                    ->searchable()
                    ->alignCenter()
                    ->formatStateUsing(fn($state) => $state === 'pt' ? 'PT' : 'KKP'),
                Tables\Columns\TextColumn::make('mou_service_types')
                    ->label('Jenis Layanan')
                    ->getStateUsing(fn(Client $record) => $record->mou_service_types
                        ? implode(' · ', $record->mou_service_types)
                        : '-')
                    ->badge()
                    ->color(fn(Client $record) => match (true) {
                        in_array('Kasus', $record->mou_service_types, true) => 'warning',
                        in_array('Tahunan', $record->mou_service_types, true) => 'success',
                        in_array('Bulanan', $record->mou_service_types, true) => 'info',
                        default => 'gray',
                    })
                    ->searchable(false),
                Tables\Columns\IconColumn::make('pph_25_reporting')
                    ->label('PPh 25 Reporting')
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\IconColumn::make('pph_23_reporting')
                    ->label('PPh 23 Reporting')
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\IconColumn::make('pph_21_reporting')
                    ->label('PPh 21 Reporting')
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\IconColumn::make('pph_4_reporting')
                    ->label('PPh Final Unifikasi Reporting')
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\IconColumn::make('pph_final_omset_reporting')
                    ->label('PPh Final Omset Reporting')
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\IconColumn::make('pph_final_lainnya_reporting')
                    ->label('PPh Final Lainnya Reporting')
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\IconColumn::make('pph_22_reporting')
                    ->label('PPh 22 Reporting')
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\IconColumn::make('ppn_reporting')
                    ->label('PPN Reporting')
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\IconColumn::make('spt_reporting')
                    ->label('SPT Tahunan Reporting')
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('status')
                    ->searchable()
                    ->badge()
                    ->color(fn($state) => $state === 'active' ? 'success' : 'danger'),
                static::inactiveDateTableColumn(),
                Tables\Columns\TextColumn::make('staff.name')
                    ->label('Staff')
                    ->searchable()
                    ->wrap(),
                Tables\Columns\TextColumn::make('deleted_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\Filter::make('new_this_month')
                    ->label('Client Baru Bulan Ini')
                    ->query(fn(Builder $query): Builder => $query
                        ->whereYear('created_at', now()->year)
                        ->whereMonth('created_at', now()->month)),
                Tables\Filters\SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'active' => 'Aktif',
                        'inactive' => 'Tidak Aktif',
                        'pending' => 'Pending',
                    ]),
                Tables\Filters\SelectFilter::make('grade')
                    ->options(fn() => Client::getFilterGradeOptions()),
                Tables\Filters\SelectFilter::make('type')
                    ->options([
                        'pt' => 'PT',
                        'kkp' => 'KKP',
                    ]),
                Tables\Filters\SelectFilter::make('jenis_wp')
                    ->options([
                        'perseorangan' => 'Perseorangan',
                        'badan' => 'Badan',
                    ]),
                Tables\Filters\SelectFilter::make('mou_service_type')
                    ->label('Jenis Layanan')
                    ->options([
                        'bulanan' => 'Bulanan',
                        'tahunan' => 'Tahunan',
                        'kasus' => 'Kasus',
                        'none' => 'Tanpa Layanan',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $year = (int) now()->format('Y');

                        $approvedCurrentMous = fn(Builder $mouQuery) => $mouQuery
                            ->where('status', 'approved')
                            ->where(function (Builder $yearQuery) use ($year) {
                                $yearQuery
                                    ->whereYear('approved_date', $year)
                                    ->orWhere(function (Builder $fallbackQuery) use ($year) {
                                        $fallbackQuery
                                            ->whereNull('approved_date')
                                            ->whereYear('start_date', $year);
                                    });
                            });

                        return match ($data['value'] ?? null) {
                            'bulanan' => $query->whereHas('mous', function (Builder $mouQuery) use ($approvedCurrentMous) {
                                $approvedCurrentMous($mouQuery)->whereHas(
                                    'categoryMou',
                                    fn(Builder $categoryQuery) => $categoryQuery->where('name', 'like', '%Bulanan%')
                                );
                            }),
                            'tahunan' => $query->whereHas('mous', function (Builder $mouQuery) use ($approvedCurrentMous) {
                                $approvedCurrentMous($mouQuery)->whereHas(
                                    'categoryMou',
                                    fn(Builder $categoryQuery) => $categoryQuery
                                        ->where(fn(Builder $q) => $q
                                            ->where('name', 'like', '%SPT%')
                                            ->orWhere('name', 'like', '%Tahunan%'))
                                );
                            }),
                            'kasus' => $query->where(function (Builder $caseQuery) use ($approvedCurrentMous, $year) {
                                $caseQuery
                                    ->whereHas('caseProjects', fn(Builder $projectQuery) => $projectQuery
                                        ->where(function (Builder $dateQuery) use ($year) {
                                            $dateQuery
                                                ->whereYear('created_at', $year)
                                                ->orWhereYear('case_date', $year)
                                                ->orWhereYear('filling_drive', $year)
                                                ->orWhereYear('report_date', $year)
                                                ->orWhereYear('share_client_date', $year);
                                        }))
                                    ->orWhereHas('mous', function (Builder $mouQuery) use ($approvedCurrentMous) {
                                        $approvedCurrentMous($mouQuery)->whereHas(
                                            'categoryMou',
                                            fn(Builder $categoryQuery) => $categoryQuery
                                                ->where(fn(Builder $q) => $q
                                                    ->where('name', 'like', '%SP2DK%')
                                                    ->orWhere('name', 'like', '%Pembetulan%')
                                                    ->orWhere('name', 'like', '%Pemeriksaan%')
                                                    ->orWhere('name', 'like', '%Pemerikasaan%')
                                                    ->orWhere('name', 'like', '%Restitusi%')
                                                    ->orWhere('name', 'like', '%Keberatan%')
                                                    ->orWhere('name', 'like', '%Konsultasi%'))
                                        );
                                    });
                            }),
                            'none' => $query
                                ->whereDoesntHave('caseProjects')
                                ->whereDoesntHave('mous', function (Builder $mouQuery) use ($approvedCurrentMous) {
                                    $approvedCurrentMous($mouQuery)->whereHas(
                                        'categoryMou',
                                        fn(Builder $categoryQuery) => $categoryQuery
                                            ->where(fn(Builder $q) => $q
                                                ->where('name', 'like', '%Bulanan%')
                                                ->orWhere('name', 'like', '%SPT%')
                                                ->orWhere('name', 'like', '%Tahunan%')
                                                ->orWhere('name', 'like', '%SP2DK%')
                                                ->orWhere('name', 'like', '%Pembetulan%')
                                                ->orWhere('name', 'like', '%Pemeriksaan%')
                                                ->orWhere('name', 'like', '%Pemerikasaan%')
                                                ->orWhere('name', 'like', '%Restitusi%')
                                                ->orWhere('name', 'like', '%Keberatan%')
                                                ->orWhere('name', 'like', '%Konsultasi%'))
                                    );
                                }),
                            default => $query,
                        };
                    }),
                Tables\Filters\SelectFilter::make('pph_25_reporting')
                    ->options([
                        true => 'Yes',
                        false => 'No',
                    ]),
                Tables\Filters\SelectFilter::make('pph_21_reporting')
                    ->options([
                        true => 'Yes',
                        false => 'No',
                    ]),
                Tables\Filters\SelectFilter::make('ppn_reporting')
                    ->options([
                        true => 'Yes',
                        false => 'No',
                    ]),
                Tables\Filters\SelectFilter::make('case_reporting')
                    ->options([
                        true => 'Yes',
                        false => 'No',
                    ]),
                Tables\Filters\TrashedFilter::make(),
            ], layout: FiltersLayout::Modal)
            ->filtersFormColumns(2)
            ->actions([
                Tables\Actions\Action::make('detail')
                    ->label('Detail')
                    ->icon('heroicon-o-eye')
                    ->url(fn($record) => "/admin/clients/{$record->id}/detail")
                    ->color('info'),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                    Tables\Actions\ForceDeleteBulkAction::make(),
                    Tables\Actions\RestoreBulkAction::make(),
                ]),
            ]);
    }

    /**
     * Build shared status and conditional inactive date form fields.
     *
     * @return array<int, Forms\Components\Component>
     */
    public static function statusFormFields(): array
    {
        return [
            Forms\Components\Select::make('status')
                ->label('Status')
                ->options([
                    'active' => 'Active',
                    'inactive' => 'Inactive',
                    'pending' => 'Pending',
                    'batal' => 'Batal',
                ])
                ->default('pending')
                ->required()
                ->live()
                ->afterStateUpdated(function (Forms\Set $set, ?string $state): void {
                    if ($state !== 'inactive') {
                        $set('inactive_date', null);
                    }
                }),
            Forms\Components\DatePicker::make('inactive_date')
                ->label('Tanggal Inactive')
                ->native(false)
                ->displayFormat('d/m/Y')
                ->visible(fn (Forms\Get $get): bool => $get('status') === 'inactive')
                ->required(fn (Forms\Get $get): bool => $get('status') === 'inactive')
                ->dehydrateStateUsing(fn (Forms\Get $get, mixed $state): mixed => $get('status') === 'inactive' ? $state : null),
        ];
    }

    /**
     * Build shared table column for client inactive date.
     */
    public static function inactiveDateTableColumn(): Tables\Columns\TextColumn
    {
        return Tables\Columns\TextColumn::make('inactive_date')
            ->label('Tanggal Inactive')
            ->date('d/m/Y')
            ->sortable()
            ->placeholder('-')
            ->toggleable(isToggledHiddenByDefault: true);
    }

    /**
     * Build shared infolist entry for client inactive date.
     */
    public static function inactiveDateInfolistEntry(): \Filament\Infolists\Components\TextEntry
    {
        return \Filament\Infolists\Components\TextEntry::make('inactive_date')
            ->label('Tanggal Inactive')
            ->date('d F Y')
            ->weight('bold')
            ->visible(fn (?Client $record): bool => $record?->status === 'inactive' || filled($record?->inactive_date));
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListClients::route('/'),
            'create' => Pages\CreateClient::route('/create'),
            'edit' => Pages\EditClient::route('/{record}/edit'),
            'detail' => Pages\ClientDetail::route('/{record}/detail'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ])
            ->with([
                'mous.categoryMou',
                'caseProjects',
                'staff',
            ]);
    }
}
