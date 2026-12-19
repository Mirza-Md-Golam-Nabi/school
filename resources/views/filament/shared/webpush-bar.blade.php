{{--
    The reminder above every page while push notifications are off on this
    device. Hidden until webpush-subscribe sets `data-push-bar="on"` on <html>.

    Expects: $hasPopup - with the popup the bar cannot be put off.
--}}
<div class="push-bar" role="status" data-push-bar-element>
    <svg class="push-bar__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14.86 17.08a24 24 0 0 0 5.45-1.31A9 9 0 0 1 18 9.75V9A6 6 0 1 0 6 9v.75a9 9 0 0 1-2.31 6.02 24 24 0 0 0 5.45 1.31m5.72 0a24 24 0 0 1-5.72 0m5.72 0a3 3 0 1 1-5.72 0"/></svg>
    <p class="push-bar__text">{{ __('Notifications are off on this device - you may miss school news.') }}</p>
    <div class="push-bar__actions">
        <button type="button" class="push-btn push-btn--primary" data-push-enable>{{ __('Turn on') }}</button>
        @unless ($hasPopup)
            <button type="button" class="push-btn" data-push-later>{{ __('Later') }}</button>
        @endunless
    </div>
</div>
