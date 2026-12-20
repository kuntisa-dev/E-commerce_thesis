@use('App\Support\AccessCatalog')

<section class="ma-card ma-directory" aria-label="{{ __('people.title') }}">
    <div class="ma-directory-filters">
        <label class="ma-directory-search">
            <span class="ma-sr-only">{{ __('people.search') }}</span>
            {{ svg('heroicon-o-magnifying-glass', 'ma-icon', ['aria-hidden' => 'true']) }}
            <input type="search" wire:model.live.debounce.300ms="peopleSearch" class="ma-input"
                   placeholder="{{ __('people.search') }}" maxlength="255" autocomplete="off" />
        </label>
        <select wire:model.live="roleFilter" class="ma-input" aria-label="{{ __('people.roles') }}">
            <option value="">{{ __('people.all_roles') }}</option>
            @foreach ($peopleRoles as $id => $name)
                <option value="{{ $id }}">{{ AccessCatalog::roleName($name) }}</option>
            @endforeach
        </select>
        <select wire:model.live="peopleDepartment" class="ma-input" aria-label="{{ __('people.department') }}">
            <option value="">{{ __('people.all_departments') }}</option>
            @foreach ($peopleDepartments as $department)
                <option value="{{ $department }}">{{ $department }}</option>
            @endforeach
        </select>
        <select wire:model.live="peopleStatus" class="ma-input" aria-label="{{ __('people.status') }}">
            <option value="">{{ __('people.all_statuses') }}</option>
            @foreach (['active', 'suspended', 'departed'] as $status)
                <option value="{{ $status }}">{{ __('people.'.$status) }}</option>
            @endforeach
        </select>
        @if ($peopleSearch !== '' || $peopleDepartment !== '' || $roleFilter !== '' || $peopleStatus !== '')
            <button class="ma-icon-btn" type="button" wire:click="resetPeople" title="{{ __('people.clear') }}" aria-label="{{ __('people.clear') }}">
                {{ svg('heroicon-o-arrow-path', 'ma-icon', ['aria-hidden' => 'true']) }}
            </button>
        @endif
    </div>
    @if ($showExpiredFilter)
        <label class="ma-directory-expired">
            <input type="checkbox" wire:model.live="peopleExpired" />
            {{ __('people.show_expired') }}
        </label>
    @endif
    @if ($people->isNotEmpty())
        <table class="ma-people-table">
            <thead>
                <tr>
                    @foreach (['name', 'affiliation', 'department', 'roles', 'status', 'actions'] as $heading)
                        <th scope="col">{{ __('people.'.$heading) }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($people as $user)
                    @php($status = $user->isActive() ? 'active' : ($user->suspended_at ? 'suspended' : 'departed'))
                    <tr wire:key="person-{{ $user->id }}">
                        <th scope="row">@include('filament.access.people-name', ['profile' => $user])</th>
                        <td data-label="{{ __('people.affiliation') }}">{{ __('people.'.$user->role) }}</td>
                        <td data-label="{{ __('people.department') }}">{{ $user->department }}</td>
                        <td data-label="{{ __('people.roles') }}">
                            <div class="ma-person-tags">
                                @forelse ($peopleAssigned->get($user->id, []) as $assignment)
                                    <span class="ma-person-tag">{{ AccessCatalog::roleName($peopleRoles[$assignment->role_id]) }}</span>
                                @empty
                                    {{ __('people.none') }}
                                @endforelse
                                @if ($showExpiredFilter && $peopleExpired)
                                    <span class="ma-person-tag ma-person-expired">{{ AccessCatalog::roleName($peopleRoles[(int) $roleFilter]) }} · {{ __('people.expired') }}</span>
                                @endif
                            </div>
                        </td>
                        <td data-label="{{ __('people.status') }}">
                            <span class="ma-person-status ma-person-{{ $status }}">{{ __('people.'.$status) }}</span>
                        </td>
                        <td>
                            @if ($user->is(auth()->user()))
                                <span class="ma-person-self" title="{{ __('people.self') }}">
                                    {{ svg('heroicon-o-lock-closed', 'ma-icon', ['aria-hidden' => 'true']) }} {{ __('people.you') }}
                                </span>
                            @else
                                <button type="button" class="ma-btn" wire:click="personOpen({{ $user->id }})" wire:loading.attr="disabled"
                                        aria-haspopup="dialog" aria-label="{{ __('people.manage') }} · {{ $user->name }}">
                                    {{ svg('heroicon-o-shield-check', 'ma-icon', ['aria-hidden' => 'true']) }}
                                    {{ __('people.manage') }}
                                </button>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <div class="ma-directory-empty" role="status">
            {{ svg('heroicon-o-users', 'ma-icon', ['aria-hidden' => 'true']) }}
            <h3>{{ __('people.empty') }}</h3>
            <p>{{ __('people.try_again') }}</p>
            <button type="button" wire:click="resetPeople" class="ma-btn">{{ __('people.clear') }}</button>
        </div>
    @endif
    <nav class="ma-directory-pages" aria-label="{{ __('people.pages') }}">
        <span aria-live="polite">{{ __('people.showing', ['start' => $people->firstItem() ?? 0, 'end' => $people->lastItem() ?? 0, 'total' => $people->total()]) }}</span>
        @if ($people->hasPages())
            <div>
                <button type="button" class="ma-icon-btn" wire:click="gotoPage({{ $people->currentPage() - 1 }}, 'peoplePage')"
                    aria-label="{{ __('people.prev') }}" @disabled($people->onFirstPage())>
                    {{ svg('heroicon-o-chevron-left', 'ma-icon', ['aria-hidden' => 'true']) }}
                </button>
                {{ __('people.page', ['current' => $people->currentPage(), 'count' => $people->lastPage()]) }}
                <button type="button" class="ma-icon-btn" wire:click="gotoPage({{ $people->currentPage() + 1 }}, 'peoplePage')"
                    aria-label="{{ __('people.next') }}" @disabled(! $people->hasMorePages())>
                    {{ svg('heroicon-o-chevron-right', 'ma-icon', ['aria-hidden' => 'true']) }}
                </button>
            </div>
        @endif
    </nav>
</section>

@include('filament.access.people-drawer')
