<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Editor\Components;

use Filament\Forms\Components\Hidden;
use Filament\Schemas\Components\Component;
use Tipi\Translations\Filament\Editor\RecordEditor;

/**
 * The position edited, for attributes that vary by dimensions other than
 * the locale: a picker per dimension, and, when the translator switches
 * with unsaved changes, what to do with them.
 *
 * @internal
 */
final class DimensionBar extends Component
{
    protected string $view = 'tipi-filament-translations::components.dimension-bar';

    private RecordEditor $editor;

    public static function make(RecordEditor $editor): self
    {
        $bar = app(self::class);
        $bar->editor = $editor;
        $bar->configure();

        $bar
            ->key('tipi-translations-dimensions')
            ->visible(fn (): bool => $editor->dimensions() !== [] && $editor->locales()->isNotEmpty())
            ->childComponents([
                ...array_map(fn (string $dimension): DimensionPicker => DimensionPicker::picker($editor, $dimension), array_keys($editor->dimensions())),
                Hidden::make(RecordEditor::PENDING_POSITION)->dehydrated(false),
                Hidden::make(RecordEditor::POSITION_CHOICE)
                    ->live()
                    ->dehydrated(false)
                    ->afterStateUpdated(fn (Hidden $component, ?string $state) => $editor->resolvePendingPosition($component->getRootContainer(), $state)),
            ]);

        return $bar;
    }

    /**
     * The position asked for while there are unsaved changes, for people.
     */
    public function getPendingLabel(): ?string
    {
        $pending = $this->getRootContainer()->getRawState()[RecordEditor::PENDING_POSITION] ?? null;

        return is_array($pending) ? $this->editor->positionLabel(array_filter($pending, is_string(...))) : null;
    }

    public function getChoiceStatePath(): string
    {
        $root = $this->getRootContainer()->getStatePath();

        return (filled($root) ? $root.'.' : '').RecordEditor::POSITION_CHOICE;
    }

    public function isDefaultPosition(): bool
    {
        return $this->editor->isDefaultPosition();
    }
}
