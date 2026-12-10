<?php

use App\Filament\Resources\TicketResource\Pages\CreateTicket;
use App\Filament\Resources\TicketResource\Pages\ViewTicket;
use App\Models\Ticket;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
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
        ['id' => 1, 'name' => 'Requester', 'email' => 'requester-unit@example.test', 'password' => 'unused'],
        ['id' => 2, 'name' => 'Admin', 'email' => 'admin-unit@example.test', 'password' => 'unused'],
    ]);
    DB::table('roles')->insert([
        ['id' => 1, 'name' => 'user', 'guard_name' => 'web'],
        ['id' => 2, 'name' => 'admin', 'guard_name' => 'web'],
    ]);
    DB::table('model_has_roles')->insert([
        ['model_id' => 1, 'model_type' => User::class, 'role_id' => 1],
        ['model_id' => 2, 'model_type' => User::class, 'role_id' => 2],
    ]);
    DB::table('ticket_categories')->insert([
        'id' => 1,
        'type' => 'Incident',
        'main_category' => 'IT',
        'sub_category' => 'Network',
        'is_active' => true,
    ]);
});

afterEach(fn () => DB::disconnect('sqlite'));

function ticketRequesterUnitCreateData(): array
{
    return [
        'type' => 'Incident',
        'category_id' => 1,
        'title' => 'Network problem',
        'description' => 'The network cannot be reached.',
        'location' => 'BSD',
        'urgency' => 'Low',
    ];
}

it('creates a ticket from a preset or custom unit on both requester and staff forms', function (int $userId, string $choice, ?string $custom, string $expected) {
    $page = Livewire::actingAs(User::findOrFail($userId))->test(CreateTicket::class)
        ->assertFormFieldIsVisible('requester_unit')
        ->assertFormFieldIsHidden('requester_unit_custom')
        ->fillForm(ticketRequesterUnitCreateData() + ['requester_unit' => $choice]);

    if ($custom !== null) {
        $page->assertFormFieldIsHidden('requester_unit')
            ->assertFormFieldIsVisible('requester_unit_custom')
            ->set('data.requester_unit_custom', $custom);
    }

    $page->call('create')->assertHasNoFormErrors();

    $ticket = Ticket::query()->sole();
    expect($ticket->requester_unit)->toBe($expected);
    expect($ticket->requester_id)->toBe($userId);
})->with([
    'requester, preset' => [1, 'Finance & Accounting', null, 'Finance & Accounting'],
    'staff, preset' => [2, 'IT Infra', null, 'IT Infra'],
    'requester, custom' => [1, '__other__', '  Unit Inovasi  ', 'Unit Inovasi'],
    'staff, custom' => [2, '__other__', '  Lab Baru  ', 'Lab Baru'],
]);

it('returns from the custom unit field to the dropdown and saves the new choice', function () {
    Livewire::actingAs(User::findOrFail(1))->test(CreateTicket::class)
        ->fillForm(ticketRequesterUnitCreateData() + ['requester_unit' => '__other__'])
        ->set('data.requester_unit_custom', 'Unsaved custom unit')
        ->callAction(TestAction::make('chooseRequesterUnit')->schemaComponent('requester_unit_custom', 'form'))
        ->assertFormFieldIsVisible('requester_unit')
        ->assertFormFieldIsHidden('requester_unit_custom')
        ->assertSet('data.requester_unit', null)
        ->set('data.requester_unit', 'Perpustakaan')
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Ticket::query()->sole()->requester_unit)->toBe('Perpustakaan');
});

it('rejects missing units, unknown options, and blank custom names before creating a ticket', function (?string $choice, ?string $custom, string $invalidField) {
    Livewire::actingAs(User::findOrFail(1))->test(CreateTicket::class)
        ->fillForm(ticketRequesterUnitCreateData() + ['requester_unit' => $choice, 'requester_unit_custom' => $custom])
        ->call('create')
        ->assertHasFormErrors([$invalidField]);

    expect(Ticket::query()->count())->toBe(0);
})->with([
    'missing selection' => [null, null, 'requester_unit'],
    'unknown selection' => ['Unknown posted choice', null, 'requester_unit'],
    'missing custom name' => ['__other__', null, 'requester_unit_custom'],
    'whitespace custom name' => ['__other__', '   ', 'requester_unit_custom'],
]);

it('keeps legacy unit names readable on the ticket detail', function () {
    $id = DB::table('tickets')->insertGetId([
        ...ticketRequesterUnitCreateData(),
        'ticket_number' => 'OLD-001',
        'requester_id' => 1,
        'requester_unit' => 'Old Unit Name',
        'impact' => 'Medium',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    Livewire::actingAs(User::findOrFail(1))->test(ViewTicket::class, ['record' => $id])
        ->assertFormSet(['requester_unit' => 'Old Unit Name']);
});
