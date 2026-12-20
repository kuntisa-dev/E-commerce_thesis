<x-filament-panels::page>
    <p>Change grants in <a style="color:var(--pn-emphasis);text-decoration:underline" href="{{ \App\Filament\Pages\ManageAccess::getUrl() }}">Manage Access</a>. Editing a label or description leaves access unchanged.</p>
    @foreach($features as $feature => $permissions)
        <x-filament::section>
            <x-slot name="heading">{{ $feature }}</x-slot>
            @foreach($permissions as $item)
                <div class="pn-item" wire:key="permission-{{ $item->id }}">
                    <div class="pn-row">
                        <div class="pn-grow">
                            <strong>{{ $item->label }}</strong>
                            <span class="pn-muted">{{ $item->key }} · {{ $item->description }}</span>
                            <span>{{ ($roles[$item->id] ?? collect())->pluck('name')->implode(', ') ?: 'No grants' }}</span>
                        </div>
                        @if($selected !== $item->id)
                            <x-filament::button color="gray" wire:click="select({{ $item->id }})" aria-label="Edit {{ $item->key }}">Edit</x-filament::button>
                        @endif
                    </div>
                    @if($selected === $item->id)
                        <div class="pn-form pn-group">
                            <label class="pn-field">Label<input wire:model="label" maxlength="100"></label>
                            <label class="pn-field">Description<input wire:model="description" maxlength="255"></label>
                            <label class="pn-field">Reason for change<input wire:model="reason" maxlength="1000"></label>
                            @include('filament.errors')
                            <div class="pn-row">
                                <x-filament::button wire:click="save">Save details</x-filament::button>
                                <x-filament::button color="gray" wire:click="select(null)">Cancel</x-filament::button>
                            </div>
                        </div>
                    @endif
                </div>
            @endforeach
        </x-filament::section>
    @endforeach
</x-filament-panels::page>
