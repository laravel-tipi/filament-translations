@php
    use Filament\Support\Icons\Heroicon;
    use Illuminate\Support\Js;

    $segment = $getSegment();
    $locale = $getLocale();
    $isComparison = $isComparison();
    $reference = $getReferenceLocale();
    $referenceText = $getReferenceText();
    $conflict = $getConflict();
    $inputPath = Js::from($getInputStatePath());
    $label = $getLabel();
    $showLabel = $segment->context !== [] || $segment->role !== 'text';
    $status = $getStatus();
    $problems = $hasProblems();
    $lengthHint = $getLengthHint();
    $glossary = $getGlossaryWarnings();
    $reviewChange = $getReviewChange();
@endphp

<div
    {{
        $attributes
            ->merge($getExtraAttributes(), escape: false)
            ->class([
                'fi-tipi-tr-row',
                'fi-tipi-tr-row-comparison' => $isComparison,
                'fi-tipi-tr-row-conflict' => $conflict !== null,
            ])
    }}
    data-segment="{{ $segment->key() }}"
    data-status="{{ $status }}"
    data-needs-work="{{ $problems || \Tipi\Translations\Filament\Editor\RecordEditor::needsWork($status) ? '1' : '0' }}"
    data-errors="{{ $problems ? '1' : '0' }}"
    data-glossary="{{ $glossary !== [] ? '1' : '0' }}"
    data-changed="{{ $reviewChange !== null ? '1' : '0' }}"
