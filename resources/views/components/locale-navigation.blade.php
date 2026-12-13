@php
    use Filament\Support\Icons\Heroicon;
    use Illuminate\Support\Js;
    use Tipi\Translations\Filament\Enums\LocaleNavigation;

    $statePath = $getStatePath();
    $items = $getItems();
    $id = $getId() ?? 'tipi-translations-locale';
    $codes = array_map(fn (array $item): string => $item['locale']->code, $items);
@endphp

<div
    {{ $attributes->merge($getExtraAttributes(), escape: false)->class(['fi-tipi-tr-nav']) }}
    {{-- Ctrl/Cmd + Alt + ↓/↑: the next or previous locale. --}}
    x-data="{
        codes: {{ Js::from($codes) }},
        step(offset) {
            const index = this.codes.indexOf($wire.get({{ Js::from($statePath) }}))
            const next = this.codes[(index + offset + this.codes.length) % this.codes.length]

            if (next !== undefined && this.codes.length > 1) $wire.set({{ Js::from($statePath) }}, next)
        },
    }"
    x-on:keydown.window="
        if (($event.metaKey || $event.ctrlKey) && $event.altKey && ['ArrowDown', 'ArrowUp'].includes($event.key)) {
            $event.preventDefault()
            step($event.key === 'ArrowDown' ? 1 : -1)
        }
    "
