<?php

use App\Exports\TicketsExport;
use App\Filament\Resources\TicketResource\Pages\EditTicket;
use App\Filament\Resources\TicketResource\Pages\ListTickets;
use App\Filament\Resources\TicketResource\Pages\ViewTicket;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Tickets\TicketClosure;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Select;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    config([
        'database.default' => 'sqlite',
        'database.connections.sqlite.database' => ':memory:',
        'cache.default' => 'array',
        'tickets.notification_email' => null,
    ]);
    DB::purge('sqlite');
    Notification::fake();
    Carbon::setTestNow(Carbon::parse('2026-12-07 09:00:00', 'Asia/Jakarta'));

    foreach ([
        '0001_01_01_000000_create_users_table.php',
        '2026_05_07_074158_create_permission_tables.php',
        '2026_05_20_000001_add_user_details_to_users_table.php',
        '2026_05_20_000002_create_ticket_categories_table.php',
        '2026_05_20_000003_create_tickets_table.php',
        '2026_05_20_000004_create_ticket_comments_table.php',
        '2026_05_20_000005_create_ticket_activities_table.php',
        '2026_05_20_000006_create_category_approvers_table.php',
        '2026_05_20_000007_create_ticket_approvals_table.php',
        '2026_06_08_081000_create_ticket_attachments_table.php',
        '2026_06_11_041158_create_ticket_layers_table.php',
        '2026_06_11_043356_add_team_key_and_current_layer_to_tickets_table.php',
        '2026_06_11_050001_add_current_layer_entered_at_to_tickets_table.php',
        '2026_06_30_000001_create_ticket_helpers_table.php',
        '2026_08_04_000001_create_ticket_escalation_exclusions_table.php',
        '2026_09_07_000002_add_soft_deletes_to_ticket_categories_table.php',
        '2026_09_07_000003_create_ticket_types_table.php',
        '2026_09_08_000001_add_it_only_to_ticket_types_table.php',
        '2026_09_08_000002_add_color_to_ticket_types_table.php',
        '2026_12_02_000001_add_ticket_response_tracking.php',
        '2026_12_07_000002_add_it_only_to_ticket_categories_table.php',
        '2026_12_07_000003_add_work_category_to_tickets_table.php',
    ] as $migration) {
        (require database_path('migrations/'.$migration))->up();
    }

    DB::table('users')->insert([
        ['id' => 1, 'name' => 'Requester', 'email' => 'closure-requester@example.test', 'password' => 'unused'],
        ['id' => 2, 'name' => 'Assigned technician', 'email' => 'closure-technician@example.test', 'password' => 'unused'],
        ['id' => 3, 'name' => 'Other technician', 'email' => 'closure-other@example.test', 'password' => 'unused'],
    ]);
    DB::table('roles')->insert([
        ['id' => 1, 'name' => 'user', 'guard_name' => 'web'],
        ['id' => 2, 'name' => 'admin', 'guard_name' => 'web'],
    ]);
    foreach ([1 => 1, 2 => 2, 3 => 2] as $userId => $roleId) {
        DB::table('model_has_roles')->insert(['model_id' => $userId, 'model_type' => User::class, 'role_id' => $roleId]);
    }
    DB::table('ticket_categories')->insert([
        'id' => 1, 'type' => 'Incident', 'main_category' => 'Perangkat', 'sub_category' => 'Printer', 'assigned_team' => 'helpdesk_l1',
    ]);
    DB::table('ticket_layers')->insert([
        'name' => 'Helpdesk L1', 'role_name' => 'helpdesk_l1', 'level' => 1, 'team_key' => 'helpdesk',
    ]);
    $this->actingAs(User::findOrFail(2));
});

afterEach(function () {
    Carbon::setTestNow();
    DB::disconnect('sqlite');
});

function expectedTicketWorkCategories(): array
{
    $categories = [
        'Helpdesk & User Support',
        'Email / Account Management',
        'Troubleshoot / Migrasi Sistem',
        'Server & Infrastruktur',
        'SOC / Keamanan Informasi',
        'Printer',
        'Network & Eskalasi',
        'Koordinasi, Project & Reporting',
    ];

    return array_combine($categories, $categories);
}

function ticketClosureAttributes(array $attributes = []): array
{
    return array_replace([
        'ticket_number' => 'CLOSURE-'.Str::uuid(),
        'type' => 'Incident',
        'category_id' => 1,
        'title' => 'Printer tidak tersedia',
        'description' => 'Printer tidak dapat digunakan dari komputer pengguna.',
        'location' => 'BSD',
        'requester_id' => 1,
        'requester_unit' => 'Finance & Accounting',
        'impact' => 'Medium',
        'urgency' => 'Low',
        'priority' => 'Low',
        'status' => 'Solved',
        'assigned_to' => 2,
        'assigned_group' => 'helpdesk_l1',
        'team_key' => 'helpdesk',
        'current_layer' => 1,
        'current_layer_entered_at' => '2026-12-07 08:00:00',
        'first_response_at' => '2026-12-07 08:10:00',
        'first_assigned_at' => '2026-12-07 08:10:00',
        'first_public_reply_at' => '2026-12-07 08:15:00',
        'sla_deadline' => '2026-12-07 17:00:00',
        'sla_achieved' => true,
        'solved_at' => '2026-12-07 08:50:00',
        'closed_at' => null,
        'resolution_note' => 'Koneksi printer dipulihkan.',
        'closure_note' => 'Historical closure note must remain readable.',
        'work_category' => null,
        'created_at' => '2026-12-07 08:00:00',
        'updated_at' => '2026-12-07 08:50:00',
    ], $attributes);
}

