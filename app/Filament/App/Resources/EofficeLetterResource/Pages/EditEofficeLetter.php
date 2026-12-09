<?php

namespace App\Filament\App\Resources\EofficeLetterResource\Pages;

use App\Filament\App\Resources\EofficeLetterResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditEofficeLetter extends EditRecord
{
    protected static string $resource = EofficeLetterResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('preview_pdf')
                ->label('Preview PDF')
                ->icon('heroicon-o-eye')
                ->color('info')
                ->url(fn () => route('eoffice.letters.preview', $this->record))
                ->openUrlInNewTab(),
            Actions\Action::make('download_pdf')
                ->label('Download PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->url(fn () => route('eoffice.letters.download', $this->record))
                ->openUrlInNewTab(),
            Actions\DeleteAction::make(),
        ];
    }
}