>
    @if ($items === [])
        {{-- The editor shows an empty state instead. --}}
    @elseif ($getVariant() === LocaleNavigation::Tabs)
        <x-filament::tabs :label="__('tipi-filament-translations::editor.navigation.label')">
            @foreach ($items as $item)
                @php($locale = $item['locale'])

                <x-filament::tabs.item
                    :active="$item['active']"
                    :badge="$item['errors'] ? __('tipi-filament-translations::editor.navigation.errors') : $item['progress']->fraction()"
                    :badge-color="$item['errors'] ? 'danger' : $item['progress']->color()"
                    :badge-icon="$item['errors'] ? Heroicon::ExclamationCircle : ($item['progress']->isOutdated() ? Heroicon::Clock : null)"
                    :badge-tooltip="$item['progress']->summary()"
                    :aria-current="$item['active'] ? 'true' : null"
                    :title="$item['progress']->summary()"
                    wire:key="tipi-translation-tab-{{ $locale->code }}"
                    wire:click="$set({{ Js::from($statePath) }}, {{ Js::from($locale->code) }})"
                    wire:loading.attr="disabled"
                >
                    <span lang="{{ $locale->code }}">{{ $locale->name }}</span>

                    @if ($item['unsaved'])
                        <span class="fi-tipi-tr-unsaved" data-unsaved="{{ $locale->code }}" title="{{ __('tipi-filament-translations::editor.navigation.unsaved') }}">
                            <span class="fi-tipi-tr-sr-only">{{ __('tipi-filament-translations::editor.navigation.unsaved') }}</span>
                        </span>
                    @endif

                    @if ($locale->isInactive())
                        <span class="fi-tipi-tr-muted">{{ __('tipi-filament-translations::editor.panel.inactive') }}</span>
                    @endif
                </x-filament::tabs.item>
            @endforeach
        </x-filament::tabs>
    @else
        @php($active = collect($items)->firstWhere('active', true))
        @php($hasErrors = collect($items)->contains('errors', true))

        <div
            class="fi-tipi-tr-nav-select"
            x-data="{
                open: false,
                search: '',
                highlighted: null,
                texts: {{ Js::from((object) collect($items)->mapWithKeys(fn (array $item): array => [$item['locale']->code => $item['search']])->all()) }},
                matches(code) {
                    const search = this.search.trim().toLowerCase()

                    return search === '' || (this.texts[code] ?? '').includes(search)
                },
                visible() {
                    return [...this.$refs.list.querySelectorAll('[data-option]')]
                        .map((option) => option.dataset.option)
                        .filter((code) => this.matches(code))
                },
                show() {
                    this.open = true
                    this.search = ''
                    this.highlighted = {{ Js::from($active['locale']->code ?? null) }}
                    this.$nextTick(() => this.$refs.search.focus())
                },
                close(focus = true) {
                    this.open = false

                    if (focus) this.$refs.button.focus()
                },
                filter() {
                    const visible = this.visible()

                    if (! visible.includes(this.highlighted)) this.highlighted = visible[0] ?? null
                },
                move(offset) {
                    const visible = this.visible()

                    if (visible.length === 0) return

                    const index = visible.indexOf(this.highlighted)
                    this.highlighted = visible[(index + offset + visible.length) % visible.length]
                    this.$refs.list.querySelector(`[data-option='${this.highlighted}']`)?.scrollIntoView({ block: 'nearest' })
                },
                pick(code) {
                    if (code === null || code === undefined) return

                    this.close()
                    $wire.set({{ Js::from($statePath) }}, code)
                },
            }"
            x-on:keydown.escape="if (open) { $event.preventDefault(); $event.stopPropagation(); close() }"
            x-on:click.outside="if (open) close(false)"
        >
            <span id="{{ $id }}-label" class="fi-tipi-tr-nav-select-label">
                {{ __('tipi-filament-translations::editor.navigation.select_label') }}
            </span>

            <div class="fi-tipi-tr-nav-select-control">
                <x-filament::input.wrapper :valid="! $hasErrors">
                    <button
                        type="button"
                        id="{{ $id }}"
                        x-ref="button"
                        class="fi-tipi-tr-nav-select-button"
                        aria-haspopup="listbox"
                        aria-labelledby="{{ $id }}-label {{ $id }}"
                        x-bind:aria-expanded="open"
                        x-on:click="open ? close() : show()"
                        x-on:keydown.arrow-down.prevent="show()"
                    >
                        @if ($active !== null)
                            <span class="fi-tipi-tr-nav-select-name" lang="{{ $active['locale']->code }}">{{ $active['locale']->name }}</span>
                            <span class="fi-tipi-tr-muted">{{ $active['progress']->fraction() }}</span>

                            @if ($active['unsaved'])
                                <span class="fi-tipi-tr-unsaved" title="{{ __('tipi-filament-translations::editor.navigation.unsaved') }}"></span>
                            @endif
                        @endif

                        @if ($hasErrors)
                            <x-filament::badge size="sm" color="danger" :icon="Heroicon::ExclamationCircle">
                                {{ __('tipi-filament-translations::editor.navigation.errors') }}
                            </x-filament::badge>
                        @endif

                        <x-filament::icon :icon="Heroicon::ChevronUpDown" class="fi-tipi-tr-nav-select-chevron" />
                    </button>
                </x-filament::input.wrapper>

                <div class="fi-tipi-tr-nav-select-panel" x-show="open" x-cloak x-transition.opacity.duration.100ms>
                    <input
                        type="search"
                        x-ref="search"
                        x-model="search"
                        class="fi-tipi-tr-nav-select-search"
                        placeholder="{{ __('tipi-filament-translations::editor.navigation.search') }}"
                        aria-label="{{ __('tipi-filament-translations::editor.navigation.search') }}"
                        aria-controls="{{ $id }}-list"
                        x-bind:aria-activedescendant="highlighted === null ? null : '{{ $id }}-option-' + highlighted"
                        autocomplete="off"
                        x-on:input="filter()"
                        x-on:keydown.arrow-down.prevent="move(1)"
                        x-on:keydown.arrow-up.prevent="move(-1)"
                        x-on:keydown.enter.prevent="pick(highlighted)"
                        x-on:keydown.tab="close(false)"
                    />

                    <ul id="{{ $id }}-list" x-ref="list" role="listbox" aria-labelledby="{{ $id }}-label" class="fi-tipi-tr-nav-select-list">
                        @foreach ($getGroups() as $group => $groupItems)
                            <li
                                role="presentation"
                                class="fi-tipi-tr-nav-select-group"
                                x-show="{{ Js::from(array_map(fn (array $item): string => $item['locale']->code, $groupItems)) }}.some((code) => matches(code))"
                            >
                                {{ __('tipi-filament-translations::editor.navigation.'.$group) }}
                            </li>

                            @foreach ($groupItems as $item)
                                @php($locale = $item['locale'])

                                <li
                                    role="option"
                                    id="{{ $id }}-option-{{ $locale->code }}"
                                    data-option="{{ $locale->code }}"
                                    wire:key="tipi-translation-option-{{ $locale->code }}"
                                    aria-selected="{{ $item['active'] ? 'true' : 'false' }}"
                                    title="{{ $item['progress']->summary() }}"
                                    x-show="matches({{ Js::from($locale->code) }})"
                                    x-bind:class="{ 'fi-tipi-tr-highlighted': highlighted === {{ Js::from($locale->code) }} }"
                                    x-on:mouseenter="highlighted = {{ Js::from($locale->code) }}"
                                    x-on:click="pick({{ Js::from($locale->code) }})"
                                    @class(['fi-tipi-tr-nav-select-option', 'fi-tipi-tr-active' => $item['active']])
                                >
                                    <span class="fi-tipi-tr-nav-select-name" lang="{{ $locale->code }}">{{ $locale->name }}</span>

                                    @if ($locale->nativeName !== $locale->name)
                                        <span class="fi-tipi-tr-muted" lang="{{ $locale->code }}" dir="{{ $locale->textDirection->value }}">{{ $locale->nativeName }}</span>
                                    @endif

                                    <span class="fi-tipi-tr-muted">{{ $locale->code }}</span>

                                    <span class="fi-tipi-tr-nav-select-badges">
                                        @if ($item['unsaved'])
                                            <span class="fi-tipi-tr-unsaved" data-unsaved="{{ $locale->code }}" title="{{ __('tipi-filament-translations::editor.navigation.unsaved') }}">
                                                <span class="fi-tipi-tr-sr-only">{{ __('tipi-filament-translations::editor.navigation.unsaved') }}</span>
                                            </span>
                                        @endif

                                        @if ($item['errors'])
                                            <x-filament::badge size="sm" color="danger" :icon="Heroicon::ExclamationCircle">
                                                {{ __('tipi-filament-translations::editor.navigation.errors') }}
                                            </x-filament::badge>
                                        @endif

                                        @if ($locale->isInactive())
                                            <x-filament::badge size="sm" color="gray">
                                                {{ __('tipi-filament-translations::editor.panel.inactive') }}
                                            </x-filament::badge>
                                        @endif

                                        <x-filament::badge
                                            size="sm"
                                            :color="$item['progress']->color()"
                                            :icon="$item['progress']->isOutdated() ? Heroicon::Clock : null"
                                        >
                                            {{ $item['progress']->fraction() }}
                                        </x-filament::badge>
                                    </span>
                                </li>
                            @endforeach
                        @endforeach

                        <li role="presentation" class="fi-tipi-tr-nav-select-empty fi-tipi-tr-muted" x-show="Object.keys(texts).every((code) => ! matches(code))">
                            {{ __('tipi-filament-translations::editor.navigation.no_results') }}
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    @endif
</div>
