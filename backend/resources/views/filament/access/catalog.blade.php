@use('App\Support\AccessCatalog')
@include('filament.access.search',['model'=>'filter','placeholder'=>'search_permissions'])
<ul class="ma-results">
    @foreach ($permissions as $permission)
        @php
            $granted = ($sources[$permission->id] ?? collect())->map(fn ($row)=>AccessCatalog::roleName($row->name))->implode(', ');
            $label = $permissionLabels[$permission->key];
        @endphp
        <li x-show="matches(@js($label),filter)">
            <div class="ma-form-title">
                <strong>{{ $label }}</strong>
                <button type="button" class="ma-icon-btn" aria-label="{{ __('access.edit_label') }} · {{ $label }}" wire:click="editLabel({{ $permission->id }})">
                    {{ svg('heroicon-o-pencil-square','ma-icon',['aria-hidden'=>'true']) }}
                </button>
            </div>
            <p>{{ __('access.descriptions')[$permission->description] ?? $permission->description }}</p>
            <p>{{ $granted ? __('access.granted_by',['roles'=>$granted]) : __('access.no_roles') }}</p>
        </li>
    @endforeach
</ul>
<p x-cloak x-show="!anyMatch(@js(array_values($permissionLabels)), filter)">{{ __('access.empty_permissions') }}</p>
