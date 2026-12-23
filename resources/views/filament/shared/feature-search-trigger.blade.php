<button
    type="button"
    class="fs-trigger"
    x-data
    x-on:click="window.dispatchEvent(new CustomEvent('feature-search-open'))"
    title="মেনু বা ফিচার খুঁজুন (Ctrl + K)"
    aria-label="মেনু বা ফিচার খুঁজুন"
>
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
    <span class="fs-trigger__label">মেনু খুঁজুন</span>
    <kbd class="fs-trigger__kbd">Ctrl K</kbd>
</button>
