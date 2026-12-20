@push('styles')
    <link rel="icon" href="{{ asset('images/access-shield.svg') }}">
    <link rel="stylesheet" href="{{ asset('build/access.css') }}">
    <link rel="stylesheet" href="{{ asset('css/access-people.css') }}">
    <script src="{{ asset('js/manage-access.js') }}"></script>
@endpush

<div class="ma" x-data="manageAccess" data-warning="{{ __('access.confirm_leave') }}" lang="{{ app()->getLocale() }}"
    x-on:office-session-ended.window="leaving = true" x-on:beforeunload.window="protectDraft($event)" x-on:role-created.window="roleQuery = ''; query = ''">
    <header>
        <div class="ma-toolbar">
            <nav class="ma-breadcrumb" aria-label="{{ __('access.office') }}">
                <a href="{{ \App\Filament\Pages\Management::getUrl() }}">{{ __('access.office') }}</a>
                {{ svg('heroicon-o-chevron-right', 'ma-mini', ['aria-hidden'=>'true']) }}
                <span aria-current="page">{{ __('access.title') }}</span>
            </nav>
            <div class="ma-tools">
                <label class="ma-picker" title="{{ __('access.language') }}">
                    {{ svg('heroicon-o-globe-alt', 'ma-icon', ['aria-hidden'=>'true']) }}
                    <span>{{ app()->getLocale() === 'km' ? 'ខ្មែរ' : 'English' }}</span>
                    {{ svg('heroicon-o-chevron-down', 'ma-mini', ['aria-hidden'=>'true']) }}
                    <select aria-label="{{ __('access.language') }}" x-on:change="language($event.target)">
                        <option value="en" @selected(app()->getLocale()==='en')>English</option>
                        <option value="km" @selected(app()->getLocale()==='km')>ខ្មែរ</option>
                    </select>
                </label>
                <label class="ma-picker">
                    <span class="ma-type" aria-hidden="true">Aa</span>
                    <span>{{ __('access.text_size') }}</span>
                    {{ svg('heroicon-o-chevron-down', 'ma-mini', ['aria-hidden'=>'true']) }}
                    <select aria-label="{{ __('access.text_size') }}" x-model="size" x-on:change="resize($event.target.value)">
                        @foreach(['normal','large','extra'] as $level)
                            <option value="{{ $level }}">{{ __("access.$level") }}</option>
                        @endforeach
                    </select>
                </label>
                <button type="button" class="ma-help" wire:click="showHelp">
                    {{ svg('heroicon-o-question-mark-circle','ma-icon',['aria-hidden'=>'true']) }} {{ __('access.help') }}
                </button>
            </div>
        </div>
        <div class="ma-hero">
            <img src="{{ asset('images/access-shield.svg') }}" alt="" width="80" height="80">
            <div class="ma-title">
                <h1>{{ __('access.title') }}</h1>
                <p>{{ __($tab === 'roles' ? 'access.subtitle' : 'access.people_subtitle') }}</p>
            </div>
            <button type="button" class="ma-btn ma-primary" x-on:click="roleAction('create')">
                {{ svg('heroicon-o-plus','ma-icon',['aria-hidden'=>'true']) }} {{ __('access.new') }}
            </button>
        </div>
        <nav class="ma-tabs" aria-label="{{ __('access.title') }}">
            @foreach(['people' => ['users', 'people'], 'roles' => ['shield-check', 'roles_tab']] as $value => [$icon, $name])
                <button type="button" @if($tab === $value) aria-current="page" @endif
                    x-on:click="changeTab('{{ $value }}')">
                    {{ svg('heroicon-o-'.$icon,'ma-icon',['aria-hidden'=>'true']) }} {{ __("access.$name") }}
                </button>
            @endforeach
        </nav>
    </header>
    <div class="ma-progress" role="status" wire:loading.delay>{{ __('access.loading') }}</div>
    @if($tab === 'people')
        @include('filament.access.people')
    @else
        @include('filament.access.roles')
    @endif
    @if ($dialog)
        @include('filament.access.dialog')
    @endif
</div>
