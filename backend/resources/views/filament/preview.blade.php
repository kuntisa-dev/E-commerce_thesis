<div class="pn-group pn-stack" role="status">
    <h3>Access preview</h3>
    @forelse ($comparison['changes'] as $id => $change)
        <div wire:key="impact-{{ $id }}">
            <strong>{{ $change['name'] }} · #{{ $id }}</strong>
            @php
                $changes = array_keys(array_filter($change['before'] + $change['after'], fn($value, $key) => ($change['before'][$key] ?? []) !== ($change['after'][$key] ?? []), ARRAY_FILTER_USE_BOTH));
            @endphp
            @forelse($changes as $key)
                <p class="pn-item">
                    <strong>{{ $key }}</strong><br>
                    Before · {{ implode(', ', $change['before'][$key] ?? []) ?: 'No access' }}<br>
                    After · {{ implode(', ', $change['after'][$key] ?? []) ?: 'No access' }}
                </p>
            @empty
                <p class="pn-muted">Effective permissions will stay the same.</p>
            @endforelse
        </div>
    @empty
        <p>No current assignments will change.</p>
    @endforelse
    <div>
        <x-filament::button wire:click="save">Save changes</x-filament::button>
    </div>
</div>
