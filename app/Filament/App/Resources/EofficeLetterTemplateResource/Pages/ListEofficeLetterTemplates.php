<?php

namespace App\Filament\App\Resources\EofficeLetterTemplateResource\Pages;

use App\Filament\App\Resources\EofficeLetterTemplateResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListEofficeLetterTemplates extends ListRecords
{
    protected static string $resource = EofficeLetterTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Tambah Template Surat'),
        ];
    }
}
