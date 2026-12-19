{{--
    The frame shared by the public "is this document real?" pages that the QR
    codes on admit cards and marksheets open: school name and logo on top, one
    card below, an optional "afterCard" section under it, and at the very bottom
    of every page a "হোম পেজে যান" button, with a "লগইন করুন" button to its right
    when the page sets $loginUrl. Not indexed by search engines.

    @var string $schoolName
    @var string|null $schoolLogoUrl
    @var string|null $loginUrl  login page of the panel the scanned document's owner uses
    @var bool|null $isLoginIdPrefilled  whether $loginUrl opens with the login ID already typed in
--}}
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') · {{ $schoolName }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=hind-siliguri:400,500,600,700&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #f5f6fb; --card: #fff; --ink: #1e1b4b; --muted: #64748b; --line: #e2e8f0; --soft: #f8fafc;
            --ok: #059669; --ok-bg: #ecfdf5; --warn: #b45309; --warn-bg: #fffbeb; --bad: #dc2626; --bad-bg: #fef2f2;
            --accent: #4f46e5;
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --bg: #0b1020; --card: #141a2e; --ink: #f1f5f9; --muted: #94a3b8; --line: #26304a; --soft: #10162a;
                --ok: #34d399; --ok-bg: rgb(52 211 153 / .12); --warn: #fbbf24; --warn-bg: rgb(251 191 36 / .12); --bad: #f87171; --bad-bg: rgb(248 113 113 / .12);
                --accent: #818cf8;
            }
        }
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0; min-height: 100vh; background: var(--bg); color: var(--ink);
            font-family: 'Hind Siliguri', 'Nirmala UI', 'Vrinda', system-ui, sans-serif;
            font-size: .75rem; line-height: 1.6;
        }
        @media (min-width: 640px) { body { font-size: .95rem; } }
        .wrap { width: 100%; max-width: 520px; margin: 0 auto; padding: 16px; }
        .wrap--wide { max-width: 720px; }
        .school { display: flex; align-items: center; gap: .6rem; justify-content: center; margin: .5rem 0 1rem; font-weight: 700; text-align: center; }
        .school img { width: 2.4rem; height: 2.4rem; border-radius: .6rem; object-fit: cover; }
        .card { background: var(--card); border: 1px solid var(--line); border-radius: 1rem; overflow: hidden; }
        .status { display: flex; align-items: center; gap: .6rem; padding: .9rem 1rem; font-weight: 700; font-size: 1.05em; }
        .status svg { flex: none; width: 1.6rem; height: 1.6rem; }
        .status--ok { background: var(--ok-bg); color: var(--ok); }
        .status--warn { background: var(--warn-bg); color: var(--warn); }
        .status--bad { background: var(--bad-bg); color: var(--bad); }
        .note { margin: .75rem 1rem 0; padding: .55rem .75rem; border-radius: .6rem; font-weight: 600; }
        .note--warn { background: var(--warn-bg); color: var(--warn); }
        .note--bad { background: var(--bad-bg); color: var(--bad); }
        .body { padding: 1rem; }
        .photo { display: block; width: 7rem; height: 8.5rem; margin: 0 auto 1rem; border-radius: .6rem; object-fit: cover; border: 1px solid var(--line); }
        .photo--empty { display: grid; place-items: center; color: var(--muted); }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: .45rem .25rem; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
        tr:last-child th, tr:last-child td { border-bottom: 0; }
        .details th { width: 38%; color: var(--muted); font-weight: 500; }
        .details td { font-weight: 600; }
        .actions { display: grid; gap: .75rem; margin-top: 1.25rem; }
        .actions--two { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .home-link {
            position: relative; overflow: hidden; isolation: isolate;
            display: flex; align-items: center; justify-content: center; gap: .6rem; width: 100%;
            padding: .9rem 1.25rem; border-radius: 999px; color: #fff; font-weight: 700; font-size: 1.05em; letter-spacing: .01em;
            text-decoration: none; background: linear-gradient(120deg, #4f46e5, #7c3aed 45%, #db2777);
            background-size: 200% 100%; box-shadow: 0 10px 24px -8px rgb(124 58 237 / .65), inset 0 1px 0 rgb(255 255 255 / .25);
            transition: transform .2s ease, box-shadow .2s ease, background-position .5s ease;
            animation: home-link-glow 2.8s ease-in-out infinite;
        }
        .home-link::after {
            content: ""; position: absolute; inset: 0; z-index: -1;
            background: linear-gradient(110deg, transparent 30%, rgb(255 255 255 / .35) 50%, transparent 70%);
            transform: translateX(-120%); animation: home-link-shine 3.2s ease-in-out infinite;
        }
        .home-link--login { background-image: linear-gradient(120deg, #047857, #0f766e 45%, #0369a1); }
        .actions--two .home-link { gap: .45rem; padding-inline: .6rem; }
        @media (max-width: 479px) { .actions--two .home-link__arrow { display: none; } }
        .home-link:hover, .home-link:focus-visible {
            transform: translateY(-2px); background-position: 100% 0;
            box-shadow: 0 14px 30px -8px rgb(219 39 119 / .6), inset 0 1px 0 rgb(255 255 255 / .25);
        }
        .home-link:focus-visible { outline: 3px solid rgb(124 58 237 / .45); outline-offset: 3px; }
        .home-link:active { transform: translateY(0) scale(.98); }
        .home-link__icon {
            display: grid; place-items: center; flex: none; width: 2rem; height: 2rem; border-radius: 50%;
            background: rgb(255 255 255 / .2); transition: transform .25s ease;
        }
        .home-link:hover .home-link__icon { transform: rotate(-10deg) scale(1.08); }
        .home-link svg { width: 1.15rem; height: 1.15rem; }
        .home-link__arrow { flex: none; transition: transform .25s ease; }
        .home-link:hover .home-link__arrow { transform: translateX(4px); }
        @keyframes home-link-shine { 0%, 55% { transform: translateX(-120%); } 100% { transform: translateX(120%); } }
        @keyframes home-link-glow {
            0%, 100% { box-shadow: 0 10px 24px -8px rgb(124 58 237 / .65), inset 0 1px 0 rgb(255 255 255 / .25); }
            50% { box-shadow: 0 12px 30px -6px rgb(219 39 119 / .55), inset 0 1px 0 rgb(255 255 255 / .25); }
        }
        @media (prefers-reduced-motion: reduce) {
            .home-link, .home-link::after { animation: none; }
            .home-link, .home-link__icon, .home-link__arrow { transition: none; }
        }
        .hint { margin-top: 1rem; color: var(--muted); text-align: center; font-size: .9em; }
    </style>
    @stack('styles')
</head>
<body>
    <main class="wrap @yield('wrapClass')">
        <div class="school">
            @if ($schoolLogoUrl)
                <img src="{{ $schoolLogoUrl }}" alt="">
            @endif
            <span>{{ $schoolName }}</span>
        </div>

        <div class="card">
            @yield('content')
        </div>

        @yield('afterCard')

        <div @class(['actions', 'actions--two' => filled($loginUrl ?? null)])>
            <a class="home-link" href="{{ route('home') }}">
                <span class="home-link__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m2.25 12 8.954-8.955a1.126 1.126 0 0 1 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25"/></svg>
                </span>
                <span>হোম পেজে যান</span>
                <svg class="home-link__arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3"/></svg>
            </a>

            @if (filled($loginUrl ?? null))
                <a class="home-link home-link--login" href="{{ $loginUrl }}">
                    <span class="home-link__icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6a2.25 2.25 0 0 0-2.25 2.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15M12 9l3 3m0 0-3 3m3-3H2.25"/></svg>
                    </span>
                    <span>লগইন করুন</span>
                    <svg class="home-link__arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3"/></svg>
                </a>
            @endif
        </div>

        @if (filled($loginUrl ?? null) && ($isLoginIdPrefilled ?? false))
            <p class="hint">লগইন আইডি আগে থেকেই বসানো থাকবে, শুধু পাসওয়ার্ড দিন।</p>
        @endif
    </main>
</body>
</html>
