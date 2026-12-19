<x-filament-panels::page>
    <div class="pn-grid">
        <label class="pn-field">Find by name or exact Norton ID
            <input type="search" wire:model.live.debounce.350ms="search" autocomplete="off">
        </label>
        <label class="pn-field">Account status
            <select wire:model.live="status">
                <option value="">All accounts</option>
                <option value="active">Active</option>
                <option value="suspended">Suspended</option>
                <option value="departed">Membership ended</option>
            </select>
        </label>
        @can('users.assign_roles')
            <label class="pn-field">Active operator role
                <select wire:model.live="roleFilter">
                    <option value="">All roles</option>
                    @foreach($filterRoles as $roleId => $roleName)
                        <option value="{{ $roleId }}">{{ $roleName }}</option>
                    @endforeach
                </select>
            </label>
        @endcan
    </div>
    @if ($member)
        <x-filament::section wire:key="member-{{ $member->id }}">
            <div class="pn-row">
                <div class="pn-grow">
                    <h2>{{ $member->name }} · #{{ $member->id }}</h2>
                    <span class="pn-muted">{{ ucfirst($member->role) }} · {{ $member->department }} · {{ $member->verified_at ? 'Verified' : 'Membership ended' }}{{ $member->suspended_at ? ' · Suspended' : '' }}</span>
                </div>
                <x-filament::button color="gray" wire:click="select(null)">All users</x-filament::button>
            </div>
            @include('filament.errors')
            @if (!$member->is(auth()->user()))
                @can($member->suspended_at ? 'users.reinstate' : 'users.suspend')
                    <div class="pn-row pn-item">
                        <label class="pn-field pn-grow">Reason for {{ $member->suspended_at ? 'reinstatement' : 'suspension' }}
                            <input maxlength="1000" wire:model="reason">
                        </label>
                        @if ($member->suspended_at)
                            <x-filament::button wire:click="suspend(false)" wire:confirm="Lift this suspension?">Reinstate member</x-filament::button>
                        @else
                            <x-filament::button color="danger" outlined wire:click="suspend(true)" wire:confirm="End active sessions and pause this member’s pickups?">Suspend member</x-filament::button>
                        @endif
                    </div>
                @endcan
            @endif
        </x-filament::section>
        @can('users.assign_roles')
            <x-filament::section>
                <x-slot name="heading">Assigned roles</x-slot>
                @foreach ($assignments as $item)
                    <div class="pn-item">
                        <strong>{{ $item->name }}</strong>
                        @if($item->ends_at)
                            @php($expiry = \Illuminate\Support\Carbon::parse($item->ends_at)->timezone('Asia/Phnom_Penh'))
                            <span class="pn-muted"> · {{ $expiry->isPast() ? 'Expired' : 'Ends' }} {{ $expiry->format('j M Y, H:i') }} Cambodia time</span>
                        @endif
                    </div>
                @endforeach
                <details>
                    <summary>Effective permissions</summary>
                    @forelse ($effective as $key => $rolesForKey)
                        <p class="pn-item">{{ $key }} · <span class="pn-muted">{{ implode(', ', $rolesForKey) }}</span></p>
                    @empty
                        <p>No active permissions.</p>
                    @endforelse
                </details>
            </x-filament::section>
            @if(!$member->is(auth()->user()))
                <x-filament::section>
                    <div class="pn-form">
                        <x-filament::tabs label="Role changes">
                            <x-filament::tabs.item :active="$grant" wire:click="$set('grant', true)">Assign roles</x-filament::tabs.item>
                            <x-filament::tabs.item :active="!$grant" wire:click="$set('grant', false)">Revoke roles</x-filament::tabs.item>
                        </x-filament::tabs>
                        @if(!$member->isActive() && $grant)
                            <p>Only active members can receive new roles.</p>
                        @elseif(count($choices))
                            <div class="pn-grid">
                                @foreach($choices as $choice)
                                    <label class="pn-control" wire:key="choice-{{ (int) $grant }}-{{ $choice->id }}">
                                        <input type="checkbox" wire:model.live="roles" value="{{ $choice->id }}">
                                        {{ $choice->name }}
                                    </label>
                                @endforeach
                            </div>
                            @if($grant)
                                <label class="pn-field">Optional end date and time in Cambodia
                                    <input type="datetime-local" wire:model.blur="until">
                                </label>
                            @endif
                            <label class="pn-field">Reason for role change
                                <input maxlength="1000" wire:model="assignmentReason">
                            </label>
                            <div><x-filament::button wire:click="preview">Preview access</x-filament::button></div>
                            @if($comparison)
                                @include('filament.preview')
                            @endif
                        @else
                            <p>No roles available for this action.</p>
                        @endif
                    </div>
                </x-filament::section>
            @endif
        @endcan
    @else
        <x-filament::section>
            @forelse($rows as $row)
                <div class="pn-row pn-item" wire:key="user-{{ $row->id }}">
                    <div class="pn-grow">
                        <strong>{{ $row->name }} · #{{ $row->id }}</strong>
                        <span class="pn-muted">{{ $row->department }} · {{ ucfirst($row->role) }}</span>
                    </div>
                    <span>{{ $row->suspended_at ? 'Suspended' : ($row->isActive() ? 'Active' : 'Membership ended') }}</span>
                    <x-filament::button color="gray" wire:click="select({{ $row->id }})" aria-label="View {{ $row->name }}">View</x-filament::button>
                </div>
            @empty
                <p>No matching members.</p>
            @endforelse
        </x-filament::section>
        @include('filament.pages-list')
    @endif
</x-filament-panels::page>
