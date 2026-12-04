<?php

use App\Filament\Resources\TicketResource;
use App\Filament\Resources\TicketResource\Pages\ListTickets;
use App\Filament\Resources\TicketResource\Pages\ViewTicket;
use App\Filament\Support\TicketResponseDisplay;
use App\Filament\Widgets\MyActiveTickets;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketComment;
use App\Models\User;
use App\Services\TicketFollowUpHistory;
use Carbon\Carbon;
use Filament\Forms\Components\Field;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class);

function ticketResponseDisplayUser(string $role = 'user', int $id = 1): User
{
    $user = new User(['name' => $id === 1 ? 'Requester' : 'Technician']);
    $user->id = $id;
    $user->setRelation('roles', new Collection([new Role(['name' => $role, 'guard_name' => 'web'])]));

    return $user;
}

function ticketResponseDisplayFixture(bool $withHelpers = false): Ticket
{
    $ticket = new Ticket([
        'ticket_number' => 'RESPONSE-DISPLAY',
        'title' => 'Network issue',
        'requester_id' => 1,
        'assigned_to' => 2,
        'status' => 'In Progress',
    ]);
    $ticket->id = 99;
    $ticket->first_assigned_at = '2026-12-02 09:10:00';
    $ticket->first_public_reply_at = '2026-12-02 09:15:00';
    $ticket->created_at = '2026-12-02 09:00:00';
    $ticket->setRelation('assignee', ticketResponseDisplayUser('admin', 2));
    $ticket->setRelation('helpers', new Collection($withHelpers ? [
        $ticket->assignee,
        (new User(['name' => 'Rina']))->forceFill(['id' => 3]),
        (new User(['name' => 'Budi']))->forceFill(['id' => 4]),
    ] : []));
    $started = new TicketActivity([
        'action' => 'status_updated',
        'description' => 'Confidential internal investigation',
        'old_values' => ['status' => 'Assigned'],
        'new_values' => ['status' => 'In Progress'],
    ]);
    $started->id = 1;
    $started->created_at = '2026-12-02 09:20:00';
    $ticket->setRelation('publicHandlingActivities', new Collection([$started]));

    return $ticket;
}

it('formats response times in WIB without mutating the original timestamp', function () {
    $time = Carbon::parse('2026-12-02 02:15:00', 'UTC');

    expect(TicketResponseDisplay::formatTime($time))->toBe('02/12/2026 09:15 WIB');
    expect($time->format('Y-m-d H:i:s P'))->toBe('2026-12-02 02:15:00 +00:00');
    expect(TicketResponseDisplay::formatTime(null))->toBeNull();
});

it('shows operational follow-up independently of public comments', function () {
    $ticket = ticketResponseDisplayFixture();
    $before = TicketFollowUpHistory::latest($ticket);

    $ticket->first_public_reply_at = '2026-12-02 12:00:00';
    expect(TicketFollowUpHistory::latest($ticket))->toEqual($before);
    $ticket->first_public_reply_at = null;
    expect(TicketFollowUpHistory::latest($ticket))->toEqual($before);
    expect($before['kind'])->toBe('started');
    expect($before['at']?->format('H:i'))->toBe('09:20');
});

it('adds only read-only summary entries to existing user and staff detail forms', function () {
    foreach (['user', 'admin'] as $role) {
        Auth::setUser(ticketResponseDisplayUser($role));
        foreach (['create', 'edit', 'view'] as $operation) {
            $livewire = new class extends Component implements HasSchemas
            {
                use InteractsWithSchemas;

                public array $data = [];
            };
            $schema = TicketResource::form(Schema::make($livewire)
                ->operation($operation)
                ->model(ticketResponseDisplayFixture())
                ->statePath('data'));
            $summary = collect($schema->getComponents(withHidden: true))->first(fn ($component) => $component instanceof Section && $component->getHeading() === 'Ringkasan Penanganan'
            );

            expect($summary)->not->toBeNull();
            expect($summary->isVisible())->toBe($operation !== 'create');
            $entries = collect($summary->getChildSchema()->getComponents(withHidden: true));
            expect($entries->first(fn (TextEntry $entry): bool => $entry->getName() === 'response_summary_helpers')->isHidden())->toBeTrue();
            foreach ($entries as $entry) {
                expect($entry)->toBeInstanceOf(TextEntry::class);
                expect($entry)->not->toBeInstanceOf(Field::class);
                expect($entry->isDehydrated())->toBeFalse();
            }

            $state = ['data' => [
                'response_summary_status' => 'tampered status',
                'response_summary_assignee' => 'tampered technician',
                'response_summary_first_assigned_at' => 'tampered assignment',
                'response_summary_last_follow_up' => 'tampered follow-up',
                'response_summary_helpers' => 'tampered helpers',
                'title' => 'Original form input',
            ]];
            $summary->dehydrateState($state);
            expect($state['data'])->toBe(['title' => 'Original form input']);

            $history = collect($schema->getComponents(withHidden: true))->first(fn ($component) => $component instanceof Section && $component->getHeading() === 'Riwayat Penanganan');
            expect($history)->not->toBeNull();
            expect($history->isVisible())->toBe($operation !== 'create');
            $historyState = ['data' => ['public_handling_history' => 'tampered history', 'title' => 'Original form input']];
            $history->dehydrateState($historyState);
            expect($historyState['data'])->toBe(['title' => 'Original form input']);
        }
    }
});

