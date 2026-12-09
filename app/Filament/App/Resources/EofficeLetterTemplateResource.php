<?php

namespace App\Filament\App\Resources;

use App\Filament\App\Resources\EofficeLetterTemplateResource\Pages;
use App\Filament\Resources\EofficeLetterTemplateResource as AdminEofficeLetterTemplateResource;
use App\Models\EofficeLetterTemplate;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class EofficeLetterTemplateResource extends Resource
{
    protected static ?string $model = EofficeLetterTemplate::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-duplicate';

    protected static ?string $navigationGroup = 'E-Office';

    protected static ?string $navigationLabel = 'Master Template Surat';

    protected static ?string $modelLabel = 'Template Surat';

    protected static ?string $pluralModelLabel = 'Master Template Surat';

    protected static ?int $navigationSort = 2;

    public static function canAccess(): bool
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        return $user->hasRole('admin')
            || $user->hasRole('hrd-manager')
            || $user->hasPermission('eoffice-template.view');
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
            || $user->hasPermission('eoffice-template.create');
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
            || $user->hasPermission('eoffice-template.edit');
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
            || $user->hasPermission('eoffice-template.delete');
    }

    public static function canRestore(Model $record): bool
    {
        return static::canDelete($record);
    }

    public static function form(Form $form): Form
    {
        return AdminEofficeLetterTemplateResource::form($form);
    }

    public static function table(Table $table): Table
    {
        return AdminEofficeLetterTemplateResource::table($table);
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
            'index' => Pages\ListEofficeLetterTemplates::route('/'),
            'create' => Pages\CreateEofficeLetterTemplate::route('/create'),
            'edit' => Pages\EditEofficeLetterTemplate::route('/{record}/edit'),
        ];
    }
}
