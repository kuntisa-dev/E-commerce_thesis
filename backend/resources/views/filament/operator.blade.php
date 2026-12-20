@php
    $name = filament()->getUserName(filament()->auth()->user());
    $initials = collect(preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY))
        ->take(2)
        ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
        ->implode('');
@endphp

<div class="pn-office-sidebar-footer">
    <a href="{{ config('app.frontend_url').'/home' }}" class="pn-office-marketplace-link">
        @svg('heroicon-o-arrow-left', 'pn-office-icon', ['aria-hidden' => 'true'])
        {{ __('office.marketplace') }}
    </a>
    <div class="pn-office-operator">
        <span class="pn-office-avatar" aria-hidden="true">{{ $initials }}</span>
        <div>
            <span class="pn-office-operator-name">{{ $name }}</span>
            <span class="pn-office-operator-label">{{ __('office.signed_in') }}</span>
        </div>
    </div>
</div>
