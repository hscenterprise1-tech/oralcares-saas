@php
    /*
     * One page for every status, with no dependency on the build or the session:
     * an error page has to render when the assets, the database or the login are
     * the thing that is broken. The wording says what happened and what to do
     * next; the buttons are the way back, which a bare "404" never gave.
     */
    $status = (int) trim($__env->yieldContent('code'));

    $detail = match ($status) {
        401 => 'You need to sign in to see this page.',
        402 => 'This account needs a payment before the page can be opened.',
        403 => 'Your role does not include this page. If you need it, ask an admin to add it to your role.',
        404 => 'The link may be old or mistyped, or the record may have been removed.',
        419 => 'Your session timed out while it was open. Reload it and try again.',
        429 => 'Too many attempts in a short time. Wait a minute, then try again.',
        500 => 'The problem is on our side. It has been recorded. Try again in a moment.',
        503 => 'OralCares is being updated.',
        default => 'Something unexpected happened. Try again, or go back to the dashboard.',
    };

    // The owner is not missing a role: they have only to turn Owner Mode on.
    if (isset($exception) && $exception->getPrevious() instanceof \App\Exceptions\OwnerModeRequired) {
        $detail = 'This is for the clinic owner. Turn on Owner Mode from your account menu, confirm your password, then open this page again.';
    }

    $portal = request()->is('clinic', 'clinic/*');
    $home = $portal ? url('/clinic/dashboard') : url('/company/dashboard');
    $homeLabel = $portal ? 'Go to clinic home' : 'Go to dashboard';

    /* Someone at a wrong Company address most likely wanted one of these. */
    $modules = $status === 404 && ! $portal ? [
        ['CRM', 'briefcase', '/company/crm/overview', '#3B6FE8,#8B6CF0'],
        ['Marketing', 'megaphone', '/company/marketing/overview', '#8B5CF6,#E8649E'],
        ['Customers', 'building', '/company/customer-success', '#0EA5B7,#4F86F7'],
        ['Finance', 'banknote', '/company/finance', '#12A66B,#22B3D6'],
        ['People', 'users', '/company/people/employees', '#F2852E,#EC5F8C'],
        ['Admin', 'shield', '/company/people/roles', '#5B63D8,#2FA4D9'],
    ] : [];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    @include('errors.partials.head')
    <title>@yield('title') — OralCares</title>
</head>
<body>
    <div class="stage">
        @include('errors.partials.brand', ['place' => 'top', 'href' => $home])

        @include('errors.partials.art', ['code' => $status])

        <main role="main">
            <div class="words">
                @include('errors.partials.brand', ['place' => 'side', 'href' => $home])

                <p class="pill">Error @yield('code')</p>
                <h1>@yield('message')</h1>
                <p class="detail">{{ $detail }}</p>

                <div class="actions">
                    @if ($status === 401)
                        <a class="btn primary" href="{{ url($portal ? '/clinic/login' : '/company/login') }}">Sign in <b>@include('errors.partials.icon', ['name' => 'arrow'])</b></a>
                    @else
                        <a class="btn primary" href="{{ $home }}">{{ $homeLabel }} <b>@include('errors.partials.icon', ['name' => 'arrow'])</b></a>
                        <a class="btn" href="javascript:history.length > 1 ? history.back() : (location.href='{{ $home }}')">Go back</a>
                    @endif
                </div>

                @if ($modules !== [])
                    <nav class="links" aria-label="Jump to a module">
                        <p>Or jump to</p>
                        <ul>
                            @foreach ($modules as [$label, $icon, $path, $colours])
                                <li>
                                    <a class="link" href="{{ url($path) }}">
                                        <i style="background-image:linear-gradient(135deg,{{ $colours }})">@include('errors.partials.icon', ['name' => $icon])</i>
                                        {{ $label }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </nav>
                @endif
            </div>

            <footer>&copy; {{ date('Y') }} <a href="https://oralcares.in" target="_blank" rel="noopener noreferrer">OralCares.in</a></footer>
        </main>
    </div>
</body>
</html>
