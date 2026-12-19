<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">{{ $selected ? 'Edit role' : 'Create a role' }}</x-slot>
        <x-slot name="description">{{ $selected ? 'Back-office actions require panel access. Only administrators can manage access.' : 'New roles start with no permissions. Add permissions after you create the role.' }}</x-slot>
        <div class="pn-form" wire:key="role-form-{{ $selected ?: 'create' }}">
            <div class="pn-grid">
                <label class="pn-field">Role name
                    <input wire:model="name" maxlength="80">
                </label>
                <label class="pn-field">Description
                    <input wire:model="description" maxlength="255">
                </label>
            </div>
            @if($selected)
                <div class="pn-grid">
                    @foreach($features as $feature => $permissions)
                        <fieldset>
                            <legend><strong>{{ $feature }}</strong></legend>
                            @foreach($permissions as $permission)
                                <label class="pn-control pn-item">
                                    <input type="checkbox" wire:model.live="keys" value="{{ $permission->key }}">
                                    <span>{{ $permission->label }}<br><span class="pn-muted">{{ $permission->key }}</span></span>
                                </label>
                            @endforeach
                        </fieldset>
                    @endforeach
                </div>
            @endif
            <label class="pn-field">Reason for change
                <input wire:model="reason" maxlength="1000">
            </label>
            @include('filament.errors')
            <div class="pn-row">
                @if($selected)
                    <x-filament::button wire:click="preview">Preview access</x-filament::button>
                    <x-filament::button color="gray" wire:click="select(null)">Cancel</x-filament::button>
                    @if(!isset($counts[$selected]))
                        <x-filament::button color="danger" outlined wire:click="delete" wire:confirm="Delete this unassigned role?">Delete role</x-filament::button>
                    @else
                        <span class="pn-muted">Remove all assignments to delete this role.</span>
                    @endif
                @else
                    <x-filament::button wire:click="create">Create role</x-filament::button>
                @endif
            </div>
            @if($comparison)
                @include('filament.preview')
            @endif
        </div>
    </x-filament::section>
    @unless($selected)
        <x-filament::section>
            <x-slot name="heading">Role directory</x-slot>
            @foreach ($rows as $row)
                <div class="pn-row pn-item" wire:key="role-{{ $row->id }}">
                    <div class="pn-grow">
                        <strong>{{ $row->name }}</strong>
                        <span class="pn-muted">{{ $row->description }}</span>
                    </div>
                    <span class="pn-muted">{{ $counts[$row->id] ?? 0 }} assigned</span>
                    @if ($row->built_in)
                        <span>Built in</span>
                    @else
                        <x-filament::button color="gray" aria-label="Edit {{ $row->name }}" wire:click="select({{ $row->id }})">Edit</x-filament::button>
                    @endif
                </div>
            @endforeach
        </x-filament::section>
    @endunless
</x-filament-panels::page>