function makeTicketClosureFixture(array $attributes = []): Ticket
{
    return Ticket::findOrFail(DB::table('tickets')->insertGetId(ticketClosureAttributes($attributes)));
}

function ticketCloseAction(string $surface, Ticket $ticket): TestAction|string
{
    return $surface === 'table' ? TestAction::make('close')->table($ticket) : 'close';
}

it('offers exactly the eight requested work classifications', function () {
    expect(TicketClosure::options())->toBe(expectedTicketWorkCategories());
});

it('closes a ticket through the table or detail dropdown while preserving its original category and handling data', function (string $surface) {
    $ticket = makeTicketClosureFixture();
    DB::table('ticket_helpers')->insert(['ticket_id' => $ticket->id, 'user_id' => 3, 'added_by' => 2]);
    $historyId = DB::table('ticket_activities')->insertGetId([
        'ticket_id' => $ticket->id, 'user_id' => 2, 'action' => 'solved', 'description' => 'Existing handling history.',
    ]);
    $before = $ticket->getAttributes();
    $page = $surface === 'table'
        ? Livewire::test(ListTickets::class)
        : Livewire::test(ViewTicket::class, ['record' => $ticket->getKey()]);
    $page->mountAction(ticketCloseAction($surface, $ticket))
        ->assertFormFieldExists('work_category')
        ->assertFormFieldDoesNotExist('closure_note');
    $schemaName = $page->instance()->getMountedActionSchemaName();
    $fields = $page->instance()->{$schemaName}->getFlatFields(withHidden: false);

    expect(array_keys($fields))->toBe(['work_category'])
        ->and($fields['work_category'])->toBeInstanceOf(Select::class)
        ->and($fields['work_category']->isRequired())->toBeTrue()
        ->and($fields['work_category']->getOptions())->toBe(expectedTicketWorkCategories());

    $page->fillForm(['work_category' => 'Printer'])->callMountedAction()->assertHasNoActionErrors();
    $ticket->refresh();

    expect($ticket->status)->toBe('Closed')
        ->and($ticket->work_category)->toBe('Printer')
        ->and($ticket->closed_at->toDateTimeString())->toBe('2026-12-07 09:00:00')
        ->and($ticket->helpers()->pluck('users.id')->all())->toBe([3])
        ->and(DB::table('ticket_activities')->where('id', $historyId)->value('description'))->toBe('Existing handling history.')
        ->and($ticket->activities()->where('action', 'closed')->exists())->toBeTrue()
        ->and((new TicketsExport)->map($ticket)[3])->toBe('Printer');

    $after = $ticket->getAttributes();
    foreach (['status', 'closed_at', 'work_category', 'updated_at'] as $changed) {
        unset($before[$changed], $after[$changed]);
    }
    expect($after)->toBe($before);
})->with(['table action' => ['table'], 'detail header action' => ['detail']]);

it('requires a valid work category in both close dialogs', function (string $surface, ?string $category) {
    $ticket = makeTicketClosureFixture();
    $page = $surface === 'table'
        ? Livewire::test(ListTickets::class)
        : Livewire::test(ViewTicket::class, ['record' => $ticket->getKey()]);

    $page->callAction(ticketCloseAction($surface, $ticket), data: ['work_category' => $category])
        ->assertHasActionErrors(['work_category']);

    expect($ticket->fresh()->status)->toBe('Solved')
        ->and($ticket->fresh()->work_category)->toBeNull()
        ->and($ticket->fresh()->closed_at)->toBeNull();
})->with([
    'table missing selection' => ['table', null],
    'table invalid selection' => ['table', 'Other work'],
    'detail missing selection' => ['detail', null],
    'detail invalid selection' => ['detail', 'Other work'],
]);

it('does not expose close actions to a requester', function (string $surface) {
    $ticket = makeTicketClosureFixture();
    $this->actingAs(User::findOrFail(1));
    $page = $surface === 'table'
        ? Livewire::test(ListTickets::class)
        : Livewire::test(ViewTicket::class, ['record' => $ticket->getKey()]);

    $page->assertActionDoesNotExist(ticketCloseAction($surface, $ticket));
})->with(['table' => ['table'], 'detail' => ['detail']]);

it('rejects a requester or a staff member outside the tickets current scope on the server', function (int $userId) {
    $ticket = makeTicketClosureFixture();
    $this->actingAs(User::findOrFail($userId));

    expect(fn () => TicketClosure::close($ticket, 'Printer'))->toThrow(AuthorizationException::class)
        ->and($ticket->fresh()->status)->toBe('Solved')
        ->and($ticket->fresh()->work_category)->toBeNull();
})->with(['requester' => [1], 'unassigned staff member' => [3]]);

