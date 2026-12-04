<?php

namespace App\Filament\App\Resources;

use App\Filament\App\Resources\InvoiceResource\Pages;
use App\Models\CashReport;
use App\Models\CategoryMou;
use App\Models\ChecklistMou;
use App\Models\Coa;
use App\Models\CostListInvoice;
use App\Models\Invoice;
use App\Models\Memo;
use App\Models\MoU;
use App\Traits\HasPermissions;
use Carbon\Carbon;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Enums\MaxWidth;
use Filament\Tables;
use Filament\Tables\Enums\ActionsPosition;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class InvoiceResource extends Resource
{
    use HasPermissions;

    protected static ?string $model = Invoice::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-currency-dollar';

    protected static ?string $navigationGroup = 'Keuangan';

    protected static ?string $navigationLabel = 'Daftar Invoice';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Radio::make('reference_type')
                    ->label('Reference Type')
                    ->options([
                        'mou' => 'MoU',
                        'memo' => 'Memo',
                    ])
                    ->default('mou')
                    ->inline()
                    ->live()
                    ->afterStateHydrated(function (Forms\Set $set, $record) {
                        if ($record?->memo_id) {
                            $set('reference_type', 'memo');
                        } else {
                            $set('reference_type', 'mou');
                        }
                    })
                    ->afterStateUpdated(function (Forms\Set $set) {
                        $set('mou_id', null);
                        $set('memo_id', null);
                        $set('invoice_number', null);
                    }),
                Forms\Components\Select::make('mou_id')
                    ->label('MoU')
                    ->options(function () {
                        return MoU::query()
                            ->select(['id', 'mou_number', 'description', 'client_id'])
                            ->with('client')
                            ->get()
                            ->mapWithKeys(function ($mou) {
                                return [$mou->id => ($mou->client->company_name ?? '-') . ' - ' . $mou->mou_number . ' - ' . $mou->description];
                            });
                    })
                    ->searchable()
                    ->required(fn(Forms\Get $get) => $get('reference_type') === 'mou')
                    ->visible(fn(Forms\Get $get) => $get('reference_type') === 'mou')
                    ->live()
                    ->afterStateUpdated(function ($state, Forms\Set $set, Forms\Get $get) {
                        if ($state) {
                            $mou = MoU::query()->find($state);
                            if ($mou) {
                                $set('invoice_type', $mou->type);
                            }
                        }
                        self::generateInvoiceNumber($set, $get);
                    }),
                Forms\Components\Select::make('memo_id')
                    ->label('Memo')
                    ->options(function () {
                        return Memo::query()
                            ->select(['id', 'no_memo', 'description'])
                            ->get()
                            ->mapWithKeys(function ($memo) {
                                return [$memo->id => $memo->no_memo . ' - ' . $memo->description];
                            });
                    })
                    ->searchable()
                    ->required(fn(Forms\Get $get) => $get('reference_type') === 'memo')
                    ->visible(fn(Forms\Get $get) => $get('reference_type') === 'memo')
                    ->live()
                    ->afterStateUpdated(function ($state, Forms\Set $set, Forms\Get $get) {
                        self::generateInvoiceNumber($set, $get);
                    }),
                Forms\Components\TextInput::make('invoice_number')
                    ->required()
                    ->maxLength(255)
                    ->readOnly()
                    ->unique(
                        Invoice::class,
                        'invoice_number',
                        fn($record) => $record,
                        modifyRuleUsing: function ($rule) {
                            return $rule->whereNull('deleted_at');
                        }
                    )
                    ->suffixAction(
                        Forms\Components\Actions\Action::make('refresh_invoice_number')
                            ->icon('heroicon-o-arrow-path')
                            ->tooltip('Regenerate Invoice Number')
                            ->action(function (Forms\Set $set, Forms\Get $get) {
                                self::generateInvoiceNumber($set, $get);
                            })
                    ),
                Forms\Components\TextInput::make('description')
                    ->label('Deskripsi')
                    ->required(),
                Forms\Components\DatePicker::make('invoice_date')
                    ->required()
                    ->live()
                    ->afterStateUpdated(function ($state, Forms\Set $set, Forms\Get $get) {
                        if ($state) {
                            // Add 3 weeks to the invoice date
                            $dueDate = date('Y-m-d', strtotime($state . ' + 2 weeks'));
                            $set('due_date', $dueDate);
                        }
                        self::generateInvoiceNumber($set, $get);
                    }),
                Forms\Components\DatePicker::make('due_date')
                    ->required(),
                Forms\Components\Select::make('invoice_status')
                    ->options([
                        'unpaid' => 'Unpaid',
                        'paid' => 'Paid',
                    ])
                    ->default('unpaid')
                    ->live()
                    ->afterStateUpdated(function ($state, Forms\Set $set, Forms\Get $get) {
                        if ($state === 'paid') {
                            $set('is_send_invoice', 1);
                            if (empty($get('send_invoice_date'))) {
                                $set('send_invoice_date', $get('tgl_transfer') ?: now()->toDateString());
                            }
                        }
                    }),
                Forms\Components\Select::make('invoice_type')
                    ->options([
                        'pt' => 'PT',
                        'kkp' => 'KKP',
                    ])
                    ->live()
                    ->afterStateUpdated(function (Forms\Set $set, Forms\Get $get, $state) {
                        self::generateInvoiceNumber($set, $get);
                        if ($state === 'pt') {
                            $set('is_include_pph23', true);
                        } else {
                            $set('is_include_pph23', false);
                        }
                    }),
                Forms\Components\Checkbox::make('is_saldo_awal')
                    ->label('Checklist Invoice Saldo Awal')
                    ->default(false)
                    ->live()
                    ->afterStateUpdated(function (Forms\Set $set, Forms\Get $get) {
                        self::generateInvoiceNumber($set, $get);
                    }),
                Forms\Components\Checkbox::make('is_include_pph23')
                    ->label('Checklist Invoice PPH23')
                    ->default(false),
                Forms\Components\Select::make('rek_transfer')
                    ->label('Rekening Transfer')
                    ->options([
                        'BCA PT' => 'BCA PT',
                        'BCA 425' => 'BCA 425',
                        'BCA 140' => 'BCA 140',
                        'BCA 436' => 'BCA 436',
                        'MANDIRI' => 'MANDIRI',
                        'KAS BESAR KKP' => 'KAS BESAR KKP',
                        'KAS KECIL KKP' => 'KAS KECIL KKP',
                        'KAS KECIL PT' => 'KAS KECIL PT',
                        'KAS BESAR PT' => 'KAS BESAR PT',
                    ]),
                Forms\Components\DatePicker::make('tgl_transfer')
                    ->label('Tanggal Transfer'),
                Forms\Components\Select::make('is_send_invoice')
                    ->label('Status Kirim Invoice')
                    ->options([
                        1 => 'Sudah',
                        0 => 'Belum',
                    ])
                    ->default(0)
                    ->disabled(fn(Forms\Get $get) => $get('invoice_status') === 'paid')
                    ->dehydrated(),
                Forms\Components\DatePicker::make('send_invoice_date')
                    ->label('Tanggal Kirim Invoice')
                    ->native(false)
                    ->displayFormat('d/m/Y'),
                Forms\Components\Section::make('Rincian Biaya')
                    ->schema([
                        Forms\Components\Repeater::make('costListInvoices')
                            ->relationship()
                            ->schema([
                                Forms\Components\Hidden::make('mou_id')
                                    ->default(fn(Forms\Get $get) => $get('../../mou_id')),
                                Forms\Components\Select::make('coa_id')
                                    ->label('CoA')
                                    ->options(Coa::query()->where('group_coa_id', '40')->orWhereIn('id', [162, 181])->pluck('name', 'id'))
                                    ->required()
                                    ->searchable()
                                    ->columnSpan([
                                        'md' => 3,
                                    ]),
                                Forms\Components\TextInput::make('description')
                                    ->label('Deskripsi')
                                    ->columnSpan([
                                        'md' => 4,
                                    ]),
                                Forms\Components\TextInput::make('amount')
                                    ->label('Harga')
                                    ->numeric()
                                    ->required()
                                    ->columnSpan([
                                        'md' => 5,
                                    ]),
                            ])
                            ->columns([
                                'md' => 12,
                            ])
                            ->defaultItems(0)
                            ->reorderableWithButtons()
                            ->collapsible()
                            ->itemLabel(fn(array $state): ?string => $state['description'] ?? null),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->striped()
            ->defaultSort('created_at', 'desc')
            ->recordUrl(null)
            ->paginated([10, 25, 50, 100])
            ->columns([
                Tables\Columns\TextColumn::make('invoice_number')
                    ->searchable(),
                Tables\Columns\TextColumn::make('reference_number')
                    ->label('MoU / Memo Number')
                    ->getStateUsing(fn($record) => $record->mou?->mou_number ?? $record->memo?->no_memo)
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('mou', fn($q) => $q->where('mou_number', 'like', "%{$search}%"))
                            ->orWhereHas('memo', fn($q) => $q->where('no_memo', 'like', "%{$search}%"));
                    }),
                Tables\Columns\TextColumn::make('client_name')
                    ->label('Client')
                    ->getStateUsing(fn($record) => $record->client_name)
                    ->description(fn($record): ?string => filled($record->memo?->instansi_klien) ? $record->memo->instansi_klien : null)
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query
                            ->where(function (Builder $query) use ($search): Builder {
                                return $query
                                    ->where(function (Builder $query) use ($search): Builder {
                                        return $query
                                            ->whereNotNull('memo_id')
                                            ->whereNull('client_id')
                                            ->whereHas('memo', fn($q) => $q
                                                ->where('nama_klien', 'like', "%{$search}%")
                                                ->orWhere('instansi_klien', 'like', "%{$search}%"));
                                    })
                                    ->orWhere(function (Builder $query) use ($search): Builder {
                                        return $query
                                            ->whereNotNull('memo_id')
                                            ->whereNotNull('client_id')
                                            ->where(function (Builder $q) use ($search): Builder {
                                                return $q
                                                    ->whereHas('client', fn($subQ) => $subQ->where('company_name', 'like', "%{$search}%"))
                                                    ->orWhereHas('memo', fn($subQ) => $subQ->where('instansi_klien', 'like', "%{$search}%"));
                                            });
                                    })
                                    ->orWhere(function (Builder $query) use ($search): Builder {
                                        return $query
                                            ->whereNotNull('mou_id')
                                            ->whereNull('memo_id')
                                            ->whereNull('client_id')
                                            ->whereHas('mou.client', fn($q) => $q->where('company_name', 'like', "%{$search}%"));
                                    });
                            });
                    }),
                Tables\Columns\TextInputColumn::make('description')
                    ->label('Deskripsi')
                    ->searchable(),
                Tables\Columns\TextColumn::make('invoice_date')
                    ->date()
                    ->sortable(),
                Tables\Columns\TextColumn::make('due_date')
                    ->date()
                    ->sortable(),
                Tables\Columns\SelectColumn::make('invoice_type')
                    ->options([
                        'pt' => 'PT',
                        'kkp' => 'KKP',
                    ])
                    ->sortable(),
                Tables\Columns\TextColumn::make('invoice_status')
                    ->label('Status')
                    ->badge()
                    ->color(fn(string $state): string => match ($state) {
                        'paid' => 'success',
                        'unpaid' => 'warning',
                        'overdue' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn(string $state): string => ucfirst($state)),
                Tables\Columns\SelectColumn::make('is_send_invoice')
                    ->label('Status Kirim Invoice')
                    ->options([
                        '1' => 'Sudah',
                        '0' => 'Belum',
                    ])
                    ->disabled(fn($record) => $record?->invoice_status === 'paid'),
                Tables\Columns\TextColumn::make('total_amount')
                    ->label('Total Amount')
                    ->alignEnd()
                    ->formatStateUsing(function ($state) {
                        return number_format((float) $state, 0, ',', '.');
                    })
                    ->getStateUsing(function ($record) {
                        return $record->costListInvoices()->sum('amount') ?? 0;
                    })
                    ->summarize(
                        Tables\Columns\Summarizers\Summarizer::make()
                            ->label('Total')
                            ->using(function ($query) {
                                // Get all invoice IDs from the current query
                                $invoiceIds = $query->pluck('id')->toArray();

                                // Calculate gross total from the cost_list_invoices table
                                $grossTotal = CostListInvoice::query()->whereIn('invoice_id', $invoiceIds, 'and', false)
                                    ->sum('amount');

                                return $grossTotal;
                            })
                            ->formatStateUsing(function ($state) {
                                return 'IDR ' . number_format((float) $state, 0, ',', '.');
                            })
                    ),
            ])
            ->filters([
                Tables\Filters\TrashedFilter::make(),
                Tables\Filters\Filter::make('date_range')
                    ->form([
                        Forms\Components\Grid::make(2)
                            ->schema([
                                Forms\Components\Select::make('year')
                                    ->label('Year')
                                    ->options(
                                        Invoice::query()
                                            ->selectRaw('YEAR(invoice_date) as year', [])
                                            ->distinct()
                                            ->orderBy('year', 'desc')
                                            ->pluck('year', 'year')
                                            ->toArray()
                                    ),
                                Forms\Components\Select::make('month')
                                    ->label('Month')
                                    ->options(
                                        collect(range(1, 12))->mapWithKeys(function ($month) {
                                            return [$month => Carbon::create()->month($month)->format('F')];
                                        })->toArray()
                                    ),
                            ]),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['year'],
                                fn(Builder $query, $year): Builder => $query->whereYear('invoice_date', $year),
                            )
                            ->when(
                                $data['month'],
                                fn(Builder $query, $month): Builder => $query->whereMonth('invoice_date', $month),
                            );
                    })
                    ->indicator(function (array $data): ?string {
                        $indicators = [];

                        if ($data['month'] ?? null) {
                            $monthName = Carbon::create()->month($data['month'])->format('F');
                            $indicators[] = "Month: {$monthName}";
                        }

                        if ($data['year'] ?? null) {
                            $indicators[] = "Year: {$data['year']}";
                        }

                        return count($indicators) ? implode(' + ', $indicators) : null;
                    }),
                Tables\Filters\SelectFilter::make('client')
                    ->label('Client')
                    ->relationship('mou.client', 'company_name')
                    ->searchable()
                    ->preload(),
                Tables\Filters\SelectFilter::make('invoice_type')
                    ->label('Type')
                    ->options([
                        'pt' => 'PT',
                        'kkp' => 'KKP',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['value'],
                                fn(Builder $query, $type): Builder => $query->where('invoice_type', $type),
                            );
                    }),
                Tables\Filters\SelectFilter::make('category_mou')
                    ->label('Kategori Kasus / MoU')
                    ->multiple()
                    ->options(function () {
                        $categories = CategoryMou::pluck('name', 'id')->toArray();
                        $categories['memo'] = 'Memo';

                        return $categories;
                    })
                    ->query(function (Builder $query, array $data): Builder {
                        $values = $data['values'] ?? [];

                        if (empty($values)) {
                            return $query;
                        }

                        $includeMemo = in_array('memo', $values);
                        $categoryIds = array_filter($values, fn($val) => $val !== 'memo');

                        return $query->where(function (Builder $q) use ($categoryIds, $includeMemo) {
                            if (! empty($categoryIds)) {
                                $q->whereHas('mou', fn(Builder $mouQuery) => $mouQuery->whereIn('category_mou_id', $categoryIds));
                            }

                            if ($includeMemo) {
                                if (! empty($categoryIds)) {
                                    $q->orWhere(function (Builder $subQ) {
                                        $subQ->whereNull('mou_id')->whereNotNull('memo_id');
                                    });
                                } else {
                                    $q->whereNull('mou_id')->whereNotNull('memo_id');
                                }
                            }
                        });
                    })
                    ->searchable()
                    ->preload(),
                Tables\Filters\SelectFilter::make('invoice_status')
                    ->label('Status')
                    ->options([
                        'unpaid' => 'Unpaid',
                        'paid' => 'Paid',
                        'overdue' => 'Overdue',
                    ]),
            ])
            ->filtersLayout(Tables\Enums\FiltersLayout::Modal)
            ->filtersFormWidth(MaxWidth::FourExtraLarge)
            ->actions([
                Tables\Actions\EditAction::make()->color('warning'),
                Tables\Actions\Action::make('viewCostList')
                    ->label('Detail')
                    ->url(fn($record) => static::getUrl('viewCostList', ['record' => $record->id]))
                    ->icon('heroicon-o-eye')
                    ->color('info'),
                Tables\Actions\Action::make('previewPdf')
                    ->label('Preview PDF')
                    ->icon('heroicon-o-document-text')
                    ->color('success')
                    ->url(function (Invoice $record): ?string {
                        $record->loadMissing('memo');

                        return (! $record->memo_id || $record->memo?->is_memo_talangan)
                            ? route('invoices.preview', $record->id)
                            : null;
                    })
                    ->openUrlInNewTab(function (Invoice $record): bool {
                        $record->loadMissing('memo');

                        return ! $record->memo_id || (bool) ($record->memo?->is_memo_talangan);
                    })
                    ->form(function (Invoice $record) {
                        $record->loadMissing('memo');
                        if (! $record->memo_id || $record->memo?->is_memo_talangan) {
                            return [];
                        }
                        $memo = $record->memo;

                        return [
                            Forms\Components\Radio::make('recipient_type')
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
                    ->action(function (Invoice $record, array $data, Tables\Actions\Action $action) {
                        $record->loadMissing('memo');
                        if (! $record->memo_id || $record->memo?->is_memo_talangan) {
                            $url = route('invoices.preview', ['id' => $record->id]);
                            $action->getLivewire()->js("window.open('{$url}', '_blank');");

                            return;
                        }

                        $recipient = $data['recipient_type'] ?? 'nama_klien';
                        $url = route('invoices.preview', [
                            'id' => $record->id,
                            'recipient' => $recipient,
                        ]);
                        $action->getLivewire()->js("window.open('{$url}', '_blank');");
                    }),
                Tables\Actions\Action::make('updateStatusBayar')
                    ->label('Update Status Bayar')
                    ->icon('heroicon-o-check-circle')
                    ->color('primary')
                    ->requiresConfirmation()
                    ->modalHeading('Update Status Bayar')
                    ->modalDescription('Pilih rekening transfer untuk menandai invoice sebagai Paid.')
                    ->form([
                        Forms\Components\DatePicker::make('tgl_transfer')
                            ->label('Tanggal Transfer')
                            ->default(now())
                            ->required(),
                        Forms\Components\Select::make('rek_transfer')
                            ->label('Rekening Transfer')
                            ->options([
                                'BCA PT' => 'BCA PT',
                                'BCA 425' => 'BCA 425',
                                'BCA 140' => 'BCA 140',
                                'BCA 436' => 'BCA 436',
                                'MANDIRI' => 'MANDIRI',
                                'KAS BESAR KKP' => 'KAS BESAR KKP',
                                'KAS KECIL KKP' => 'KAS KECIL KKP',
                                'KAS KECIL PT' => 'KAS KECIL PT',
                                'KAS BESAR PT' => 'KAS BESAR PT',
                            ])
                            ->required(),
                    ])
                    ->action(function (Invoice $record, array $data): void {
                        $rekTransferMapping = [
                            'BCA PT' => 1,
                            'BCA 425' => 2,
                            'BCA 140' => 3,
                            'BCA 436' => 4,
                            'MANDIRI' => 5,
                            'KAS BESAR KKP' => 6,
                            'KAS KECIL KKP' => 7,
                            'KAS KECIL PT' => 9,
                            'KAS BESAR PT' => 10,
                        ];

                        $cashReferenceId = $rekTransferMapping[$data['rek_transfer']];
                        $transferDate = Carbon::parse($data['tgl_transfer']);
                        $nextSortOrder = (CashReport::query()->where('cash_reference_id', $cashReferenceId)
                            ->whereYear('transaction_date', $transferDate->year)
                            ->whereMonth('transaction_date', $transferDate->month)
                            ->max('sort_order') ?? 0) + 1;

                        // Update invoice status and rekening transfer
                        $record->update([
                            'invoice_status' => 'paid',
                            'rek_transfer' => $data['rek_transfer'],
                            'tgl_transfer' => $data['tgl_transfer'],
                            'is_send_invoice' => 1,
                            'send_invoice_date' => $record->send_invoice_date ?? $data['tgl_transfer'] ?? now()->toDateString(),
                        ]);

                        // Create cash report entry per cost list invoice item (each has its own coa_id)
                        $firstCashReportId = null;
                        $costListInvoices = $record->costListInvoices()->get();
                        foreach ($costListInvoices as $costItem) {
                            $cashReport = CashReport::create([
                                'description' => ($record->client_name ?: '') . ' - ' . $costItem->description . ' - ' . $record->invoice_number,
                                'cash_reference_id' => $cashReferenceId,
                                'mou_id' => $record->mou_id,
                                'coa_id' => $costItem->coa_id,
                                'invoice_id' => $record->id,
                                'cost_list_invoice_id' => $costItem->id,
                                'type' => 'debit',
                                'debit_amount' => $costItem->amount,
                                'credit_amount' => 0,
                                'transaction_date' => $data['tgl_transfer'],
                                'sort_order' => $nextSortOrder,
                            ]);

                            $nextSortOrder++;

                            if ($firstCashReportId === null) {
                                $firstCashReportId = $cashReport->id;
                            }
                        }

                        // Update cash_report_id on invoice
                        if ($firstCashReportId) {
                            $record->update(['cash_report_id' => $firstCashReportId]);
                        }

                        // Update ChecklistMou status to complete for this invoice
                        ChecklistMou::query()->where('invoice_id', $record->id)
                            ->update(['status' => 'completed']);

                        Notification::make()
                            ->title('Status invoice berhasil diubah menjadi Paid')
                            ->success()
                            ->send();
                    })
                    ->visible(fn(Invoice $record): bool => $record->invoice_status !== 'paid'),
                Tables\Actions\DeleteAction::make()->color('danger'),
            ], position: ActionsPosition::BeforeCells)
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('updateSendInvoiceStatus')
                        ->label('Ubah Status Terkirim (is_send_invoice)')
                        ->icon('heroicon-o-paper-airplane')
                        ->color('success')
                        ->form([
                            Forms\Components\Select::make('is_send_invoice')
                                ->label('Status Terkirim')
                                ->options([
                                    '1' => 'Sudah Terkirim (Yes)',
                                    '0' => 'Belum Terkirim (No)',
                                ])
                                ->required()
                                ->default('1'),
                            Forms\Components\DatePicker::make('send_invoice_date')
                                ->label('Tanggal Kirim Invoice')
                                ->default(now())
                                ->visible(fn(Forms\Get $get) => (string) $get('is_send_invoice') === '1'),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            $isSend = (bool) $data['is_send_invoice'];
                            $sendDate = $isSend ? ($data['send_invoice_date'] ?? now()->toDateString()) : null;

                            $records->each(function (Invoice $record) use ($isSend, $sendDate) {
                                $record->update([
                                    'is_send_invoice' => $isSend,
                                    'send_invoice_date' => $sendDate,
                                ]);
                            });

                            Notification::make()
                                ->title('Status terkirim invoice berhasil diperbarui')
                                ->success()
                                ->send();
                        }),
                    Tables\Actions\DeleteBulkAction::make(),
                    Tables\Actions\ForceDeleteBulkAction::make(),
                    Tables\Actions\RestoreBulkAction::make(),
                ]),
            ])
            ->defaultSort('invoice_date', 'desc')
            ->deferLoading();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageInvoices::route('/'),
            'viewCostList' => Pages\ListCostInvoice::route('/{record}/cost-list'),
            'edit' => Pages\EditInvoice::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['client', 'mou.client', 'memo'])
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ])
            ->whereYear('created_at', date('Y'))
            ->latest('created_at');
    }

    public static function generateInvoiceNumber(Forms\Set $set, Forms\Get $get): void
    {
        $mouId = $get('mou_id');
        $memoId = $get('memo_id');
        $invoiceDate = $get('invoice_date');
        $isSaldoAwal = $get('is_saldo_awal') ?? false;

        if ((! $mouId && ! $memoId) || ! $invoiceDate) {
            return;
        }

        if ($mouId) {
            $mou = MoU::with('categoryMou')->find($mouId);
            if (! $mou) {
                return;
            }

            // 1. Type
            $invoiceType = $get('invoice_type');
            $typeCode = ($invoiceType === 'pt') ? 'PT' : 'KKP';

            // 2. Category
            $categoryName = $mou->categoryMou?->name;
            $categoryCode = match ($categoryName) {
                'Bulanan Perorangan' => 'BTH',
                'Bulanan Perusahaan' => 'BTH',
                'SPT Perorangan' => 'TH',
                'SPT Perusahaan' => 'TH',
                'Pembetulan' => 'PBT',
                'Pembukuan' => 'PBK',
                'Pemeriksaan' => 'PMK',
                'Restitusi' => 'RS',
                'SP2DK' => 'SP',
                'Konsultasi' => 'KS',
                'Keberatan' => 'KB',
                'Pelatihan' => 'PL',
                'Lainnya' => 'LN',
                default => 'LN',
            };
        } elseif ($memoId) {
            $memo = Memo::query()->find($memoId);
            if (! $memo) {
                return;
            }

            // 1. Type
            $invoiceType = $get('invoice_type');
            $typeCode = ($invoiceType === 'pt') ? 'PT' : 'KKP';

            // 2. Category (Default to LN for Memos)
            $categoryCode = 'LN';
        } else {
            return;
        }

        // 3. Date
        $date = Carbon::parse($invoiceDate);
        $year = $date->year;
        $month = $date->month;

        $romanMonths = [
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
        $monthRoman = $romanMonths[$month];

        // 4. Sequence
        // Reset to 1 if month changes
        $lastNumber = 0;

        $invoiceType = $get('invoice_type');

        // Find existing invoices for the same month and year AND same type
        // We look for patterns like INV/001... or INV/SA/001...
        $invoices = Invoice::query()->whereYear('invoice_date', '=', $year, 'and')
            ->whereMonth('invoice_date', '=', $month, 'and')
            ->where('invoice_type', '=', $invoiceType, 'and')
            ->pluck('invoice_number');

        foreach ($invoices as $inv) {
            $val = 0;
            // Pattern 1: Normal INV/001/...
            if (preg_match('/^INV\/(\d+)\//', $inv, $matches)) {
                $val = (int) $matches[1];
            }
            // Pattern 2: SA INV/SA/001/...
            elseif (preg_match('/^INV\/SA\/(\d+)\//', $inv, $matches)) {
                $val = (int) $matches[1];
            }

            if ($val > $lastNumber) {
                $lastNumber = $val;
            }
        }

        $newNumber = str_pad($lastNumber + 1, 3, '0', STR_PAD_LEFT);

        // Loop to find next available number in case of race condition (check existence)
        do {
            if ($isSaldoAwal) {
                $result = sprintf('INV/SA/%s/%s/%s/%s/%s', $newNumber, $typeCode, $categoryCode, $monthRoman, $year);
            } else {
                $result = sprintf('INV/%s/%s/%s/%s/%s', $newNumber, $typeCode, $categoryCode, $monthRoman, $year);
            }

            if (Invoice::query()->where('invoice_number', $result)->exists()) {
                $lastNumber++;
                $newNumber = str_pad($lastNumber + 1, 3, '0', STR_PAD_LEFT);
                $exists = true;
            } else {
                $exists = false;
            }
        } while ($exists);

        $set('invoice_number', $result);
    }
}
