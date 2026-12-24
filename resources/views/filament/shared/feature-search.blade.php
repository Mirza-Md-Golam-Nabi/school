<style>
    [x-cloak].fs-root, .fs-root [x-cloak] { display: none !important; }

    .fs-trigger {
        display: inline-flex; align-items: center; gap: .45rem; height: 2.25rem; padding: 0 .6rem; margin-inline-end: .5rem;
        border-radius: .65rem; font-size: .8rem; white-space: nowrap; cursor: pointer;
        color: rgb(100 116 139); background: rgb(248 250 252); border: 1px solid rgb(226 232 240);
        transition: border-color .2s, background-color .2s;
    }
    .fs-trigger:hover { border-color: var(--primary-400); background: #fff; }
    .dark .fs-trigger { color: rgb(161 161 170); background: rgb(255 255 255 / .04); border-color: rgb(255 255 255 / .1); }
    .dark .fs-trigger:hover { border-color: var(--primary-500); }
    .fs-trigger svg { width: 1.05rem; height: 1.05rem; flex: none; }
    .fs-trigger__label, .fs-trigger__kbd { display: none; }
    .fs-trigger__kbd { font-family: inherit; font-size: .68rem; padding: .05rem .35rem; border-radius: .35rem; border: 1px solid rgb(203 213 225); }
    .dark .fs-trigger__kbd { border-color: rgb(255 255 255 / .15); }
    @media (min-width: 768px) { .fs-trigger { min-width: 13rem; } .fs-trigger__label { display: inline; flex: 1; text-align: start; } .fs-trigger__kbd { display: inline; } }

    .fs-overlay { position: fixed; inset: 0; z-index: 60; display: flex; justify-content: center; align-items: flex-start; padding: 8vh .75rem 1rem; background: rgb(15 23 42 / .5); backdrop-filter: blur(2px); }
    .fs-panel {
        width: 100%; max-width: 40rem; max-height: 80vh; display: flex; flex-direction: column; overflow: hidden;
        border-radius: 1rem; background: #fff; color: rgb(15 23 42);
        box-shadow: 0 30px 60px -20px rgb(15 23 42 / .45), 0 0 0 1px rgb(15 23 42 / .06);
    }
    .dark .fs-panel { background: rgb(24 24 27); color: rgb(241 245 249); box-shadow: 0 30px 60px -20px rgb(0 0 0 / .7), 0 0 0 1px rgb(255 255 255 / .08); }
    .fs-input-row { display: flex; align-items: center; gap: .6rem; padding: .85rem 1rem; border-bottom: 1px solid rgb(226 232 240); }
    .dark .fs-input-row { border-color: rgb(255 255 255 / .08); }
    .fs-input-row svg { width: 1.25rem; height: 1.25rem; flex: none; color: rgb(148 163 184); }
    .fs-spinner { flex: none; width: 1.15rem; height: 1.15rem; margin: .05rem; border-radius: 999px; border: 2px solid color-mix(in oklab, var(--primary-500) 22%, transparent); border-top-color: var(--primary-500); animation: fs-spin .7s linear infinite; }
    @keyframes fs-spin { to { transform: rotate(360deg); } }
    @media (prefers-reduced-motion: reduce) { .fs-spinner { animation-duration: 1.6s; } }
    .fs-sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
    .fs-input { flex: 1; min-width: 0; border: 0; outline: 0; background: transparent; font-size: 1rem; color: inherit; box-shadow: none !important; padding: 0; }
    .fs-input::placeholder { color: rgb(148 163 184); }
    .fs-esc { font-size: .68rem; padding: .1rem .4rem; border-radius: .35rem; border: 1px solid rgb(203 213 225); color: rgb(100 116 139); cursor: pointer; background: transparent; }
    .dark .fs-esc { border-color: rgb(255 255 255 / .15); color: rgb(161 161 170); }
    .fs-body { overflow-y: auto; padding: .4rem 0 .6rem; }
    .fs-group { padding: .55rem 1rem .25rem; font-size: .7rem; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: rgb(100 116 139); }
    .fs-item { display: flex; gap: .7rem; align-items: flex-start; margin: 0 .5rem; padding: .55rem .6rem; border-radius: .6rem; cursor: pointer; text-decoration: none; color: inherit; }
    .fs-item.is-active { background: color-mix(in oklab, var(--primary-500) 13%, transparent); }
    .fs-item__icon { flex: none; display: grid; place-items: center; width: 2rem; height: 2rem; border-radius: .55rem; color: var(--primary-600); background: color-mix(in oklab, var(--primary-500) 12%, transparent); }
    .dark .fs-item__icon { color: var(--primary-400); }
    .fs-item__icon svg { width: 1rem; height: 1rem; }
    .fs-item__body { min-width: 0; flex: 1; }
    .fs-item__title { font-size: .9rem; font-weight: 600; }
    .fs-item__crumb { font-size: .72rem; color: rgb(100 116 139); margin-top: .05rem; }
    .dark .fs-item__crumb { color: rgb(161 161 170); }
    .fs-item__desc { font-size: .78rem; margin-top: .15rem; opacity: .8; }
    .fs-item__enter { align-self: center; font-size: .7rem; color: rgb(148 163 184); visibility: hidden; white-space: nowrap; }
    .fs-steps { margin: .1rem .5rem .5rem 3.2rem; padding: .7rem .85rem; border-radius: .6rem; font-size: .8rem; line-height: 1.65; background: rgb(248 250 252); border: 1px solid rgb(226 232 240); }
    .dark .fs-steps { background: rgb(255 255 255 / .03); border-color: rgb(255 255 255 / .08); }
    .fs-steps__menu { margin-bottom: .45rem; font-weight: 600; }
    .fs-steps ol { margin: 0; padding-inline-start: 1.1rem; list-style: decimal; }
    .fs-steps li { margin: .2rem 0; }
    .fs-steps__actions { display: flex; flex-wrap: wrap; gap: .45rem; margin-top: .65rem; }
    .fs-btn { display: inline-flex; align-items: center; gap: .3rem; padding: .3rem .75rem; border-radius: .5rem; font-size: .75rem; font-weight: 600; cursor: pointer; text-decoration: none; }
    .fs-btn--primary { color: #fff; background: var(--primary-600); }
    .fs-btn--primary:hover { background: var(--primary-500); }
    .fs-btn--ghost { color: inherit; border: 1px solid rgb(203 213 225); }
    .dark .fs-btn--ghost { border-color: rgb(255 255 255 / .15); }
    .fs-item.is-active .fs-item__enter { visibility: visible; }
    .fs-empty { padding: 1.4rem 1.2rem; font-size: .85rem; color: rgb(100 116 139); line-height: 1.7; }
    .dark .fs-empty { color: rgb(161 161 170); }
    .fs-chips { display: flex; flex-wrap: wrap; gap: .4rem; margin-top: .6rem; }
    .fs-chip { font-size: .75rem; padding: .25rem .65rem; border-radius: 999px; cursor: pointer; border: 1px solid rgb(226 232 240); background: transparent; color: inherit; }
    .fs-chip:hover { border-color: var(--primary-400); }
    .dark .fs-chip { border-color: rgb(255 255 255 / .12); }
    .fs-footer { display: flex; gap: 1rem; padding: .5rem 1rem; font-size: .7rem; color: rgb(148 163 184); border-top: 1px solid rgb(226 232 240); }
    .dark .fs-footer { border-color: rgb(255 255 255 / .08); }
    @media (max-width: 640px) { .fs-footer { display: none; } }

    .fs-highlight { outline: 3px solid var(--primary-500) !important; outline-offset: 4px; border-radius: .75rem; animation: fs-pulse 1.1s ease-in-out 3; }
    @keyframes fs-pulse { 50% { outline-color: color-mix(in oklab, var(--primary-500) 25%, transparent); } }
</style>

<script>
    /**
     * Scrolls to the section heading, tab or button labelled `target` on this
     * page, opens it if it is a folded section or a tab, and highlights it.
     * Livewire may still be drawing the page, so it looks again for a while.
     */
    window.featureSearchHighlight = function (target) {
        const wanted = target.trim().toLowerCase();
        const textOf = (el) => (el.textContent || '').replace(/\s+/g, ' ').trim().toLowerCase();

        const find = () => {
            const candidates = [
                ...document.querySelectorAll('.fi-section-header-heading'),
                ...document.querySelectorAll('.fi-tabs-item-label'),
                ...document.querySelectorAll('.fi-btn, .fi-link, .fi-dropdown-list-item'),
            ];

            return candidates.find((el) => textOf(el) === wanted)
                ?? candidates.find((el) => textOf(el).startsWith(wanted));
        };

        const reveal = (el) => {
            let box = el;
            const tab = el.closest('.fi-tabs-item');
            const section = el.closest('.fi-section');

            if (tab) {
                tab.click();
                box = tab;
            } else if (section) {
                section.dispatchEvent(new CustomEvent('expand'));
                box = section;
            } else {
                box = el.closest('.fi-btn, .fi-link, .fi-dropdown-list-item') ?? el;
            }

            box.scrollIntoView({ behavior: 'smooth', block: box === section ? 'start' : 'center' });
            box.classList.add('fs-highlight');
            setTimeout(() => box.classList.remove('fs-highlight'), 3600);
        };

        let tries = 0;
        const look = () => {
            const el = find();

            if (el) {
                reveal(el);
            } else if (++tries < 40) {
                setTimeout(look, 150);
            }
        };

        look();
    };

    (function () {
        const parameter = @js(\App\Support\FeatureSearch\FeatureSearchCatalog::TARGET_PARAMETER);
        const url = new URL(window.location.href);
        const target = url.searchParams.get(parameter);

        if (! target) {
            return;
        }

        url.searchParams.delete(parameter);
        window.history.replaceState(window.history.state, '', url.toString());

        const start = () => window.featureSearchHighlight(target);
        document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', start) : start();
    })();

    window.featureSearch = function (config) {
        const RECENT_KEY = 'feature-search-recent';

        return {
            open: false,
            query: '',
            results: [],
            active: 0,
            loading: false,
            pending: false,
            requestId: 0,
            searched: false,
            recent: [],
            examples: ['আইডি কার্ড', 'exam mark', 'মার্কশিট', 'ফি কিভাবে নিব', 'রেজাল্ট প্রকাশ', 'ভর্তি'],
            timer: null,
            missTimer: null,
            expanded: null,
            controller: null,

            init() {
                try { this.recent = JSON.parse(localStorage.getItem(RECENT_KEY) || '[]'); } catch (e) { this.recent = []; }
            },

            onGlobalKey(event) {
                const typing = ['INPUT', 'TEXTAREA', 'SELECT'].includes(event.target.tagName) || event.target.isContentEditable;

                if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
                    event.preventDefault();
                    this.open ? this.close() : this.show();
                } else if (event.key === '/' && ! typing && ! this.open) {
                    event.preventDefault();
                    this.show();
                }
            },

            show() {
                this.open = true;
                this.$nextTick(() => this.$refs.input.focus());
            },

            close() {
                this.open = false;
                this.expanded = null;
            },

            get list() {
                return this.query.trim() === '' ? this.recent : this.results;
            },

            get groups() {
                const groups = [];

                this.list.forEach((item, index) => {
                    let group = groups.find((g) => g.label === item.group);

                    if (! group) {
                        group = { label: item.group, items: [] };
                        groups.push(group);
                    }

                    group.items.push({ ...item, index });
                });

                return groups;
            },

            onInput() {
                clearTimeout(this.timer);
                clearTimeout(this.missTimer);
                this.active = 0;
                this.expanded = null;

                if (this.query.trim() === '') {
                    this.controller?.abort();
                    this.results = [];
                    this.searched = false;
                    this.pending = false;

                    return;
                }

                this.pending = true;
                this.timer = setTimeout(() => this.fetchResults(), 180);
            },

            async fetchResults() {
                this.controller?.abort();
                this.controller = new AbortController();
                this.loading = true;
                const requestId = ++this.requestId;

                try {
                    const url = new URL(config.url, window.location.origin);
                    url.searchParams.set('q', this.query.trim());

                    const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: this.controller.signal });
                    const data = await response.json();

                    this.results = data.results ?? [];
                    this.active = 0;
                    this.searched = true;

                    if (this.results.length === 0) {
                        this.missTimer = setTimeout(() => this.logMiss(), 1500);
                    }
                } catch (e) {
                    if (e.name !== 'AbortError') {
                        this.results = [];
                        this.searched = true;
                    }
                } finally {
                    if (requestId === this.requestId) {
                        this.loading = false;
                        this.pending = false;
                    }
                }
            },

            /**
             * Tells the server a search found nothing, once the admin has
             * stopped typing, so the missing words can be added.
             */
            logMiss() {
                const text = this.query.trim();

                if (text.length < 2 || this.results.length > 0) {
                    return;
                }

                fetch(config.missUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': config.csrf },
                    body: JSON.stringify({ q: text }),
                }).catch(() => {});
            },

            move(step) {
                const count = this.list.length;

                if (count === 0) {
                    return;
                }

                this.active = (this.active + step + count) % count;
                this.$nextTick(() => this.$refs.body.querySelector('.fs-item.is-active')?.scrollIntoView({ block: 'nearest' }));
            },

            choose(item, newTab = false) {
                if (! item) {
                    return;
                }

                if (item.kind === 'how-to' && ! newTab && this.expanded !== item.id) {
                    this.expanded = item.id;
                    this.$nextTick(() => this.$refs.body.querySelector('.fs-steps')?.scrollIntoView({ block: 'nearest' }));

                    return;
                }

                this.remember(item);

                if (newTab) {
                    window.open(item.kind === 'how-to' ? item.guideUrl : item.url, '_blank');

                    return;
                }

                this.close();

                const destination = new URL(item.url, window.location.origin);

                if (item.target && destination.pathname === window.location.pathname) {
                    window.featureSearchHighlight(item.target);

                    return;
                }

                window.location.href = item.url;
            },

            go(url, newTab = false) {
                if (newTab) {
                    window.open(url, '_blank');

                    return;
                }

                this.close();
                window.location.href = url;
            },

            remember(item) {
                const { index, ...plain } = item;
                this.recent = [plain, ...this.recent.filter((r) => r.id !== plain.id)].slice(0, 6);

                try { localStorage.setItem(RECENT_KEY, JSON.stringify(this.recent)); } catch (e) {}
            },

            useExample(text) {
                this.query = text;
                this.onInput();
                this.$refs.input.focus();
            },
        };
    };
