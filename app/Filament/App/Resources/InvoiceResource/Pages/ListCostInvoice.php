<?php

namespace App\Filament\App\Resources\InvoiceResource\Pages;

use App\Models\Coa;
use App\Models\Invoice;
use Filament\Tables\Table;
use App\Models\CostListInvoice;
use Filament\Resources\Pages\Page;
use Filament\Forms\Components\Select;
use Filament\Forms\Contracts\HasForms;
use App\Filament\App\Resources\InvoiceResource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Actions;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Infolists\Infolist;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Contracts\HasInfolists;
use Filament\Infolists\Concerns\InteractsWithInfolists;

class ListCostInvoice extends Page implements HasTable, HasForms, HasInfolists
{
    use InteractsWithTable;
    use InteractsWithForms;
    use InteractsWithInfolists;

    protected static string $resource = InvoiceResource::class;

    protected static string $view = 'filament.app.resources.invoice-resource.pages.list-cost-invoice';

    public Invoice $invoice;

    public $cost_lists;

    public function mount($record): void
    {
        $this->invoice = Invoice::findOrFail($record);
        $this->cost_lists = CostListInvoice::where('invoice_id', $record)->get();
    }

    public function getTitle(): string
    {
        return 'Detail Invoice #' . $this->invoice->invoice_number;
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->record($this->invoice)
            ->schema([
                Section::make('Invoice Information')
                    ->schema([
                        TextEntry::make('invoice_number')
                            ->label('Invoice Number')
                            ->weight('bold'),
                        TextEntry::make('reference_number')
                            ->label(fn($record) => $record->mou_id ? 'MoU Number' : 'Memo Number')
                            ->weight('bold')
                            ->state(fn($record) => $record->mou ? $record->mou->mou_number : ($record->memo ? $record->memo->no_memo : '-')),
                        TextEntry::make('client_name')
                            ->label('Client Name')
                            ->weight('bold')
                            ->state(fn($record) => $this->resolveClientName($record)),
                        TextEntry::make('invoice_date')
                            ->label('Invoice Date')
                            ->weight('bold')
                            ->date(),
                        TextEntry::make('due_date')
                            ->label('Due Date')
                            ->weight('bold')
                            ->date(),
                        TextEntry::make('invoice_status')
                            ->label('Status')
                            ->weight('bold')
                            ->formatStateUsing(fn(string $state): string => ucfirst($state)),
                        TextEntry::make('is_include_pph23')
                            ->label('Include PPH 23')
                            ->weight('bold')
                            ->formatStateUsing(fn(bool $state): string => $state ? 'Yes' : 'No'),
                        TextEntry::make('rek_transfer')
                            ->label('Rekening Transfer')
                            ->weight('bold')
                            ->placeholder('-'),
                        TextEntry::make('tgl_transfer')
                            ->label('Tanggal Transfer')
                            ->weight('bold')
                            ->date()
                            ->placeholder('-'),
                    ])
                    ->columns(3)
            ]);
    }

    public function table(Table $table): Table
    {
        $isPaid = $this->invoice->invoice_status === 'paid';

        return $table
            ->query(fn() => CostListInvoice::where('invoice_id', $this->invoice->id))
            ->columns([
                TextColumn::make('id')
                    ->label('No')
                    ->rowIndex(),
                TextColumn::make('coa.name')->label('CoA'),
                TextColumn::make('description')->label('Description'),
                TextColumn::make('amount')
                    ->label('Amount')
                    ->formatStateUsing(fn($state) => number_format((float) $state, 0, ',', '.'))
                    ->summarize(Sum::make()->label('Total Amount')->numeric(
                        decimalPlaces: 0,
                        thousandsSeparator: '.',
                        decimalSeparator: ','
                    ))
                    ->alignEnd(),
            ])
            ->paginated(false)
            ->filters([
                //
            ])
            ->actions([
                \Filament\Tables\Actions\EditAction::make()
                    ->form([
                        Select::make('coa_id')
                            ->label('CoA')
                            ->options(Coa::all()->pluck('name', 'id'))
                            ->required()
                            ->searchable(),
                        \Filament\Forms\Components\TextInput::make('description')
                            ->label('Description')
                            ->required(),
                        \Filament\Forms\Components\TextInput::make('amount')
                            ->label('Amount')
                            ->numeric()
                            ->required(),
                    ])
                    ->modalWidth('lg')
                    ->visible(!$isPaid),
                \Filament\Tables\Actions\DeleteAction::make()
                    ->visible(!$isPaid),
            ])
            ->bulkActions([
                //
            ]);
    }

