<?php

namespace App\Filament\App\Resources\EofficeLetterTemplateResource\Pages;

use App\Filament\App\Resources\EofficeLetterTemplateResource;
use Filament\Resources\Pages\CreateRecord;

class CreateEofficeLetterTemplate extends CreateRecord
{
    protected static string $resource = EofficeLetterTemplateResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
