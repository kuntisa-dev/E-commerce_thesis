@use('App\Support\AccessCatalog')
@php $after = $impact['after']; @endphp
<div class="ma-summary">
    @include('filament.access.role-icon',['icon'=>$after['icon'],'color'=>$after['color']])
    <h3>{{ $after['name'] }}</h3>
</div>
@if($editing)
    @foreach(['name','description','color','icon'] as $detail)
        @if ($after[$detail] !== $original[$detail])
            <p><strong>{{ __('access.'.$detail) }}</strong><br>
                {{ in_array($detail,['icon','color']) ? __('access.'.$detail.'s.'.$original[$detail]) : $original[$detail] }}
                → {{ in_array($detail,['icon','color']) ? __('access.'.$detail.'s.'.$after[$detail]) : $after[$detail] }}
            </p>
        @endif
    @endforeach
@endif
@foreach(['grants'=>'grant','revocations'=>'revoke'] as $field=>$name)
    @if($impact[$field])
        <div class="ma-change-list ma-{{ $name }}">
            <strong>{{ __('access.'.$name) }}</strong>
            <ul>
                @foreach ($impact[$field] as $key)
                    <li>{{ $permissionLabels[$key] }}</li>
                @endforeach
            </ul>
        </div>
    @endif
@endforeach
@if ($after['keys'] && !in_array('panel.access', $after['keys']))
    <p class="ma-note">{{ __('access.unavailable') }}</p>
@endif
@if (in_array('metrics.view',$after['keys']) && !in_array('dashboard.view',$after['keys']))
    <p class="ma-note">{{ __('access.missing_dashboard') }}</p>
@endif
@if ($impact['total'])
    <h3>{{ __('access.affected', ['affected'=>$impact['total']-$impact['unchanged'], 'total'=>$impact['total']]) }}</h3>
    <div class="ma-stats">
        @foreach (['gains'=>'gain_count', 'losses'=>'loss_count', 'unchanged'=>'unchanged'] as $key=>$name)
            <span><strong>{{ $impact[$key] }}</strong>{{ __("access.$name") }}</span>
        @endforeach
    </div>
    <ul class="ma-results">
        @foreach($impact['members'] as $person)
            <li>
                <strong>{{ $person['name'] }}</strong> <span class="ma-account-number">{{ __('access.account',['id'=>$person['id']]) }}</span>
                @if (!$person['added'] && !$person['removed'])
                    <p>{{ __('access.unchanged') }}</p>
                @endif
                @foreach(['added'=>'gains','removed'=>'loses'] as $field=>$name)
                    @if($person[$field])
                        <p><b>{{ __('access.'.$name) }}</b> · {{ collect($person[$field])->map(fn ($key) => $permissionLabels[$key])->implode(', ') }}</p>
                    @endif
                @endforeach
                @foreach($person['others'] as $key=>$otherRoles)
                    @if($otherRoles)
                        <p>{{ __('access.retained',['permission'=>$permissionLabels[$key],'roles'=>collect($otherRoles)->map(fn ($name)=>AccessCatalog::roleName($name))->implode(', ')]) }}</p>
                    @endif
                @endforeach
            </li>
        @endforeach
    </ul>
    @if ($impact['pages'] > 1)
        <div class="ma-paging">
            <button type="button" class="ma-btn" wire:click="impactPage({{ $impact['page']-1 }})" @disabled($impact['page']===1)>{{ __('access.previous') }}</button>
            <span>{{ $impact['page'] }} / {{ $impact['pages'] }}</span>
            <button type="button" class="ma-btn" wire:click="impactPage({{ $impact['page']+1 }})" @disabled($impact['page']===$impact['pages'])>{{ __('access.next') }}</button>
        </div>
    @endif
@else
    <p class="ma-note">{{ __('access.nobody') }}</p>
@endif
