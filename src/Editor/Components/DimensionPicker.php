<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Editor\Components;

use Filament\Forms\Components\Field;
use Tipi\Translations\Filament\Editor\RecordEditor;

/**
 * Picks the value of one dimension of the position (a market). A change
 * asks the editor to switch (RecordEditor::requestPosition()); the state
 * shows the position edited until the editor reloads.
 *
 * @internal
 */
final class DimensionPicker extends Field
{
    protected string $view = 'tipi-filament-translations::components.dimension-picker';

    private RecordEditor $editor;

    private string $dimension;

    public static function picker(RecordEditor $editor, string $dimension): self
    {
        $picker = self::make(RecordEditor::POSITION.'.'.$dimension);
        $picker->editor = $editor;
        $picker->dimension = $dimension;

        $picker
            ->label($editor->dimensions()[$dimension])
            ->live()
            ->dehydrated(false)
            ->validatedWhenNotDehydrated(false)
            ->afterStateUpdated(function (DimensionPicker $component, ?string $state) use ($editor, $dimension): void {
                $root = $component->getRootContainer();

                // Shows the position edited until the editor reloads.
                $component->state($editor->position()[$dimension]);
                $editor->requestPosition($root, $dimension, $state);
            });

        return $picker;
    }

    public function getDimension(): string
    {
        return $this->dimension;
    }

    /**
     * @return array<string, string> value => label
     */
    public function getOptions(): array
    {
        return $this->editor->positionOptions($this->dimension);
    }

    /**
     * Whether the dimension lists its values: otherwise only its default
     * value can be edited.
     */
    public function listsValues(): bool
    {
        return $this->editor->listsValues($this->dimension);
    }

    public function getValueLabel(): string
    {
        return $this->editor->positionLabel([$this->dimension => $this->editor->position()[$this->dimension]]);
    }
}
