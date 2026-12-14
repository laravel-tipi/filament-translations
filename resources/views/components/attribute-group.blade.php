@php
    $progress = $getProgress();
    $orphans = $getOrphans();
    $unsaved = $getUnsavedTexts();
    $draft = $getDraft();
    $stale = $getStaleCount();
    $inherited = $getInherited();
    $resetPaths = $getResetPaths();
    $fallback = $progress['translated'] === 0 && $draft === null && $inherited === null ? $getFallbackLocale() : null;
    $source = $getSourceLocale();
    $locale = $getLocale();
@endphp

<div {{ $attributes->merge($getExtraAttributes(), escape: false)->class(['fi-tipi-tr-attribute']) }} data-attribute="{{ $getAttributeName() }}">
    <div class="fi-tipi-tr-attribute-header">
        <h3 class="fi-tipi-tr-attribute-label">{{ $getLabel() }}</h3>

        @if ($progress['total'] > 1)
            <span class="fi-tipi-tr-muted">
                {{ __('tipi-filament-translations::editor.panel.progress', $progress) }}
            </span>
        @endif

        @if ($fallback !== null && $progress['total'] > 0)
            <span class="fi-tipi-tr-muted">
                · {{ __('tipi-filament-translations::editor.attribute.fallback', ['locale' => $fallback->name]) }}
            </span>
        @endif
    </div>

    @if ($isUnsupported())
        <p class="fi-tipi-tr-notice" role="status">
            {{ __('tipi-filament-translations::editor.attribute.unsupported') }}
            {{ $getUnsupportedReason() }}
        </p>
    @elseif ($progress['total'] === 0)
        <p class="fi-tipi-tr-muted">
            {{ __('tipi-filament-translations::editor.attribute.empty', ['locale' => $source->name]) }}
        </p>
    @endif

    @if ($inherited !== null)
        <div class="fi-tipi-tr-notice fi-tipi-tr-notice-muted fi-tipi-tr-inherited" role="status" data-inherited-from="{{ $inherited['from'] }}">
            <p>
                {{ __('tipi-filament-translations::editor.attribute.inherited', ['position' => $inherited['from'], 'here' => $getPositionLabel()]) }}

                @if ($inherited['stale'] > 0)
                    {{ trans_choice('tipi-filament-translations::editor.attribute.inherited_stale', $inherited['stale'], ['count' => $inherited['stale'], 'here' => $getPositionLabel()]) }}
                @endif
            </p>

            @if ($inherited['fill'] !== [])
                <x-filament::link
                    tag="button"
                    type="button"
                    size="sm"
                    :icon="\Filament\Support\Icons\Heroicon::PencilSquare"
                    x-on:click="Object.entries({{ \Illuminate\Support\Js::from($inherited['fill']) }}).forEach(([path, text]) => $wire.set(path, text, false)); $wire.$commit()"
                >
                    {{ __('tipi-filament-translations::editor.attribute.override', ['here' => $getPositionLabel()]) }}
                </x-filament::link>
            @endif
        </div>
    @elseif ($resetPaths !== null)
        <div class="fi-tipi-tr-notice fi-tipi-tr-notice-muted fi-tipi-tr-overridden" role="status">
            <p>{{ __('tipi-filament-translations::editor.attribute.overridden', ['here' => $getPositionLabel()]) }}</p>

            <x-filament::link
                tag="button"
                type="button"
                size="sm"
                color="gray"
                :icon="\Filament\Support\Icons\Heroicon::ArrowUturnLeft"
                x-on:click="{{ \Illuminate\Support\Js::from($resetPaths) }}.forEach((path) => $wire.set(path, null, false)); $wire.$commit()"
            >
                {{ __('tipi-filament-translations::editor.attribute.reset') }}
            </x-filament::link>
        </div>
    @endif

    @if ($draft !== null)
        <div class="fi-tipi-tr-notice fi-tipi-tr-notice-muted fi-tipi-tr-draft" role="status" data-draft="{{ $draft['status'] }}">
            <p>
                <strong>{{ __('tipi-filament-translations::editor.attribute.draft') }}</strong>
                {{ trans_choice('tipi-filament-translations::editor.attribute.'.$draft['message'], $draft['blocking'], ['count' => $draft['blocking']]) }}
                {{ $draft['readers'] }}
            </p>

            @if ($draft['status'] === 'ready' && ! $isUnderReview())
                @if ($isPublishRequested())
                    <p>{{ __('tipi-filament-translations::editor.attribute.publish_requested') }}</p>
                @else
                    <x-filament::link
                        tag="button"
                        type="button"
                        size="sm"
                        :icon="\Filament\Support\Icons\Heroicon::ArrowUpTray"
                        x-on:click="$wire.set({{ \Illuminate\Support\Js::from($getPublishStatePath()) }}, true)"
                    >
                        {{ __('tipi-filament-translations::editor.attribute.publish') }}
                    </x-filament::link>
                @endif
            @endif
        </div>
    @endif

    @if ($stale > 0)
        <p class="fi-tipi-tr-notice" role="status">
            {{ trans_choice('tipi-filament-translations::editor.attribute.stale', $stale, ['count' => $stale]) }}
        </p>
    @endif

    @if ($unsaved !== [])
        <div class="fi-tipi-tr-notice fi-tipi-tr-notice-danger" role="alert">
            <p>{{ __('tipi-filament-translations::editor.attribute.unsaved') }}</p>

            <ul class="fi-tipi-tr-reference-list" lang="{{ $locale->code }}" dir="{{ $locale->textDirection->value }}">
                @foreach ($unsaved as $text)
                    <li>{{ $text }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($orphans !== [])
        <details class="fi-tipi-tr-notice">
            <summary>{{ __('tipi-filament-translations::editor.attribute.orphans', ['count' => count($orphans)]) }}</summary>

            <ul class="fi-tipi-tr-reference-list" lang="{{ $locale->code }}" dir="{{ $locale->textDirection->value }}">
                @foreach ($orphans as $text)
                    <li>{{ $text }}</li>
                @endforeach
            </ul>
        </details>
    @endif

    <div class="fi-tipi-tr-rows">
        {{ $getChildSchema() }}
    </div>
</div>
