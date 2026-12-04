<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\TicketResource;
use App\Filament\Support\TicketResponseDisplay;
use App\Models\Ticket;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Support\Facades\Auth;

class MyActiveTickets extends BaseWidget
{
    protected int| string| array $columnSpan = 'full';
    public static function canView(): bool
    {
        $user = Auth::user();

        return $user && (! $user->isStaff() || $user->hasRole('helpdesk_l1'));
    }
    public function table(Table $table): Table
    {
        return $table->query(Ticket::query()->with(['category', 'assignee', 'helpers', 'publicHandlingActivities'])->where('requester_id', auth()->id()))->heading('Tiket Saya')->poll('30s')->columns([Tables\Columns\TextColumn::make('ticket_number')->label('Ticket'), Tables\Columns\TextColumn::make('title')->searchable()->limit(40), Tables\Columns\TextColumn::make('category.main_category')->label('Kategori'), TicketResponseDisplay::techniciansColumn(), Tables\Columns\TextColumn::make('status')->badge()->color(fn ($state) => match ($state) {
            'New' => 'gray', 'Assigned' => 'info', 'In Progress' => 'warning', 'Reopened' => 'danger', default => 'gray',
        }), TicketResponseDisplay::followUpColumn(), Tables\Columns\TextColumn::make('updated_at')->dateTime('d/m/Y H:i')->label('Update'), ])->recordUrl(fn (Ticket $record): ?string => TicketResource::canView($record) ? TicketResource::getUrl('view', ['record' => $record]) : null)->defaultSort('updated_at', 'desc')->paginated(false);
    }
}
