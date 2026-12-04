<?php

namespace App\Filament\Support;

use App\Models\Ticket;
use App\Models\User;
use App\Services\TicketFollowUpHistory;
use Carbon\CarbonInterface;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\HtmlString;

class TicketResponseDisplay
{
    public static function techniciansColumn(): TextColumn
    {
        return TextColumn::make('assignee.name')
            ->label('Teknisi')
            ->state(function (Ticket $record): string {
                $primary = $record->assignee?->name;
                $helperCount = static::technicianHelpers($record)->count();

                if ($helperCount === 0) {
                    return $primary ?? 'Belum ditugaskan';
                }

                return $primary ? "{$primary} + {$helperCount} Helper" : "{$helperCount} Helper";
            })
            ->wrap();
    }

    private static function technicianHelpers(Ticket $ticket): Collection
    {
        return $ticket->helpers->reject(fn (User $helper): bool => (string) $helper->getKey() === (string) $ticket->assigned_to);
    }

    public static function followUpColumn(): TextColumn
    {
        return TextColumn::make('last_follow_up')
            ->label('Tindak Lanjut Terakhir')
            ->state(fn (Ticket $record): string => TicketFollowUpHistory::latest($record)['label'] ?? 'Riwayat belum tersedia')
            ->badge()
            ->color(fn (Ticket $record): string => TicketFollowUpHistory::latest($record)['color'] ?? 'gray')
            ->description(fn (Ticket $record): string => static::formatTime(TicketFollowUpHistory::latest($record)['at'] ?? null) ?? 'Waktu belum tersedia')
            ->wrap();
    }

    public static function summarySection(): Section
    {
        return Section::make('Ringkasan Penanganan')
            ->visible(fn (string $operation): bool => in_array($operation, ['edit', 'view'], true))
            ->dehydrated(false)
            ->poll('30s')
            ->columns(2)
            ->schema([
                TextEntry::make('response_summary_status')
                    ->label('Status Tiket')
                    ->state(fn (?Ticket $record): string => $record?->status ?? '-')
                    ->badge(),
                TextEntry::make('response_summary_assignee')
                    ->label('Teknisi Utama')
                    ->state(fn (?Ticket $record): string => $record?->assignee?->name ?? 'Belum ditugaskan'),
                TextEntry::make('response_summary_first_assigned_at')
                    ->label('Pertama Ditugaskan')
                    ->state(fn (?Ticket $record): string => static::formatTime($record?->first_assigned_at) ?? 'Waktu belum tersedia'),
                TextEntry::make('response_summary_last_follow_up')
                    ->label('Tindak Lanjut Terakhir')
                    ->state(function (?Ticket $record): string {
                        $latest = $record ? TicketFollowUpHistory::latest($record) : null;

                        return $latest
                            ? $latest['label'].' — '.(static::formatTime($latest['at']) ?? 'Waktu belum tersedia')
                            : 'Riwayat belum tersedia';
                    }),
                TextEntry::make('response_summary_helpers')
                    ->label('Helper')
                    ->visible(fn (?Ticket $record): bool => $record && static::technicianHelpers($record)->isNotEmpty())
                    ->state(fn (Ticket $record): string => static::technicianHelpers($record)->pluck('name')->join(', '))
                    ->columnSpanFull(),
            ]);
    }

    public static function timelineSection(): Section
    {
        return Section::make('Riwayat Penanganan')
            ->visible(fn (string $operation): bool => in_array($operation, ['edit', 'view'], true))
            ->dehydrated(false)
            ->poll('30s')
            ->schema([
                TextEntry::make('public_handling_history')
                    ->hiddenLabel()
                    ->columnSpanFull()
                    ->state(fn (?Ticket $record): HtmlString => new HtmlString(view('components.ticket-handling-history', [
                        'events' => $record ? TicketFollowUpHistory::timeline($record) : [],
                    ])->render())),
            ]);
    }

    public static function formatTime(?CarbonInterface $time): ?string
    {
        return $time ? $time->copy()->setTimezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB' : null;
    }
}
