@php
    /** @var \Tipi\Translations\Filament\Exchange\ImportPlan $plan */
    $entries = array_values($plan->entries);
    $details = collect($entries)->flatMap(fn ($entry) => [
        ...array_map(fn (array $conflict): string => $entry->title.' · '.$entry->locale.($entry->positionLabel !== '' ? ' · '.$entry->positionLabel : '').' › '.$conflict['field'].': '.__('tipi-filament-translations::editor.exchange.conflict_'.$conflict['reason']), $entry->conflicts),
        ...array_map(fn (array $invalid): string => $entry->title.' · '.$entry->locale.' › '.$invalid['field'].': '.$invalid['message'], $entry->invalid),
    ]);
@endphp

<div class="fi-tipi-tr-import">
    @foreach ($errors as $error)
        <p class="fi-tipi-tr-notice fi-tipi-tr-notice-danger" role="alert">{{ $error }}</p>
    @endforeach

    <dl class="fi-tipi-tr-import-summary">
        @foreach (['added', 'changed', 'unchanged', 'conflicts', 'invalid'] as $what)
            <div data-import="{{ $what }}">
                <dt>{{ __('tipi-filament-translations::editor.exchange.'.$what) }}</dt>
                <dd>{{ $plan->count($what) }}</dd>
            </div>
        @endforeach

        @if ($plan->skipped !== [])
            <div data-import="skipped">
                <dt>{{ __('tipi-filament-translations::editor.exchange.skipped') }}</dt>
                <dd>{{ array_sum($plan->skipped) }}</dd>
            </div>
        @endif
    </dl>

    @foreach ($plan->skipped as $reason => $count)
        <p class="fi-tipi-tr-muted">{{ trans_choice('tipi-filament-translations::editor.exchange.skipped_'.$reason, $count, ['count' => $count]) }}</p>
    @endforeach

    @if ($details->isNotEmpty())
        <ul class="fi-tipi-tr-reference-list">
            @foreach ($details->take(20) as $line)
                <li>{{ $line }}</li>
            @endforeach

            @if ($details->count() > 20)
                <li>{{ __('tipi-filament-translations::editor.exchange.more', ['count' => $details->count() - 20]) }}</li>
            @endif
        </ul>
    @endif

    <p>
        {{ $plan->writes() === 0
            ? __('tipi-filament-translations::editor.exchange.nothing_to_import')
            : trans_choice('tipi-filament-translations::editor.exchange.will_import', $plan->writes(), ['count' => $plan->writes()]) }}
    </p>
</div>
