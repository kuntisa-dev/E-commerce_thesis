<x-filament-panels::page>
    <div class="pn-row">
        <label class="pn-field pn-grow">Operator
            <input type="search" wire:model.live.debounce.350ms="operator">
        </label>
        <label class="pn-field pn-grow">Date in Cambodia
            <input type="date" wire:model.live="date">
        </label>
        <label class="pn-field pn-grow">Action
            <select wire:model.live="action">
                <option value="">All actions</option>
                @foreach($actions as $item)
                    <option value="{{ $item }}">{{ $item }}</option>
                @endforeach
            </select>
        </label>
        <label class="pn-field pn-grow">Affected record
            <input type="search" wire:model.live.debounce.350ms="target">
        </label>
        <x-filament::button color="gray" wire:click="clearFilters">Clear filters</x-filament::button>
    </div>
    <x-filament::section>
        @forelse($rows as $row)
            <div class="pn-item" wire:key="event-{{ $row->id }}">
                <div class="pn-row">
                    <strong class="pn-grow">{{ $row->action }} · {{ $row->target }}</strong>
                    <span class="pn-muted">{{ $row->operator ?? 'System' }} · {{ \Illuminate\Support\Carbon::parse($row->created_at)->timezone('Asia/Phnom_Penh')->format('j M Y, H:i') }}</span>
                </div>
                <p>{{ $row->reason }}</p>
                <details>
                    <summary>View changes</summary>
                    <div class="pn-grid">
                        @foreach(['before','after'] as $field)
                            <div class="pn-group">
                                <h3>{{ ucfirst($field) }}</h3>
                                @forelse(json_decode($row->$field,true) as $key=>$value)
                                    <p class="pn-muted">{{ str($key)->headline() }} · {{ is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE) }}</p>
                                @empty
                                    <p class="pn-muted">No record</p>
                                @endforelse
                            </div>
                        @endforeach
                    </div>
                </details>
            </div>
        @empty
            <p>No changes match these filters.</p>
        @endforelse
    </x-filament::section>
    @include('filament.pages-list')
</x-filament-panels::page>
