<x-filament-panels::page>
    @php($rooms = $directory === 'pickup_locations')
    <x-filament::tabs label="Directory">
        @can('pickup_locations.manage')
            <x-filament::tabs.item :active="$rooms" wire:click="open('pickup_locations')">Pickup locations</x-filament::tabs.item>
        @endcan
        @can('categories.manage')
            <x-filament::tabs.item :active="!$rooms" wire:click="open('categories')">Categories</x-filament::tabs.item>
        @endcan
    </x-filament::tabs>
    <x-filament::section>
        <x-slot name="heading">{{ $selected ? 'Edit' : 'Add' }} {{ $rooms ? 'pickup location' : 'category' }}</x-slot>
        <div class="pn-form" wire:key="{{ $directory }}-{{ $selected ?? 'new' }}">
            <label class="pn-field">Name<input wire:model="name" maxlength="100"></label>
            @if ($rooms)
                <label class="pn-field">Pickup hours and instructions<textarea wire:model="instructions" maxlength="1000" rows="2"></textarea></label>
            @endif
            <label class="pn-control">
                <input type="checkbox" wire:model.live="active"> Available for new listings
            </label>
            @if (!$active && $selected)
                <p class="pn-muted">{{ $rooms ? 'Closing this location pauses affected reservations and notifies both parties.' : 'Existing listings keep this category.' }}</p>
            @endif
            <label class="pn-field">Reason for change<input wire:model="reason" maxlength="1000"></label>
            @include('filament.errors')
            <div class="pn-row">
                <x-filament::button wire:click="save">{{ $selected ? 'Save changes' : ($rooms ? 'Add location' : 'Add category') }}</x-filament::button>
                @if($selected)
                    <x-filament::button color="gray" wire:click="select(null)">Cancel</x-filament::button>
                @endif
            </div>
        </div>
    </x-filament::section>
    <x-filament::section>
        @foreach($rows as $row)
            <div class="pn-row pn-item" wire:key="entry-{{ $directory }}-{{ $row->id }}">
                <div class="pn-grow">
                    <strong>{{ $row->name }}</strong>
                    @if ($row->instructions)
                        <p class="pn-muted">{{ $row->instructions }}</p>
                    @endif
                </div>
                <span>{{ $row->active ? 'Active' : 'Inactive' }}</span>
                <x-filament::button color="gray" aria-label="Edit {{ $row->name }}" wire:click="select({{ $row->id }})">Edit</x-filament::button>
            </div>
        @endforeach
    </x-filament::section>
</x-filament-panels::page>
