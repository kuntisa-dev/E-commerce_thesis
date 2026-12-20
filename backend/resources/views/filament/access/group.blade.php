@php
    $groupKeys = array_keys($group['items']);
    $titles = [$group['title'], ...array_values($group['items'])];
@endphp
<section class="ma-group" data-group="{{ $id }}" x-show="anyMatch(@js($titles), query)">
    <h3>
        <button type="button" class="ma-group-title" aria-controls="permissions-{{ $id }}"
            x-bind:aria-expanded="expanded('{{ $id }}')" x-on:click="group('{{ $id }}')">
            {{ svg('heroicon-o-'.$group['icon'],'ma-icon',['aria-hidden'=>'true']) }}
            <span>{{ $group['title'] }}</span>
            @if($groupKeys)
                <span class="ma-ratio"><span x-text="enabled(@js($groupKeys))">{{ count(array_intersect($groupKeys,$keys)) }}</span>/{{ count($groupKeys) }} <span class="ma-sr-only">{{ __('access.enabled') }}</span></span>
            @endif
            {{ svg('heroicon-o-chevron-down','ma-chevron',['aria-hidden'=>'true']) }}
        </button>
    </h3>
    <div id="permissions-{{ $id }}" x-show="expanded('{{ $id }}')">
        @if(!$groupKeys || ($id === 'roles' && !$builtIn))
            <p class="ma-group-note">{{ __('access.'.(['settings'=>'settings_note','donations'=>'donation_note','roles'=>'admin_note'][$id])) }}</p>
        @endif
        @foreach($group['items'] as $key => $label)
            @php
                $checked = in_array($key, $keys, true);
                $disabled = $builtIn || !isset(\App\Services\Permissions::STAFF[$key]);
            @endphp
            <button type="button" class="ma-permission" role="switch"
                aria-checked="{{ $checked ? 'true' : 'false' }}" aria-labelledby="permission-{{ str_replace('.', '-', $key) }}"
                x-show="anyMatch(@js([$label,$group['title']]),query)"
                x-bind:aria-checked="has('{{ $key }}')" x-bind:class="{ 'ma-changed': changed('{{ $key }}') }"
                @disabled($disabled)
                @if(!$disabled)
                    x-on:click="toggle('{{ $key }}',$event)"
                    x-on:keydown="if ($event.repeat && ['Enter',' '].includes($event.key)) $event.preventDefault()"
                @endif>
                <span class="ma-permission-text">
                    <span id="permission-{{ str_replace('.', '-', $key) }}">{{ $label }}</span>
                    @if(!$disabled)
                        <span class="ma-change" x-cloak x-show="changed('{{ $key }}')">{{ __('access.changed') }}</span>
                    @endif
                </span>
                <span class="ma-track" aria-hidden="true">
                    <span class="ma-thumb"></span>
                    <span class="ma-state" x-text="has('{{ $key }}') ? @js(__('access.on')) : @js(__('access.off'))">{{ __($checked ? 'access.on' : 'access.off') }}</span>
                </span>
            </button>
        @endforeach
    </div>
</section>
