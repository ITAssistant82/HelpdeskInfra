<div class="ticket-chat-modal">
    @livewire(\App\Filament\Resources\TicketResource\RelationManagers\CommentsRelationManager::class, [
        'ownerRecord' => $ticket,
        'pageClass' => \App\Filament\Resources\TicketResource\Pages\ListTickets::class,
    ], key('ticket-chat-modal-'.$ticket->getKey()))
</div>
