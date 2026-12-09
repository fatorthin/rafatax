<?php

namespace App\Filament\Resources\EofficeLetterTemplateResource\Pages;

use App\Filament\Resources\EofficeLetterTemplateResource;
use Filament\Resources\Pages\CreateRecord;

class CreateEofficeLetterTemplate extends CreateRecord
{
    protected static string $resource = EofficeLetterTemplateResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
