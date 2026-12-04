<?php

namespace App\Filament\Resources;

use Filament\Forms;
use App\Models\Client;
use App\Models\Memo;
use Filament\Tables;
use Filament\Forms\Form;
use Filament\Tables\Table;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Builder;
use Filament\Tables\Enums\ActionsPosition;
use Filament\Notifications\Notification;
use App\Jobs\SendMemoWhatsapp;
use App\Filament\Resources\MemoResource\Pages;
use App\Filament\Resources\MemoResource\RelationManagers;

class MemoResource extends Resource
{
    protected static ?string $model = Memo::class;

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $navigationGroup = 'Bagian Keuangan';

    protected static ?string $navigationLabel = 'Daftar Memo Kesepakatan';

    public static function form(Form $form): Form
    {
        return $form
            ->columns(1)
            ->schema([
                Forms\Components\TextInput::make('no_memo')
                    ->label('No Memo')
                    ->required()
                    ->readOnly()
                    ->dehydrated()
                    ->unique(ignoreRecord: true, modifyRuleUsing: function ($rule) {
                        return $rule->whereNull('deleted_at');
                    })
                    ->suffixAction(
                        Forms\Components\Actions\Action::make('regenerate_no_memo')
                            ->icon('heroicon-m-arrow-path')
                            ->action(function (Forms\Get $get, Forms\Set $set) {
                                $set('no_memo', null);
                                self::generateMemoNumber($get, $set);
                            })
                    ),
                Forms\Components\TextInput::make('description')
                    ->label('Deskripsi')
                    ->required(),
                ...self::getClientFormComponents(fn (Forms\Get $get, Forms\Set $set) => self::generateMemoNumber($get, $set)),
                Forms\Components\Radio::make('tipe_klien')
                    ->options([
                        'pt' => 'PT',
                        'kkp' => 'KKP',
                    ])
                    ->default('pt')
                    ->live()
                    ->afterStateUpdated(function (Forms\Get $get, Forms\Set $set) {
                        self::generateMemoNumber($get, $set);
                    })
                    ->required(),
                Forms\Components\DateTimePicker::make('tanggal_ttd')
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->label('Tanggal TTD')
                    ->live()
                    ->afterStateUpdated(function (Forms\Get $get, Forms\Set $set) {
                        self::generateMemoNumber($get, $set);
                    })
                    ->required(),
                Forms\Components\TextInput::make('total_fee')
                    ->label('Total Fee')
                    ->numeric()
                    ->required(),
                Forms\Components\Checkbox::make('is_memo_talangan')
                    ->label('Memo Talangan'),
                Forms\Components\Repeater::make('type_work')
                    ->label('Type Work')
                    ->schema([
                        Forms\Components\TextInput::make('work_detail')
                            ->required(),
                    ])
                    ->required(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->description(new \Illuminate\Support\HtmlString('<style>.fi-ta-content { max-height: 75vh; overflow: auto !important; } .fi-ta-table thead { position: sticky; top: 0; z-index: 20; } .fi-ta-table thead th { background-color: #f9fafb; } .dark .fi-ta-table thead th { background-color: #18181b; }</style>'))
            ->columns([
                Tables\Columns\TextColumn::make('no_memo')
                    ->label('No Memo')
                    ->searchable()
                    ->extraHeaderAttributes([
                        'style' => 'position: sticky; left: 0; z-index: 30; background-color: inherit; box-shadow: inset -2px 0 4px -2px rgba(0,0,0,0.1);',
                        'class' => 'w-[200px] min-w-[200px]'
                    ])
                    ->extraAttributes([
                        'style' => 'position: sticky; left: 0; z-index: 10; font-weight: 500; box-shadow: inset -2px 0 4px -2px rgba(0,0,0,0.1);',
                        'class' => 'bg-white dark:bg-gray-900 w-[200px] min-w-[200px]'
                    ]),
                Tables\Columns\TextColumn::make('description')
                    ->label('Deskripsi')
                    ->searchable(),
                Tables\Columns\TextColumn::make('nama_klien')
                    ->searchable()
                    ->label('Nama Klien'),
                Tables\Columns\TextColumn::make('instansi_klien')
                    ->searchable()
                    ->label('Instansi Klien'),
                Tables\Columns\TextColumn::make('alamat_klien')
                    ->searchable()
                    ->label('Alamat Klien'),
                Tables\Columns\TextColumn::make('tipe_klien')
                    ->searchable()
                    ->label('Tipe Klien'),
                Tables\Columns\TextColumn::make('tanggal_ttd')
                    ->date('d-m-Y')
                    ->label('Tanggal TTD'),
                Tables\Columns\TextColumn::make('type_work')
                    ->label('Type Work')
                    ->getStateUsing(function ($record) {
                        return collect($record->type_work ?? [])->pluck('work_detail')->implode(', ');
                    }),
                Tables\Columns\TextColumn::make('total_fee')
                    ->numeric(locale: 'id')
                    ->label('Total Fee'),
                Tables\Columns\TextColumn::make('total_invoice_amount')
                    ->label('Total Invoice')
                    ->numeric(locale: 'id')
                    ->getStateUsing(function ($record) {
                        return \App\Models\CostListInvoice::whereHas('invoice', function ($query) use ($record) {
                            $query->where('memo_id', $record->id);
                        })->sum('amount');
                    }),
                Tables\Columns\TextColumn::make('selisih')
                    ->label('Selisih')
                    ->numeric(locale: 'id')
                    ->getStateUsing(function ($record) {
                        $totalInvoice = \App\Models\CostListInvoice::whereHas('invoice', function ($query) use ($record) {
                            $query->where('memo_id', $record->id);
                        })->sum('amount');
                        return ($record->total_fee ?? 0) - $totalInvoice;
                    }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('tipe_klien')
                    ->options([
                        'pt' => 'PT',
                        'kkp' => 'KKP',
                    ])
                    ->label('Tipe Klien'),
                Tables\Filters\Filter::make('tanggal_ttd')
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
                                $data['month'],
                                fn(Builder $query, $month) => $query->whereMonth('tanggal_ttd', $month)
                            )
                            ->when(
                                $data['year'],
                                fn(Builder $query, $year) => $query->whereYear('tanggal_ttd', $year)
                            );
                    }),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
                Tables\Actions\Action::make('send_whatsapp')
                    ->label('Kirim WA')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('success')
                    ->form(function (Memo $record) {
                        return [
                            Forms\Components\Radio::make('recipient_type')
                                ->label('Pilih Nama Kepada:')
                                ->options([
                                    'nama_klien' => 'Nama Klien: ' . ($record->nama_klien ?: '-'),
                                    'instansi_klien' => 'Instansi Klien: ' . ($record->instansi_klien ?: '-'),
                                ])
                                ->default('nama_klien')
                                ->required(),
                            Forms\Components\TextInput::make('phone_number')
                                ->label('Nomor WhatsApp')
                                ->placeholder('Contoh: 08123456789 atau 628123456789')
                                ->required()
                                ->tel()
                                ->helperText('Format: 08123456789 atau 628123456789'),
                        ];
                    })
                    ->modalHeading('Kirim Memo via WhatsApp')
                    ->modalDescription('Pilih nama kepada dan masukkan nomor WhatsApp tujuan sebelum mengirim.')
                    ->modalSubmitActionLabel('Ya, Kirim')
                    ->action(function (Memo $record, array $data) {
                        try {
                            $phoneInput = $data['phone_number'] ?? '';

                            if (empty($phoneInput)) {
                                Notification::make()
                                    ->title('Error')
                                    ->body('Nomor WhatsApp wajib diisi!')
                                    ->danger()
                                    ->send();
                                return;
                            }

                            $phone = preg_replace('/[^0-9]/', '', $phoneInput);
                            if (substr($phone, 0, 1) === '0') {
                                $phone = '62' . substr($phone, 1);
                            } elseif (substr($phone, 0, 2) !== '62') {
                                $phone = '62' . $phone;
                            }

                            $recipientType = $data['recipient_type'] ?? 'nama_klien';
                            $recipientName = ($recipientType === 'instansi_klien')
                                ? ($record->instansi_klien ?: $record->nama_klien)
                                : ($record->nama_klien ?: $record->instansi_klien);

                            SendMemoWhatsapp::dispatch($record->id, $phone, $recipientName);

                            Notification::make()
                                ->title('Pengiriman Dijadwalkan')
                                ->body('Memo sedang diproses dan akan dikirim ke WhatsApp melalui antrean latar belakang.')
                                ->success()
                                ->send();
                        } catch (\Throwable $e) {
                            Notification::make()
                                ->title('Gagal Mengirim')
                                ->body('Terjadi kesalahan: ' . $e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                Tables\Actions\DeleteAction::make(),
            ], position: ActionsPosition::BeforeCells)
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\InvoicesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageMemos::route('/'),
            'view' => Pages\ViewMemo::route('/{record}'),
        ];
    }

    public static function getClientFormComponents(callable $onClientTypeChange): array
    {
        return [
            Forms\Components\Radio::make('client_input_type')
                ->label('Opsi Data Klien')
                ->options([
                    'database' => 'Pilih dari Data Klien',
                    'manual' => 'Mengisi Manual',
                ])
                ->default('database')
                ->inline()
                ->live()
                ->dehydrated(false)
                ->afterStateHydrated(function (Forms\Set $set, ?Memo $record): void {
                    if ($record) {
                        $set('client_input_type', filled($record->client_id) ? 'database' : 'manual');
                    } else {
                        $set('client_input_type', 'database');
                    }
                })
                ->afterStateUpdated(function ($state, Forms\Set $set): void {
                    if ($state === 'manual') {
                        $set('client_id', null);
                    }
                }),
            Forms\Components\Select::make('client_id')
                ->label('Pilih Klien')
                ->relationship('client', 'company_name')
                ->getOptionLabelFromRecordUsing(fn (Client $record): string => "{$record->code} - {$record->company_name}")
                ->searchable(['company_name', 'code'])
                ->preload()
                ->live()
                ->visible(fn (Forms\Get $get): bool => ($get('client_input_type') ?? 'database') === 'database')
                ->required(fn (Forms\Get $get): bool => ($get('client_input_type') ?? 'database') === 'database')
                ->dehydrateStateUsing(fn ($state, Forms\Get $get) => ($get('client_input_type') ?? 'database') === 'database' ? $state : null)
                ->afterStateUpdated(function ($state, Forms\Get $get, Forms\Set $set) use ($onClientTypeChange): void {
                    if (! $state) {
                        return;
                    }

                    $client = Client::find($state);
                    if (! $client) {
                        return;
                    }

                    $set('nama_klien', $client->owner_name ?? '');
                    $set('instansi_klien', $client->company_name ?? '');
                    $set('alamat_klien', $client->address ?? '');

                    if (in_array($client->type, ['pt', 'kkp'], true)) {
                        $set('tipe_klien', $client->type);
                        $onClientTypeChange($get, $set);
                    }
                }),
            Forms\Components\TextInput::make('nama_klien')
                ->label('Nama Klien')
                ->required(),
            Forms\Components\TextInput::make('instansi_klien')
                ->label('Instansi Klien')
                ->required(),
            Forms\Components\Textarea::make('alamat_klien')
                ->label('Alamat Klien')
                ->required(),
        ];
    }

    public static function generateMemoNumber(Forms\Get $get, Forms\Set $set): void
    {
        $tipeKlien = $get('tipe_klien');
        $tanggalTtd = $get('tanggal_ttd');

        if (! $tipeKlien || ! $tanggalTtd) {
            return;
        }

        $date = \Carbon\Carbon::parse($tanggalTtd);
        $year = $date->year;
        $month = $date->month;
        $romanMonth = self::getRomanMonth($month);

        // Try to preserve sequence if exists to prevent jumping numbers on edit
        $currentNo = $get('no_memo');
        $sequence = null;

        if ($currentNo) {
            $parts = explode('/', $currentNo);

            // New Format: {seq}/{type}/M/LN/{roman}/{year} -> 6 parts
            if (count($parts) === 6) {
                $oldSequence = $parts[0];
                $oldYear = $parts[5];

                if ($oldYear == $year) {
                    $sequence = $oldSequence;
                }
            }
            // Old Format: {seq}/{type}/LN/{roman}/{year} -> 5 parts
            elseif (count($parts) === 5) {
                $oldSequence = $parts[0];
                $oldYear = $parts[4];

                if ($oldYear == $year) {
                    $sequence = $oldSequence;
                }
            }
        }

        if (! $sequence) {
            // Find max sequence from Memos ONLY
            $lastNumber = 0;

            // Check Memos
            $memos = Memo::whereYear('tanggal_ttd', $year)->pluck('no_memo');
            foreach ($memos as $num) {
                if (preg_match('/^(\d+)\//', $num, $matches)) {
                    $val = (int)$matches[1];
                    if ($val > $lastNumber) {
                        $lastNumber = $val;
                    }
                }
            }

            $sequence = str_pad($lastNumber + 1, 3, '0', STR_PAD_LEFT);
        }

        // Format: {no urut memo}/{tipe klien}/M/LN/{bulan dalam romawi}/{tahun}
        $number = sprintf('%s/%s/M/LN/%s/%s', $sequence, strtoupper($tipeKlien), $romanMonth, $year);

        $set('no_memo', $number);
    }

    protected static function getRomanMonth($month)
    {
        $map = [
            1 => 'I',
            2 => 'II',
            3 => 'III',
            4 => 'IV',
            5 => 'V',
            6 => 'VI',
            7 => 'VII',
            8 => 'VIII',
            9 => 'IX',
            10 => 'X',
            11 => 'XI',
            12 => 'XII',
        ];

        return $map[$month] ?? '';
    }
}
