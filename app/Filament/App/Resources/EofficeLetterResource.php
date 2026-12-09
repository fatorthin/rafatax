<?php

namespace App\Filament\App\Resources;

use App\Filament\App\Resources\EofficeLetterResource\Pages;
use App\Filament\Resources\EofficeLetterResource as AdminEofficeLetterResource;
use App\Models\EofficeLetter;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class EofficeLetterResource extends Resource
{
    protected static ?string $model = EofficeLetter::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationGroup = 'E-Office';

    protected static ?string $navigationLabel = 'Surat Keluar / Tanda Terima';

    protected static ?string $modelLabel = 'Surat E-Office';

    protected static ?string $pluralModelLabel = 'Daftar Surat E-Office';

    protected static ?int $navigationSort = 1;

    public static function canAccess(): bool
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        return $user->hasRole('admin')
            || $user->hasRole('hrd-manager')
            || $user->hasPermission('eoffice-letter.view');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canCreate(): bool
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        return $user->hasRole('admin')
            || $user->hasRole('hrd-manager')
            || $user->hasPermission('eoffice-letter.create');
    }

    public static function canEdit(Model $record): bool
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        return $user->hasRole('admin')
            || $user->hasRole('hrd-manager')
            || $user->hasPermission('eoffice-letter.edit');
    }

    public static function canDelete(Model $record): bool
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        return $user->hasRole('admin')
            || $user->hasRole('hrd-manager')
            || $user->hasPermission('eoffice-letter.delete');
    }

    public static function canRestore(Model $record): bool
    {
        return static::canDelete($record);
    }

    public static function form(Form $form): Form
    {
        return AdminEofficeLetterResource::form($form);
    }

    public static function table(Table $table): Table
    {
        return AdminEofficeLetterResource::configureTable($table, static::class);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEofficeLetters::route('/'),
            'create' => Pages\CreateEofficeLetter::route('/create'),
            'edit' => Pages\EditEofficeLetter::route('/{record}/edit'),
        ];
    }
}
