<?php

namespace App\Filament\App\Resources\EofficeLetterTemplateResource\Pages;

use App\Filament\App\Resources\EofficeLetterTemplateResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditEofficeLetterTemplate extends EditRecord
{
    protected static string $resource = EofficeLetterTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
