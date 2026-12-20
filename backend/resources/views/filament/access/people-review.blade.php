@use('App\Support\AccessCatalog')

@foreach (['grants', 'revocations'] as $operation)
    @if ($personReview[$operation])
        <section>
            <h3>{{ __('people.'.$operation) }}</h3>
            <div class="ma-person-tags">
                @foreach ($personReview[$operation] as $role)
                    <span class="ma-person-tag">{{ AccessCatalog::roleName($role) }}</span>
                @endforeach
            </div>
            @if ($operation === 'grants' && $personReview['expiry'])
                <p>{{ __('people.until', ['date' => str_replace('T', ' ', $personReview['expiry'])]) }}</p>
            @endif
        </section>
    @endif
@endforeach

@php
    $before = $personReview['before'];
    $after = $personReview['after'];
    $retained = array_filter(array_intersect_key($after, $before), fn ($names, $key) => $before[$key] !== $names, ARRAY_FILTER_USE_BOTH);
@endphp
@foreach (['gains' => array_diff_key($after, $before), 'losses' => array_diff_key($before, $after), 'retained' => $retained] as $impact => $sources)
    @if ($sources)
        <section>
            <h3>{{ __('people.'.$impact) }}</h3>
            @include('filament.access.people-permissions')
        </section>
    @endif
@endforeach
@if (array_keys($before) === array_keys($after))
    <p>{{ __('people.unchanged') }}</p>
@endif
<section>
    <h3>{{ __('access.reason') }}</h3>
    <p>{{ $personReason }}</p>
</section>
