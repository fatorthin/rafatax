<?php

namespace App\Filament\Resources\EofficeLetterResource\Pages;

use App\Filament\Resources\EofficeLetterResource;
use Filament\Resources\Pages\CreateRecord;

class CreateEofficeLetter extends CreateRecord
{
    protected static string $resource = EofficeLetterResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = auth()->id();

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->record]);
    }
}
