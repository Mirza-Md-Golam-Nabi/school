{{--
    Styles of the push reminder bar and dialog, and the dialog itself. The
    states (`data-push-when`) are explained in webpush-subscribe.

    Expects: $panelId.
--}}
<style>
    .push-bar {
        display: none; flex-wrap: wrap; align-items: center; gap: .5rem .75rem; margin-top: 1rem; padding: .6rem .85rem; border-radius: .75rem;
        font-size: .75rem; color: rgb(153 27 27); background: rgb(254 242 242); border: 1px solid rgb(254 202 202);
    }
    html[data-push-bar="on"] .push-bar { display: flex; }
    .dark .push-bar { color: rgb(254 202 202); background: rgb(127 29 29 / .3); border-color: rgb(248 113 113 / .35); }
    .push-bar__icon { flex: none; width: 1.25rem; height: 1.25rem; }
    .push-bar__text { flex: 1 1 12rem; margin: 0; font-weight: 600; line-height: 1.5; }
    .push-bar__actions { display: flex; gap: .5rem; }
    .push-btn {
        display: inline-flex; align-items: center; justify-content: center; padding: .4rem .9rem; border-radius: 999px; cursor: pointer;
        font-size: .75rem; font-weight: 600; text-align: center; color: inherit; background: transparent; border: 1px solid rgb(148 163 184 / .5);
    }
    .push-btn--primary { color: #fff; background: var(--primary-600); border-color: transparent; }
    .push-btn--primary:hover { background: var(--primary-500); }
    .push-btn:focus-visible { outline: 2px solid var(--primary-500); outline-offset: 2px; }

    .push-dialog {
        width: min(26rem, calc(100vw - 2rem)); max-height: calc(100vh - 2rem); margin: auto; padding: 1.5rem 1.25rem; overflow-y: auto;
        border: 0; border-radius: 1.25rem; text-align: center; font-size: .8rem; line-height: 1.6;
        color: rgb(15 23 42); background: #fff; box-shadow: 0 30px 60px -20px rgb(15 23 42 / .5);
    }
    .push-dialog::backdrop { background: rgb(15 23 42 / .6); }
    .dark .push-dialog { color: rgb(241 245 249); background: rgb(24 24 27); }
    .push-dialog__icon {
        display: grid; place-items: center; width: 4rem; height: 4rem; margin: 0 auto .9rem; border-radius: 50%; color: #fff;
        background: linear-gradient(135deg, var(--primary-400), var(--primary-600));
    }
    .push-dialog__icon svg { width: 2rem; height: 2rem; }
    .push-dialog h2 { margin: 0 0 .4rem; font-size: 1.05rem; font-weight: 700; }
    .push-dialog ol { display: grid; gap: .4rem; margin: .75rem 0 0; padding: .75rem .75rem .75rem 2rem; list-style: decimal; text-align: start; border-radius: .75rem; background: rgb(148 163 184 / .15); }
    .push-dialog li { display: list-item; }
    .push-dialog__error { margin-top: .6rem; font-weight: 600; color: rgb(220 38 38); }
    .dark .push-dialog__error { color: rgb(248 113 113); }
    .push-dialog__actions { display: grid; gap: .5rem; margin-top: 1.1rem; }
    .push-dialog__actions .push-btn { padding: .7rem 1rem; font-size: .85rem; }
    .push-dialog [data-push-when], .push-dialog [data-push-help] { display: none; }
    @foreach (['ask', 'failed', 'blocked', 'install', 'inapp'] as $state)
        html[data-push-state="{{ $state }}"] .push-dialog [data-push-when~="{{ $state }}"] { display: block; }
    @endforeach
    @foreach (['browser', 'android-app', 'desktop-app', 'ios-app'] as $help)
        html[data-push-help-for="{{ $help }}"] .push-dialog [data-push-help="{{ $help }}"] { display: grid; }
    @endforeach
    @media (min-width: 640px) { .push-bar, .push-btn { font-size: .85rem; } .push-dialog { padding: 2rem 1.75rem; font-size: .9rem; } }
</style>

<dialog class="push-dialog" aria-labelledby="push-dialog-title" data-push-dialog>
    <div class="push-dialog__icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14.86 17.08a24 24 0 0 0 5.45-1.31A9 9 0 0 1 18 9.75V9A6 6 0 1 0 6 9v.75a9 9 0 0 1-2.31 6.02 24 24 0 0 0 5.45 1.31m5.72 0a24 24 0 0 1-5.72 0m5.72 0a3 3 0 1 1-5.72 0"/></svg>
    </div>
    <h2 id="push-dialog-title">{{ __('Turn on notifications') }}</h2>

    <div data-push-when="ask failed">
        <p>{{ __('Notices and other important school news will reach this device at once. Press the button below, then choose Allow.') }}</p>
        <p class="push-dialog__error" data-push-when="failed">{{ __('Notifications could not be turned on. Check your internet connection and try again.') }}</p>
    </div>

    <div data-push-when="blocked">
        <p>{{ __('Notifications are blocked on this device. Unblock them like this:') }}</p>
        <ol data-push-help="browser">
            <li>{{ __('Press the icon on the left of the address bar.') }}</li>
            <li>{{ __('Open Permissions or Site settings and set Notifications to Allow.') }}</li>
            <li>{{ __('Come back to this page and reload it.') }}</li>
        </ol>
        <ol data-push-help="android-app">
            <li>{{ __('Press and hold the app icon on the home screen, then open App info.') }}</li>
            <li>{{ __('Open Notifications and turn them on.') }}</li>
            <li>{{ __('Open the app again.') }}</li>
        </ol>
        <ol data-push-help="desktop-app">
            <li>{{ __('Open the three-dot menu at the top of the app window, then App info.') }}</li>
            <li>{{ __('Set Notifications to Allow.') }}</li>
            <li>{{ __('Open the app again.') }}</li>
        </ol>
        <ol data-push-help="ios-app">
            <li>{{ __('Open Settings on the phone, then Notifications.') }}</li>
            <li>{{ __('Choose this app from the list and turn on Allow Notifications.') }}</li>
            <li>{{ __('Open the app again.') }}</li>
        </ol>
    </div>

    <div data-push-when="install">
        <p>{{ __('On iPhone and iPad, notifications arrive only after the app is installed. Install it, open it from the home screen, and turn on notifications there.') }}</p>
    </div>

    <div data-push-when="inapp">
        <p>{{ __('This page is open inside another app, where notifications do not work.') }}</p>
        <ol>
            <li>{{ __('Press the three-dot menu at the top.') }}</li>
            <li>{{ __('Choose Open in Chrome or Open in browser.') }}</li>
        </ol>
    </div>

    <div class="push-dialog__actions">
        <button type="button" class="push-btn push-btn--primary" data-push-enable data-push-when="ask failed">{{ __('Turn on notifications') }}</button>
        <a href="{{ route('install-guide', ['panel' => $panelId]) }}" class="push-btn push-btn--primary" data-push-when="install">{{ __('How to install?') }}</a>
        <button type="button" class="push-btn" data-push-close>{{ __('I will do it later') }}</button>
    </div>
</dialog>
