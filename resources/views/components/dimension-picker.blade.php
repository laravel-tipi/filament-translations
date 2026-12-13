@php
    $statePath = $getStatePath();
    $id = $getId() ?? 'tipi-translations-'.$getDimension();
    $options = $getOptions();
@endphp

<div {{ $attributes->merge($getExtraAttributes(), escape: false)->class(['fi-tipi-tr-dimension']) }} data-dimension="{{ $getDimension() }}">
    <label for="{{ $id }}" class="fi-tipi-tr-nav-select-label">{{ $getLabel() }}</label>

    @if (count($options) > 1)
        <x-filament::input.wrapper>
            <x-filament::input.select :id="$id" wire:model.live="{{ $statePath }}" wire:loading.attr="disabled">
                @foreach ($options as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
    @else
        <p class="fi-tipi-tr-dimension-value" id="{{ $id }}">{{ $getValueLabel() }}</p>

        @unless ($listsValues())
            <p class="fi-tipi-tr-muted">{{ __('tipi-filament-translations::editor.position.no_values') }}</p>
        @endunless
    @endif
</div>
