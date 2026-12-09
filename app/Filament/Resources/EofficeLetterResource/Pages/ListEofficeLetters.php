<?php

namespace App\Filament\Resources\EofficeLetterResource\Pages;

use App\Filament\Resources\EofficeLetterResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListEofficeLetters extends ListRecords
{
    protected static string $resource = EofficeLetterResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Buat Surat Baru'),
        ];
    }
}
