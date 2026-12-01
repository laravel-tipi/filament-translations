<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures\Resources;

use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Tipi\Translations\Filament\Actions\TranslateAction;
use Tipi\Translations\Filament\Resources\Concerns\Translatable;
use Tipi\Translations\Filament\Tables\Columns\TranslationsColumn;
use Tipi\Translations\Filament\Tables\Filters\TranslationStatusFilter;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Estate;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\Estates\ListEstates;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\Estates\TranslateEstate;

/**
 * Custom translation models, tables and connection (see Estate).
 */
final class EstateResource extends Resource
{
    use Translatable;

    protected static ?string $model = Estate::class;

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
            RichEditor::make('description'),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEstates::route('/'),
            'translations' => TranslateEstate::route('/{record}/translations'),
        ];
    }
}
