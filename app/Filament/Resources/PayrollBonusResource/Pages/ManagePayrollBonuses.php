<?php

namespace App\Filament\Resources\PayrollBonusResource\Pages;

use App\Filament\Resources\PayrollBonusResource;
use App\Helpers\RekapPayrollBonusExporter;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;

class ManagePayrollBonuses extends ManageRecords
{
    protected static string $resource = PayrollBonusResource::class;

    protected function getHeaderActions(): array
    {
        return [
            RekapPayrollBonusExporter::makeHeaderAction(),
            Actions\CreateAction::make()
                ->label('Tambah Data Payroll Bonus')
                ->icon('heroicon-o-plus-circle'),
        ];
    }
}
