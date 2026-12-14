@php
    use Filament\Support\Icons\Heroicon;

    $rows = $this->getRows();
    $dimensions = $this->getDimensions();
    $locales = collect($rows)->flatMap(fn (array $row): array => array_map(fn (array $locale): string => $locale['name'], $row['locales']))->all();
@endphp

<x-filament-widgets::widget class="fi-tipi-tr-widget">
    <x-filament::section :heading="__('tipi-filament-translations::editor.widget.heading')">
        <x-slot name="afterHeader">
            <div class="fi-tipi-tr-widget-tools">
                @foreach ($dimensions as $dimension => $info)
                    <x-filament::input.wrapper data-dimension-picker="{{ $dimension }}">
                        <x-filament::input.select wire:model.live="position.{{ $dimension }}" :aria-label="$info['label']">
                            @foreach ($info['values'] as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                @endforeach

                <x-filament::icon-button
                    :icon="Heroicon::ArrowPath"
                    color="gray"
                    wire:click="refresh"
                    :label="__('tipi-filament-translations::editor.widget.refresh')"
                    :tooltip="__('tipi-filament-translations::editor.widget.refresh')"
                />
            </div>
        </x-slot>

        @if ($rows === [])
            <p class="fi-tipi-tr-muted">{{ __('tipi-filament-translations::editor.widget.empty') }}</p>
        @else
            <div class="fi-tipi-tr-widget-scroll">
                <table class="fi-tipi-tr-widget-table">
                    <thead>
                        <tr>
                            <th scope="col"></th>
                            @foreach ($locales as $code => $name)
                                <th scope="col">{{ $name }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr data-resource="{{ class_basename($row['resource']) }}">
                                <th scope="row">{{ $row['label'] }}</th>
                                @foreach ($locales as $code => $name)
                                    <td data-locale="{{ $code }}">
                                        @if (isset($row['locales'][$code]))
                                            @php($cell = $row['locales'][$code])

                                            <a href="{{ $cell['complete_url'] }}" class="fi-tipi-tr-widget-count" title="{{ __('tipi-filament-translations::editor.widget.complete_title', ['complete' => $cell['complete'], 'total' => $row['total'], 'locale' => $name]) }}">
                                                {{ $cell['complete'] }}/{{ $row['total'] }}
                                            </a>

                                            @if ($cell['outdated'] > 0)
                                                <a href="{{ $cell['outdated_url'] }}" class="fi-tipi-tr-widget-outdated">
                                                    <x-filament::badge size="sm" color="warning" :icon="Heroicon::Clock">
                                                        {{ trans_choice('tipi-filament-translations::editor.widget.outdated', $cell['outdated'], ['count' => $cell['outdated']]) }}
                                                    </x-filament::badge>
                                                </a>
                                            @endif
                                        @else
                                            <span class="fi-tipi-tr-muted">–</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>

    @php($mine = $this->getMyAssignments())

    @if ($mine !== null)
        <x-filament::section :heading="__('tipi-filament-translations::editor.assign.mine')" class="fi-tipi-tr-widget-assignments" data-my-assignments>
            @if ($mine === [])
                <p class="fi-tipi-tr-muted">{{ __('tipi-filament-translations::editor.assign.mine_empty') }}</p>
            @else
                <ul class="fi-tipi-tr-assignments">
                    @foreach ($mine as $item)
                        <li>
                            @if ($item['url'] !== null)
                                <x-filament::link :href="$item['url']">{{ $item['record'] }}</x-filament::link>
                            @else
                                <span>{{ $item['record'] }}</span>
                            @endif

                            <span class="fi-tipi-tr-muted">{{ $item['resource'] }} · {{ $item['locale'] }}</span>

                            @if ($item['due'] !== null)
                                <span @class(['fi-tipi-tr-muted' => ! $item['overdue'], 'fi-tipi-tr-overdue' => $item['overdue']])>
                                    {{ $item['overdue'] ? __('tipi-filament-translations::editor.assign.overdue') : __('tipi-filament-translations::editor.assign.due', ['date' => $item['due']]) }}
                                </span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-filament::section>
    @endif
</x-filament-widgets::widget>
