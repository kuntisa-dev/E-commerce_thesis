@if ($errors->any())
    <div class="pn-error" role="alert" tabindex="-1" x-init="$el.focus()">
        @foreach($errors->all() as $error)
            <p>{{ $error }}</p>
        @endforeach
    </div>
@endif