>
    <div class="fi-tipi-tr-cell fi-tipi-tr-cell-reference" lang="{{ $reference->code }}" dir="{{ $reference->textDirection->value }}">
        @if ($showLabel)
            <span class="fi-tipi-tr-row-label" lang="{{ app()->getLocale() }}" dir="ltr">{{ $label }}</span>
        @endif

        @if ($referenceText !== null)
            <div class="fi-tipi-tr-reference">{{ $markup($referenceText) }}</div>
        @else
            <div class="fi-tipi-tr-reference fi-tipi-tr-muted" lang="{{ app()->getLocale() }}" dir="ltr">
                {{ __('tipi-filament-translations::editor.row.no_reference', ['locale' => $reference->name]) }}
            </div>
        @endif
    </div>

    <div
        class="fi-tipi-tr-cell fi-tipi-tr-cell-target"
        @if ($lengthHint !== null)
            {{--
                Counted as validation counts: code points of the trimmed text.
                From the field's state, so typing, copying and suggestions count.
            --}}
            x-data="{
                get length() {
                    const value = $wire.$get({{ $inputPath }})

                    return [...(typeof value === 'string' ? value : '').replace(/^[ \t\n\r\0\x0B]+|[ \t\n\r\0\x0B]+$/g, '')].length
                },
            }"
        @endif
    >
        {{ $getChildSchema() }}

        @if ($conflict !== null)
            <div class="fi-tipi-tr-conflict" role="alert">
                @if ($conflict['reason'] === 'changed')
                    <p>{{ __('tipi-filament-translations::editor.row.conflict_changed') }}</p>

                    @if ($conflict['theirs'] !== null)
                        <blockquote lang="{{ $locale->code }}" dir="{{ $locale->textDirection->value }}">{{ $markup($conflict['theirs']) }}</blockquote>
                    @else
                        <p class="fi-tipi-tr-muted">{{ __('tipi-filament-translations::editor.row.conflict_removed') }}</p>
                    @endif

                    <x-filament::link
                        tag="button"
                        type="button"
                        size="sm"
                        :icon="Heroicon::ArrowUturnLeft"
                        x-on:click="$wire.set({{ $inputPath }}, {{ Js::from($conflict['theirs']) }}); $wire.set({{ Js::from($getConflictStatePath()) }}, null)"
                    >
                        {{ __('tipi-filament-translations::editor.row.use_theirs') }}
                    </x-filament::link>
                @else
                    <p>{{ __('tipi-filament-translations::editor.row.conflict_source') }}</p>
                @endif
            </div>
        @endif

        @if ($reviewChange !== null)
            <div class="fi-tipi-tr-review-change" data-review-change>
                @if ($reviewChange['published'] === null)
                    <p class="fi-tipi-tr-muted">{{ __('tipi-filament-translations::editor.review.unpublished') }}</p>
                @else
                    <p class="fi-tipi-tr-muted">{{ __('tipi-filament-translations::editor.review.published') }}</p>
                    <div class="fi-tipi-tr-diff" lang="{{ $locale->code }}" dir="{{ $locale->textDirection->value }}">{{ $reviewDiff($reviewChange) }}</div>
                @endif
            </div>
        @endif

        @if ($isStale())
            <div class="fi-tipi-tr-stale" role="status">
                @if ($isReviewed())
                    <p>{{ __('tipi-filament-translations::editor.row.reviewed') }}</p>
                @else
                    <p>{{ __('tipi-filament-translations::editor.row.stale') }}</p>

                    <x-filament::link
                        tag="button"
                        type="button"
                        size="sm"
                        :icon="Heroicon::CheckBadge"
                        x-on:click="$wire.set({{ Js::from($getReviewedStatePath()) }}, true)"
                    >
                        {{ __('tipi-filament-translations::editor.row.still_correct') }}
                    </x-filament::link>
                @endif
            </div>
        @endif

        @if ($lengthHint !== null)
            @php
                $max = $lengthHint['max'];
                $min = $lengthHint['min'];
                $sourceLength = $lengthHint['source'];
            @endphp

            <p
                class="fi-tipi-tr-length"
                aria-live="polite"
                x-bind:class="{ 'fi-tipi-tr-length-over': {{ $max === null ? 'false' : 'length > '.$max }} || {{ $min === null ? 'false' : '(length > 0 && length < '.$min.')' }} }"
                @if ($max === null) x-show="length > 0" x-cloak @endif
            >
                @if ($max !== null)
                    <span x-text="length + ' / ' + {{ $max }}"></span>
                    <span x-text="length > {{ $max }} ? {{ Js::from(__('tipi-filament-translations::editor.length.over')) }}.replace(':count', length - {{ $max }}) : ''"></span>
                @else
                    <span x-text="{{ Js::from(__('tipi-filament-translations::editor.length.count')) }}.replace(':count', length).replace(':source', {{ $sourceLength }})"></span>
                    @if ($sourceLength > 20)
                        <span class="fi-tipi-tr-length-soft" x-show="length > {{ $sourceLength * 2 }}">{{ __('tipi-filament-translations::editor.length.longer') }}</span>
                        <span class="fi-tipi-tr-length-soft" x-show="length > 0 && length < {{ intdiv($sourceLength, 2) }}">{{ __('tipi-filament-translations::editor.length.shorter') }}</span>
                    @endif
                @endif

                @if ($min !== null)
                    <span x-show="length > 0 && length < {{ $min }}">{{ __('tipi-filament-translations::editor.length.under', ['min' => $min]) }}</span>
                @endif
            </p>
        @endif

        @if ($glossary !== [])
            <ul class="fi-tipi-tr-glossary" role="status">
                @foreach ($glossary as $warning)
                    <li>{{ $warning }}</li>
                @endforeach
            </ul>
        @endif

        <div class="fi-tipi-tr-row-footer">
            @if ($isSuggested())
                <x-filament::badge size="sm" color="info" :icon="Heroicon::Sparkles">
                    {{ __('tipi-filament-translations::editor.suggest.suggested') }}
                </x-filament::badge>
            @endif

            @if ($isStale())
                <x-filament::badge size="sm" color="warning" :icon="Heroicon::Clock">
                    {{ __('tipi-filament-translations::editor.row.outdated') }}
                </x-filament::badge>
            @elseif ($isTranslated())
                <x-filament::badge size="sm" color="success" :icon="Heroicon::CheckCircle">
                    {{ __('tipi-filament-translations::editor.row.translated') }}
                </x-filament::badge>
            @elseif ($getInheritedText() !== null)
                <x-filament::badge size="sm" :color="$isInheritedStale() ? 'warning' : 'info'" :icon="$isInheritedStale() ? Heroicon::Clock : Heroicon::ArrowDownLeft">
                    {{ $isInheritedStale() ? __('tipi-filament-translations::editor.row.inherited_outdated') : __('tipi-filament-translations::editor.row.inherited') }}
                </x-filament::badge>
            @else
                <x-filament::badge size="sm" color="gray" :icon="Heroicon::MinusCircle">
                    {{ __('tipi-filament-translations::editor.row.missing') }}
                </x-filament::badge>
            @endif

            @if ($referenceText !== null)
                <x-filament::link
                    tag="button"
                    type="button"
                    size="sm"
                    color="gray"
                    :icon="Heroicon::DocumentDuplicate"
                    :tooltip="__('tipi-filament-translations::editor.row.copy_tooltip', ['locale' => $reference->name])"
                    x-on:click="$wire.set({{ $inputPath }}, {{ Js::from($referenceText) }})"
                >
                    {{ __('tipi-filament-translations::editor.row.copy', ['locale' => $reference->name]) }}
                </x-filament::link>
            @endif

            @if ($canSuggest())
                <x-filament::link
                    tag="button"
                    type="button"
                    size="sm"
                    color="gray"
                    :icon="Heroicon::Sparkles"
                    data-suggest
                    wire:loading.attr="disabled"
                    x-on:click="$wire.set({{ Js::from($getSuggestStatePath()) }}, {{ Js::from($getSuggestRequest()) }} + '|' + Date.now())"
                >
                    {{ __('tipi-filament-translations::editor.suggest.row') }}
                </x-filament::link>
            @endif
        </div>
    </div>
</div>
