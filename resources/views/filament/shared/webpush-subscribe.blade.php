{{--
    Turns on push notifications for this device, and keeps reminding the user
    until they are on.

    The browser's permission box is only opened from a button press: iPhone
    ignores it otherwise, and a box that appears out of nowhere gets blocked -
    which no code can undo. What to show depends on the device's state:

    - ask:     permission not decided yet -> button that opens the browser's box
    - failed:  allowed, but the device could not be registered -> same button
    - blocked: the user pressed "Block" -> steps to unblock
    - install: iPhone / iPad in Safari, where push needs the installed app
    - inapp:   opened inside Facebook, Messenger... -> open in a real browser
    - on / unsupported: nothing is shown

    Expects: $panelId, $hasPopup. Uses window.pwaInstall (pwa-install-script).
--}}
@once
    @include('filament.shared.webpush-dialog')

    <script>
        (function () {
            const vapidPublicKey = @js(config('webpush.vapid.public_key'));
            const hasPopup = @js($hasPopup);
            const snoozeKey = @js('push-prompt-snoozed:'.$panelId);
            const dayMs = 24 * 60 * 60 * 1000;
            const snoozeMs = hasPopup ? dayMs : 7 * dayMs;
            const successTitle = @js(__('Notifications are on'));
            const root = document.documentElement;
            const dialog = document.querySelector('[data-push-dialog]');
            const { platform, isStandalone } = window.pwaInstall || { platform: 'desktop', isStandalone: false };
            const isSupported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

            root.dataset.pushHelpFor = isStandalone ? `${platform}-app` : 'browser';

            function urlBase64ToUint8Array(base64String) {
                const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
                const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
                const rawData = window.atob(base64);

                return Uint8Array.from([...rawData].map((char) => char.charCodeAt(0)));
            }

            function csrfToken() {
                return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            }

            function isSnoozed() {
                try {
                    return Date.now() - (Number(localStorage.getItem(snoozeKey)) || 0) < snoozeMs;
                } catch (e) {
                    return false;
                }
            }

            function snooze() {
                try {
                    localStorage.setItem(snoozeKey, String(Date.now()));
                } catch (e) {}
            }

            /** Web push came to iPhone with iOS 16.4; installing the app on an older one would not help. */
            function isOldIos() {
                const version = navigator.userAgent.match(/OS (\d+)_(\d+)/);

                return version !== null && Number(version[1]) * 100 + Number(version[2]) < 1604;
            }

            function detectState() {
                if (!vapidPublicKey) {
                    return 'unsupported';
                }

                if (platform === 'inapp') {
                    return 'inapp';
                }

                if (platform === 'ios' && !isStandalone) {
                    return isOldIos() ? 'unsupported' : 'install';
                }

                if (!isSupported) {
                    return 'unsupported';
                }

                return { granted: 'on', denied: 'blocked' }[Notification.permission] || 'ask';
            }

            function show(state) {
                const needsAction = !['on', 'unsupported'].includes(state);

                root.dataset.pushState = state;
                root.dataset.pushBar = needsAction && (hasPopup || !isSnoozed()) ? 'on' : 'off';

                if (!needsAction && dialog.open) {
                    dialog.close();
                }
            }

            /** Registers this device for the logged-in user; throws when that fails. */
            async function subscribe() {
                await navigator.serviceWorker.register('/sw.js');
                const registration = await navigator.serviceWorker.ready;

                const subscription = await registration.pushManager.getSubscription()
                    || await registration.pushManager.subscribe({
                        userVisibleOnly: true,
                        applicationServerKey: urlBase64ToUint8Array(vapidPublicKey),
                    });

                const response = await fetch('/push-subscriptions', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrfToken(),
                    },
                    body: JSON.stringify(subscription.toJSON()),
                });

                if (!response.ok) {
                    throw new Error(`Saving the push subscription failed (${response.status}).`);
                }
            }

            /** Shows the device's current state, registering it first when permission is already given. */
            async function refresh() {
                let state = detectState();

                if (state === 'on') {
                    try {
                        await subscribe();
                    } catch (error) {
                        console.warn(error);
                        state = 'failed';
                    }
                }

                show(state);

                return state;
            }

            function openDialog() {
                if (!dialog.open) {
                    dialog.showModal();
                }
            }

            async function enable() {
                if (['blocked', 'install', 'inapp'].includes(detectState())) {
                    openDialog();

                    return;
                }

                // iPhone opens the box only straight from the press, so nothing may be awaited before this.
                await Notification.requestPermission();

                const state = await refresh();

                if (state === 'on') {
                    new window.FilamentNotification().title(successTitle).success().send();
                } else if (['blocked', 'failed'].includes(state)) {
                    openDialog();
                }
            }

            async function start() {
                const state = await refresh();

                // Pages without the bar (forced password change, email verification) are left alone.
                const isPromptPage = document.querySelector('[data-push-bar-element]') !== null;

                if (hasPopup && isPromptPage && !isSnoozed() && ['ask', 'blocked', 'install', 'inapp'].includes(state)) {
                    openDialog();
                }

                // Allowed or blocked from the browser's own settings while the page is open.
                if (isSupported && navigator.permissions) {
                    navigator.permissions.query({ name: 'notifications' })
                        .then((permission) => permission.addEventListener('change', refresh))
                        .catch(() => {});
                }
            }

            dialog.addEventListener('close', snooze);

            document.addEventListener('click', function (event) {
                const target = event.target instanceof Element ? event.target : null;

                if (target?.closest('[data-push-enable]')) {
                    enable();
                } else if (target?.closest('[data-push-close]')) {
                    dialog.close();
                } else if (target?.closest('[data-push-later]')) {
                    snooze();
                    show(root.dataset.pushState);
                }
            });

            if (document.readyState === 'complete') {
                start();
            } else {
                window.addEventListener('load', start);
            }
        })();
    </script>
@endonce
