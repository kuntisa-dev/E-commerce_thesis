<div class="ma-person-name">
    <span class="ma-person-avatar" aria-hidden="true">{{ str($profile->name)->squish()->explode(' ')->take(2)->map(fn ($word) => mb_substr($word, 0, 1))->implode('') }}</span>
    <span>{{ $profile->name }} <small>{{ __('access.account', ['id'=>$profile->id]) }}</small></span>
</div>
