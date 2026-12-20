@php
    $action = ['create'=>'createRole', 'duplicate'=>'createRole', 'edit'=>'reviewRole','delete'=>'deleteRole','review'=>'saveRole','label'=>'saveLabel'][$dialog] ?? null;
    $title = ['label'=>'edit_label', 'help'=>'help_title'][$dialog] ?? $dialog;
    $confirm = ['create'=>'create','duplicate'=>'create','edit'=>'review','delete'=>'delete','review'=>'save','label'=>'save'][$dialog] ?? null;
    $isRoleForm = in_array($dialog, ['create','duplicate','edit'],true);
@endphp
<dialog class="ma-dialog" aria-labelledby="access-dialog-title" wire:key="modal-{{ $dialog }}" wire:ignore.self
        x-data="accessDialog" x-on:cancel.prevent="dismiss()" x-on:close="restoreFocus()">
    <form @if($action) wire:submit="{{ $action }}" @else x-on:submit.prevent @endif>
        <div class="ma-dialog-header">
            <h2 id="access-dialog-title" tabindex="-1" autofocus>{{ __("access.$title") }}</h2>
            <button type="button" class="ma-icon-btn" x-on:click="dismiss()" aria-label="{{ __('access.close') }}">
                {{ svg('heroicon-o-x-mark','ma-icon',['aria-hidden'=>'true']) }}
            </button>
        </div>
        <div class="ma-dialog-body">
            @include('filament.access.errors')
            @if ($isRoleForm)
                @include('filament.access.role-form')
            @elseif ($dialog === 'review')
                @include('filament.access.review')
            @elseif ($dialog === 'delete')
                <p>{{ __('access.delete_prompt',['name'=>$original['name']]) }}</p>
                @if (($roles[$original['id']]->members ?? 0)>0)
                    <p class="ma-red">{{ __('access.assigned') }}</p>
                @endif
            @elseif ($dialog === 'catalog')
                @include('filament.access.catalog')
            @elseif ($dialog === 'label')
                <p>{{ __('access.label_help') }}</p>
                <label class="ma-label">{{ __('access.label') }}
                    <input class="ma-input" type="text" wire:model="permissionLabel" maxlength="100" required>
                </label>
                <label class="ma-label">{{ __('access.details') }}
                    <textarea class="ma-input" rows="3" wire:model="permissionDescription" maxlength="255" required></textarea>
                </label>
            @elseif ($dialog === 'help')
                @foreach (['roles_tab'=>'help_role','people'=>'help_people','office'=>'help_office'] as $heading=>$body)
                    <section><h3>{{ __("access.$heading") }}</h3><p>{{ __("access.$body") }}</p></section>
                @endforeach
            @endif
            @if($action && $dialog!=='edit')
                <label class="ma-label">{{ __('access.reason') }}
                    <textarea class="ma-input" rows="2" wire:model="reason" required maxlength="1000" placeholder="{{ __('access.reason_hint') }}"></textarea>
                </label>
            @endif
        </div>
        <div class="ma-dialog-footer">
            <button type="button" class="ma-btn" x-on:click="dismiss()">{{ __($dialog==='review' ? 'access.back' : ($action ? 'access.cancel' : 'access.close')) }}</button>
            @if ($action)
                <button type="submit" class="ma-btn {{ $dialog === 'delete' ? 'ma-danger' : 'ma-primary' }}" wire:loading.attr="disabled"
                        @disabled($dialog==='delete' && ($roles[$original['id']]->members ?? 0)>0)>
                    <span wire:loading.remove wire:target="{{ $action }}">{{ __("access.$confirm") }}</span>
                    <span wire:loading wire:target="{{ $action }}">{{ __($dialog==='edit' ? 'access.loading' : 'access.saving') }}</span>
                </button>
            @endif
        </div>
    </form>
</dialog>
