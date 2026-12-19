<x-filament-panels::page>
    <script>
        // The marketplace and panel use different ports, so storage events
        // cannot invalidate an open panel when the session changes.
        (() => {
            const adminId = @js(auth()->id());
            const root = document.documentElement;
            let generation = 0;
            function conceal() {
                generation++;
                root.style.display = 'none';
            }
            async function verify() {
                if (document.hidden) return conceal();
                const check = ++generation;
                let user;
                try {
                    const response = await fetch('/api/session', {cache: 'no-store', headers: {Accept: 'application/json'}});
                    if (response.ok) user = (await response.json()).user;
                } catch {
                    // Stay hidden until the session can be checked again.
                    if (check === generation) conceal();
                    return;
                }
                if (check !== generation) return;
                if (user?.id !== adminId || !user.is_admin) {
                    conceal();
                    location.replace(@js(config('app.frontend_url')));
                    return;
                }
                root.style.removeProperty('display');
            }
            window.addEventListener('pagehide', conceal);
            window.addEventListener('pageshow', verify);
            window.addEventListener('focus', verify);
            document.addEventListener('visibilitychange', verify);
            setInterval(verify, 5000);
        })();
    </script>
    <style>
        .moderation-row { display: flex; flex-wrap: wrap; align-items: center; gap: 1rem; overflow-wrap: anywhere }
        .moderation-detail { flex: 1 1 16rem; min-width: 0; display: grid; gap: .4rem }
        .moderation-meta { opacity: .74; font-size: .875rem }
        .moderation-actions { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem }
        .moderation-photo { width: 7rem; height: 5.25rem; border-radius: .5rem; object-fit: cover }
    </style>

    <x-filament::tabs label="Moderation tools" contained>
        @foreach (['reports' => 'Reports', 'listings' => 'Listings', 'members' => 'Members', 'history' => 'History'] as $key => $label)
            <x-filament::tabs.item :active="$tab === $key" :badge="$key === 'reports' ? $pending : null" wire:click="$set('tab', '{{ $key }}')">
                {{ $label }}
            </x-filament::tabs.item>
        @endforeach
    </x-filament::tabs>

    @if (in_array($tab, ['members', 'listings']))
        <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass">
            <x-filament::input type="search" wire:model.live.debounce.300ms="search" placeholder="Search {{ $tab }}" aria-label="Search {{ $tab }}" />
        </x-filament::input.wrapper>
    @endif

    @forelse ($rows as $row)
        <x-filament::section compact wire:key="{{ $tab }}-{{ $row->id }}">
            @if ($tab === 'history')
                <div class="moderation-row">
                    <div class="moderation-detail">
                        <strong>{{ $row->admin->name }} · {{ ucfirst($row->action) }}</strong>
                        {{ $row->listing?->title ?? $row->user?->name ?? "Report #$row->report_id" }}
                        <span class="moderation-meta">{{ $row->created_at->timezone('Asia/Phnom_Penh')->format('j M Y, H:i') }}</span>
                    </div>
                </div>
            @else
                @php
                    $report = $tab === 'reports' ? $row : null;
                    $listing = $tab === 'listings' ? $row : $report?->listing;
                    $account = $tab === 'members' ? $row : $report?->user;
                @endphp

                @if ($report)
                    <x-slot name="heading">Report #{{ $report->id }} · {{ $report->reviewed_at ? 'Reviewed' : 'Open' }}</x-slot>
                    <x-slot name="description">{{ $report->reporter->name }} · {{ $report->created_at->diffForHumans() }}</x-slot>
                    <p style="margin-bottom: 1.25rem; overflow-wrap: anywhere">{{ $report->reason }}</p>
                @endif

                <div class="moderation-row">
                    @if ($listing && $listing->visibleToMembers())
                        @foreach ($listing->photos as $photo)
                            <a href="{{ route('photos.show', $photo) }}" target="_blank" rel="noopener">
                                <img class="moderation-photo" src="{{ route('photos.show', $photo) }}" alt="{{ $listing->title }}">
                            </a>
                        @endforeach
                    @endif

                    <div class="moderation-detail">
                        @if ($listing)
                            <strong>{{ $listing->title }}</strong>
                            <span class="moderation-meta">{{ $listing->owner->name }} · {{ $listing->isDonation() ? 'Donation' : "$listing->currency $listing->price" }} · {{ ucfirst($listing->status) }}</span>
                            <p>{{ $listing->description }}</p>
                        @elseif ($account)
                            <strong>{{ $account->name }}</strong>
                            <span class="moderation-meta">{{ ucfirst($account->role) }} · {{ $account->department }} · {{ $account->suspended_at ? 'Suspended' : ($account->is_admin ? 'Administrator' : 'Active') }}</span>
                        @endif
                    </div>

                    <div class="moderation-actions">
                        @if ($listing && $listing->status !== 'removed')
                            <x-filament::button color="danger" outlined wire:click="removeListing({{ $listing->id }})" wire:confirm="Remove this listing and cancel outstanding requests?">Remove listing</x-filament::button>
                        @elseif ($account && !$account->is_admin)
                            @if ($account->suspended_at)
                                <x-filament::button color="gray" wire:click="restore({{ $account->id }})" wire:confirm="Restore access for this member?">Restore access</x-filament::button>
                            @else
                                <x-filament::button color="danger" outlined wire:click="suspend({{ $account->id }})" wire:confirm="Suspend access for this member?">Suspend member</x-filament::button>
                            @endif
                        @endif
                        @if ($report && !$report->reviewed_at)
                            <x-filament::button wire:click="review({{ $report->id }})">Mark reviewed</x-filament::button>
                        @endif
                    </div>
                </div>
            @endif
        </x-filament::section>
    @empty
        <x-filament::section>
            {{ $tab === 'reports' ? 'No reports to review.' : 'No matching records.' }}
        </x-filament::section>
    @endforelse

    @if ($rows->hasPages())
        <div class="moderation-actions">
            <x-filament::button color="gray" :disabled="$rows->onFirstPage()" wire:click="previousPage">Previous</x-filament::button>
            <span>Page {{ $rows->currentPage() }} of {{ $rows->lastPage() }}</span>
            <x-filament::button color="gray" :disabled="!$rows->hasMorePages()" wire:click="nextPage">Next</x-filament::button>
        </div>
    @endif
</x-filament-panels::page>
