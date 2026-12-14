@php
    use Filament\Support\Icons\Heroicon;
    use Illuminate\Support\Js;

    $locale = $getLocale();
    $progress = $getProgress();
    $isActive = $isActive();
    $reference = $isComparison() ? $getReferenceLocale() : null;
    $source = $getSourceLocale();
    $navigation = Js::from($getNavigationStatePath());
    $code = Js::from($locale->code);
    $review = $getReview();
    $assignments = $getAssignments();
@endphp

<section
    {{
        $attributes
            ->merge($getExtraAttributes(), escape: false)
            ->class([
                'fi-tipi-tr-panel',
                'fi-tipi-tr-panel-comparison' => $reference !== null,
            ])
    }}
    aria-label="{{ $locale->name }}"
    data-locale="{{ $locale->code }}"
    @unless ($isActive)
        hidden
        style="display: none"
    @endunless
    {{-- Filament dispatches "expand" up from the first invalid field: show its locale. --}}
    x-on:expand="if ($wire.get({{ $navigation }}) !== {{ $code }}) $wire.set({{ $navigation }}, {{ $code }})"
    {{-- The segment filter: rows are hidden with CSS, in the browser. --}}
    x-data="{ filter: sessionStorage.getItem('tipi-tr-filter') ?? 'all' }"
    x-init="$watch('filter', (value) => sessionStorage.setItem('tipi-tr-filter', value))"
    x-bind:data-filter="filter"