it('keeps ViewTicket using the full disabled form and includes its response summary', function () {
    Auth::setUser(ticketResponseDisplayUser());
    $page = new ViewTicket;
    $page->record = ticketResponseDisplayFixture(withHelpers: true);

    expect($page->getDefaultTestingSchemaName())->toBe('form');
    $form = $page->getSchema('form');
    expect($form->getOperation())->toBe('view');
    expect($form->isDisabled())->toBeTrue();

    $components = collect($form->getFlatComponents(withHidden: true));
    $names = $components->filter(fn ($component) => method_exists($component, 'getName'))->map->getName()->all();
    expect($names)->toContain('title', 'description', 'response_summary_first_assigned_at', 'response_summary_last_follow_up', 'public_handling_history');
    expect($names)->not->toContain('response_summary_first_public_reply_at');

    $summary = collect($form->getComponents())->first(fn ($component) => $component instanceof Section && $component->getHeading() === 'Ringkasan Penanganan'
    );
    $html = $summary->toHtml();
    expect($html)->toContain('Ringkasan Penanganan', 'In Progress', 'Teknisi Utama', 'Technician', 'Helper', 'Rina, Budi', '02/12/2026 09:10 WIB', '02/12/2026 09:20 WIB');
    expect(substr_count($html, 'Technician'))->toBe(1);
    expect($html)->not->toContain('Balasan Pertama Tim', 'Confidential internal investigation');
    $summarySchema = Schema::make($page)->operation('view')->model($page->record)->components([$summary]);
    expect($summarySchema->toHtml())->toContain('wire:poll.30s');

    $history = collect($form->getComponents())->first(fn ($component) => $component instanceof Section && $component->getHeading() === 'Riwayat Penanganan');
    $historySchema = Schema::make($page)->operation('view')->model($page->record)->components([$history]);
    $historyHtml = $historySchema->toHtml();
    expect($historyHtml)->toContain('Riwayat Penanganan', '02/12/2026 09:20 WIB', 'wire:poll.30s');
    expect($historyHtml)->not->toContain('Confidential internal investigation', 'old_values', 'new_values');
});

it('includes operational follow-up and the technician summary in both requester ticket tables', function () {
    Auth::setUser(ticketResponseDisplayUser());
    $page = new ListTickets;
    $ticketTable = TicketResource::table(Table::make($page));
    (new ReflectionProperty($page, 'table'))->setValue($page, $ticketTable);
    $widget = new MyActiveTickets;
    $widgetTable = $widget->table(Table::make($widget));
    (new ReflectionProperty($widget, 'table'))->setValue($widget, $widgetTable);
    $tables = [
        $ticketTable,
        $widgetTable,
    ];

    foreach ($tables as $table) {
        $technicians = $table->getColumn('assignee.name');
        expect($technicians->getLabel())->toBe('Teknisi');
        expect($technicians->record(ticketResponseDisplayFixture(withHelpers: true))->getState())->toBe('Technician + 2 Helper');

        $helpersOnly = ticketResponseDisplayFixture(withHelpers: true);
        $helpersOnly->id = 101;
        $helpersOnly->assigned_to = null;
        $helpersOnly->setRelation('helpers', $helpersOnly->helpers->reject(fn (User $helper): bool => $helper->id === 2));
        $helpersOnly->setRelation('assignee', null);
        expect($technicians->record($helpersOnly)->getState())->toBe('2 Helper');

        $unassigned = ticketResponseDisplayFixture();
        $unassigned->id = 102;
        $unassigned->assigned_to = null;
        $unassigned->setRelation('assignee', null);
        expect($technicians->record($unassigned)->getState())->toBe('Belum ditugaskan');

        expect($table->getColumn('public_reply_status'))->toBeNull();
        $column = $table->getColumn('last_follow_up');
        expect($column)->not->toBeNull();
        expect($column->getLabel())->toBe('Tindak Lanjut Terakhir');
        $ticket = ticketResponseDisplayFixture();
        $column->record($ticket);
        expect($column->getState())->toBe(TicketFollowUpHistory::latest($ticket)['label']);
        expect($column->getDescriptionBelow())->toBe('02/12/2026 09:20 WIB');

        $unknown = ticketResponseDisplayFixture();
        $unknown->id = 100;
        $unknown->setRelation('publicHandlingActivities', new Collection);
        $column->record($unknown);
        expect($column->getState())->toBe(TicketFollowUpHistory::latest($unknown)['label']);
        expect($column->getDescriptionBelow())->toBe('Waktu belum tersedia');
    }

    expect(TicketResource::getEloquentQuery()->getEagerLoads())->toHaveKeys(['publicHandlingActivities', 'helpers']);
    expect($widgetTable->getQuery()->getEagerLoads())->toHaveKeys(['publicHandlingActivities', 'helpers']);
});

it('continues hiding internal comments from the requester conversation', function () {
    $ticket = ticketResponseDisplayFixture();
    $public = new TicketComment(['content' => 'Visible response', 'is_internal' => false]);
    $public->created_at = '2026-12-02 09:15:00';
    $public->setRelation('user', ticketResponseDisplayUser('admin', 2));
    $private = new TicketComment(['content' => 'Confidential internal investigation', 'is_internal' => true]);
    $private->created_at = '2026-12-02 09:20:00';
    $private->setRelation('user', ticketResponseDisplayUser('admin', 2));
    $ticket->setRelation('comments', new Collection([$public, $private]));

    $html = view('components.ticket-chat-messages', [
        'messages' => $ticket->comments,
        'ticket' => $ticket,
        'viewerId' => 1,
        'isStaff' => false,
        'allowDelete' => false,
    ])->render();
    expect($html)->toContain('Visible response', '02/12/2026 09:15');
    expect($html)->not->toContain('Confidential internal investigation');
});
