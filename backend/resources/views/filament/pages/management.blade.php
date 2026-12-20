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
        <x-slot name="heading">{{ __('office.your_tools') }}</x-slot>
        <div class="pn-grid pn-office-tools">
            @php
                $tools = collect(filament()->getNavigation())
                    ->flatMap(fn ($group) => $group->getItems())
                    ->reject(fn ($item) => $item->getKey() === 'dashboard');
            @endphp
            @forelse ($tools as $tool)
                <a href="{{ $tool->getUrl() }}" class="pn-tool">
                    <span class="pn-office-tool-title">
                        {{ \Filament\Support\generate_icon_html($tool->getIcon()) }}
                        <strong>{{ $tool->getLabel() }}</strong>
                    </span>
                    <span class="pn-muted">{{ __('office.tools.'.$tool->getKey()) }}</span>
                </a>
            @empty
                <p class="pn-muted">{{ __('office.no_tools') }}</p>
            @endforelse
        </div>
    </x-filament::section>
</x-filament-panels::page>
