@use('App\Services\Access')
<label class="ma-label">{{ __('access.name') }}
    <input class="ma-input" type="text" wire:model="roleName" required maxlength="80">
</label>
<label class="ma-label">{{ __('access.description') }}
    <textarea class="ma-input" rows="2" wire:model="roleDescription" required maxlength="255"></textarea>
</label>
<fieldset>
    <legend class="ma-label">{{ __('access.icon') }}</legend>
    <div class="ma-choices" x-bind:data-color="$wire.roleColor">
        @foreach(Access::ICONS as $icon)
            <label title="{{ __('access.icons.'.$icon) }}">
                <input type="radio" value="{{ $icon }}" wire:model="roleIcon" aria-label="{{ __('access.icons.'.$icon) }}" name="roleIcon">
                @include('filament.access.role-icon',['icon'=>$icon,'color'=>'choice'])
            </label>
        @endforeach
    </div>
</fieldset>
<fieldset>
    <legend class="ma-label">{{ __('access.color') }}</legend>
    <div class="ma-choices">
        @foreach(Access::COLORS as $color)
            <label data-color="{{ $color }}" title="{{ __('access.colors.'.$color) }}">
                <input type="radio" value="{{ $color }}" wire:model="roleColor" aria-label="{{ __('access.colors.'.$color) }}" name="roleColor">
                <span class="ma-swatch">{{ svg('heroicon-o-check','ma-icon',['aria-hidden'=>'true']) }}</span>
            </label>
        @endforeach
    </div>
</fieldset>
@if ($dialog !== 'edit')
    <div>
        <div class="ma-form-title">
            <h3>{{ __('access.permissions') }}</h3>
            <span class="ma-badge" role="status"><span x-text="$wire.initialKeys.length"></span> {{ __('access.selected') }}</span>
        </div>
        <p>{{ __('access.empty_first') }} @if ($dialog === 'duplicate') {{ __('access.duplicate_note') }} @endif</p>
    </div>
    @include('filament.access.search',['model'=>'filter','placeholder'=>'search_permissions'])
    <div class="ma-picker-groups">
        @foreach($available as $group)
            <div x-show="anyMatch(@js([$group['title'],...array_values($group['items'])]),filter)">
                <h4>{{ $group['title'] }}</h4>
                @foreach($group['items'] as $key=>$label)
                    <label x-show="anyMatch(@js([$group['title'],$label]),filter)">
                        <input type="checkbox" wire:model="initialKeys" value="{{ $key }}"> {{ $label }}
                    </label>
                @endforeach
            </div>
        @endforeach
        <p class="ma-empty" x-cloak x-show="!anyMatch(@js(collect($available)->flatMap(fn($g)=>[$g['title'],...array_values($g['items'])])->values()), filter)">{{ __('access.empty_permissions') }}</p>
    </div>
@endif