    protected function getHeaderActions(): array
    {
        $isPaid = $this->invoice->invoice_status === 'paid';

        $isMemo = !empty($this->invoice->memo_id);

        return [
            Actions\Action::make('send_whatsapp')
                ->label('Kirim Invoice')
                ->icon('heroicon-o-paper-airplane')
                ->color('success')
                ->form(function () use ($isMemo) {
                    $formComponents = [];
                    if ($isMemo) {
                        $this->invoice->loadMissing('memo');
                        $memo = $this->invoice->memo;
                        $formComponents[] = \Filament\Forms\Components\Radio::make('recipient_type')
                            ->label('Pilih Nama Kepada:')
                            ->options([
                                'nama_klien' => 'Nama Klien: ' . ($memo?->nama_klien ?: '-'),
                                'instansi_klien' => 'Instansi Klien: ' . ($memo?->instansi_klien ?: '-'),
                            ])
                            ->default('nama_klien')
                            ->required();
                    }

                    $formComponents[] = \Filament\Forms\Components\TextInput::make('phone_number')
                        ->label('WhatsApp Number')
                        ->required()
                        ->default(function () {
                            // Try to get phone from MoU client if exists
                            $mou = $this->invoice->mou;
                            if ($mou && $mou->client) {
                                return $mou->client->phone;
                            }
                            $memo = $this->invoice->memo;
                            if ($memo && !empty($memo->telepon_klien ?? null)) {
                                return $memo->telepon_klien;
                            }
                            return null;
                        })
                        ->helperText('Format: 08123456789 or 628123456789');

                    return $formComponents;
                })
                ->modalHeading('Kirim Invoice')
                ->modalDescription('Pastikan nomor WhatsApp sudah benar sebelum mengirim.')
                ->modalSubmitActionLabel('Ya, Kirim')
                ->action(function (array $data) {
                    try {
                        // Get phone number from form data
                        $phoneInput = $data['phone_number'];

                        if (empty($phoneInput)) {
                            \Filament\Notifications\Notification::make()
                                ->title('Error')
                                ->body('Phone number is required!')
                                ->danger()
                                ->send();
                            return;
                        }

                        // Clean phone number
                        $phone = preg_replace('/[^0-9]/', '', $phoneInput);
                        if (substr($phone, 0, 1) === '0') {
                            $phone = '62' . substr($phone, 1);
                        } elseif (substr($phone, 0, 2) !== '62') {
                            $phone = '62' . $phone;
                        }

                        $recipientName = null;
                        if (!empty($this->invoice->memo_id)) {
                            $recipientType = $data['recipient_type'] ?? 'nama_klien';
                            $this->invoice->loadMissing('memo');
                            $memo = $this->invoice->memo;
                            $recipientName = ($recipientType === 'instansi_klien')
                                ? ($memo?->instansi_klien ?: $memo?->nama_klien)
                                : ($memo?->nama_klien ?: $memo?->instansi_klien);
                        }

                        // Dispatch background job for fast URL-based delivery
                        app(\App\Services\WhatsappDeliveryService::class)->sendInvoice($this->invoice, $phone, $recipientName);

                        \Filament\Notifications\Notification::make()
                            ->title('Pengiriman Dijadwalkan')
                            ->body('Invoice sedang diproses dan akan dikirim ke WhatsApp client melalui antrean latar belakang.')
                            ->success()
                            ->send();
                    } catch (\Exception $e) {
                        \Filament\Notifications\Notification::make()
                            ->title('Error')
                            ->body('Failed to send WhatsApp: ' . $e->getMessage())
                            ->danger()
                            ->send();
                        \Illuminate\Support\Facades\Log::error($e);
                    }
                }),

            Actions\CreateAction::make()
                ->label('Add Cost List')
                ->model(CostListInvoice::class)
                ->form([
                    Select::make('coa_id')
                        ->label('CoA')
                        ->options(Coa::all()->pluck('name', 'id'))
                        ->required()
                        ->searchable(),
                    \Filament\Forms\Components\TextInput::make('description')
                        ->label('Description')
                        ->required(),
                    \Filament\Forms\Components\TextInput::make('amount')
                        ->label('Amount')
                        ->numeric()
                        ->required(),
                ])
                ->mutateFormDataUsing(function (array $data): array {
                    $data['invoice_id'] = $this->invoice->id;
                    $data['mou_id'] = $this->invoice->mou_id;
                    return $data;
                })
                ->modalWidth('lg')
                ->visible(!$isPaid),

            Actions\ActionGroup::make([
                Actions\Action::make('preview_pdf')
                    ->label('Preview PDF')
                    ->icon('heroicon-o-eye')
                    ->color('info')
                    ->url(function (): ?string {
                        $this->invoice->loadMissing('memo');
                        return (!$this->invoice->memo_id || $this->invoice->memo?->is_memo_talangan)
                            ? route('invoices.preview', ['id' => $this->invoice->id])
                            : null;
                    })
                    ->openUrlInNewTab(function (): bool {
                        $this->invoice->loadMissing('memo');
                        return !$this->invoice->memo_id || (bool) ($this->invoice->memo?->is_memo_talangan);
                    })
                    ->form(function () {
                        $this->invoice->loadMissing('memo');
                        if (!$this->invoice->memo_id || $this->invoice->memo?->is_memo_talangan) {
                            return [];
                        }
                        $memo = $this->invoice->memo;
                        return [
                            \Filament\Forms\Components\Radio::make('recipient_type')
                                ->label('Pilih Nama Kepada:')
                                ->options([
                                    'nama_klien' => 'Nama Klien: ' . ($memo?->nama_klien ?: '-'),
                                    'instansi_klien' => 'Instansi Klien: ' . ($memo?->instansi_klien ?: '-'),
                                ])
                                ->default('nama_klien')
                                ->required(),
                        ];
                    })
                    ->modalHeading('Preview PDF Invoice')
                    ->modalSubmitActionLabel('Preview PDF')
                    ->action(function (array $data) {
                        $params = ['id' => $this->invoice->id];
                        $this->invoice->loadMissing('memo');
                        if ($this->invoice->memo_id && !$this->invoice->memo?->is_memo_talangan) {
                            $params['recipient'] = $data['recipient_type'] ?? 'nama_klien';
                        }
                        $url = route('invoices.preview', $params);
                        $this->js("window.open('{$url}', '_blank');");
                    }),

                Actions\Action::make('download_jpg')
                    ->label('Download JPG')
                    ->icon('heroicon-o-photo')
                    ->color('secondary')
                    ->url(function (): ?string {
                        $this->invoice->loadMissing('memo');
                        return (!$this->invoice->memo_id || $this->invoice->memo?->is_memo_talangan)
                            ? route('invoices.jpg', ['id' => $this->invoice->id])
                            : null;
                    })
                    ->openUrlInNewTab(function (): bool {
                        $this->invoice->loadMissing('memo');
                        return !$this->invoice->memo_id || (bool) ($this->invoice->memo?->is_memo_talangan);
                    })
                    ->form(function () {
                        $this->invoice->loadMissing('memo');
                        if (!$this->invoice->memo_id || $this->invoice->memo?->is_memo_talangan) {
                            return [];
                        }
                        $memo = $this->invoice->memo;
                        return [
                            \Filament\Forms\Components\Radio::make('recipient_type')
                                ->label('Pilih Nama Kepada:')
                                ->options([
                                    'nama_klien' => 'Nama Klien: ' . ($memo?->nama_klien ?: '-'),
                                    'instansi_klien' => 'Instansi Klien: ' . ($memo?->instansi_klien ?: '-'),
                                ])
                                ->default('nama_klien')
                                ->required(),
                        ];
                    })
                    ->modalHeading('Download JPG Invoice')
                    ->modalSubmitActionLabel('Download JPG')
                    ->action(function (array $data) {
                        $params = ['id' => $this->invoice->id];
                        $this->invoice->loadMissing('memo');
                        if ($this->invoice->memo_id && !$this->invoice->memo?->is_memo_talangan) {
                            $params['recipient'] = $data['recipient_type'] ?? 'nama_klien';
                        }
                        $url = route('invoices.jpg', $params);
                        $this->js("window.open('{$url}', '_blank');");
                    }),

                Actions\Action::make('edit_invoice')
                    ->label('Edit Invoice')
                    ->icon('heroicon-o-pencil')
                    ->color('warning')
                    ->url(fn() => InvoiceResource::getUrl('edit', ['record' => $this->invoice->id])),

                Actions\Action::make('back')
                    ->label('Back to Invoice List')
                    ->url('/app/invoices')
                    ->color('info')
                    ->icon('heroicon-o-arrow-left'),
            ])
                ->label('More Options')
                ->icon('heroicon-m-ellipsis-vertical')
                ->color('gray')
                ->button(),
        ];
    }

