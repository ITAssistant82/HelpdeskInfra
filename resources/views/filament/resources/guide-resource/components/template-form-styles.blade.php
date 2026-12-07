@once
<style>
    .ft-card, .ft-detail { --ft-blue: #003a70; --ft-soft: #eef3f9; --ft-surface: #fff; --ft-border: #e2e8f0; --ft-text: #172b40; --ft-muted: #64748b; color: var(--ft-text); }
    .dark .ft-card, .dark .ft-detail { --ft-blue: #a5caf6; --ft-soft: #1e344c; --ft-surface: #182330; --ft-border: #334155; --ft-text: #e5edf6; --ft-muted: #a7b6c7; }
    .ft-card *, .ft-detail * { box-sizing: border-box; }
    .ft-card svg, .ft-detail svg { width: 1.15rem; height: 1.15rem; flex: none; }
    .ft-card { min-width: 0; height: 100%; padding: 1.3rem; border: 1px solid var(--ft-border); border-radius: 1rem; background: var(--ft-surface); display: flex; flex-direction: column; gap: 1rem; }
    .ft-card-top { display: flex; align-items: center; flex-wrap: wrap; gap: .6rem; }
    .ft-card-icon { display: inline-grid; place-items: center; width: 2.5rem; height: 2.5rem; flex: none; border-radius: .7rem; color: var(--ft-blue); background: var(--ft-soft); }
    .ft-card-icon svg { width: 1.35rem; height: 1.35rem; }
    .ft-category { display: inline-block; max-width: 100%; color: var(--ft-blue); background: var(--ft-soft); padding: .3rem .6rem; border-radius: .4rem; font-size: .7rem; font-weight: 600; line-height: 1.5; }
    .ft-draft { display: inline-block; padding: .25rem .5rem; border-radius: .35rem; color: #9a3412; background: #fff7ed; font-size: .68rem; font-weight: 600; }
    .dark .ft-draft { background: #472817; color: #fdba74; }
    .ft-card-title { margin: 0; font-size: 1.05rem; line-height: 1.5; font-weight: 700; overflow-wrap: anywhere; }
    .ft-card-title a { color: inherit; text-decoration: none; } .ft-card-title a:hover { color: var(--ft-blue); }
    .ft-card-description { margin: -.4rem 0 0; color: var(--ft-muted); font-size: .8rem; line-height: 1.75; overflow-wrap: anywhere; }
    .ft-file-links { margin-top: auto; display: flex; flex-direction: column; gap: .5rem; min-width: 0; }
    .ft-file-link { display: flex; align-items: center; gap: .65rem; padding: .7rem; min-width: 0; border: 1px solid var(--ft-border); border-radius: .65rem; color: var(--ft-text); text-decoration: none; }
    .ft-file-link:hover { background: var(--ft-soft); border-color: #8eaed6; } .ft-file-link > svg { margin-left: auto; color: var(--ft-blue); }
    .ft-format { flex: none; display: inline-grid; place-items: center; padding: .45rem .35rem; min-width: 2.8rem; border-radius: .4rem; background: var(--ft-soft); color: var(--ft-blue); font-size: .65rem; font-weight: 750; }
    .ft-format-pdf { color: #b91c1c; background: #fef2f2; } .ft-format-docx { color: #1d4ed8; background: #eff6ff; } .ft-format-xlsx { color: #047857; background: #ecfdf5; }
    .dark .ft-format-pdf { color: #fca5a5; background: #45252c; } .dark .ft-format-docx { color: #93c5fd; background: #203351; } .dark .ft-format-xlsx { color: #6ee7b7; background: #173a34; }
    .ft-file-copy { display: flex; flex-direction: column; min-width: 0; gap: .2rem; } .ft-file-name { font-size: .76rem; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; } .ft-file-size { color: var(--ft-muted); font-size: .66rem; }
    .ft-card-meta { display: flex; flex-wrap: wrap; justify-content: space-between; gap: .4rem; padding-top: .8rem; border-top: 1px solid var(--ft-border); color: var(--ft-muted); font-size: .66rem; }
    .ft-empty { display: flex; align-items: flex-start; gap: .5rem; margin: 0; padding: 1rem; border-radius: .6rem; background: var(--ft-soft); color: var(--ft-muted); font-size: .8rem; line-height: 1.75; } .ft-empty svg { margin-top: .15rem; }
    .ft-detail { max-width: 65rem; width: 100%; display: flex; flex-direction: column; gap: 1.5rem; }
    .ft-overview, .ft-download-panel { border: 1px solid var(--ft-border); border-radius: 1rem; background: var(--ft-surface); overflow: hidden; } .ft-overview { padding: 1.75rem; }
    .ft-overview-top { display: flex; align-items: center; gap: .6rem; margin-bottom: 1rem; }
    .ft-overview h2, .ft-download-panel h2 { margin: 0; font-size: 1rem; font-weight: 700; line-height: 1.5; }
    .ft-instructions { margin: 1rem 0 0; font-size: .88rem; line-height: 1.85; overflow-wrap: anywhere; } .ft-instructions p { margin: .6rem 0; } .ft-instructions ul, .ft-instructions ol { margin: .6rem 0; padding-left: 1.4rem; } .ft-instructions ul { list-style: disc; } .ft-instructions ol { list-style: decimal; }
    .ft-instructions h2, .ft-instructions h3 { margin: 1rem 0 .5rem; font-size: 1rem; font-weight: 700; } .ft-instructions a { color: var(--ft-blue); text-decoration: underline; } .ft-instructions img { max-width: 100%; height: auto; border-radius: .5rem; }
    .ft-instructions table { display: block; overflow-x: auto; max-width: 100%; border-collapse: collapse; } .ft-instructions td, .ft-instructions th { padding: .5rem; border: 1px solid var(--ft-border); }
    .ft-updated { margin: 1.25rem 0 0; color: var(--ft-muted); font-size: .72rem; }
    .ft-download-panel > header { display: flex; align-items: center; gap: 1rem; padding: 1.3rem 1.5rem; border-bottom: 1px solid var(--ft-border); } .ft-download-panel > header p { margin: .3rem 0 0; font-size: .77rem; line-height: 1.7; color: var(--ft-muted); }
    .ft-download-list { padding: .4rem 1.5rem; } .ft-download-row { display: flex; align-items: center; gap: 1rem; padding: 1.15rem 0; border-bottom: 1px solid var(--ft-border); } .ft-download-row:last-child { border-bottom: 0; }
    .ft-download-copy { min-width: 0; flex: 1; } .ft-download-copy h3 { margin: 0; font-size: .87rem; font-weight: 600; overflow-wrap: anywhere; } .ft-download-copy p { margin: .35rem 0 0; font-size: .73rem; color: var(--ft-muted); }
    .ft-download-button { display: inline-flex; align-items: center; justify-content: center; flex: none; gap: .5rem; padding: .65rem 1rem; border-radius: .6rem; background: #003a70; color: white; font-size: .8rem; font-weight: 600; text-decoration: none; } .ft-download-button:hover { background: #0b4a8b; }
    .ft-back { display: inline-flex; align-items: center; align-self: flex-start; gap: .5rem; color: var(--ft-muted); font-size: .8rem; font-weight: 600; text-decoration: none; }
    .ft-card a:focus-visible, .ft-detail a:focus-visible { outline: 3px solid #5b87c0; outline-offset: 3px; }
    @media (max-width: 600px) { .ft-overview { padding: 1.1rem; } .ft-download-panel > header { padding: 1rem; align-items: flex-start; } .ft-download-list { padding: .3rem 1rem; } .ft-download-row { gap: .75rem; flex-wrap: wrap; } .ft-download-button { width: 100%; } .ft-card { padding: 1rem; } }
</style>
@endonce
