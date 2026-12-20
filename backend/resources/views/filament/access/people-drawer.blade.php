@use('App\Support\AccessCatalog')
@use('Illuminate\Support\Carbon')

<dialog class="ma-people-dialog" aria-labelledby="ma-person-title" wire:ignore.self
    x-data="{
        get changes() { return $wire.personChanges },
        get granting() { return Object.values(this.changes).includes(true) },
        change(id, value) {
            const next = { ...this.changes }
            if (value === null) delete next[id]
            else next[id] = value
            $wire.$set('personChanges', next, false)
            if (!Object.values(next).includes(true)) $wire.personExpiry = ''
        },
        dismiss() {
            const edited = Object.keys(this.changes).length || $wire.personReason.trim() || $wire.personExpiry
            if (!edited || confirm(@js(__('people.discard')))) $wire.personClose()
        }
    }"
    x-effect="if ($wire.personId) { $nextTick(() => { if (!$el.open) $el.showModal() }) } else if ($el.open) $el.close()"
    x-on:cancel.prevent="dismiss()">
    @if ($person)
        <form wire:submit="{{ $personReview ? 'personSave' : 'personPreview' }}" wire:key="assignment-{{ $person->id }}-{{ $personReview ? 'review' : 'draft' }}">
            <header>
                <h2 tabindex="-1" id="ma-person-title" x-init="$nextTick(() => $el.focus())">{{ __($personReview ? 'access.review' : 'people.manage') }}</h2>
                <button type="button" class="ma-icon-btn" x-on:click="dismiss()" aria-label="{{ __('access.close') }}" wire:loading.attr="disabled">
                    {{ svg('heroicon-o-x-mark', 'ma-icon', ['aria-hidden' => 'true']) }}
                </button>
            </header>
            <div class="ma-person-body">
                <div class="ma-person-profile">
                    @include('filament.access.people-name', ['profile' => $person])
                    <p>{{ __('people.'.$person->role) }} · {{ $person->department }}</p>
                </div>
                @include('filament.access.errors')
                @if ($personReview)
                    @include('filament.access.people-review')
                @else
                    @if (! $person->isActive())
                        <p class="ma-person-warning">{{ __('people.inactive') }}</p>
                    @endif
                    <section>
                        <h3>{{ __('people.current') }}</h3>
                        <div class="ma-person-tags">
                            @forelse ($personActive as $id)
                                <span class="ma-person-tag">
                                    {{ AccessCatalog::roleName($peopleRoles[$id]) }}
                                    @if ($personHistory[$id])
                                        · {{ __('people.until', ['date' => Carbon::parse($personHistory[$id])->tz('Asia/Phnom_Penh')->format('d/m/Y H:i')]) }}
                                    @endif
                                </span>
                            @empty
                                {{ __('people.none') }}
                            @endforelse
                        </div>
                    </section>
                    <fieldset class="ma-person-roles">
                        <legend>{{ __('people.available') }}</legend>
                        @foreach ($peopleRoles as $id => $name)
                            @php
                                $assigned = in_array($id, $personActive, true);
                                $expired = ! $assigned && $personHistory->has($id);
                                $protected = $name === 'Member';
                            @endphp
                            <div class="ma-person-choice" wire:key="choice-{{ $id }}" :class="{ 'ma-person-changed': changes[{{ $id }}] !== undefined }">
                                <label>
                                    <input type="checkbox" :checked="changes[{{ $id }}] ?? @js($assigned)"
                                           x-on:change="change({{ $id }}, $event.target.checked === @js($assigned) ? null : $event.target.checked)"
                                           @disabled($protected || (! $assigned && ! $person->isActive())) />
                                    {{ AccessCatalog::roleName($name) }}
                                    @if ($protected)
                                        {{ svg('heroicon-o-lock-closed', 'ma-icon', ['aria-hidden' => 'true']) }}
                                    @elseif ($expired)
                                        <small>{{ __('people.expired') }}</small>
                                    @endif
                                    <small x-cloak x-show="changes[{{ $id }}] !== undefined"
                                           x-text="changes[{{ $id }}] ? @js(__('people.add')) : @js(__('people.remove'))"></small>
                                </label>
                                @if ($expired && ! $protected)
                                    <button type="button" class="ma-btn" x-show="changes[{{ $id }}] !== true"
                                            x-on:click="change({{ $id }}, changes[{{ $id }}] === false ? null : false)"
                                            x-text="changes[{{ $id }}] === false ? @js(__('people.undo')) : @js(__('people.remove'))"></button>
                                @endif
                            </div>
                        @endforeach
                    </fieldset>
                    <details class="ma-person-details">
                        <summary>{{ __('people.effective') }} ({{ count($personEffective) }})</summary>
                        @include('filament.access.people-permissions', ['sources' => $personEffective])
                    </details>
                    <label class="ma-person-field" x-show="granting" x-cloak>
                        <span class="ma-label">{{ __('people.expiry') }}</span>
                        <input type="datetime-local" wire:model="personExpiry" class="ma-input" :disabled="!granting"
                               min="{{ now('Asia/Phnom_Penh')->addMinute()->format('Y-m-d\TH:i') }}" />
                        <small>{{ __('people.timezone') }}</small>
                    </label>
                    <label class="ma-person-field">
                        <span class="ma-label">{{ __('access.reason') }}</span>
                        <textarea wire:model="personReason" class="ma-input" maxlength="1000" rows="2" required
                                  placeholder="{{ __('people.example') }}" aria-invalid="{{ $errors->has('personReason') ? 'true' : 'false' }}"></textarea>
                    </label>
                @endif
            </div>
            <footer>
                @if ($personReview)
                    <button type="button" wire:click="personBack" class="ma-btn" wire:loading.attr="disabled">{{ __('access.back') }}</button>
                @else
                    <button type="button" x-on:click="dismiss()" class="ma-btn" wire:loading.attr="disabled">{{ __('access.cancel') }}</button>
                @endif
                <button type="submit" class="ma-btn ma-primary" wire:loading.attr="disabled" :disabled="!Object.keys(changes).length">
                    <span wire:loading.remove wire:target="personPreview,personSave">{{ __($personReview ? 'access.save' : 'access.review') }}</span>
                    <span wire:loading wire:target="personPreview,personSave">{{ __($personReview ? 'access.saving' : 'access.loading') }}</span>
                </button>
            </footer>
        </form>
    @endif
</dialog>
