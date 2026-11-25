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
        403 => 'Your role does not include this page. If you need it, ask an admin to add it to your role.',
        404 => 'This page is not here. The link may be old or mistyped, or the record may have been removed.',
        419 => 'Your session timed out while this page was open. Reload it and try again.',
        429 => 'Too many attempts in a short time. Wait a minute, then try again.',
        500 => 'Something went wrong on our side. It has been recorded. Try again in a moment.',
        503 => 'OralCares is being updated and will be back shortly.',
        default => 'Something unexpected happened. Try again, or go back to the dashboard.',
    };

    $portal = request()->is('clinic', 'clinic/*');
    $home = $portal ? url('/clinic/dashboard') : url('/company/dashboard');
    $homeLabel = $portal ? 'Go to clinic home' : 'Go to dashboard';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') — OralCares</title>
    <style>
        *,*::before,*::after{box-sizing:border-box}
        html,body{margin:0;min-height:100%}
        body{font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;color:#0F172A;background:radial-gradient(1200px 600px at 10% -10%,#E3ECFF 0%,transparent 60%),radial-gradient(900px 500px at 100% 0%,#DDF5EC 0%,transparent 55%),#F5F7FB;-webkit-font-smoothing:antialiased}
        main{min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:24px 16px}
        .brand{font-size:24px;font-weight:700;letter-spacing:-.03em;margin-bottom:28px;color:#0F172A;text-decoration:none}
        .card{width:100%;max-width:480px;background:#fff;border-radius:28px;padding:40px 32px;text-align:center;box-shadow:0 24px 60px -24px rgba(15,23,42,.25),0 2px 0 rgba(15,23,42,.03)}
        .code{display:inline-block;font-size:13px;font-weight:700;letter-spacing:.12em;color:#2F6BE4;background:#E8EFFD;border-radius:999px;padding:6px 14px}
        h1{font-size:28px;line-height:1.2;letter-spacing:-.02em;margin:18px 0 10px}
        p{margin:0 auto;max-width:360px;font-size:15px;line-height:1.6;color:#566077}
        .actions{display:flex;flex-wrap:wrap;gap:10px;justify-content:center;margin-top:28px}
        .btn{display:inline-flex;align-items:center;justify-content:center;height:46px;padding:0 22px;border-radius:999px;font-size:14px;font-weight:600;text-decoration:none;cursor:pointer;border:1px solid #D9DEE8;background:#fff;color:#0F172A}
        .btn:hover{background:#F5F7FB}
        .btn.primary{background:#0F172A;border-color:#0F172A;color:#fff}
        .btn.primary:hover{background:#1E293B}
    </style>
</head>
<body>
    <main role="main">
        <a class="brand" href="{{ $home }}">OralCares</a>
        <div class="card">
            <span class="code">@yield('code')</span>
            <h1>@yield('message')</h1>
            <p>{{ $detail }}</p>
            <div class="actions">
                @if ($status === 401)
                    <a class="btn primary" href="{{ url($portal ? '/clinic/login' : '/company/login') }}">Sign in</a>
                @else
                    <a class="btn primary" href="{{ $home }}">{{ $homeLabel }}</a>
                    <a class="btn" href="javascript:history.length > 1 ? history.back() : (location.href='{{ $home }}')">Go back</a>
                @endif
            </div>
        </div>
    </main>
</body>
</html>
