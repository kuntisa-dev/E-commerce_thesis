@use('App\Support\AccessCatalog')
@php
    $current = $original['id'];
    $builtIn = $original['built_in'];
    $roleTitle = AccessCatalog::roleName($original['name']);
    $roleNames = $roles->map(fn ($role) => AccessCatalog::roleName($role->name));
@endphp
<div class="ma-layout" wire:key="roles-tab">
    <aside class="ma-card ma-list" aria-labelledby="role-list-title">
        <div class="ma-list-head">
            <h2 id="role-list-title">{{ __('access.roles') }} <span class="ma-count">{{ $roles->count() }}</span></h2>
            @include('filament.access.search', ['model'=>'roleQuery','placeholder'=>'search_roles'])
            <select class="ma-input ma-role-select" aria-label="{{ __('access.role') }}" x-on:change="pick(+$event.target.value, $event.target)">
                @foreach($roles as $role)
                    <option @selected($current === $role->id) value="{{ $role->id }}">{{ $roleNames[$role->id] }} · {{ $role->members }}</option>
                @endforeach
            </select>
        </div>
        <div class="ma-role-rows">
            @foreach($roles as $role)
                <button type="button" wire:key="role-{{ $role->id }}" class="ma-role-row" data-name="{{ $roleNames[$role->id] }}"
                    aria-pressed="{{ $current === $role->id ? 'true' : 'false' }}" x-on:click="pick({{ $role->id }})" x-show="matches($el.dataset.name,roleQuery)">
                    @include('filament.access.role-icon',['icon'=>$role->icon,'color'=>$role->color])
                    <span class="ma-name">
                        <strong>{{ $roleNames[$role->id] }}</strong>
                        <span>{{ $role->members == 1 ? __('access.one_member') : __('access.members', ['count' => number_format($role->members)]) }}</span>
                    </span>
                    @if ($role->built_in)
                        {{ svg('heroicon-o-lock-closed','ma-lock',['role'=>'img','aria-label'=>__('access.protected')]) }}
                    @endif
                    @if ($current === $role->id)
                        {{ svg('heroicon-s-check-circle','ma-check',['aria-hidden'=>'true']) }}
                    @endif
                </button>
            @endforeach
            <div class="ma-empty" x-cloak x-show="!anyMatch(@js($roleNames->values()),roleQuery)">
                {{ __('access.empty_roles') }}
                <button type="button" class="ma-link" x-on:click="roleQuery=''">{{ __('access.clear') }}</button>
            </div>
        </div>
    </aside>

    <section class="ma-card ma-editor" wire:key="editor-{{ $current }}" aria-labelledby="role-heading">
        <div class="ma-editor-head">
            <div class="ma-summary">
                @include('filament.access.role-icon',['icon'=>$original['icon'],'color'=>$original['color']])
                <div class="ma-selected-name">
                    <h2 id="role-heading">{{ $roleTitle }}</h2>
                    <span class="ma-badge">{{ __($builtIn ? 'access.built_in' : 'access.custom') }}</span>
                </div>
                <div class="ma-role-tools">
                    <button type="button" class="ma-btn" x-on:click="if (leave()) $wire.viewMembers()">
                        {{ svg('heroicon-o-users','ma-icon',['aria-hidden'=>'true']) }} {{ __('access.view_members') }}
                    </button>
                    <div x-data="{ open: false }" class="ma-more" x-on:click.outside="open=false" x-on:keydown.escape="open=false; $refs.more.focus()"
                         x-on:focusout="if (!$el.contains($event.relatedTarget)) open=false">
                        <button type="button" class="ma-icon-btn" x-ref="more" x-on:click="open=!open" x-bind:aria-expanded="open"
                            aria-label="{{ __('access.actions') }}" title="{{ __('access.actions') }}">
                            {{ svg('heroicon-o-ellipsis-horizontal','ma-icon',['aria-hidden'=>'true']) }}
                        </button>
                        <div x-cloak x-show="open" class="ma-menu">
                            @foreach(['edit'=>'pencil-square', 'duplicate'=>'document-duplicate', 'catalog'=>'book-open', 'delete'=>'trash'] as $action=>$glyph)
                                @continue($builtIn && in_array($action,['edit','delete']))
                                <button type="button" @class(['ma-red'=>$action==='delete'])
                                    x-on:click="open=false; $refs.more.focus(); roleAction('{{ $action }}')">
                                    {{ svg('heroicon-o-'.$glyph,'ma-icon',['aria-hidden'=>'true']) }} {{ __("access.$action") }}
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
            <p class="ma-description">{{ __('access.descriptions')[$original['description']] ?? $original['description'] }}</p>
            @if ($builtIn)
                <p class="ma-note">{{ svg('heroicon-o-lock-closed','ma-icon',['aria-hidden'=>'true']) }} {{ __('access.locked') }}</p>
            @endif
            <div class="ma-filter">
                @include('filament.access.search',['model'=>'query','placeholder'=>'search_permissions'])
                <button type="button" class="ma-btn ma-collapse" x-on:click="collapseGroups()" x-bind:disabled="!!query.trim()">
                    <span x-show="!allClosed">{{ svg('heroicon-o-chevron-double-up','ma-icon',['aria-hidden'=>'true']) }} {{ __('access.collapse') }}</span>
                    <span x-cloak x-show="allClosed">{{ svg('heroicon-o-chevron-double-down','ma-icon',['aria-hidden'=>'true']) }} {{ __('access.expand') }}</span>
                </button>
            </div>
        </div>
        @if(!$dialog)
            @include('filament.access.errors')
        @endif
        <div class="ma-groups">
            @foreach ($groups as $id => $group)
                @include('filament.access.group')
            @endforeach
            <p class="ma-empty" x-show="!anyMatch(@js(collect($groups)->flatMap(fn($g)=>[$g['title'],...array_values($g['items'])])->values()), query)" x-cloak>
                {{ __('access.empty_permissions') }} <button type="button" class="ma-link" x-on:click="query=''">{{ __('access.clear') }}</button>
            </p>
        </div>
    </section>
</div>
@if(!$builtIn)
    <div class="ma-footer" x-cloak x-show="changes" wire:key="draft-{{ $current }}">
        <span role="status"><span class="ma-dot"></span> <b x-text="changes"></b>
            <span x-text="changes===1 ? @js(__('access.one_unsaved')) : @js(__('access.unsaved'))"></span>
        </span>
        <button type="button" class="ma-btn" wire:click="discardRole">{{ __('access.discard') }}</button>
        <button type="button" class="ma-btn ma-primary" wire:click="reviewRole" wire:loading.attr="disabled">
            {{ __('access.review') }} {{ svg('heroicon-o-arrow-right','ma-icon',['aria-hidden'=>'true']) }}
        </button>
    </div>
@endif
