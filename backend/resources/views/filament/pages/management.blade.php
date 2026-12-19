<x-filament-panels::page>
    @if($counts)
        <div class="pn-metrics">
            @foreach($counts as $label => $count)
                <x-filament::section compact>
                    <span class="pn-muted">{{ $label }}</span>
                    <p class="pn-number">{{ number_format($count) }}</p>
                    @if($label === 'Open reports' && $oldest)
                        <span class="pn-muted">Oldest report filed {{ $oldest }}</span>
                    @endif
                </x-filament::section>
            @endforeach
        </div>
    @endif
    @if($rates)
        <section class="pn-stack">
            <h2>Pilot results · Last 7 days</h2>
            <div class="pn-grid">
                @foreach($rates as [$label, $count, $total, $caption])
                    <x-filament::section>
                        <h3>{{ $label }}</h3>
                        <div class="pn-row">
                            <p class="pn-number">{{ $total ? round(100 * $count / $total, 1).'%' : 'No data' }}</p>
                            <span class="pn-muted">{{ $count }} of {{ $total }}</span>
                        </div>
                        @if($total)
                            <progress value="{{ $count }}" max="{{ $total }}" aria-label="{{ $label }}"></progress>
                        @endif
                        <p class="pn-muted">{{ $caption }}</p>
                    </x-filament::section>
                @endforeach
            </div>
        </section>
    @endif
    <x-filament::section>
        <x-slot name="heading">Your tools</x-slot>
        <div class="pn-grid">
            @php
                $tools = [
                    [\App\Filament\Pages\Cases::class, 'Reports and listings', 'Review the cases or listings assigned to your role.'],
                    [\App\Filament\Pages\Users::class, 'Users', 'Find a member and check their account status.'],
                    [\App\Filament\Pages\Roles::class, 'Roles', 'Plan access changes and review who they affect.'],
                    [\App\Filament\Pages\Permissions::class, 'Permissions', 'Check which roles grant each action.'],
                    [\App\Filament\Pages\Settings::class, 'Settings', 'Maintain the marketplace directory.'],
                    [\App\Filament\Pages\AuditHistory::class, 'Audit history', 'Trace decisions by operator, action or date.'],
                ];
                $available = array_filter($tools, fn ($tool) => class_exists($tool[0]) && $tool[0]::canAccess());
            @endphp
            @forelse ($available as [$page, $label, $description])
                <a href="{{ $page::getUrl() }}" class="pn-tool">
                    <strong>{{ $label }} <span aria-hidden="true">→</span></strong>
                    <span class="pn-muted">{{ $description }}</span>
                </a>
            @empty
                <p class="pn-muted">Your account has no assigned tools. Contact an administrator if you need access.</p>
            @endforelse
        </div>
    </x-filament::section>
</x-filament-panels::page>
