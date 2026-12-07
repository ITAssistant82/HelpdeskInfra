<style>
    .manual-guide {
        --color-prasmul-50: #eef3f9; --color-prasmul-300: #8eaed6; --color-prasmul-400: #5b87c0; --color-prasmul-600: #0b4a8b; --color-prasmul-700: #003a70;
        --mg-surface: #fff; --mg-surface-soft: #f8fafc; --mg-text: #172b40; --mg-muted: #64748b; --mg-border: #e2e8f0;
        color: var(--mg-text); width: 100%; min-width: 0;
    }
    .dark .manual-guide { --mg-surface: #182330; --mg-surface-soft: #111b27; --mg-text: #e5edf6; --mg-muted: #a7b6c7; --mg-border: #334155; --color-prasmul-50: #1e344c; }
    .manual-guide *, .manual-guide *::before, .manual-guide *::after { box-sizing: border-box; }
    .manual-guide svg { width: 1.25rem; height: 1.25rem; flex: none; }
    .mg-hero { position: relative; display: flex; align-items: center; gap: 1.5rem; padding: 2.5rem; min-height: 13.5rem; border-radius: 1.25rem; background: var(--color-prasmul-700); color: white; box-shadow: 0 10px 25px -15px #003a7080; }
    .mg-hero-icon { flex: none; width: 4.75rem; height: 4.75rem; display: grid; place-items: center; border-radius: 1.1rem; border: 1px solid #ffffff30; background: #ffffff16; }
    .mg-hero-icon svg { width: 2.5rem; height: 2.5rem; }
    .mg-hero-copy { max-width: 53rem; padding-right: 1rem; }
    .mg-eyebrow { margin: 0 0 .65rem; font-size: .68rem; font-weight: 650; letter-spacing: .14em; text-transform: uppercase; color: #c3d6ed; }
    .mg-eyebrow span { margin: 0 .5rem; opacity: .6; }
    .mg-hero h1 { margin: 0; color: white; font-size: clamp(1.9rem, 3vw, 2.65rem); font-weight: 750; line-height: 1.2; letter-spacing: -.025em; }
    .mg-description { margin: .85rem 0 0; color: #dae6f3; font-size: .98rem; line-height: 1.75; }
    .mg-hero-label { position: absolute; right: 1.5rem; top: 1.25rem; display: flex; align-items: center; gap: .4rem; color: #c3d6ed; font-size: .6rem; font-weight: 650; letter-spacing: .12em; }
    .mg-hero-label svg { width: 1rem; height: 1rem; }
    .mg-navigation { margin: 1.5rem 0 2rem; display: flex; flex-wrap: wrap; align-items: center; gap: .8rem 1rem; padding-bottom: 1.2rem; border-bottom: 1px solid var(--mg-border); }
    .mg-tabs { display: flex; align-items: center; gap: .5rem; overflow-x: auto; max-width: 100%; padding: .2rem .1rem .4rem; }
    .mg-tab { display: inline-flex; flex: none; align-items: center; gap: .55rem; padding: .7rem 1rem; border: 1px solid var(--mg-border); border-radius: 2rem; background: var(--mg-surface); color: var(--mg-text); text-decoration: none; font-size: .82rem; font-weight: 550; transition: background .15s, border-color .15s; white-space: nowrap; }
    .mg-tab:hover { border-color: var(--color-prasmul-400); background: var(--color-prasmul-50); }
    .mg-tab-active, .mg-tab-active:hover { background: var(--color-prasmul-700); border-color: var(--color-prasmul-700); color: #fff; box-shadow: 0 3px 7px #003a7018; }
    .mg-tab svg { width: 1.05rem; height: 1.05rem; }
    .mg-articles-link { display: flex; align-items: center; gap: .4rem; margin-left: auto; color: var(--mg-muted); text-decoration: none; font-size: .77rem; font-weight: 550; }
    .mg-articles-link:hover { color: var(--color-prasmul-600); } .dark .mg-articles-link:hover { color: var(--color-prasmul-300); }
    .mg-articles-link svg { width: .95rem; height: .95rem; }
    .mg-layout { display: grid; grid-template-columns: 17.5rem minmax(0, 1fr); gap: 1.75rem; align-items: start; }
    .mg-sidebar { position: sticky; top: 5.25rem; }
    .mg-toc { background: var(--mg-surface); border: 1px solid var(--mg-border); border-radius: 1rem; padding: 1.35rem .8rem .85rem; box-shadow: 0 2px 3px #0f172a03; }
    .mg-toc-heading { display: flex; align-items: center; gap: .6rem; padding: 0 .65rem 1rem; color: var(--mg-muted); font-size: .67rem; font-weight: 750; letter-spacing: .09em; }
    .mg-toc-heading svg { width: 1.05rem; height: 1.05rem; }
    .mg-toc ol { margin: 0; padding: 0; list-style: none; display: flex; flex-direction: column; gap: .3rem; }
    .mg-toc a { display: flex; align-items: center; gap: .7rem; padding: .65rem; border-radius: .65rem; color: var(--mg-text); font-size: .8rem; line-height: 1.55; text-decoration: none; }
    .mg-toc a:hover, .mg-toc a.mg-toc-active { background: var(--color-prasmul-50); color: var(--color-prasmul-700); }
    .dark .mg-toc a:hover, .dark .mg-toc a.mg-toc-active { color: #d5e6fa; }
    .mg-toc-number { flex: none; display: grid; place-items: center; border-radius: 50%; width: 1.65rem; height: 1.65rem; background: var(--color-prasmul-50); color: var(--color-prasmul-600); font-size: .7rem; font-weight: 750; }
    .dark .mg-toc-number { color: #b7d4f5; } .mg-toc a.mg-toc-active .mg-toc-number { background: var(--color-prasmul-700); color: white; }
    .mg-toc a svg { width: .8rem; height: .8rem; margin-left: auto; opacity: .35; }
    .mg-toc-note { display: flex; align-items: flex-start; gap: .5rem; border-top: 1px solid var(--mg-border); margin: 1rem .65rem 0; padding-top: .85rem; color: var(--mg-muted); font-size: .68rem; line-height: 1.65; }
    .mg-toc-note svg { width: .95rem; height: .95rem; margin-top: .1rem; }
    .mg-help-card { display: flex; gap: .75rem; margin-top: 1rem; padding: 1.1rem; background: var(--color-prasmul-50); border: 1px solid var(--mg-border); border-radius: .85rem; color: var(--color-prasmul-700); }
    .dark .mg-help-card { color: #d5e6fa; } .mg-help-card svg { color: var(--color-prasmul-400); margin-top: .15rem; }
    .mg-help-card strong { font-size: .78rem; font-weight: 650; } .mg-help-card p { margin: .35rem 0 0; font-size: .73rem; line-height: 1.7; color: var(--mg-muted); }
    .mg-content { min-width: 0; display: flex; flex-direction: column; gap: 1.5rem; }
    .mg-intro { padding: 1.2rem 1.5rem; background: var(--color-prasmul-50); border-radius: .85rem; }
    .mg-section { border: 1px solid var(--mg-border); border-radius: 1rem; background: var(--mg-surface); overflow: hidden; scroll-margin-top: 5.5rem; box-shadow: 0 2px 4px #0f172a03; }
    .mg-section-header { display: flex; align-items: center; gap: 1rem; padding: 1.35rem 1.65rem; border-bottom: 1px solid var(--mg-border); }
    .mg-section-number { display: grid; place-items: center; flex: none; width: 2.8rem; height: 2.8rem; border: 1px solid #8eaed63d; border-radius: .8rem; background: var(--color-prasmul-50); color: var(--color-prasmul-700); font-size: 1.05rem; font-weight: 750; }
    .dark .mg-section-number { color: #c3dbf5; } .mg-section-header p { margin: 0 0 .2rem; color: var(--mg-muted); font-size: .58rem; font-weight: 700; letter-spacing: .12em; }
    .mg-section-header h2 { margin: 0; font-size: 1.08rem; font-weight: 700; line-height: 1.5; color: var(--mg-text); } .mg-section-body { padding: 1.5rem 1.65rem 1.65rem; }
    .mg-prose { color: var(--mg-text); font-size: .86rem; line-height: 1.9; overflow-wrap: anywhere; } .mg-prose > :first-child { margin-top: 0; } .mg-prose > :last-child { margin-bottom: 0; }
    .mg-prose p { margin: .8rem 0; } .mg-prose strong { font-weight: 650; } .mg-prose h3 { font-size: .95rem; font-weight: 700; margin: 1.65rem 0 .65rem; } .mg-prose h4 { font-size: .85rem; font-weight: 650; margin: 1.25rem 0 .4rem; }
    .mg-prose ol { list-style: none; counter-reset: guide-step; margin: .5rem 0 1.2rem; padding: 0; } .mg-prose ol > li { position: relative; counter-increment: guide-step; padding-left: 2.6rem; margin-bottom: .95rem; min-height: 1.75rem; }
    .mg-prose ol > li::before { content: counter(guide-step); position: absolute; left: 0; top: .1rem; display: grid; place-items: center; width: 1.65rem; height: 1.65rem; border-radius: 50%; background: var(--mg-surface-soft); color: var(--mg-muted); font-size: .74rem; font-weight: 650; }
    .mg-prose ul { list-style: disc; margin: .65rem 0 1rem; padding-left: 1.3rem; } .mg-prose ul > li { padding-left: .2rem; margin-bottom: .4rem; }
    .mg-prose blockquote { margin: 1.25rem 0; padding: .85rem 1.1rem; border: 1px solid #8eaed64d; border-left: 3px solid var(--color-prasmul-400); border-radius: .65rem; background: var(--color-prasmul-50); color: var(--color-prasmul-700); }
    .dark .mg-prose blockquote { color: #c9def6; } .mg-prose blockquote p { margin: 0; }
    .mg-prose a { color: var(--color-prasmul-600); text-decoration: underline; text-underline-offset: .2em; } .dark .mg-prose a { color: #a4c9f3; }
    .mg-prose code { font-size: .82em; border-radius: .3rem; padding: .15em .35em; background: var(--mg-surface-soft); } .mg-prose pre { overflow-x: auto; padding: 1rem; background: var(--mg-surface-soft); border-radius: .5rem; }
    .mg-prose table { display: block; max-width: 100%; overflow-x: auto; border-collapse: collapse; margin: 1rem 0; font-size: .78rem; } .mg-prose th, .mg-prose td { padding: .65rem .8rem; border: 1px solid var(--mg-border); text-align: left; vertical-align: top; } .mg-prose th { background: var(--mg-surface-soft); font-weight: 650; }
    .mg-prose img { display: block; width: 100%; height: auto; border: 1px solid var(--mg-border); border-radius: 0 0 .6rem .6rem; cursor: zoom-in; }
    .mg-prose p:has(> img) { position: relative; margin: 1.5rem 0; padding-top: 1.65rem; border-radius: .65rem; border: 1px solid var(--mg-border); box-shadow: 0 4px 14px #0f172a08; background: var(--mg-surface-soft); }
    .mg-prose p:has(> img)::before { content: '●  ●  ●'; position: absolute; top: .1rem; left: .65rem; color: #94a3b8; font-size: .65rem; letter-spacing: .15rem; }
    .mg-prose p:has(> img)::after { content: 'Klik gambar untuk memperbesar'; position: absolute; top: .15rem; right: .65rem; color: var(--mg-muted); font-size: .56rem; }
    .mg-end-note { display: flex; align-items: center; gap: .7rem; padding: .2rem .1rem 1rem; color: var(--mg-muted); font-size: .72rem; line-height: 1.65; } .mg-end-note > svg { color: var(--color-prasmul-400); }
    .mg-end-note a { display: flex; align-items: center; gap: .3rem; flex: none; margin-left: auto; color: var(--mg-text); text-decoration: none; font-weight: 600; } .mg-end-note a svg { width: .9rem; height: .9rem; }
    .mg-lightbox { inset: 0; margin: auto; width: min(94vw, 100rem); max-height: 94vh; padding: 0; border: 1px solid var(--mg-border); border-radius: .8rem; background: var(--mg-surface); color: var(--mg-text); box-shadow: 0 24px 80px #0005; }
    .mg-lightbox::backdrop { background: #07172bd9; } .mg-lightbox-panel { padding: 0 1rem .75rem; } .mg-lightbox-toolbar { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: .8rem 0; }
    .mg-lightbox-toolbar p { margin: 0; font-size: .8rem; font-weight: 600; } .mg-lightbox-toolbar button { display: grid; place-items: center; padding: .4rem; border: 1px solid var(--mg-border); border-radius: .5rem; background: var(--mg-surface-soft); color: var(--mg-text); cursor: pointer; }
    .mg-lightbox img { display: block; width: 100%; height: auto; border-radius: .35rem; } .mg-lightbox-hint { margin: .6rem 0 0; text-align: center; font-size: .65rem; color: var(--mg-muted); }
    .manual-guide a:focus-visible, .manual-guide button:focus-visible, .manual-guide img:focus-visible { outline: 3px solid var(--color-prasmul-400); outline-offset: 3px; }
    @media (min-width: 1500px) { .mg-layout { grid-template-columns: 19rem minmax(0, 1fr); gap: 2rem; } .mg-section-body { padding: 1.75rem 2rem; } }
    @media (max-width: 1100px) { .mg-layout { grid-template-columns: 14.5rem minmax(0, 1fr); gap: 1rem; } .mg-hero { padding: 2rem; } .mg-toc a { font-size: .75rem; gap: .5rem; } .mg-section-header, .mg-section-body { padding: 1.2rem; } }
    @media (max-width: 760px) { .mg-hero { padding: 2.5rem 1.25rem 1.5rem; align-items: flex-start; gap: 1rem; min-height: 0; border-radius: 1rem; } .mg-hero-icon { width: 3rem; height: 3rem; border-radius: .75rem; } .mg-hero-icon svg { width: 1.6rem; height: 1.6rem; } .mg-hero-copy { padding: 0; } .mg-hero h1 { font-size: 1.65rem; } .mg-description { font-size: .8rem; line-height: 1.75; } .mg-eyebrow { font-size: .55rem; letter-spacing: .08em; } .mg-hero-label { top: .65rem; right: 1rem; font-size: .5rem; } .mg-layout { grid-template-columns: minmax(0, 1fr); gap: 1.25rem; } .mg-sidebar { position: static; } .mg-toc { padding: 1rem .65rem .65rem; } .mg-toc ol { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .2rem; } .mg-toc a { align-items: flex-start; font-size: .75rem; padding: .5rem; } .mg-toc a svg { display: none; } .mg-toc-note, .mg-help-card { display: none; } .mg-navigation { margin: 1rem 0 1.25rem; gap: .65rem; padding-bottom: .8rem; } .mg-tab { font-size: .75rem; padding: .6rem .8rem; } .mg-articles-link { margin-left: .1rem; font-size: .7rem; } .mg-section-header { gap: .75rem; } .mg-section-header h2 { font-size: 1rem; } .mg-section-number { width: 2.4rem; height: 2.4rem; border-radius: .65rem; } .mg-section-body { padding: 1rem; } .mg-prose { font-size: .8rem; } .mg-prose ol > li { padding-left: 2.2rem; } .mg-end-note { flex-wrap: wrap; } .mg-end-note span { flex: 1; min-width: 12rem; } }
    @media (max-width: 400px) { .mg-hero-icon { display: none; } .mg-toc ol { grid-template-columns: minmax(0, 1fr); } }
    @media (prefers-reduced-motion: reduce) { .manual-guide * { scroll-behavior: auto !important; transition: none !important; } }
    @media print { .mg-navigation, .mg-sidebar, .mg-lightbox, .mg-end-note { display: none; } .mg-layout { display: block; } .mg-hero { min-height: 0; padding: 1rem; color: #000; background: #eef3f9; box-shadow: none; } .mg-hero h1, .mg-description, .mg-eyebrow { color: #000; } .mg-section { break-inside: avoid; margin-top: 1rem; box-shadow: none; } }
</style>
