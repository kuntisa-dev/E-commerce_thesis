<span class="ma-role-icon" data-color="{{ $color }}" aria-hidden="true">
    @if ($icon === 'crown')
        <svg class="ma-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
            <path d="m3 6 4.7 4L12 3.5l4.3 6.5L21 6l-2.3 11H5.3L3 6ZM6 20.5h12"/>
            <path d="M3 6h.01M21 6h.01M12 3.5h.01" stroke-width="3.3"/>
        </svg>
    @else
        {{ svg('heroicon-o-'.(['pin'=>'map-pin','shield'=>'shield-check','book'=>'book-open','flag'=>'flag','users'=>'users','star'=>'star','key'=>'key'][$icon] ?? 'shield-check'), 'ma-icon') }}
    @endif
</span>
