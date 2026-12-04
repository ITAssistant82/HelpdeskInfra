<style>
    .ticket-chat {
        --chat-bg: #efeae2; --chat-panel: #fff; --chat-header: #f8faf9;
        --chat-border: #e1e7e3; --chat-text: #20332b; --chat-muted: #687b70;
        --chat-accent: #087f68; --chat-own: #d9fdd3; --chat-other: #fff;
        --chat-internal: #fff1c2; --chat-note: #7b570c; --chat-pattern: #8d9b8c17;
        border: 1px solid var(--chat-border); border-radius: 16px; overflow: hidden;
        background: var(--chat-panel); color: var(--chat-text); min-width: 0;
        box-shadow: 0 4px 18px #163b2410;
    }
    .dark .ticket-chat {
        --chat-bg: #0b141a; --chat-panel: #111b21; --chat-header: #202c33;
        --chat-border: #33434c; --chat-text: #e9edef; --chat-muted: #a1b1b9;
        --chat-accent: #29b699; --chat-own: #005c4b; --chat-other: #202c33;
        --chat-internal: #51401f; --chat-note: #f7d586; --chat-pattern: #c5dbd608;
        box-shadow: none;
    }
    .ticket-chat *, .ticket-chat *::before, .ticket-chat *::after { box-sizing: border-box; }
    .ticket-chat__header { display: flex; align-items: center; gap: 12px; padding: 16px 20px; background: var(--chat-header); border-bottom: 1px solid var(--chat-border); }
    .ticket-chat__icon { display: grid; place-items: center; flex: 0 0 40px; height: 40px; border-radius: 50%; color: var(--chat-accent); background: color-mix(in srgb, var(--chat-accent) 12%, transparent); }
    .ticket-chat__icon svg { width: 22px; height: 22px; }
    .ticket-chat__heading { margin: 0; font-size: 15px; font-weight: 650; line-height: 1.4; }
    .ticket-chat__subtitle { margin: 3px 0 0; color: var(--chat-muted); font-size: 12px; line-height: 1.5; overflow-wrap: anywhere; }
    .ticket-chat__scroll { height: min(60vh, 480px); min-height: 280px; overflow-y: auto; overflow-anchor: none; overscroll-behavior: contain; padding: 16px 20px; background-color: var(--chat-bg); background-image: radial-gradient(var(--chat-pattern) 1px, transparent 1px); background-size: 16px 16px; }
    .ticket-chat__date { display: flex; justify-content: center; margin: 8px 0 18px; }
    .ticket-chat__date span { padding: 5px 12px; border-radius: 8px; background: var(--chat-panel); color: var(--chat-muted); font-size: 11px; font-weight: 550; box-shadow: 0 1px 3px #0000000d; }
    .ticket-chat__row { display: flex; align-items: flex-end; gap: 8px; margin: 10px 0; }
    .ticket-chat__row--outgoing { justify-content: flex-end; }
    .ticket-chat__avatar { display: grid; place-items: center; flex: 0 0 26px; height: 26px; border-radius: 50%; font-size: 11px; font-weight: 650; color: var(--chat-accent); background: var(--chat-panel); }
    .ticket-chat__bubble { max-width: min(82%, 700px); min-width: 110px; padding: 9px 12px 6px; border-radius: 3px 12px 12px; background: var(--chat-other); box-shadow: 0 1px 2px #00000012; }
    .ticket-chat__row--outgoing .ticket-chat__bubble { background: var(--chat-own); border-radius: 12px 3px 12px 12px; }
    .ticket-chat__row--internal .ticket-chat__bubble { background: var(--chat-internal); border: 1px solid color-mix(in srgb, var(--chat-note) 24%, transparent); }
    .ticket-chat__sender { display: flex; flex-wrap: wrap; align-items: baseline; gap: 7px; margin-bottom: 4px; font-size: 12px; line-height: 1.4; }
    .ticket-chat__name { font-weight: 650; color: var(--chat-accent); overflow-wrap: anywhere; }
    .dark .ticket-chat__row--outgoing .ticket-chat__name { color: #9be5ce; }
    .ticket-chat__role { color: var(--chat-muted); font-size: 10px; }
    .ticket-chat__internal { display: inline-flex; align-items: center; gap: 4px; width: fit-content; margin-bottom: 6px; font-size: 10px; font-weight: 650; color: var(--chat-note); }
    .ticket-chat__internal svg { width: 12px; height: 12px; }
    .ticket-chat__text { margin: 0; white-space: pre-wrap; overflow-wrap: anywhere; word-break: break-word; font-size: 14px; line-height: 1.6; }
    .ticket-chat__meta { display: flex; justify-content: flex-end; align-items: center; gap: 8px; margin-top: 4px; color: var(--chat-muted); font-size: 10px; }
    .ticket-chat__delete { background: transparent; border: 0; padding: 1px 3px; color: var(--chat-muted); font-size: 10px; cursor: pointer; }
    .ticket-chat__delete:hover { color: #dc2626; }
    .ticket-chat__empty { display: flex; min-height: 260px; padding: 24px; flex-direction: column; align-items: center; justify-content: center; gap: 8px; text-align: center; }
    .ticket-chat__empty svg { width: 38px; height: 38px; color: var(--chat-muted); opacity: .65; }
    .ticket-chat__empty strong { font-size: 14px; font-weight: 600; }
    .ticket-chat__empty p { max-width: 300px; margin: 0; color: var(--chat-muted); font-size: 12px; line-height: 1.6; }
    .ticket-chat__older { display: flex; justify-content: center; margin-bottom: 16px; }
    .ticket-chat__older button, .ticket-chat__new { border: 1px solid var(--chat-border); background: var(--chat-panel); color: var(--chat-accent); border-radius: 20px; padding: 7px 14px; font-size: 12px; font-weight: 600; cursor: pointer; }
    .ticket-chat__new-wrap { position: relative; height: 0; z-index: 1; }
    .ticket-chat__new { position: absolute; right: 20px; bottom: 12px; box-shadow: 0 3px 12px #0000001a; }
    .ticket-chat__composer { padding: 12px 16px 10px; background: var(--chat-header); border-top: 1px solid var(--chat-border); }
    .ticket-chat__compose-row { display: flex; gap: 10px; align-items: flex-end; }
    .ticket-chat__input { display: block; flex: 1; min-width: 0; min-height: 46px; max-height: 144px; resize: none; margin: 0; padding: 12px 14px; border: 1px solid var(--chat-border); border-radius: 13px; background: var(--chat-panel); color: var(--chat-text); font: inherit; font-size: 14px; line-height: 1.5; }
    .ticket-chat__input::placeholder { color: var(--chat-muted); }
    .ticket-chat__input:focus { outline: 2px solid color-mix(in srgb, var(--chat-accent) 30%, transparent); outline-offset: 1px; border-color: var(--chat-accent); }
    .ticket-chat__send { display: grid; place-items: center; flex: 0 0 46px; height: 46px; padding: 0; border: 0; border-radius: 50%; background: var(--chat-accent); color: #fff; cursor: pointer; }
    .dark .ticket-chat__send { color: #062c24; }
    .ticket-chat__send svg { width: 21px; height: 21px; }
    .ticket-chat button:disabled { cursor: wait; opacity: .55; }
    .ticket-chat button:focus-visible { outline: 2px solid var(--chat-accent); outline-offset: 3px; }
    .ticket-chat__compose-footer { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 8px; padding: 9px 2px 0; }
    .ticket-chat__hint { margin: 0; color: var(--chat-muted); font-size: 10px; line-height: 1.5; }
    .ticket-chat__internal-toggle { display: inline-flex; align-items: center; gap: 7px; color: var(--chat-muted); font-size: 11px; cursor: pointer; }
    .ticket-chat__internal-toggle input { accent-color: var(--chat-accent); width: 14px; height: 14px; }
    .ticket-chat__internal-hint { margin: 0 0 9px; color: var(--chat-note); font-size: 11px; }
    .ticket-chat__error { margin: 7px 2px 0; color: #dc2626; font-size: 12px; }
    .dark .ticket-chat__error { color: #fca5a5; }
    .ticket-chat__unavailable { padding: 24px; color: var(--chat-muted); font-size: 14px; text-align: center; }
    .ticket-chat-modal .ticket-chat__header { display: none; }
    .ticket-chat-modal .ticket-chat__scroll { height: min(45dvh, 380px); min-height: 160px; }
    .ticket-chat-modal .ticket-chat__empty { min-height: 120px; }
    .ticket-chat [x-cloak] { display: none !important; }
    @media (max-width: 640px) {
        .ticket-chat { border-radius: 12px; }
        .ticket-chat__header { padding: 12px; gap: 10px; }
        .ticket-chat__scroll { padding: 12px; height: min(55vh, 420px); min-height: 240px; }
        .ticket-chat__bubble { max-width: 88%; padding: 8px 10px 6px; }
        .ticket-chat__avatar { display: none; }
        .ticket-chat__composer { padding: 10px; }
        .ticket-chat__new { right: 12px; }
    }
</style>
