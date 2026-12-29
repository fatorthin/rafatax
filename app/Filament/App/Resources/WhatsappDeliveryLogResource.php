<?php

namespace App\Filament\App\Resources;

use App\Filament\App\Resources\WhatsappDeliveryLogResource\Pages;
use App\Models\Invoice;
use App\Models\WhatsappDeliveryLog;
use App\Services\WhatsappDeliveryService;
use Closure;
use DomainException;
use Filament\Forms;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Khusus panel App dan role cash-manager. Jangan dibuatkan versi panel Admin.
 */
class WhatsappDeliveryLogResource extends Resource
{
    protected static ?string $model = WhatsappDeliveryLog::class;

    protected static ?string $slug = 'log-pengiriman-whatsapp';
    protected static ?string $navigationIcon = 'heroicon-o-paper-airplane';
    protected static ?string $navigationGroup = 'Keuangan';
    protected static ?string $navigationLabel = 'Log Pengiriman WhatsApp';
    protected static ?string $modelLabel = 'Log Pengiriman WhatsApp';
    protected static ?string $pluralModelLabel = 'Log Pengiriman WhatsApp';
    protected static ?int $navigationSort = 20;

    public static function canAccess(): bool
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();

        return $user?->hasRole('cash-manager') ?? false;
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canView(Model $record): bool
    {
        return static::canAccess();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('sender')->withExists('resend'))
            ->defaultSort('id', 'desc')
            ->poll('15s')
            ->columns([
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Waktu')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                Tables\Columns\TextColumn::make('document_type')
                    ->label('Jenis')
                    ->badge()
                    ->color(fn (string $state) => $state === WhatsappDeliveryLog::TYPE_MOU ? 'info' : 'primary')
                    ->formatStateUsing(fn (string $state) => WhatsappDeliveryLog::TYPES[$state] ?? $state),
                Tables\Columns\TextColumn::make('document_number')
                    ->label('Nomor Dokumen')
                    ->description(fn (WhatsappDeliveryLog $record) => $record->resend_of_id
                        ? "Kirim ulang dari log #{$record->resend_of_id}"
                        : null)
                    ->searchable(),
                Tables\Columns\TextColumn::make('client_name')
                    ->label('Klien')
                    ->wrap()
                    ->searchable(),
                Tables\Columns\TextColumn::make('phone')
                    ->label('Nomor Tujuan')
                    ->searchable(),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state) => self::statusColor($state))
                    ->formatStateUsing(fn (string $state) => WhatsappDeliveryLog::STATUSES[$state] ?? $state)
                    ->description(fn (WhatsappDeliveryLog $record) => $record->resend_exists ? 'Sudah dikirim ulang' : null),
                Tables\Columns\TextColumn::make('error_message')
                    ->label('Keterangan')
                    ->limit(50)
                    ->tooltip(fn (WhatsappDeliveryLog $record) => $record->error_message)
                    ->placeholder('-'),
                Tables\Columns\TextColumn::make('sender.name')
                    ->label('Dikirim Oleh')
                    ->placeholder('-'),
                Tables\Columns\TextColumn::make('attempts')
                    ->label('Percobaan')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('id')
                    ->label('No. Log')
                    ->prefix('#')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('document_type')
                    ->label('Jenis')
                    ->options(WhatsappDeliveryLog::TYPES),
                Tables\Filters\SelectFilter::make('status')
                    ->label('Status')
                    ->multiple()
                    ->options(WhatsappDeliveryLog::STATUSES),
                Tables\Filters\Filter::make('created_at')
                    ->form([
                        Forms\Components\DatePicker::make('from')->label('Dari Tanggal'),
                        Forms\Components\DatePicker::make('until')->label('Sampai Tanggal'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '<=', $date))),
            ])
            ->checkIfRecordIsSelectableUsing(fn (WhatsappDeliveryLog $record) => $record->canBeResent())
            ->actions([
                Tables\Actions\ViewAction::make()->label('Detail'),
                self::resendAction(),
            ])
            ->bulkActions([
                self::resendBulkAction(),
            ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->columns(2)
            ->schema([
                TextEntry::make('document_number')->label('Nomor Dokumen')->placeholder('-'),
                TextEntry::make('client_name')->label('Klien')->placeholder('-'),
                TextEntry::make('phone')->label('Nomor Tujuan'),
                TextEntry::make('recipient_name')->label('Nama Penerima')->placeholder('-'),
                TextEntry::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state) => self::statusColor($state))
                    ->formatStateUsing(fn (string $state) => WhatsappDeliveryLog::STATUSES[$state] ?? $state),
                TextEntry::make('attempts')->label('Jumlah Percobaan'),
                TextEntry::make('sender.name')->label('Dikirim Oleh')->placeholder('-'),
                TextEntry::make('delivered_at')
                    ->label('Diterima Gateway')
                    ->dateTime('d/m/Y H:i:s')
                    ->placeholder('-'),
                TextEntry::make('error_message')->label('Keterangan')->placeholder('-')->columnSpanFull(),
                TextEntry::make('message')
                    ->label('Teks Pengantar')
                    ->placeholder('-')
                    ->formatStateUsing(fn (string $state) => nl2br(e($state)))
                    ->html()
                    ->columnSpanFull(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListWhatsappDeliveryLogs::route('/'),
        ];
    }

    private static function statusColor(string $status): string
    {
        return match ($status) {
            WhatsappDeliveryLog::STATUS_SENT => 'success',
            WhatsappDeliveryLog::STATUS_LINK_ONLY => 'warning',
            WhatsappDeliveryLog::STATUS_FAILED => 'danger',
            default => 'gray',
        };
    }

    private static function resendAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('resend')
            ->label('Kirim Ulang')
            ->icon('heroicon-o-arrow-path')
            ->color('warning')
            ->authorize(fn () => static::canAccess())
            ->visible(fn (WhatsappDeliveryLog $record) => $record->canBeResent())
            ->modalHeading('Kirim Ulang via WhatsApp')
            ->modalDescription(function (WhatsappDeliveryLog $record) {
                $document = $record->findDocument();

                return $document instanceof Invoice && $document->invoice_status === 'paid'
                    ? 'PERHATIAN: Invoice ini sudah LUNAS. Klien akan menerima tagihan lagi jika Anda melanjutkan.'
                    : 'Dokumen dikirim dengan data terbaru. Pastikan nomor WhatsApp sudah benar.';
            })
            ->modalSubmitActionLabel('Ya, Kirim Ulang')
            ->form([
                Forms\Components\TextInput::make('phone_number')
                    ->label('Nomor WhatsApp')
                    ->required()
                    ->default(fn (WhatsappDeliveryLog $record) => $record->phone)
                    ->helperText('Format: 08123456789 atau 628123456789. Data klien tidak ikut berubah.')
                    ->rule(fn () => function (string $attribute, $value, Closure $fail) {
                        $length = strlen(WhatsappDeliveryService::normalizePhone((string) $value));
                        if ($length < 10 || $length > 15) {
                            $fail('Nomor WhatsApp tidak valid.');
                        }
                    }),
            ])
            ->action(function (WhatsappDeliveryLog $record, array $data) {
                try {
                    app(WhatsappDeliveryService::class)->resend($record, $data['phone_number']);

                    Notification::make()
                        ->title('Kirim Ulang Dijadwalkan')
                        ->body('Status pengiriman akan diperbarui di log ini.')
                        ->success()
                        ->send();
                } catch (DomainException $e) {
                    Notification::make()->title('Tidak bisa dikirim ulang')->body($e->getMessage())->danger()->send();
                } catch (\Throwable $e) {
                    report($e);
                    Notification::make()->title('Gagal menjadwalkan kirim ulang')->danger()->send();
                }
            });
    }

    private static function resendBulkAction(): Tables\Actions\BulkAction
    {
        return Tables\Actions\BulkAction::make('resendSelected')
            ->label('Kirim Ulang Terpilih')
            ->icon('heroicon-o-arrow-path')
            ->color('warning')
            ->authorize(fn () => static::canAccess())
            ->requiresConfirmation()
            ->modalHeading('Kirim Ulang Terpilih')
            ->modalDescription('Dokumen dikirim ke nomor yang sama dengan data terbaru. Invoice yang sudah lunas dilewati.')
            ->modalSubmitActionLabel('Ya, Kirim Ulang')
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records) {
                $service = app(WhatsappDeliveryService::class);
                $queued = 0;
                $skipped = [];

                foreach ($records->sortBy('id') as $record) {
                    try {
                        $service->resend($record, allowPaidInvoice: false);
                        $queued++;
                    } catch (DomainException $e) {
                        $skipped[] = e("{$record->document_number}: {$e->getMessage()}");
                    } catch (\Throwable $e) {
                        report($e);
                        $skipped[] = e("{$record->document_number}: gagal dijadwalkan.");
                    }
                }

                Notification::make()
                    ->title("{$queued} dokumen dijadwalkan, " . count($skipped) . ' dilewati')
                    ->body($skipped ? implode('<br>', $skipped) : null)
                    ->status($skipped ? 'warning' : 'success')
                    ->when($skipped !== [], fn (Notification $notification) => $notification->persistent())
                    ->send();
            });
    }
}
