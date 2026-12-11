<?php

use App\Filament\Resources\TicketResource\Pages\CreateTicket;
use App\Filament\Resources\TicketResource\Pages\EditTicket;
use App\Filament\Resources\TicketResource\Pages\ListTickets;
use App\Filament\Resources\TicketResource\Pages\ViewTicket;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Tickets\TicketCategorySelection;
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

    foreach ([
        '0001_01_01_000000_create_users_table.php',
        '2026_05_07_074158_create_permission_tables.php',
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
        ['id' => 1, 'name' => 'Requester', 'email' => 'category-requester@example.test', 'password' => 'unused'],
        ['id' => 2, 'name' => 'Admin', 'email' => 'category-admin@example.test', 'password' => 'unused'],
        ['id' => 3, 'name' => 'Approver', 'email' => 'category-approver@example.test', 'password' => 'unused'],
    ]);
    DB::table('roles')->insert([
        ['id' => 1, 'name' => 'user', 'guard_name' => 'web'],
        ['id' => 2, 'name' => 'admin', 'guard_name' => 'web'],
        ['id' => 3, 'name' => 'approver', 'guard_name' => 'web'],
    ]);
    foreach ([1 => 1, 2 => 2, 3 => 3] as $userId => $roleId) {
        DB::table('model_has_roles')->insert(['model_id' => $userId, 'model_type' => User::class, 'role_id' => $roleId]);
    }
    DB::table('ticket_types')->insert([
        ['name' => 'Retired Type', 'is_active' => false, 'it_only' => false, 'sort_order' => 3],
        ['name' => 'Internal Work', 'is_active' => true, 'it_only' => true, 'sort_order' => 4],
    ]);
    DB::table('ticket_categories')->insert(array_map(fn (array $category): array => array_replace([
        'id' => null,
        'type' => 'Incident',
        'main_category' => 'Network',
        'sub_category' => 'Connection',
        'is_active' => true,
        'assigned_team' => 'helpdesk_l1',
        'deleted_at' => null,
    ], $category), [
        ['id' => 1],
        ['id' => 2, 'type' => 'Service Request', 'main_category' => 'Access', 'sub_category' => 'Mailbox', 'assigned_team' => 'm365_team'],
        ['id' => 3, 'main_category' => 'Historical', 'sub_category' => 'Inactive category', 'is_active' => false],
        ['id' => 4, 'main_category' => 'Historical', 'sub_category' => 'Deleted category', 'deleted_at' => now()],
        ['id' => 5, 'type' => 'Retired Type', 'main_category' => 'Historical', 'sub_category' => 'Inactive type'],
        ['id' => 6, 'type' => 'Internal Work', 'main_category' => 'Internal', 'sub_category' => 'Maintenance'],
        ['id' => 7, 'type' => 'Missing Type', 'main_category' => 'Unconfigured', 'sub_category' => 'Missing type'],
    ]));
    DB::table('ticket_categories')->where('id', 6)->update(['it_only' => true]);
    DB::table('ticket_layers')->insert([
        ['name' => 'Helpdesk L1', 'role_name' => 'helpdesk_l1', 'level' => 1, 'team_key' => 'helpdesk'],
        ['name' => 'Microsoft 365', 'role_name' => 'm365_team', 'level' => 1, 'team_key' => 'm365'],
    ]);
});

afterEach(fn () => DB::disconnect('sqlite'));

function categorySelectionCreateData(array $attributes = []): array
{
    return array_replace([
        'category_id' => 2,
        'description' => 'Please help with the requested access.',
        'location' => 'BSD',
        'requester_unit' => 'Finance & Accounting',
        'urgency' => 'Low',
    ], $attributes);
}

