<x-filament-panels::page>
    <style>
        .ug-layout { display: grid; gap: 1.25rem; }
        @media (min-width: 1024px) { .ug-layout { grid-template-columns: 16rem minmax(0, 1fr); align-items: start; } .ug-nav { position: sticky; top: 5rem; } }
        .ug-nav { display: flex; flex-direction: column; gap: .15rem; padding: .75rem; border-radius: .9rem; background: #fff; box-shadow: 0 0 0 1px rgb(15 23 42 / .06); }
        .dark .ug-nav { background: rgb(24 24 27); box-shadow: 0 0 0 1px rgb(255 255 255 / .08); }
        .ug-nav a { padding: .4rem .6rem; border-radius: .5rem; font-size: .82rem; line-height: 1.4; color: inherit; }
        .ug-nav a:hover { background: rgb(15 23 42 / .04); }
        .dark .ug-nav a:hover { background: rgb(255 255 255 / .05); }
        .ug-nav a.is-current { font-weight: 600; color: var(--primary-700); background: color-mix(in oklab, var(--primary-500) 12%, transparent); }
        .dark .ug-nav a.is-current { color: var(--primary-300); }
        .ug-prose { min-width: 0; padding: 1.25rem 1.5rem; border-radius: .9rem; background: #fff; box-shadow: 0 0 0 1px rgb(15 23 42 / .06); font-size: .92rem; line-height: 1.8; }
        .dark .ug-prose { background: rgb(24 24 27); box-shadow: 0 0 0 1px rgb(255 255 255 / .08); }
        .ug-prose h1 { font-size: 1.5rem; font-weight: 700; margin: 0 0 1rem; }
        .ug-prose h2 { font-size: 1.2rem; font-weight: 700; margin: 2rem 0 .75rem; padding-top: .5rem; border-top: 1px solid rgb(226 232 240); }
        .dark .ug-prose h2 { border-color: rgb(255 255 255 / .08); }
        .ug-prose h3 { font-size: 1.02rem; font-weight: 700; margin: 1.5rem 0 .5rem; }
        .ug-prose h4 { font-weight: 600; margin: 1.2rem 0 .4rem; }
        .ug-prose h1, .ug-prose h2, .ug-prose h3, .ug-prose h4 { scroll-margin-top: 5rem; }
        .ug-prose :target { background: color-mix(in oklab, var(--primary-500) 15%, transparent); border-radius: .4rem; }
        .ug-prose p { margin: .6rem 0; }
        .ug-prose ul, .ug-prose ol { margin: .5rem 0 .75rem; padding-inline-start: 1.4rem; }
        .ug-prose ul { list-style: disc; }
        .ug-prose ol { list-style: decimal; }
        .ug-prose li { margin: .2rem 0; }
        .ug-prose a { color: var(--primary-600); text-decoration: underline; text-underline-offset: 2px; }
        .dark .ug-prose a { color: var(--primary-400); }
        .ug-prose code { font-size: .85em; padding: .05rem .3rem; border-radius: .3rem; background: rgb(15 23 42 / .06); }
        .dark .ug-prose code { background: rgb(255 255 255 / .08); }
        .ug-prose pre { overflow-x: auto; padding: .75rem 1rem; border-radius: .6rem; background: rgb(15 23 42 / .05); }
        .ug-prose table { display: block; overflow-x: auto; border-collapse: collapse; margin: .75rem 0; font-size: .85rem; }
        .ug-prose th, .ug-prose td { padding: .4rem .65rem; border: 1px solid rgb(226 232 240); vertical-align: top; }
        .dark .ug-prose th, .dark .ug-prose td { border-color: rgb(255 255 255 / .1); }
        .ug-prose th { font-weight: 600; background: rgb(15 23 42 / .03); }
        .ug-prose hr { margin: 1.5rem 0; border-color: rgb(226 232 240); }
        .ug-prose blockquote { margin: .75rem 0; padding: .25rem 1rem; border-inline-start: 3px solid var(--primary-400); opacity: .9; }
    </style>

    <div class="ug-layout">
        <nav class="ug-nav" aria-label="নির্দেশিকার অধ্যায়">
            @foreach ($this->chapters() as $name => $chapter)
                <a href="{{ static::urlFor($name) }}" @class(['is-current' => $name === $file])>{{ $chapter }}</a>
            @endforeach
        </nav>

        <article class="ug-prose">
            {!! $this->contentHtml() !!}
        </article>
    </div>
</x-filament-panels::page>
