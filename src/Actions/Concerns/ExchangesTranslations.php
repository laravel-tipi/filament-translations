<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Actions\Concerns;

use Filament\Tables\Contracts\HasTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Tipi\Translations\Contracts\TranslatableModel;
use Tipi\Translations\Filament\Editor\RecordEditor;
use Tipi\Translations\Filament\Exchange\TranslationExchange;
use Tipi\Translations\Filament\Support\Introspection;
use Tipi\Translations\Filament\TranslationEditor;

/**
 * The table's translation editor, for the export and import actions.
 *
 * @internal
 */
trait ExchangesTranslations
{
    protected ?RecordEditor $modelEditor = null;

    protected function getTranslationEditorConfig(): TranslationEditor
    {
        $resource = Introspection::translatableResourceOf($this->getLivewire());

        return $resource !== null ? $resource::getTranslationEditor() : TranslationEditor::make();
    }

    /**
     * The table's query: the records the user may see.
     *
     * @return Builder<Model>
     */
    protected function getTableQuery(): Builder
    {
        $livewire = $this->getLivewire();

        if (! $livewire instanceof HasTable) {
            throw new LogicException('Translations can only be exported and imported from a table.');
        }

        return $livewire->getTable()->getQuery();
    }

    /**
     * An editor of the table's model, for its locales and positions.
     */
    protected function getModelEditor(): RecordEditor
    {
        if ($this->modelEditor !== null) {
            return $this->modelEditor;
        }

        $model = $this->getTableQuery()->getModel();

        if (! $model instanceof TranslatableModel) {
            throw new LogicException('['.$model::class.'] is not a translatable model.');
        }

        return $this->modelEditor = new RecordEditor($this->getTranslationEditorConfig(), $model);
    }

    protected function getExchange(): TranslationExchange
    {
        return new TranslationExchange($this->getTranslationEditorConfig());
    }
}