</script>

<div
    class="fs-root"
    x-data="featureSearch({ url: @js($searchUrl), missUrl: @js($missUrl), csrf: @js(csrf_token()) })"
    x-on:keydown.window="onGlobalKey($event)"
    x-on:feature-search-open.window="show()"
>
    <div
        class="fs-overlay"
        x-show="open"
        x-cloak
        x-transition.opacity.duration.150ms
        x-on:click.self="close()"
        x-on:keydown.escape.prevent.stop="close()"
    >
        <div class="fs-panel" role="dialog" aria-modal="true" aria-label="মেনু বা ফিচার খুঁজুন">
            <div class="fs-input-row">
                <svg x-show="! pending" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                <span class="fs-spinner" x-show="pending" x-cloak aria-hidden="true"></span>
                <span class="fs-sr-only" role="status" aria-live="polite" x-text="pending ? 'খোঁজা হচ্ছে…' : ''"></span>
                <input
                    x-ref="input"
                    x-model="query"
                    x-on:input="onInput()"
                    x-on:keydown.arrow-down.prevent="move(1)"
                    x-on:keydown.arrow-up.prevent="move(-1)"
                    x-on:keydown.enter.prevent="choose(list[active], $event.ctrlKey || $event.metaKey)"
                    type="text"
                    class="fs-input"
                    placeholder="কী খুঁজছেন? যেমন: আইডি কার্ড, exam mark, শিক্ষার্থীর নাম বা ID"
                    autocomplete="off"
                    spellcheck="false"
                    maxlength="100"
                >
                <button type="button" class="fs-esc" x-on:click="close()">Esc</button>
            </div>

            <div class="fs-body" x-ref="body">
                <template x-for="group in groups" :key="group.label">
                    <div>
                        <div class="fs-group" x-text="query.trim() === '' ? 'সাম্প্রতিক' : group.label"></div>
                        <template x-for="item in group.items" :key="item.id">
                            <div>
                            <a
                                class="fs-item"
                                :class="{ 'is-active': item.index === active }"
                                :href="item.url"
                                x-on:mouseenter="active = item.index"
                                x-on:click.prevent="choose(item, $event.ctrlKey || $event.metaKey)"
                            >
                                <span class="fs-item__icon" aria-hidden="true">
                                    <svg x-show="item.kind === 'menu'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h16M4 12h16M4 18h10"/></svg>
                                    <svg x-show="item.kind === 'place'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="3"/></svg>
                                    <svg x-show="item.kind === 'how-to'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v15H6.5A2.5 2.5 0 0 0 4 20.5z"/><path d="M4 20.5A2.5 2.5 0 0 0 6.5 23H20v-5"/></svg>
                                    <svg x-show="item.kind === 'student'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
                                </span>
                                <span class="fs-item__body">
                                    <span class="fs-item__title" x-text="item.title"></span>
                                    <span class="fs-item__crumb" x-text="item.breadcrumb" style="display: block"></span>
                                    <span class="fs-item__desc" x-show="item.description" x-text="item.description" style="display: block"></span>
                                </span>
                                <span class="fs-item__enter" x-text="item.kind === 'how-to' && expanded !== item.id ? 'ধাপ দেখুন ↵' : 'Enter ↵'"></span>
                            </a>
                            <div class="fs-steps" x-show="expanded === item.id" x-cloak>
                                <div class="fs-steps__menu" x-show="item.menuPath">
                                    মেনু: <span x-text="item.menuPath"></span>
                                </div>
                                <ol x-show="item.steps && item.steps.length">
                                    <template x-for="(step, stepIndex) in (item.steps || [])" :key="stepIndex">
                                        <li x-text="step"></li>
                                    </template>
                                </ol>
                                <div class="fs-steps__actions">
                                    <a class="fs-btn fs-btn--primary" :href="item.url" x-show="item.url !== item.guideUrl" x-on:click.prevent="remember(item); go(item.url, $event.ctrlKey || $event.metaKey)">ওখানে যান →</a>
                                    <a class="fs-btn fs-btn--ghost" :href="item.guideUrl" target="_blank" x-on:click="remember(item)">পুরো নির্দেশিকা পড়ুন ↗</a>
                                </div>
                            </div>
                            </div>
                        </template>
                    </div>
                </template>

                <div class="fs-empty" x-show="query.trim() === '' && recent.length === 0">
                    মেনুর নাম বা কাজের কথা লিখুন - বাংলা বা ইংরেজি দুটোই চলবে।
                    <div class="fs-chips">
                        <template x-for="example in examples" :key="example">
                            <button type="button" class="fs-chip" x-text="example" x-on:click="useExample(example)"></button>
                        </template>
                    </div>
                </div>

                <div class="fs-empty" x-show="query.trim() !== '' && searched && ! pending && results.length === 0">
                    "<span x-text="query"></span>" দিয়ে কিছু পাওয়া যায়নি। অন্য শব্দে চেষ্টা করুন - যেমন বাংলার বদলে ইংরেজি।
                </div>
            </div>

            <div class="fs-footer">
                <span>↑ ↓ বাছাই</span>
                <span>Enter খুলুন / ধাপ দেখুন</span>
                <span>Ctrl + Enter নতুন ট্যাবে</span>
                <span>Esc বন্ধ</span>
            </div>
        </div>
    </div>
</div>