it('rechecks the current ticket status instead of closing a stale solved snapshot', function () {
    $ticket = makeTicketClosureFixture();
    DB::table('tickets')->where('id', $ticket->id)->update(['status' => 'In Progress']);

    expect(fn () => TicketClosure::close($ticket, 'Printer'))->toThrow(ValidationException::class)
        ->and($ticket->fresh()->status)->toBe('In Progress')
        ->and($ticket->fresh()->closed_at)->toBeNull();
});

it('rechecks current assignment instead of retaining a stale staffs authorization', function () {
    $ticket = makeTicketClosureFixture();
    DB::table('tickets')->where('id', $ticket->id)->update(['assigned_to' => 3]);

    expect(fn () => TicketClosure::close($ticket, 'Printer'))->toThrow(AuthorizationException::class)
        ->and($ticket->fresh()->status)->toBe('Solved')
        ->and($ticket->fresh()->work_category)->toBeNull();
});

it('prevents direct model creation or transition to Closed without a valid work classification', function (bool $creating, ?string $category) {
    $ticket = $creating ? null : makeTicketClosureFixture();
    $errors = [];

    try {
        if ($creating) {
            Ticket::create(ticketClosureAttributes(['status' => 'Closed', 'work_category' => $category]));
        } else {
            $ticket->update(['status' => 'Closed', 'work_category' => $category]);
        }
    } catch (ValidationException $exception) {
        $errors = $exception->errors();
    }

    expect($errors)->toHaveKey('work_category')
        ->and(Ticket::query()->count())->toBe($creating ? 0 : 1);
    if ($ticket !== null) {
        expect($ticket->fresh()->status)->toBe('Solved');
    }
})->with([
    'new Closed without category' => [true, null],
    'new Closed with invalid category' => [true, 'Other work'],
    'Closed transition without category' => [false, null],
    'Closed transition with invalid category' => [false, 'Other work'],
]);

it('prevents clearing or replacing a Closed tickets classification with an invalid value', function (?string $category) {
    $ticket = makeTicketClosureFixture(['status' => 'Closed', 'work_category' => 'Printer', 'closed_at' => now()]);

    expect(fn () => $ticket->update(['work_category' => $category]))->toThrow(ValidationException::class)
        ->and($ticket->fresh()->work_category)->toBe('Printer');
})->with(['clear classification' => [null], 'invalid classification' => ['Other work']]);

it('requires the work classification when staff bypass the Close action using the edit status field', function () {
    $ticket = makeTicketClosureFixture();
    $page = Livewire::test(EditTicket::class, ['record' => $ticket->getKey()])
        ->assertFormFieldIsVisible('work_category')
        ->fillForm(['status' => 'Closed', 'work_category' => null])
        ->call('save')
        ->assertHasFormErrors(['work_category']);

    expect($ticket->fresh()->status)->toBe('Solved');

    $page->fillForm(['work_category' => 'Printer'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($ticket->fresh()->status)->toBe('Closed')
        ->and($ticket->fresh()->work_category)->toBe('Printer')
        ->and($ticket->fresh()->category_id)->toBe(1);
});

it('keeps unchanged legacy Closed tickets editable and their historical closure notes readonly', function () {
    $ticket = makeTicketClosureFixture(['status' => 'Closed', 'closed_at' => '2026-12-06 16:00:00']);

    Livewire::test(EditTicket::class, ['record' => $ticket->getKey()])
        ->assertFormFieldIsVisible('closure_note')
        ->assertFormFieldIsDisabled('closure_note')
        ->fillForm(['description' => 'Additional context for the legacy record.'])
        ->set('data.closure_note', 'Forged replacement note')
        ->call('save')
        ->assertHasNoFormErrors();

    expect($ticket->fresh()->status)->toBe('Closed')
        ->and($ticket->fresh()->work_category)->toBeNull()
        ->and($ticket->fresh()->description)->toBe('Additional context for the legacy record.')
        ->and($ticket->fresh()->closure_note)->toBe('Historical closure note must remain readable.');
});

it('retains the work classification on reopen and lets the next close confirm or change it', function () {
    $ticket = makeTicketClosureFixture(['status' => 'Closed', 'work_category' => 'Printer', 'closed_at' => now()]);

    Livewire::test(ViewTicket::class, ['record' => $ticket->getKey()])->callAction('reopen')->assertHasNoActionErrors();

    expect($ticket->fresh()->status)->toBe('Reopened')
        ->and($ticket->fresh()->work_category)->toBe('Printer');

    DB::table('tickets')->where('id', $ticket->id)->update(['status' => 'Solved', 'solved_at' => now()]);
    Livewire::test(ViewTicket::class, ['record' => $ticket->getKey()])
        ->mountAction('close')
        ->assertActionDataSet(['work_category' => 'Printer'])
        ->fillForm(['work_category' => 'Network & Eskalasi'])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($ticket->fresh()->status)->toBe('Closed')
        ->and($ticket->fresh()->work_category)->toBe('Network & Eskalasi')
        ->and($ticket->fresh()->category_id)->toBe(1);
});
