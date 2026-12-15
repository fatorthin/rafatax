<?php

namespace App\Filament\Resources;

use App\Filament\Resources\EofficeLetterTemplateResource\Pages;
use App\Models\EofficeLetterTemplate;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Str;

class EofficeLetterTemplateResource extends Resource
{
    protected static ?string $model = EofficeLetterTemplate::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-duplicate';

    protected static ?string $navigationGroup = 'E-Office';

    protected static ?string $navigationLabel = 'Master Template Surat';

    protected static ?string $modelLabel = 'Template Surat';

    protected static ?string $pluralModelLabel = 'Master Template Surat';

    protected static ?int $navigationSort = 2;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Identitas Template')
                    ->columns(2)
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('Nama Template')
                            ->required()
                            ->maxLength(255)
                            ->placeholder('Contoh: Surat Keterangan / Surat Tugas')
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (?string $state, Forms\Set $set, string $operation) {
                                if ($operation === 'create' && filled($state)) {
                                    $set('code', Str::slug($state));
                                }
                            }),
                        Forms\Components\TextInput::make('code')
                            ->label('Kode Template')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule) => $rule->whereNull('deleted_at'))
                            ->helperText('Slug unik internal untuk identifikasi template.'),
                        Forms\Components\TextInput::make('document_title')
                            ->label('Judul Cetak Surat (Default)')
                            ->required()
                            ->maxLength(255)
                            ->placeholder('Contoh: TANDA TERIMA')
                            ->helperText('Judul bawaan yang tercetak pada bagian atas surat.'),
                        Forms\Components\Select::make('form_type')
                            ->label('Jenis Struktur Form')
                            ->options(EofficeLetterTemplate::getFormTypeOptions())
                            ->default(EofficeLetterTemplate::FORM_RICH_TEXT)
                            ->required()
                            ->live(),
                        Forms\Components\TagsInput::make('document_title_options')
                            ->label('Opsi Pilihan Judul Cetak (Opsional)')
                            ->placeholder('Ketik judul lalu tekan Enter, contoh: SERAH TERIMA DOKUMEN')
                            ->helperText('Tambahkan lebih dari satu opsi (misal: TANDA TERIMA dan SERAH TERIMA DOKUMEN) agar pembuat surat bisa memilih judul saat membuat surat.')
                            ->reorderable()
                            ->columnSpanFull(),
                        Forms\Components\Select::make('company_type')
                            ->label('Dukungan Kop Surat')
                            ->options([
                                'both' => 'Keduanya (PT & KKP)',
                                'pt' => 'Hanya PT Aghnia Oasis Konsultindo',
                                'kkp' => 'Hanya KKP Antin Okfitasari',
                            ])
                            ->default('both')
                            ->required(),
                        Forms\Components\TextInput::make('default_city')
                            ->label('Kota Default')
                            ->default('Sukoharjo')
                            ->required()
                            ->maxLength(100),
                        Forms\Components\Textarea::make('description')
                            ->label('Deskripsi Template')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),

                Forms\Components\Section::make('Format Penomoran Otomatis')
                    ->description('Placeholder yang didukung: {SEQ} (nomor urut 3 digit), {ROMAN} (bulan Romawi), {MONTH} (bulan angka), {YEAR} (tahun 4 digit).')
                    ->columns(2)
                    ->schema([
                        Forms\Components\TextInput::make('number_pattern_pt')
                            ->label('Pola Nomor Klien PT')
                            ->default('{SEQ}/PT.AOK/TIM/{ROMAN}/{YEAR}')
                            ->placeholder('{SEQ}/PT.AOK/TIM/{ROMAN}/{YEAR}')
                            ->maxLength(255),
                        Forms\Components\TextInput::make('number_pattern_kkp')
                            ->label('Pola Nomor Klien KKP')
                            ->default('{SEQ}/KKP.AO/TIM/{ROMAN}/{YEAR}')
                            ->placeholder('{SEQ}/KKP.AO/TIM/{ROMAN}/{YEAR}')
                            ->maxLength(255),
                    ]),

                Forms\Components\Section::make('Konten Default Template')
                    ->schema([
                        Forms\Components\RichEditor::make('body_template')
                            ->label('Isi Template Surat')
                            ->visible(fn (Forms\Get $get): bool => ($get('form_type') ?? EofficeLetterTemplate::FORM_RICH_TEXT) === EofficeLetterTemplate::FORM_RICH_TEXT)
                            ->helperText('Placeholder yang tersedia: {NOMOR_SURAT}, {NAMA_KLIEN}, {NPWP_KLIEN}, {ALAMAT_KLIEN}, {KOTA}, {TANGGAL}, {TAHUN}, {PERIHAL}, {PERUSAHAAN_PENGIRIM}')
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
                        Forms\Components\TextInput::make('body_template')
                            ->label('Format Kalimat Pengantar')
                            ->visible(fn (Forms\Get $get): bool => $get('form_type') === EofficeLetterTemplate::FORM_HANDOVER_RECEIPT)
                            ->default('Disampaikan beberapa data berkaitan dengan {KEPERLUAN} dalam bentuk {BENTUK_DATA} sebagai berikut.')
                            ->helperText('Placeholder untuk Tanda Terima: {KEPERLUAN} dan {BENTUK_DATA}.')
                            ->columnSpanFull(),
                    ]),

                Forms\Components\Section::make('Preset Penanda Tangan (TTD)')
                    ->description('Susunan kolom tanda tangan default saat membuat surat baru dari template ini.')
                    ->schema([
                        Forms\Components\Repeater::make('default_signatures')
                            ->label('Daftar Penanda Tangan Default')
                            ->schema([
                                Forms\Components\TextInput::make('role')
                                    ->label('Peran / Keterangan')
                                    ->required()
                                    ->placeholder('Contoh: Penerima Data, / Pemberi Data')
                                    ->columnSpan(4),
                                Forms\Components\TextInput::make('name')
                                    ->label('Nama Terang Default (Opsional)')
                                    ->placeholder('Kosongkan jika diisi per surat')
                                    ->columnSpan(4),
                                Forms\Components\TextInput::make('position')
                                    ->label('Jabatan (Opsional)')
                                    ->columnSpan(4),
                            ])
                            ->columns(12)
                            ->reorderable()
                            ->default([
                                ['role' => 'Penerima Data,', 'name' => '', 'position' => ''],
                                ['role' => 'Pemberi Data', 'name' => '', 'position' => ''],
                            ])
                            ->columnSpanFull(),
                    ]),

                Forms\Components\Section::make('Pengaturan Status')
                    ->columns(2)
                    ->schema([
                        Forms\Components\Toggle::make('is_active')
                            ->label('Aktif')
                            ->default(true),
                        Forms\Components\TextInput::make('sort_order')
                            ->label('Urutan Tampil')
                            ->numeric()
                            ->default(0),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Nama Template')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('document_title')
                    ->label('Judul Cetak')
                    ->description(function (EofficeLetterTemplate $record): ?string {
                        $options = $record->getTitleOptions();

                        return count($options) > 1
                            ? 'Opsi: ' . implode(' / ', $options)
                            : null;
                    })
                    ->searchable(),
                Tables\Columns\TextColumn::make('form_type')
                    ->label('Struktur')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        EofficeLetterTemplate::FORM_HANDOVER_RECEIPT => 'Tanda Terima',
                        EofficeLetterTemplate::FORM_RICH_TEXT => 'Rich Text Builder',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        EofficeLetterTemplate::FORM_HANDOVER_RECEIPT => 'info',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('company_type')
                    ->label('Kop Surat')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'both' => 'PT & KKP',
                        'pt' => 'PT',
                        'kkp' => 'KKP',
                        default => strtoupper($state),
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'both' => 'success',
                        'pt' => 'primary',
                        'kkp' => 'warning',
                        default => 'gray',
                    }),
                Tables\Columns\IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),
                Tables\Columns\TextColumn::make('letters_count')
                    ->label('Jumlah Surat')
                    ->counts('letters')
                    ->badge(),
            ])
            ->filters([
                Tables\Filters\TrashedFilter::make(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
                Tables\Actions\RestoreAction::make(),
            ])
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
            'index' => Pages\ListEofficeLetterTemplates::route('/'),
            'create' => Pages\CreateEofficeLetterTemplate::route('/create'),
            'edit' => Pages\EditEofficeLetterTemplate::route('/{record}/edit'),
        ];
    }
}