    protected function optimizeImage($path, $maxWidth)
    {
        if (!file_exists($path)) {
            return '';
        }

        list($width, $height, $type) = getimagesize($path);

        // Load image based on type
        switch ($type) {
            case IMAGETYPE_JPEG:
                $source = imagecreatefromjpeg($path);
                break;
            case IMAGETYPE_PNG:
                $source = imagecreatefrompng($path);
                break;
            default:
                return 'data:image/png;base64,' . base64_encode(file_get_contents($path));
        }

        // Calculate new dimensions
        if ($width > $maxWidth) {
            $newWidth = $maxWidth;
            $newHeight = ($height / $width) * $newWidth;
        } else {
            $newWidth = $width;
            $newHeight = $height;
        }

        // Create new image
        $destination = imagecreatetruecolor($newWidth, $newHeight);

        // Handle transparency for PNG
        if ($type == IMAGETYPE_PNG) {
            imagealphablending($destination, false);
            imagesavealpha($destination, true);
            $transparent = imagecolorallocatealpha($destination, 255, 255, 255, 127);
            imagefilledrectangle($destination, 0, 0, $newWidth, $newHeight, $transparent);
        }

        // Resize
        imagecopyresampled($destination, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        // Output to buffer
        ob_start();
        if ($type == IMAGETYPE_PNG) {
            imagepng($destination, null, 8); // Compression level 8 (0-9) - Higher compression
            $mime = 'image/png';
        } else {
            imagejpeg($destination, null, 75); // Quality 75 - Lower quality for smaller size
            $mime = 'image/jpeg';
        }
        $contents = ob_get_clean();

        // Cleanup
        imagedestroy($source);
        imagedestroy($destination);

        return 'data:' . $mime . ';base64,' . base64_encode($contents);
    }

    protected function resolveClientName(Invoice $record): string
    {
        if ($record->memo_id && !$record->client_id) {
            return $record->memo?->nama_klien ?? '-';
        }

        if ($record->memo_id && $record->client_id) {
            return $record->client?->company_name ?? '-';
        }

        if ($record->mou_id && !$record->memo_id && !$record->client_id) {
            return $record->mou?->client?->company_name ?? '-';
        }

        return '-';
    }
}
