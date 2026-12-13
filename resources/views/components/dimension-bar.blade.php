@php
    use Illuminate\Support\Js;

    $pending = $getPendingLabel();
    $choice = Js::from($getChoiceStatePath());
@endphp

<div {{ $attributes->merge($getExtraAttributes(), escape: false)->class(['fi-tipi-tr-dimensions']) }}>
    <div class="fi-tipi-tr-dimensions-pickers">
        {{ $getChildSchema() }}
    </div>

    @if ($pending !== null)
        <div class="fi-tipi-tr-notice fi-tipi-tr-notice-danger fi-tipi-tr-pending" role="alertdialog" aria-labelledby="tipi-translations-pending">
            <p id="tipi-translations-pending">{{ __('tipi-filament-translations::editor.position.unsaved', ['position' => $pending]) }}</p>

            <div class="fi-tipi-tr-pending-actions">
                <x-filament::button size="sm" x-on:click="$wire.set({{ $choice }}, 'save')">
                    {{ __('tipi-filament-translations::editor.position.save') }}
                </x-filament::button>

                <x-filament::button size="sm" color="danger" outlined x-on:click="$wire.set({{ $choice }}, 'discard')">
                    {{ __('tipi-filament-translations::editor.position.discard') }}
                </x-filament::button>

                <x-filament::button size="sm" color="gray" x-on:click="$wire.set({{ $choice }}, 'cancel')">
                    {{ __('tipi-filament-translations::editor.position.cancel') }}
                </x-filament::button>
            </div>
        </div>
    @endif
</div>
