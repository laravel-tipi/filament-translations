<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Editor\Components;

use Closure;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Component;
use Illuminate\Support\HtmlString;
use Tipi\Support\Locale;
use Tipi\Translations\Filament\Content\Inline;
use Tipi\Translations\Filament\Content\InvalidTranslation;
use Tipi\Translations\Filament\Content\Nodes\TextNode;
use Tipi\Translations\Filament\Content\Segment;
use Tipi\Translations\Filament\Content\SegmentText;
use Tipi\Translations\Filament\Editor\RecordEditor;
use Tipi\Translations\Filament\Support\WordDiff;

/**
 * One segment: the reference text, and a textarea for the translation.
 *
 * @internal
 */
final class SegmentRow extends Component
{
    protected string $view = 'tipi-filament-translations::components.segment-row';

    private RecordEditor $editor;

    private Locale $locale;

    private Segment $segment;

    public static function make(RecordEditor $editor, Locale $locale, Segment $segment): self
    {
        $row = app(self::class);
        $row->editor = $editor;
        $row->locale = $locale;
        $row->segment = $segment;
        $row->configure();

        $row
            ->key("tipi-translation-{$locale->code}-{$segment->key()}")
            ->childComponents([$row->input()]);

        return $row;
    }

    private function input(): Textarea
    {
        $editor = $this->editor;
        $segment = $this->segment;
        $code = $this->locale->code;

        $label = $this->getLabel();
        $attribute = $this->editor->schema()->label($segment->attribute);

        return Textarea::make($segment->key())
            // For screen readers: the field, where in it, and the language.
            ->label(($label === $attribute ? $label : "{$attribute} › {$label}").' ('.$this->locale->name.')')
            ->hiddenLabel()
            ->rows(1)
            ->autosize()
            // What readers get meanwhile from another position.
            ->placeholder(fn (): ?string => ($inherited = $this->getInheritedText()) === null ? null : $this->plain($inherited))
            ->extraInputAttributes([
                'lang' => $code,
                'dir' => $this->locale->textDirection->value,
                'spellcheck' => 'true',
                'class' => 'fi-tipi-tr-input',
            ])
            ->rule(fn (Textarea $component): Closure => function (string $attribute, mixed $value, Closure $fail) use ($editor, $segment, $code, $component): void {
                // Only what the translator changed: a stored text never blocks a draft.
                if (! array_key_exists($segment->key(), $editor->changes($component->getRootContainer()->getRawState(), $code))) {
                    return;
                }

                try {
                    SegmentText::read($segment, $value, $editor->placeholders());
                } catch (InvalidTranslation $exception) {
                    $fail($exception->getMessage());
                }
            });
    }

    public function getSegment(): Segment
    {
        return $this->segment;
    }

    public function getLocale(): Locale
    {
        return $this->locale;
    }

    public function isComparison(): bool
    {
        return $this->editor->config->isComparison();
    }

    /**
     * Where the segment sits: item and field, and what kind of text it is.
     */
    public function getLabel(): string
    {
        $parts = $this->segment->context;

        if ($this->segment->role !== 'text') {
            $parts[] = __('tipi-filament-translations::editor.roles.'.$this->segment->role);
        }

        return $parts === []
            ? $this->editor->schema()->label($this->segment->attribute)
            : implode(' › ', $parts);
    }

    public function getReferenceLocale(): Locale
    {
        $code = $this->getRootContainer()->getRawState()[RecordEditor::REFERENCE] ?? null;

        if (! $this->isComparison() || ! is_string($code) || ! $this->editor->referenceOptions($this->locale->code)->has($code)) {
            return $this->editor->sourceLocale();
        }

        return $this->editor->referenceOptions($this->locale->code)->get($code);
    }

    public function getReferenceText(): ?string
    {
        $reference = $this->getReferenceLocale();

        return $reference->code === $this->editor->sourceLocale()->code
            ? $this->segment->text
            : $this->editor->referenceText($reference->code, $this->segment);
    }

    public function getSourceText(): string
    {
        return $this->segment->text;
    }

    public function getInputStatePath(): string
    {
        $root = $this->getRootContainer()->getStatePath();

        return (filled($root) ? $root.'.' : '').RecordEditor::TRANSLATIONS.'.'.$this->locale->code.'.'.$this->segment->key();
    }

    /**
     * Whether the source text changed since this text was translated.
     */
    public function isStale(): bool
    {
        return isset($this->editor->content()->stale($this->locale->code, $this->segment->attribute)[$this->segment->path]);
    }

    public function isReviewed(): bool
    {
        return in_array($this->segment->key(), $this->editor->reviewed($this->getRootContainer()->getRawState(), $this->locale->code), true);
    }

    public function getReviewedStatePath(): string
    {
        $root = $this->getRootContainer()->getStatePath();

        return (filled($root) ? $root.'.' : '').RecordEditor::REVIEWED.'.'.$this->locale->code.'.'.$this->segment->key();
    }

