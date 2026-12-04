@php
    $visibleMessages = $isStaff ? $messages : $messages->where('is_internal', false);
    $visibleMessages = $visibleMessages->sortBy(fn ($message) => [$message->created_at?->getTimestamp() ?? 0, $message->getKey() ?? 0]);
    $lastDay = null;
@endphp

@forelse ($visibleMessages as $message)
    @php
        $sentAt = $message->created_at?->copy()->setTimezone('Asia/Jakarta');
        $day = $sentAt?->format('Y-m-d') ?? 'unknown';
        $isOwn = (string) $message->user_id === (string) $viewerId;
        $name = $message->user?->name ?? 'Pengguna';
        $role = (string) $message->user_id === (string) $ticket->requester_id ? 'Pemohon' : ($message->user?->isStaff() ? 'Tim' : 'Pengguna');
        $messageKey = $message->getKey() ?? 'preview-'.$loop->index;
        $dayLabel = $sentAt?->isToday() ? 'Hari ini' : ($sentAt?->isYesterday() ? 'Kemarin' : ($sentAt?->format('d/m/Y') ?? 'Waktu belum tersedia'));
    @endphp

    @if ($day !== $lastDay)
        <div class="ticket-chat__date" wire:key="chat-day-{{ $ticket->getKey() }}-{{ $day }}"><span>{{ $dayLabel }}</span></div>
        @php($lastDay = $day)
    @endif

    <article
        class="ticket-chat__row {{ $isOwn ? 'ticket-chat__row--outgoing' : 'ticket-chat__row--incoming' }} {{ $message->is_internal ? 'ticket-chat__row--internal' : '' }}"
        wire:key="chat-message-{{ $ticket->getKey() }}-{{ $messageKey }}"
        data-chat-message
        data-message-id="{{ $messageKey }}"
        data-chat-direction="{{ $isOwn ? 'outgoing' : 'incoming' }}"
        data-chat-internal="{{ $message->is_internal ? 'true' : 'false' }}"
    >
        @unless ($isOwn)
            <span class="ticket-chat__avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($name, 0, 1)) }}</span>
        @endunless
        <div class="ticket-chat__bubble">
            <div class="ticket-chat__sender">
                <span class="ticket-chat__name">{{ $isOwn ? 'Anda' : $name }}</span>
                <span class="ticket-chat__role">{{ $role }}</span>
            </div>
            @if ($message->is_internal && $isStaff)
                <span class="ticket-chat__internal">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
                    Catatan internal · Hanya staf
                </span>
            @endif
            <p class="ticket-chat__text">{{ $message->content }}</p>
            <div class="ticket-chat__meta">
                @if (($allowDelete ?? false) && $isStaff && $message->getKey())
                    <button class="ticket-chat__delete" type="button" aria-label="Hapus pesan dari {{ $name }}" wire:click="mountAction('delete', {}, { table: true, recordKey: '{{ $message->getKey() }}' })">Hapus</button>
                @endif
                <time datetime="{{ $sentAt?->toIso8601String() }}" title="{{ $sentAt?->format('d/m/Y H:i') }} WIB">{{ $sentAt?->format('H:i') ?? '—' }} WIB</time>
            </div>
        </div>
    </article>
@empty
    <div class="ticket-chat__empty">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true"><path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.4 8.4 0 0 1 3.8-.9h.5a8.5 8.5 0 0 1 8 8v.5Z"/></svg>
        <strong>Belum ada chat</strong>
        <p>Gunakan chat ini untuk bertanya atau memberikan informasi tambahan mengenai tiket.</p>
    </div>
@endforelse
