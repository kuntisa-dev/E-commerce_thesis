@if($errors->any())
    <div class="ma-errors" role="alert" tabindex="-1" x-init="$nextTick(() => $el.focus())">
        @foreach ($errors->all() as $error)
            <p>{{ __($error) }}</p>
        @endforeach
    </div>
@endif
