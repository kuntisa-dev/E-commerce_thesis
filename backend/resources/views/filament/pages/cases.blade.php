<x-filament-panels::page>
    <x-filament::tabs label="Review queues" contained>
        @foreach ($tabs as $key => $label)
            <x-filament::tabs.item :active="$tab === $key" wire:click="$set('tab', '{{ $key }}')">
                {{ $label }}
            </x-filament::tabs.item>
        @endforeach
    </x-filament::tabs>
    @if ($tab === 'listings')
        <label class="pn-field">Find a listing by title
            <input type="search" wire:model.live.debounce.350ms="search" maxlength="120">
        </label>
    @endif

    @forelse ($rows as $row)
        @php
            $id = $row->id;
            $report = $tab === 'reports' ? $row : null;
            $appeal = $tab === 'appeals' ? $row : null;
            $listing = $tab === 'listings' ? $row : ($report?->listing ?? $appeal?->removal->listing);
            $conflict = $report?->hasConflict($actor);
            $resolve = $report && !$report->reviewed_at && !$conflict && $actor->can('reports.resolve');
            $remove = !$appeal && $listing && !$report?->reviewed_at && $listing->moderation_status === 'visible'
                && \App\Services\Moderation::canRemove($actor, $listing);
            $review = $appeal && !$appeal->reviewed_at && \App\Services\Moderation::independent($actor, $appeal->removal);
        @endphp
        <x-filament::section compact wire:key="{{ $tab }}-{{ $id }}">
            <div class="pn-stack">
                @if ($report || $appeal)
                    <div class="pn-row">
                        <div class="pn-grow">
                            <h2>{{ $report ? 'Report' : 'Appeal' }} #{{ $id }} · {{ $listing?->title ?? $report->user->name }}</h2>
                            <p class="pn-muted">{{ $row->created_at->timezone('Asia/Phnom_Penh')->format('j M Y, H:i') }} Cambodia time</p>
                        </div>
                        @if ($row->reviewed_at)
                            <x-filament::badge color="gray">Closed</x-filament::badge>
                        @elseif ($row->escalated_at)
                            <x-filament::badge color="warning">Escalated for Norton review</x-filament::badge>
                        @else
                            <span class="pn-muted">Assigned to {{ $row->assignee?->name }}</span>
                            <x-filament::badge>Open</x-filament::badge>
                        @endif
                    </div>
                    @if ($conflict)
                        <p class="pn-muted">You are involved in this case. Another operator must review it.</p>
                    @elseif ($report)
                        <div class="pn-group">
                            <strong>{{ $report->reason }}</strong>
                            @if ($report->details)<p>{{ $report->details }}</p>@endif
                            @if ($report->repeats->isNotEmpty())
                                <details>
                                    <summary>Additional submissions ({{ $report->repeats->count() }})</summary>
                                    @foreach ($report->repeats as $repeat)
                                        <div class="pn-item">
                                            <span class="pn-muted">#{{ $repeat->id }} · {{ $repeat->created_at->timezone('Asia/Phnom_Penh')->format('j M Y, H:i') }}</span>
                                            <p>{{ $repeat->reason }}</p>
                                            @if ($repeat->details)<p>{{ $repeat->details }}</p>@endif
                                        </div>
                                    @endforeach
                                </details>
                            @endif
                        </div>
                    @else
                        <div class="pn-group">
                            <p><strong>Original removal</strong> · {{ $appeal->removal->reason }}</p>
                            <p><strong>Owner’s appeal</strong> · {{ $appeal->reason }}</p>
                        </div>
                    @endif
                @endif

                @if ($listing)
                    <div class="pn-row">
                        @if ($listing->visibleToMembers())
                            @foreach ($listing->photos as $photo)
                                <a href="{{ route('photos.show', $photo) }}" target="_blank" rel="noopener">
                                    <img src="{{ route('photos.show', $photo) }}" alt="{{ $listing->title }} · Photo {{ $loop->iteration }}"
                                         loading="lazy" width="96" height="76" style="height:76px;object-fit:cover;border-radius:.5rem">
                                </a>
                            @endforeach
                        @endif
                        <div class="pn-grow">
                            @if ($tab === 'listings')<h2>{{ $listing->title }}</h2>@endif
                            <p class="pn-muted">{{ $listing->owner->name }} · {{ $listing->isDonation() ? 'Donation' : "$listing->currency $listing->price" }}
                                · {{ ucfirst($listing->status) }} · {{ ucfirst($listing->moderation_status) }}</p>
                            <p>{{ $listing->description }}</p>
                        </div>
                    </div>
                @elseif (!$conflict)
                    <p class="pn-muted">{{ ucfirst($report->user->role) }} · {{ $report->user->department }}</p>
                @endif

                @if (($report || $appeal) && $row->reviewed_at && !$conflict)
                    <p><strong>{{ $report ? 'Resolution' : ($row->decision->action === 'restore' ? 'Removal reversed' : 'Removal upheld') }}</strong> · {{ $row->decision?->reason }}</p>
                @elseif ($resolve || $remove || $review)
                    <div class="pn-row">
                        <div class="pn-grow">
                            <label class="pn-field">Decision reason
                                <input wire:model="reasons.{{ $id }}" maxlength="1000" required aria-describedby="case-error-{{ $id }}">
                            </label>
                            <span class="pn-error" role="alert" id="case-error-{{ $id }}">@error("reasons.$id"){{ $message }}@enderror</span>
                        </div>
                        @if ($remove)
                            <x-filament::button color="danger" outlined wire:click="decide('{{ $report ? 'remove' : 'removeListing' }}', {{ $id }})"
                                wire:confirm="Hide the listing and pause any pickups?" wire:loading.attr="disabled">Remove listing</x-filament::button>
                        @endif
                        @if ($resolve)
                            <x-filament::button wire:click="decide('resolve', {{ $id }})" wire:loading.attr="disabled">Resolve report</x-filament::button>
                        @endif
                        @if ($review)
                            <x-filament::button color="danger" outlined wire:click="decide('uphold', {{ $id }})" wire:loading.attr="disabled"
                                wire:confirm="Keep this listing hidden and cancel outstanding requests?">Uphold removal</x-filament::button>
                            <x-filament::button wire:click="decide('restore', {{ $id }})" wire:loading.attr="disabled"
                                wire:confirm="Reverse removal and ask participants to confirm paused pickups?">Restore listing</x-filament::button>
                        @endif
                    </div>
                @endif
            </div>
        </x-filament::section>
    @empty
        <x-filament::section>
            <p role="status">{{ $tab === 'listings' ? 'No matching listings.' : 'No '.$tabs[$tab].' to review.' }}</p>
        </x-filament::section>
    @endforelse
    @include('filament.pages-list')
</x-filament-panels::page>
