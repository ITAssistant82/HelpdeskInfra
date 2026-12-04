<div class="fi-resource-relation-manager">
    @include('components.ticket-chat-styles')

    @if ($canParticipate)
        <section
            class="ticket-chat"
            aria-label="Chat tiket {{ $ticket->ticket_number }}"
            wire:poll.10s.visible="refreshConversation"
            x-data="{
                atBottom: true,
                hasNewMessages: false,
                olderRequested: false,
                previousHeight: 0,
                lastSignature: '',
                newestId: 0,
                observer: null,
                init() {
                    this.$nextTick(() => {
                        this.scrollToBottom();
                        this.lastSignature = this.messageIds().join(',');
                        this.newestId = Number(this.messageIds().at(-1) || 0);
                        this.observer = new MutationObserver(() => this.messagesChanged());
                        this.observer.observe(this.$refs.messages, { childList: true, subtree: true, characterData: true });
                    });
                },
                messageIds() {
                    return Array.from(this.$refs.messages.querySelectorAll('[data-chat-message]')).map(message => message.dataset.messageId);
                },
                updateScrollPosition() {
                    const panel = this.$refs.messages;
                    this.atBottom = panel.scrollHeight - panel.scrollTop - panel.clientHeight < 96;
                    if (this.atBottom) this.hasNewMessages = false;
                },
                scrollToBottom() {
                    const panel = this.$refs.messages;
                    panel.scrollTop = panel.scrollHeight;
                    this.atBottom = true;
                    this.hasNewMessages = false;
                },
                messagesChanged() {
                    const ids = this.messageIds();
                    const signature = ids.join(',');
                    if (signature === this.lastSignature) return;
                    const newestId = Number(ids.at(-1) || 0);
                    const receivedNew = newestId > this.newestId;
                    this.newestId = newestId;
                    this.lastSignature = signature;
                    this.$nextTick(() => {
                        if (this.olderRequested) {
                            this.$refs.messages.scrollTop += this.$refs.messages.scrollHeight - this.previousHeight;
                            this.olderRequested = false;
                            this.updateScrollPosition();
                        } else if (this.atBottom) {
                            this.scrollToBottom();
                        } else if (receivedNew) {
                            this.hasNewMessages = true;
                        }
                    });
                },
                async loadOlder() {
                    this.previousHeight = this.$refs.messages.scrollHeight;
                    this.olderRequested = true;
                    await this.$wire.loadOlderMessages();
                    this.$nextTick(() => {
                        if (this.olderRequested) {
                            this.$refs.messages.scrollTop += this.$refs.messages.scrollHeight - this.previousHeight;
                            this.olderRequested = false;
                            this.updateScrollPosition();
                        }
                    });
                },
                destroy() { this.observer?.disconnect(); }
            }"
            x-on:x-modal-opened.window="if ($el.closest('[data-fi-modal-id]')?.id === $event.detail.id) $nextTick(() => scrollToBottom())"
            x-on:ticket-message-sent.window="if ($event.detail.ticketId === @js($ticket->getKey())) $nextTick(() => { scrollToBottom(); $refs.composer.style.height = 'auto'; })"
        >
            <header class="ticket-chat__header">
                <span class="ticket-chat__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.4 8.4 0 0 1 3.8-.9h.5a8.5 8.5 0 0 1 8 8v.5Z"/></svg>
                </span>
                <div>
                    <h3 class="ticket-chat__heading">Chat tiket</h3>
                    <p class="ticket-chat__subtitle">{{ $ticket->ticket_number }} · Pemohon dan tim penanganan</p>
                </div>
            </header>

            <div class="ticket-chat__scroll" x-ref="messages" x-on:scroll.passive="updateScrollPosition()" role="log" aria-label="Pesan chat" aria-live="polite" aria-relevant="additions text" aria-atomic="false">
                @if ($hasOlderMessages)
                    <div class="ticket-chat__older">
                        <button type="button" x-on:click="loadOlder()" wire:loading.attr="disabled" wire:target="loadOlderMessages">
                            <span wire:loading.remove wire:target="loadOlderMessages">Lihat pesan sebelumnya</span>
                            <span wire:loading wire:target="loadOlderMessages">Memuat pesan…</span>
                        </button>
                    </div>
                @endif
                @include('components.ticket-chat-messages', ['messages' => $messages, 'viewerId' => auth()->id(), 'isStaff' => $isStaff, 'ticket' => $ticket, 'allowDelete' => $isStaff && $canParticipate])
            </div>

            <div class="ticket-chat__new-wrap">
                <button class="ticket-chat__new" type="button" x-cloak x-show="hasNewMessages" x-on:click="scrollToBottom()">Pesan baru ↓</button>
            </div>

            <form class="ticket-chat__composer" wire:submit="sendMessage">
                @if ($isStaff)
                    <p class="ticket-chat__internal-hint" x-cloak x-show="$wire.messageIsInternal">Catatan ini hanya dapat dibaca oleh staf.</p>
                @endif
                <div class="ticket-chat__compose-row">
                    <textarea
                        class="ticket-chat__input"
                        wire:model="messageText"
                        wire:loading.attr="readonly"
                        wire:target="sendMessage"
                        x-ref="composer"
                        rows="1"
                        maxlength="10000"
                        required
                        aria-label="Tulis pesan"
                        placeholder="Tulis pesan…"
                        x-on:input="$el.style.height = 'auto'; $el.style.height = Math.min($el.scrollHeight, 144) + 'px'"
                        x-on:keydown.enter="if (!$event.shiftKey && !$event.isComposing && !$refs.sendButton.disabled) { $event.preventDefault(); $el.form.requestSubmit(); }"
                    ></textarea>
                    <button class="ticket-chat__send" type="submit" aria-label="Kirim pesan" title="Kirim pesan" x-ref="sendButton" wire:loading.attr="disabled" wire:target="sendMessage">
                        <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M3.4 2.7a.8.8 0 0 0-1.1.9l2.5 7.5 8 .9-8 .9-2.5 7.5a.8.8 0 0 0 1.1.9l18-9.3a1.1 1.1 0 0 0 0-2l-18-9.3Z"/></svg>
                    </button>
                </div>
                @error('messageText') <p class="ticket-chat__error" role="alert">{{ $message }}</p> @enderror
                @error('messageIsInternal') <p class="ticket-chat__error" role="alert">{{ $message }}</p> @enderror
                <div class="ticket-chat__compose-footer">
                    <p class="ticket-chat__hint">Enter untuk kirim · Shift+Enter untuk baris baru</p>
                    @if ($isStaff)
                        <label class="ticket-chat__internal-toggle"><input type="checkbox" wire:model="messageIsInternal" wire:loading.attr="disabled" wire:target="sendMessage"> Catatan internal</label>
                    @endif
                </div>
            </form>
        </section>
    @else
        <div class="ticket-chat"><p class="ticket-chat__unavailable" role="status">Chat tidak tersedia. Akses tiket mungkin telah berubah.</p></div>
    @endif

    <x-filament-actions::modals />
    <x-filament-panels::unsaved-action-changes-alert />
</div>