>
    <header class="fi-tipi-tr-panel-header">
        @if ($reference !== null)
            <div class="fi-tipi-tr-heading fi-tipi-tr-heading-reference">
                <span class="fi-tipi-tr-heading-role">
                    {{ $reference->code === $source->code ? __('tipi-filament-translations::editor.panel.source') : __('tipi-filament-translations::editor.panel.reference') }}
                </span>
                <span class="fi-tipi-tr-heading-locale" lang="{{ $reference->code }}">{{ $reference->name }}</span>
            </div>
        @endif

        <div class="fi-tipi-tr-heading fi-tipi-tr-heading-target">
            @if ($reference !== null)
                <span class="fi-tipi-tr-heading-role">{{ __('tipi-filament-translations::editor.panel.target') }}</span>
            @endif

            <span class="fi-tipi-tr-heading-locale" lang="{{ $locale->code }}">{{ $locale->name }}</span>

            @if (($position = $getPositionLabel()) !== null)
                <x-filament::badge size="sm" color="gray" class="fi-tipi-tr-heading-position">{{ $position }}</x-filament::badge>
            @endif

            @if ($locale->nativeName !== $locale->name)
                <span class="fi-tipi-tr-muted" lang="{{ $locale->code }}" dir="{{ $locale->textDirection->value }}">{{ $locale->nativeName }}</span>
            @endif

            <x-filament::badge size="sm" :color="$progress->status()->getColor()" :icon="$progress->status()->getIcon()" :tooltip="$progress->summary()">
                {{ $progress->total === 0 ? $progress->status()->getLabel() : __('tipi-filament-translations::editor.panel.progress', ['translated' => $progress->translated, 'total' => $progress->total]) }}
            </x-filament::badge>

            @if ($progress->hasDrafts())
                <x-filament::badge size="sm" color="gray" :icon="Heroicon::PencilSquare" :tooltip="__('tipi-filament-translations::editor.progress.drafts', ['drafted' => $progress->drafted, 'total' => $progress->total])">
                    {{ __('tipi-filament-translations::editor.panel.drafted', ['drafted' => $progress->drafted, 'total' => $progress->total]) }}
                </x-filament::badge>
            @endif

            @if ($progress->isOutdated())
                <x-filament::badge size="sm" color="warning" :icon="Heroicon::Clock">
                    {{ __('tipi-filament-translations::editor.panel.outdated') }}
                </x-filament::badge>
            @endif

            @if ($progress->workflowStatus !== null && $review === null)
                <x-filament::badge size="sm" color="info">
                    {{ $progress->workflowStatus instanceof \Filament\Support\Contracts\HasLabel ? $progress->workflowStatus->getLabel() : ($progress->workflowStatus instanceof \BackedEnum ? $progress->workflowStatus->value : $progress->workflowStatus) }}
                </x-filament::badge>
            @endif

            @if ($locale->isInactive())
                <x-filament::badge size="sm" color="gray">
                    {{ __('tipi-filament-translations::editor.panel.inactive') }}
                </x-filament::badge>
            @endif

            <div class="fi-tipi-tr-heading-actions">
                {{ $getChildSchema('actions') }}
            </div>
        </div>
    </header>

    @if ($progress->isMarkedOutdated())
        <p class="fi-tipi-tr-notice" role="status">
            {{ __('tipi-filament-translations::editor.panel.outdated_notice', ['date' => $progress->outdatedSince?->isoFormat('LL')]) }}
        </p>
    @endif

    @if ($review !== null)
        <div class="fi-tipi-tr-review" role="status" data-review="{{ $review['role'] ?? 'none' }}">
            <p class="fi-tipi-tr-review-line">
                <x-filament::badge size="sm" :color="$review['color']">
                    {{ $review['status'] ?? __('tipi-filament-translations::editor.review.no_status') }}
                </x-filament::badge>

                @if ($review['latest'] !== null)
                    <span class="fi-tipi-tr-muted">
                        {{ __('tipi-filament-translations::editor.review.events.'.$review['latest']->event, [
                            'user' => \Tipi\Translations\Filament\Workflow\TranslationWorkflow::userName($review['latest']->user),
                            'time' => $review['latest']->created_at->diffForHumans(),
                        ]) }}
                    </span>
                @endif

                @if ($review['drafts'] !== null)
                    <span class="fi-tipi-tr-muted">{{ $review['drafts'] }}</span>
                @else
                    <span class="fi-tipi-tr-muted">{{ __('tipi-filament-translations::editor.review.pending') }}</span>
                @endif
            </p>

            @if ($review['comment'] !== null)
                <blockquote class="fi-tipi-tr-review-comment">{{ $review['comment']->comment }}</blockquote>
            @endif

            @if (count($review['history']) > 1)
                <details class="fi-tipi-tr-review-history">
                    <summary>{{ __('tipi-filament-translations::editor.review.history') }}</summary>

                    <ol>
                        @foreach ($review['history'] as $step)
                            <li>
                                {{ __('tipi-filament-translations::editor.review.events.'.$step->event, [
                                    'user' => \Tipi\Translations\Filament\Workflow\TranslationWorkflow::userName($step->user),
                                    'time' => $step->created_at->diffForHumans(),
                                ]) }}
                                @if ($step->comment !== null)
                                    <span class="fi-tipi-tr-muted">— {{ $step->comment }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                </details>
            @endif
        </div>
    @endif

    @if ($assignments !== [])
        <div class="fi-tipi-tr-assignees" data-assignees>
            <span class="fi-tipi-tr-muted">{{ __('tipi-filament-translations::editor.assign.assigned') }}</span>

            @foreach ($assignments as $assignment)
                <span data-assignee="{{ $assignment['id'] }}" title="{{ $assignment['comment'] }}">
                    <span class="fi-tipi-tr-initials" aria-hidden="true">{{ $assignment['initials'] }}</span>
                    {{ $assignment['name'] }}
                    @if ($assignment['due'] !== null)
                        <span @class(['fi-tipi-tr-muted' => ! $assignment['overdue'], 'fi-tipi-tr-overdue' => $assignment['overdue']])>
                            · {{ $assignment['overdue'] ? __('tipi-filament-translations::editor.assign.overdue') : __('tipi-filament-translations::editor.assign.due', ['date' => $assignment['due']]) }}
                        </span>
                    @endif
                </span>
            @endforeach
        </div>
    @endif

    @if ($hasSegments())
        @php($counts = $getFilterCounts())

        <div class="fi-tipi-tr-filters" role="group" aria-label="{{ __('tipi-filament-translations::editor.filters.label') }}">
            @foreach ($counts as $filter => $count)
                <button
                    type="button"
                    class="fi-tipi-tr-filter"
                    data-filter-option="{{ $filter }}"
                    x-on:click="filter = {{ Js::from($filter) }}"
                    x-bind:aria-pressed="filter === {{ Js::from($filter) }}"
                    x-bind:class="{ 'fi-tipi-tr-filter-active': filter === {{ Js::from($filter) }} }"
                >
                    {{ __('tipi-filament-translations::editor.filters.'.$filter) }}
                    <span class="fi-tipi-tr-filter-count">{{ $count }}</span>
                </button>
            @endforeach
        </div>
    @endif

    @unless ($hasSegments())
        <p class="fi-tipi-tr-notice fi-tipi-tr-notice-muted" role="status">
            {{ __('tipi-filament-translations::editor.panel.nothing', ['locale' => $source->name]) }}
        </p>
    @endunless

    <div class="fi-tipi-tr-attributes">
        {{ $getChildSchema('rows') }}
    </div>
</section>
