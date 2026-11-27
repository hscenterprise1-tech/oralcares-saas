{{--
    Shown when a tenant's subscription window has lapsed.

    Deliberately self-contained. The sibling error views extend `errors::minimal`,
    a hint path the framework only registers while it is rendering an exception —
    so a view returned directly from middleware, as this one is, cannot use it.
    The shared look is ordinary includes, which resolve from anywhere.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('errors.partials.head')
    <title>{{ __('Access Ended') }} — OralCares</title>
</head>
<body>
    <div class="stage">
        @include('errors.partials.brand', ['place' => 'top', 'href' => null])

        @include('errors.partials.art', ['code' => 402])

        <main>
            <div class="words">
                @include('errors.partials.brand', ['place' => 'side', 'href' => null])

                <p class="pill">{{ __('Access Ended') }}</p>
                <h1>{{ __('Your access has ended') }}</h1>
                <p class="detail">{{ $message ?? __('Contact your account manager to restore it. Your clinic data is retained.') }}</p>
            </div>

            <footer>&copy; {{ date('Y') }} <a href="https://oralcares.in" target="_blank" rel="noopener noreferrer">OralCares.in</a></footer>
        </main>
    </div>
</body>
</html>