function makeCategorySelectionTicket(array $attributes = []): Ticket
{
    $id = DB::table('tickets')->insertGetId(array_replace([
        'ticket_number' => 'CATEGORY-'.Str::uuid(),
        'type' => 'Incident',
        'category_id' => 1,
        'title' => 'Saved report',
        'description' => 'The reported issue needs attention.',
        'location' => 'BSD',
        'requester_id' => 1,
        'requester_unit' => 'Finance & Accounting',
        'impact' => 'Medium',
        'urgency' => 'Low',
        'status' => 'New',
        'assigned_group' => 'helpdesk_l1',
        'team_key' => 'helpdesk',
        'current_layer' => 1,
        'current_layer_entered_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ], $attributes));

    return Ticket::findOrFail($id);
}

it('shows one category selector without a separate type field on requester and staff forms', function (int $userId, array $expectedCategories) {
    $page = Livewire::actingAs(User::findOrFail($userId))->test(CreateTicket::class)
        ->assertFormFieldIsVisible('category_id')
        ->assertFormFieldDoesNotExist('title')
        ->assertFormFieldDoesNotExist('type');

    $category = $page->instance()->form->getFlatFields(withHidden: false)['category_id'];
    $options = $category->getOptions();

    expect($category->getLabel())->toBe('Kategori')
        ->and(array_keys($options))->toEqualCanonicalizing($expectedCategories)
        ->and($options[1])->toContain('Network', 'Connection')
        ->and($options[2])->toContain('Access', 'Mailbox');
})->with([
    'requester' => [1, [1, 2]],
    'IT staff' => [2, [1, 2, 6]],
    'non-IT approver' => [3, [1, 2]],
]);

it('derives the ticket type from the selected category with no client type or a forged client type', function (int $userId, ?string $postedType) {
    $page = Livewire::actingAs(User::findOrFail($userId))->test(CreateTicket::class)
        ->fillForm(categorySelectionCreateData());

    if ($postedType !== null) {
        $page->set('data.type', $postedType);
    }

    $page->call('create')->assertHasNoFormErrors();

    $ticket = Ticket::query()->sole();

    expect($ticket->category_id)->toBe(2)
        ->and($ticket->type)->toBe('Service Request')
        ->and($ticket->title)->toBe('Please help with the requested access.')
        ->and($ticket->requester_id)->toBe($userId)
        ->and($ticket->assigned_group)->toBe('m365_team');
})->with([
    'requester without type' => [1, null],
    'staff without type' => [2, null],
    'requester forged type' => [1, 'Incident'],
    'staff forged type' => [2, 'Incident'],
]);

it('generates a title from the description and ignores a posted title when creating a requester or staff ticket', function (int $userId) {
    Livewire::actingAs(User::findOrFail($userId))->test(CreateTicket::class)
        ->fillForm(categorySelectionCreateData(['description' => "  Laporan\tperangkat\nbermasalah.  "]))
        ->set('data.title', 'Forged title')
        ->call('create')
        ->assertHasNoFormErrors();

    $ticket = Ticket::query()->sole();

    expect($ticket->title)->toBe('Laporan perangkat bermasalah.')
        ->and($ticket->description)->toBe("Laporan\tperangkat\nbermasalah.");
})->with(['requester' => [1], 'staff' => [2]]);

it('generates a plain title from an HTML description while retaining the complete trimmed description', function () {
    $description = "<p>Email&nbsp; kampus &amp; akun</p>\n  tidak\tbisa dibuka.";

    Livewire::actingAs(User::findOrFail(1))->test(CreateTicket::class)
        ->fillForm(categorySelectionCreateData(['description' => '  '.$description.'  ']))
        ->call('create')
        ->assertHasNoFormErrors();

    $ticket = Ticket::query()->sole();

    expect($ticket->title)->toBe('Email kampus & akun tidak bisa dibuka.')
        ->and($ticket->description)->toBe($description);
});

it('limits a generated Unicode title without truncating the original description', function () {
    $description = str_repeat("\u{00E9}", 300)."\nDetail masalah tetap tersimpan lengkap.";

    Livewire::actingAs(User::findOrFail(2))->test(CreateTicket::class)
        ->fillForm(categorySelectionCreateData(['description' => $description]))
        ->call('create')
        ->assertHasNoFormErrors();

    $ticket = Ticket::query()->sole();

    expect(Str::length($ticket->title))->toBeLessThanOrEqual(255)
        ->and($ticket->title)->toStartWith(str_repeat("\u{00E9}", 240))
        ->and($ticket->description)->toBe($description);
});

it('keeps a nonblank HTML-only description with a usable fallback title', function () {
    Livewire::actingAs(User::findOrFail(1))->test(CreateTicket::class)
        ->fillForm(categorySelectionCreateData(['description' => '  <p><br></p>  ']))
        ->call('create')
        ->assertHasNoFormErrors();

    $ticket = Ticket::query()->sole();

    expect($ticket->title)->toBe('Laporan masalah')
        ->and($ticket->description)->toBe('<p><br></p>');
});

it('rejects missing and whitespace-only descriptions without creating a ticket', function (int $userId, ?string $description) {
    Livewire::actingAs(User::findOrFail($userId))->test(CreateTicket::class)
        ->fillForm(categorySelectionCreateData(['description' => $description]))
        ->set('data.title', 'A posted title cannot replace the required description')
        ->call('create')
        ->assertHasFormErrors(['description']);

    expect(Ticket::query()->count())->toBe(0);
})->with([
    'requester missing description' => [1, null],
    'requester empty description' => [1, ''],
    'requester whitespace description' => [1, " \t\n "],
    'staff missing description' => [2, null],
    'staff empty description' => [2, ''],
    'staff whitespace description' => [2, " \t\n "],
]);

it('rejects unavailable category choices before creating a ticket', function (int $userId, ?int $categoryId) {
    Livewire::actingAs(User::findOrFail($userId))->test(CreateTicket::class)
        ->fillForm(categorySelectionCreateData(['category_id' => $categoryId]))
        ->call('create')
        ->assertHasFormErrors(['category_id']);

    expect(Ticket::query()->count())->toBe(0);
})->with([
    'missing category' => [1, null],
    'unknown category' => [1, 999],
    'inactive category' => [1, 3],
    'deleted category' => [1, 4],
    'inactive type' => [1, 5],
    'IT-only category for requester' => [1, 6],
    'IT-only category for non-IT staff' => [3, 6],
    'category without configured type' => [1, 7],
]);

it('allows IT staff to choose an IT-only category', function () {
    Livewire::actingAs(User::findOrFail(2))->test(CreateTicket::class)
        ->fillForm(categorySelectionCreateData(['category_id' => 6]))
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Ticket::query()->sole()->type)->toBe('Internal Work');
});

it('uses the category IT-only flag for requester approver and admin options and server validation', function (int $userId, bool $allowed) {
    DB::table('ticket_categories')->where('id', 1)->update(['it_only' => true]);
    $this->actingAs(User::findOrFail($userId));

    expect(array_key_exists(1, TicketCategorySelection::options()))->toBe($allowed);

    $errors = [];
    $data = null;

    try {
        $data = TicketCategorySelection::apply(['category_id' => 1]);
    } catch (ValidationException $exception) {
        $errors = $exception->errors();
    }

    if ($allowed) {
        expect($data['type'])->toBe('Incident')->and($errors)->toBe([]);
    } else {
        expect($errors)->toHaveKey('data.category_id');
    }
})->with(['requester' => [1, false], 'non-IT approver' => [3, false], 'IT admin' => [2, true]]);

it('lets public category flags override an old IT-only type when requesters and approvers create tickets', function (int $userId) {
    DB::table('ticket_categories')->where('id', 6)->update(['it_only' => false]);
    $this->actingAs(User::findOrFail($userId));

    expect(TicketCategorySelection::options())->toHaveKey(6);

    Livewire::actingAs(User::findOrFail($userId))->test(CreateTicket::class)
        ->fillForm(categorySelectionCreateData(['category_id' => 6]))
        ->call('create')
        ->assertHasNoFormErrors();

    $ticket = Ticket::query()->sole();

    expect($ticket->category_id)->toBe(6)
        ->and($ticket->type)->toBe('Internal Work')
        ->and($ticket->requester_id)->toBe($userId);
})->with(['requester' => [1], 'non-IT approver' => [3]]);

it('enforces category availability on the server even when the original ticket type would not change', function (int $categoryId) {
    $this->actingAs(User::findOrFail(1));
    $ticket = makeCategorySelectionTicket();
    $errors = [];

    try {
        TicketCategorySelection::apply(['category_id' => $categoryId, 'type' => 'Incident'], $ticket);
    } catch (ValidationException $exception) {
        $errors = $exception->errors();
    }

    expect($errors)->toHaveKey('data.category_id')
        ->and($ticket->fresh()->category_id)->toBe(1);
})->with(['inactive category' => [3], 'deleted category' => [4]]);

it('ignores an explicit posted type when normalizing the selected category on the server', function () {
    $this->actingAs(User::findOrFail(1));

    $data = TicketCategorySelection::apply(['category_id' => 2, 'type' => 'Internal Work', 'description' => 'Keep the original description.']);

    expect($data['type'])->toBe('Service Request')
        ->and($data['category_id'])->toBe(2)
        ->and($data['description'])->toBe('Keep the original description.');
});

it('updates the derived type when a requester or staff member changes a tickets category', function (int $userId) {
    $ticket = makeCategorySelectionTicket(['assigned_to' => $userId === 2 ? 2 : null]);

    Livewire::actingAs(User::findOrFail($userId))->test(EditTicket::class, ['record' => $ticket->getKey()])
        ->assertFormFieldDoesNotExist('type')
        ->assertFormFieldIsVisible('title')
        ->fillForm(['category_id' => 2])
        ->set('data.type', 'Incident')
        ->call('save')
        ->assertHasNoFormErrors();

    expect($ticket->fresh()->category_id)->toBe(2)
        ->and($ticket->fresh()->type)->toBe('Service Request')
        ->and($ticket->fresh()->title)->toBe('Saved report');
})->with(['requester' => [1], 'staff' => [2]]);

it('keeps an unchanged historical category readable and preserves its original type during unrelated edits', function (int $categoryId, string $type) {
    $ticket = makeCategorySelectionTicket(['category_id' => $categoryId, 'type' => $type]);

    Livewire::actingAs(User::findOrFail(1))->test(ViewTicket::class, ['record' => $ticket->getKey()])
        ->assertFormSet(['category_id' => $categoryId])
        ->assertFormFieldIsVisible('title')
        ->assertFormFieldDoesNotExist('type');

    $page = Livewire::actingAs(User::findOrFail(1))->test(EditTicket::class, ['record' => $ticket->getKey()])
        ->assertFormSet(['category_id' => $categoryId]);
    $category = $page->instance()->form->getFlatFields(withHidden: false)['category_id'];
    expect($category->getOptions())->toHaveKey($categoryId);

    $page->fillForm(['description' => 'Additional context for the existing report.'])
        ->set('data.type', 'Service Request')
        ->call('save')
        ->assertHasNoFormErrors();

    expect($ticket->fresh()->category_id)->toBe($categoryId)
        ->and($ticket->fresh()->type)->toBe($type)
        ->and($ticket->fresh()->title)->toBe('Saved report')
        ->and($ticket->fresh()->description)->toBe('Additional context for the existing report.');
})->with([
    'inactive category' => [3, 'Incident'],
    'deleted category' => [4, 'Incident'],
    'inactive type' => [5, 'Retired Type'],
    'formerly accessible IT-only category' => [6, 'Internal Work'],
]);

it('lists and filters by category without a separate type column or filter', function () {
    $incident = makeCategorySelectionTicket();
    $request = makeCategorySelectionTicket(['category_id' => 2, 'type' => 'Service Request']);

    $page = Livewire::actingAs(User::findOrFail(1))->test(ListTickets::class)
        ->assertTableColumnDoesNotExist('type')
        ->assertTableFilterExists('category_id')
        ->assertCanSeeTableRecords([$incident, $request]);

    expect($page->instance()->getTable()->getFilter('type'))->toBeNull();
    $column = $page->instance()->getTable()->getColumn('category.main_category');
    $column->record($incident);
    $column->clearCachedState();
    expect($column->getState())->toContain('Network', 'Connection');

    $page->searchTable('Connection')
        ->assertCanSeeTableRecords([$incident])
        ->assertCanNotSeeTableRecords([$request]);

    $page->searchTable('')
        ->filterTable('category_id', 2)
        ->assertCanSeeTableRecords([$request])
        ->assertCanNotSeeTableRecords([$incident]);
});

it('offers only the three urgency labels and saves staff selections with their original priority meaning', function (string $urgency, string $priority) {
    $page = Livewire::actingAs(User::findOrFail(2))->test(CreateTicket::class)
        ->assertFormFieldIsVisible('urgency');
    $field = $page->instance()->form->getFlatFields(withHidden: false)['urgency'];

    expect($field->getOptions())->toBe([
        'Low' => 'Minor',
        'Medium' => 'Moderate',
        'High' => 'Major',
    ]);

    $page->fillForm(categorySelectionCreateData(['urgency' => $urgency]))
        ->call('create')
        ->assertHasNoFormErrors();

    $ticket = Ticket::query()->sole();

    expect($ticket->urgency)->toBe($urgency)
        ->and($ticket->impact)->toBe('Medium')
        ->and($ticket->priority)->toBe($priority);
})->with([
    'Minor' => ['Low', 'Low'],
    'Moderate' => ['Medium', 'Medium'],
    'Major' => ['High', 'Medium'],
]);

it('displays legacy Critical urgency as Major while preserving it during unrelated edits', function () {
    $ticket = makeCategorySelectionTicket(['urgency' => 'Critical', 'priority' => 'High', 'assigned_to' => 2]);

    Livewire::actingAs(User::findOrFail(2))->test(EditTicket::class, ['record' => $ticket->getKey()])
        ->assertFormSet(['urgency' => 'High'])
        ->fillForm(['description' => 'Additional context without changing the urgency.'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($ticket->fresh()->urgency)->toBe('Critical')
        ->and($ticket->fresh()->priority)->toBe('High')
        ->and($ticket->fresh()->description)->toBe('Additional context without changing the urgency.');
});

it('saves an explicit lower urgency choice on a legacy Critical ticket', function (string $urgency, string $priority) {
    $ticket = makeCategorySelectionTicket(['urgency' => 'Critical', 'priority' => 'High', 'assigned_to' => 2]);

    Livewire::actingAs(User::findOrFail(2))->test(EditTicket::class, ['record' => $ticket->getKey()])
        ->assertFormSet(['urgency' => 'High'])
        ->fillForm(['urgency' => $urgency])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($ticket->fresh()->urgency)->toBe($urgency)
        ->and($ticket->fresh()->priority)->toBe($priority);
})->with([
    'Minor' => ['Low', 'Low'],
    'Moderate' => ['Medium', 'Medium'],
]);

it('rejects forged urgency choices before creating a staff ticket', function (string $urgency) {
    Livewire::actingAs(User::findOrFail(2))->test(CreateTicket::class)
        ->fillForm(categorySelectionCreateData(['urgency' => $urgency]))
        ->call('create')
        ->assertHasFormErrors(['urgency']);

    expect(Ticket::query()->count())->toBe(0);
})->with([
    'removed Critical choice' => ['Critical'],
    'unknown choice' => ['Urgent'],
]);

it('displays priority labels while retaining the calculated priority and badge color', function (string $impact, string $urgency, string $priority, string $label, string $color) {
    $ticket = makeCategorySelectionTicket([
        'impact' => $impact,
        'urgency' => $urgency,
        'priority' => $priority,
        'assigned_to' => 2,
    ]);

    $page = Livewire::actingAs(User::findOrFail(2))->test(ListTickets::class)
        ->assertCanSeeTableRecords([$ticket])
        ->assertTableColumnStateSet('priority', $priority, $ticket)
        ->assertTableColumnFormattedStateSet('priority', $label, $ticket);

    $column = $page->instance()->getTable()->getColumn('priority');

    expect($column->getColor($priority))->toBe($color)
        ->and($ticket->fresh()->priority)->toBe($priority);
})->with([
    'Minor priority' => ['Medium', 'Low', 'Low', 'Minor', 'gray'],
    'Moderate priority' => ['Medium', 'Medium', 'Medium', 'Moderate', 'info'],
    'Major priority' => ['High', 'Medium', 'High', 'Major', 'warning'],
    'legacy Critical priority' => ['Critical', 'High', 'Critical', 'Major', 'danger'],
]);

it('filters the three priority labels with Major including both High and legacy Critical tickets', function () {
    $minor = makeCategorySelectionTicket(['urgency' => 'Low', 'priority' => 'Low', 'assigned_to' => 2]);
    $moderate = makeCategorySelectionTicket(['urgency' => 'Medium', 'priority' => 'Medium', 'assigned_to' => 2]);
    $major = makeCategorySelectionTicket(['impact' => 'High', 'urgency' => 'Medium', 'priority' => 'High', 'assigned_to' => 2]);
    $critical = makeCategorySelectionTicket(['impact' => 'Critical', 'urgency' => 'High', 'priority' => 'Critical', 'assigned_to' => 2]);

    $page = Livewire::actingAs(User::findOrFail(2))->test(ListTickets::class)
        ->assertTableFilterExists('priority')
        ->assertCanSeeTableRecords([$minor, $moderate, $major, $critical]);

    expect($page->instance()->getTable()->getFilter('priority')->getOptions())->toBe([
        'Low' => 'Minor',
        'Medium' => 'Moderate',
        'High' => 'Major',
    ]);

    $page->filterTable('priority', 'High')
        ->assertCanSeeTableRecords([$major, $critical])
        ->assertCanNotSeeTableRecords([$minor, $moderate]);

    $page->filterTable('priority', 'Medium')
        ->assertCanSeeTableRecords([$moderate])
        ->assertCanNotSeeTableRecords([$minor, $major, $critical]);

    $page->filterTable('priority', 'Low')
        ->assertCanSeeTableRecords([$minor])
        ->assertCanNotSeeTableRecords([$moderate, $major, $critical]);
});
