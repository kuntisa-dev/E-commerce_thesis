<label class="ma-search">
    {{ svg('heroicon-o-magnifying-glass', 'ma-icon', ['aria-hidden'=>'true']) }}
    <input type="search" class="ma-input" placeholder="{{ __('access.'.$placeholder) }}"
           aria-label="{{ __('access.'.$placeholder) }}" x-model="{{ $model }}" autocomplete="off">
</label>