    /**
     * The text inherited from another position, when the attribute has
     * nothing at the position.
     */
    public function getInheritedText(): ?string
    {
        return $this->editor->inherited($this->locale->code, $this->segment->attribute)['texts'][$this->segment->path] ?? null;
    }

    /**
     * Whether the inherited text was translated from another source text
     * than the position's.
     */
    public function isInheritedStale(): bool
    {
        return isset($this->editor->inherited($this->locale->code, $this->segment->attribute)['stale'][$this->segment->path]);
    }

    /**
     * What the length hint needs, for plain texts: the field's limits and
     * the source's length, counted as validation counts (code points of
     * the trimmed text). Null without a hint.
     *
     * @return array{max: int|null, min: int|null, source: int}|null
     */
    public function getLengthHint(): ?array
    {
        if (! $this->editor->config->hasLengthHints() || $this->segment->rich) {
            return null;
        }

        return [
            'max' => isset($this->segment->length['max']) ? (int) $this->segment->length['max'] : null,
            'min' => isset($this->segment->length['min']) ? (int) $this->segment->length['min'] : null,
            'source' => mb_strlen((string) TextNode::normalize($this->segment->text)),
        ];
    }

    public function canSuggest(): bool
    {
        return $this->editor->canSuggest($this->locale->code);
    }

    /**
     * The request a "Suggest" click sends: "locale|segment key", with a
     * nonce added in the browser so the same row can ask again.
     */
    public function getSuggestRequest(): string
    {
        return $this->locale->code.'|'.$this->segment->key();
    }

    public function getSuggestStatePath(): string
    {
        $root = $this->getRootContainer()->getStatePath();

        return (filled($root) ? $root.'.' : '').RecordEditor::SUGGEST;
    }

    public function isSuggested(): bool
    {
        return $this->editor->isSuggested($this->getRootContainer()->getRawState(), $this->locale->code, $this->segment->key());
    }

    /**
     * Glossary warnings for the text in the form.
     *
     * @return list<string>
     */
    public function getGlossaryWarnings(): array
    {
        $text = data_get($this->getRootContainer()->getRawState(), RecordEditor::TRANSLATIONS.'.'.$this->locale->code.'.'.$this->segment->key());

        return $this->editor->glossaryWarnings($this->locale->code, $this->segment, is_string($text) ? $text : null);
    }

    /**
     * Under review, the saved working text beside the published one when
     * they differ (see RecordEditor::reviewChange()).
     *
     * @return array{published: string|null, working: string|null}|null
     */
    public function getReviewChange(): ?array
    {
        return $this->editor->reviewChange($this->locale->code, $this->segment);
    }

    /**
     * The published text with the draft's changes marked.
     */
    public function reviewDiff(array $change): HtmlString
    {
        return WordDiff::html((string) $change['published'], (string) $change['working']);
    }

    /**
     * Where the segment stands, as stored (see RecordEditor::segmentStatus()).
     */
    public function getStatus(): string
    {
        return $this->editor->segmentStatus($this->locale->code, $this->segment);
    }

    /**
     * Whether the segment failed validation or conflicted on the last save.
     */
    public function hasProblems(): bool
    {
        return $this->getConflict() !== null || $this->getLivewire()->getErrorBag()->has($this->getInputStatePath());
    }

    public function isTranslated(): bool
    {
        return isset($this->editor->alignment($this->locale->code, $this->segment->attribute)->texts[$this->segment->path]);
    }

    /**
     * @return array{reason: string, theirs: string|null}|null
     */
    public function getConflict(): ?array
    {
        $conflict = $this->editor->conflicts($this->getRootContainer()->getRawState(), $this->locale->code)['segments'][$this->segment->key()] ?? null;

        return is_array($conflict) && is_string($conflict['reason'] ?? null) ? $conflict : null;
    }

    public function getConflictStatePath(): string
    {
        $root = $this->getRootContainer()->getStatePath();

        return (filled($root) ? $root.'.' : '').RecordEditor::CONFLICTS.'.'.$this->locale->code.'.segments.'.$this->segment->key();
    }

    /**
     * A text with its tags shown as tags, for reading.
     */
    public function markup(?string $text): HtmlString
    {
        if ($text === null) {
            return new HtmlString('');
        }

        $html = e($text);

        if ($this->segment->rich) {
            $tags = $this->segment->tags;

            $html = (string) preg_replace_callback(
                '/&lt;(\/?)([a-z]+[1-9][0-9]*)(\/?)&gt;/',
                fn (array $match): string => isset($tags[$match[2]])
                    ? '<span class="fi-tipi-tr-tag" title="'.e($tags[$match[2]]->description).'">'.$match[0].'</span>'
                    : $match[0],
                $html,
            );
        }

        return new HtmlString(nl2br($html, false));
    }

    public function plain(?string $text): string
    {
        return $text === null ? '' : ($this->segment->rich ? Inline::plain(Inline::parse($text, $this->segment->tagForms())) : $text);
    }
}
