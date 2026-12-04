<?php

namespace App\Filament\Resources\TicketResource\RelationManagers;

use App\Models\Ticket;
use App\Models\TicketComment;
use App\Services\TicketConversation;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class CommentsRelationManager extends RelationManager
{
    protected string $view = 'filament.resources.ticket-resource.relation-managers.ticket-chat';

    protected static string $relationship = 'comments';

    protected static ?string $recordTitleAttribute = 'id';

    protected static ?string $title = 'Chat';

    public string $messageText = '';

    public bool $messageIsInternal = false;

    #[Locked]
    public int $messageLimit = 50;

    protected function getViewData(): array
    {
        $ticket = $this->getOwnerRecord();
        $canParticipate = TicketConversation::canParticipate($ticket);
        $isStaff = Auth::user()?->isStaff() ?? false;
        $messages = collect();
        $hasOlderMessages = false;

        if ($canParticipate) {
            $query = $ticket->comments()->with('user.roles');

            if (! $isStaff) {
                $query->where('is_internal', false);
            }

            $recent = $query->orderByDesc('created_at')->orderByDesc('id')
                ->limit($this->messageLimit + 1)->get();
            $hasOlderMessages = $recent->count() > $this->messageLimit;
            $messages = $recent->take($this->messageLimit)->reverse()->values();
        }

        return compact('ticket', 'canParticipate', 'isStaff', 'messages', 'hasOlderMessages');
    }

    public function sendMessage(): void
    {
        try {
            $attributes = TicketConversation::messageAttributes($this->getOwnerRecord(), [
                'content' => $this->messageText,
                'is_internal' => $this->messageIsInternal,
            ]);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages([
                'messageText' => $exception->errors()['content'] ?? ['Pesan tidak valid.'],
            ]);
        }

        $this->getOwnerRecord()->comments()->create($attributes);
        $this->messageText = '';
        $this->messageIsInternal = false;
        $this->resetErrorBag(['messageText', 'messageIsInternal']);
        $this->dispatch('ticket-message-sent', ticketId: $this->getOwnerRecord()->getKey());
    }

    public function loadOlderMessages(): void
    {
        abort_unless(TicketConversation::canParticipate($this->getOwnerRecord()), 403);

        $this->messageLimit += 50;
    }

    public function refreshConversation(): void
    {
        $ticket = $this->getOwnerRecord()->fresh();

        if ($ticket) {
            $this->ownerRecord = $ticket;
        }
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Ticket
            && TicketConversation::canParticipate($ownerRecord)
            && parent::canViewForRecord($ownerRecord, $pageClass);
    }

    public function isReadOnly(): bool
    {
        return ! TicketConversation::canParticipate($this->getOwnerRecord());
    }

    public function form(Schema $schema): Schema
    {
        return $schema->schema([
            Forms\Components\Textarea::make('content')
                ->label('Pesan')
                ->required()
                ->maxLength(10000)
                ->rows(4)
                ->columnSpanFull(),
            Forms\Components\Toggle::make('is_internal')
                ->label('Catatan internal (hanya staf)')
                ->default(false)
                ->visible(fn (): bool => Auth::user()?->isStaff() ?? false),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->poll('30s')
            ->columns([
                Tables\Columns\TextColumn::make('user.name')
                    ->label('Dari')
                    ->badge()
                    ->color(fn (TicketComment $record): string => $record->user?->isStaff() ? 'warning' : 'gray')
                    ->formatStateUsing(fn ($state, TicketComment $record): string => ((string) $record->user_id === (string) $this->getOwnerRecord()->requester_id
                            ? 'Pemohon: '
                            : ($record->user?->isStaff() ? 'Tim: ' : '')).($state ?? 'Pengguna')
                    ),
                Tables\Columns\TextColumn::make('content')
                    ->label('Pesan')
                    ->wrap()
                    ->extraAttributes(['style' => 'white-space: pre-wrap; overflow-wrap: anywhere;']),
                Tables\Columns\TextColumn::make('is_internal')
                    ->label('Visibilitas')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Catatan internal' : 'Publik')
                    ->color(fn (bool $state): string => $state ? 'danger' : 'gray')
                    ->visible(fn (): bool => Auth::user()?->isStaff() ?? false),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Waktu')
                    ->dateTime('d/m/Y H:i \\W\\I\\B')
                    ->timezone('Asia/Jakarta'),
            ])
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(function (Builder $query): void {
                if (! TicketConversation::canParticipate($this->getOwnerRecord())) {
                    $query->whereRaw('1 = 0');

                    return;
                }

                $query->with('user.roles')
                    ->when(! Auth::user()->isStaff(), fn (Builder $query) => $query->where('is_internal', false));
            })
            ->emptyStateHeading('Belum ada chat')
            ->emptyStateDescription('Kirim pesan untuk memberikan informasi tambahan mengenai tiket ini.')
            ->headerActions([
                Actions\CreateAction::make()
                    ->label('Kirim Pesan')
                    ->modalHeading('Kirim Pesan')
                    ->modalSubmitActionLabel('Kirim')
                    ->createAnother(false)
                    ->successNotificationTitle('Pesan terkirim')
                    ->authorize(fn (): bool => TicketConversation::canParticipate($this->getOwnerRecord()))
                    ->mutateFormDataUsing(fn (array $data): array => TicketConversation::messageAttributes($this->getOwnerRecord(), $data)),
            ])
            ->actions([
                Actions\DeleteAction::make()
                    ->authorize(fn (TicketComment $record): bool => (Auth::user()?->isStaff() ?? false)
                        && TicketConversation::canParticipate($this->getOwnerRecord())
                        && (string) $record->ticket_id === (string) $this->getOwnerRecord()->getKey()
                    ),
            ]);
    }
}
