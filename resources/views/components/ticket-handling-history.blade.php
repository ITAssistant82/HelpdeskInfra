<ol class="space-y-3" aria-label="Riwayat penanganan tiket">
    @forelse ($events as $event)
        <li class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-gray-200 p-3 dark:border-white/10">
            <x-filament::badge :color="$event['color']">
                {{ $event['label'] }}
            </x-filament::badge>
            <span class="text-sm text-gray-500 dark:text-gray-400">
                {{ \App\Filament\Support\TicketResponseDisplay::formatTime($event['at']) ?? 'Waktu belum tersedia' }}
            </span>
        </li>
    @empty
        <li class="text-sm text-gray-500 dark:text-gray-400">Riwayat penanganan belum tersedia.</li>
    @endforelse
</ol>
