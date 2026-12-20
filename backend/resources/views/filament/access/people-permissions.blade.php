@use('App\Support\AccessCatalog')

<ul class="ma-person-permissions">
    @forelse ($sources as $key => $names)
        <li>
            {{ $permissionLabels[$key] }}
            <small>{{ implode(', ', array_map(AccessCatalog::roleName(...), $names)) }}</small>
        </li>
    @empty
        <li>{{ __('people.none') }}</li>
    @endforelse
</ul>
