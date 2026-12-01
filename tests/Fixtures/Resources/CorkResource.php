<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures\Resources;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Tipi\Translations\Filament\Actions\TranslateAction;
use Tipi\Translations\Filament\Resources\Concerns\Translatable;
use Tipi\Translations\Filament\Tables\Columns\TranslationsColumn;
use Tipi\Translations\Filament\Tables\Filters\TranslationStatusFilter;
use Tipi\Translations\Filament\Tests\Fixtures\EditorSettings;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Cork;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\Corks\ListCorks;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\Corks\TranslateCork;
use Tipi\Translations\Filament\TranslationEditor;

/**
 * JSON storage without translation states: single texts only.
 */
final class CorkResource extends Resource
{
    use Translatable;

    protected static ?string $model = Cork::class;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([TextColumn::make('id'), TranslationsColumn::make()])
            ->filters([TranslationStatusFilter::make()])
            ->recordActions([TranslateAction::make()]);
    }

    public static function translationForm(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required(),
            Textarea::make('description'),
        ]);
    }

    public static function translationEditor(TranslationEditor $editor): TranslationEditor
    {
        return EditorSettings::apply(EditorSettings::$resource, $editor);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCorks::route('/'),
            'translations' => TranslateCork::route('/{record}/translations'),
        ];
    }
}
