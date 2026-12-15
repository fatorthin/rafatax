<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PayrollBonusResource\Pages;
use App\Models\PayrollBonus;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class PayrollBonusResource extends Resource
{
    protected static ?string $model = PayrollBonus::class;

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $navigationGroup = 'Bagian Keuangan';

    protected static ?string $navigationLabel = 'Daftar Payroll Bonus';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('description')
                    ->required()
                    ->maxLength(255),
                Forms\Components\Toggle::make('select_all_case_projects')
                    ->label('Pilih Semua Case Project (Status: Done)')
                    ->reactive()
                    ->afterStateUpdated(function ($state, callable $set) {
                        if ($state) {
                            $allIds = \App\Models\CaseProject::where('status', 'case_done')->pluck('id')->toArray();
                            $set('case_project_ids', $allIds);
                        } else {
                            $set('case_project_ids', []);
                        }
                    })
                    ->dehydrated(false),
                Forms\Components\Select::make('case_project_ids')
                    ->label('Case Project')
                    ->options(function () {
                        return \App\Models\CaseProject::where('status', 'case_done')
                            ->with(['client', 'mou'])
                            ->get()
                            ->mapWithKeys(function ($item) {
                                $label = $item->description;
                                if ($item->client) {
                                    $label .= ' - ' . $item->client->company_name;
                                }
                                if ($item->mou) {
                                    $label .= ' [' . $item->mou->mou_number . ']';
                                }
                                return [$item->id => $label];
                            });
                    })
                    ->multiple()
                    ->searchable()
                    ->preload()
                    ->required()
                    ->disabled(fn(\Filament\Forms\Get $get) => (bool) $get('select_all_case_projects'))
                    ->dehydrated(true),
                Forms\Components\DatePicker::make('payroll_date')
                    ->required(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query): Builder => $query->orderBy('payroll_date', 'desc')->orderBy('id', 'desc'))
            ->columns([
                Tables\Columns\TextColumn::make('description')->sortable()->searchable(),
                Tables\Columns\TextColumn::make('payroll_date')->date('d-m-Y')->sortable(),
                Tables\Columns\TextColumn::make('total_payroll')
                    ->label('Total Payroll Bonus')
                    ->getStateUsing(function ($record) {
                        return $record->details()->sum('amount');
                    })
                    ->formatStateUsing(fn($state) => 'Rp. ' . number_format($state, 0, ',', '.'))
                    ->alignEnd(),
            ])
            ->filters([
                Tables\Filters\TrashedFilter::make(),
            ])
            ->actions([
                Tables\Actions\Action::make('detail')
                    ->label('Detail')
                    ->url(fn($record) => static::getUrl('detail', ['record' => $record]))
                    ->icon('heroicon-o-eye'),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
                Tables\Actions\ForceDeleteAction::make(),
                Tables\Actions\RestoreAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                    Tables\Actions\ForceDeleteBulkAction::make(),
                    Tables\Actions\RestoreBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManagePayrollBonuses::route('/'),
            'detail' => Pages\DetailPayrollBonus::route('/{record}/detail'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
