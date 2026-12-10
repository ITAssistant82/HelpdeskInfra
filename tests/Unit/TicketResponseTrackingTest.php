<?php

use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\TicketLayer;
use App\Models\User;
use App\Services\TicketResponseTracker;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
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
    Carbon::setTestNow(Carbon::parse('2026-12-02 09:00:00', 'Asia/Jakarta'));

    // Use only the real ticket-related migrations; unrelated assets and MySQL-only
    // historical foreign-key changes are outside this feature's test database.
    foreach ([
        '0001_01_01_000000_create_users_table.php',
        '2026_05_07_074158_create_permission_tables.php',
        '2026_05_20_000002_create_ticket_categories_table.php',
        '2026_05_20_000003_create_tickets_table.php',
        '2026_05_20_000004_create_ticket_comments_table.php',
        '2026_05_20_000005_create_ticket_activities_table.php',
        '2026_05_20_000006_create_category_approvers_table.php',
        '2026_05_20_000007_create_ticket_approvals_table.php',
        '2026_06_11_041158_create_ticket_layers_table.php',
        '2026_06_11_043356_add_team_key_and_current_layer_to_tickets_table.php',
        '2026_06_11_050001_add_current_layer_entered_at_to_tickets_table.php',
        '2026_06_30_000001_create_ticket_helpers_table.php',
        '2026_08_04_000001_create_ticket_escalation_exclusions_table.php',
        '2026_09_07_000002_add_soft_deletes_to_ticket_categories_table.php',
        '2026_09_07_000003_create_ticket_types_table.php',
        '2026_09_08_000001_add_it_only_to_ticket_types_table.php',
        '2026_12_02_000001_add_ticket_response_tracking.php',
        '2026_12_07_000002_add_it_only_to_ticket_categories_table.php',
        '2026_12_07_000003_add_work_category_to_tickets_table.php',
    ] as $filename) {
        (require database_path('migrations/'.$filename))->up();
    }

    Schema::table('ticket_comments', function ($table) {
        $table->unsignedBigInteger('user_id')->nullable()->change();
    });

    foreach ([1 => 'Requester', 2 => 'Technician', 3 => 'Other user', 4 => 'Second technician'] as $id => $name) {
        DB::table('users')->insert([
            'id' => $id,
            'name' => $name,
            'email' => 'response-'.$id.'@example.test',
            'password' => 'unused-test-password',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
    DB::table('roles')->insert([
        ['id' => 1, 'name' => 'user', 'guard_name' => 'web'],
        ['id' => 2, 'name' => 'admin', 'guard_name' => 'web'],
    ]);
    foreach ([1 => 1, 2 => 2, 3 => 1, 4 => 2] as $userId => $roleId) {
        DB::table('model_has_roles')->insert(['model_id' => $userId, 'model_type' => User::class, 'role_id' => $roleId]);
    }
    DB::table('ticket_categories')->insert([
        'id' => 1,
        'type' => 'Incident',
        'main_category' => 'IT',
        'sub_category' => 'Network',
    ]);
    Auth::setUser(User::findOrFail(1));
});

afterEach(function () {
    Carbon::setTestNow();
    DB::disconnect('sqlite');
});

function makeTicketResponseFixture(array $attributes = []): Ticket
{
    $id = DB::table('tickets')->insertGetId(array_merge([
        'ticket_number' => 'RESPONSE-'.Str::uuid(),
        'type' => 'Incident',
        'category_id' => 1,
        'title' => 'Network issue',
        'description' => 'Cannot access the network',
        'location' => 'BSD',
        'requester_id' => 1,
        'requester_unit' => 'IT',
        'impact' => 'Medium',
        'status' => 'New',
        'created_at' => now(),
        'updated_at' => now(),
    ], $attributes));

    return Ticket::findOrFail($id);
}

function addTicketResponseComment(Ticket $ticket, ?int $userId, bool $internal = false): TicketComment
{
    return $ticket->comments()->create([
        'user_id' => $userId,
        'content' => $internal ? 'Private investigation note' : 'We are checking the connection.',
        'is_internal' => $internal,
    ]);
}

function addTicketResponseActivity(Ticket $ticket, string $at, array $oldValues, array $newValues, string $action = 'assigned'): void
{
    DB::table('ticket_activities')->insert([
        'ticket_id' => $ticket->id,
        'user_id' => 2,
        'action' => $action,
        'description' => 'Historical ticket update',
        'old_values' => json_encode($oldValues),
        'new_values' => json_encode($newValues),
        'created_at' => $at,
        'updated_at' => $at,
    ]);
}

it('records only a public staff reply and leaves ticket workflow, SLA and update time untouched', function () {
    $ticket = makeTicketResponseFixture([
        'status' => 'In Progress',
        'first_response_at' => '2026-12-02 09:05:00',
        'sla_deadline' => '2026-12-03 17:00:00',
        'sla_achieved' => false,
    ]);
    $before = $ticket->getAttributes();

    Carbon::setTestNow('2026-12-02 09:10:00');
    addTicketResponseComment($ticket, 1);
    addTicketResponseComment($ticket, 3);
    addTicketResponseComment($ticket, 2, internal: true);
    addTicketResponseComment($ticket, null);
    expect($ticket->fresh()->first_public_reply_at)->toBeNull();

    Carbon::setTestNow('2026-12-02 09:15:00');
    addTicketResponseComment($ticket, 2);
    $after = $ticket->fresh()->getAttributes();

    expect($after['first_public_reply_at'])->toBe('2026-12-02 09:15:00');
    unset($before['first_public_reply_at'], $after['first_public_reply_at']);
    expect($after)->toBe($before);
    expect(DB::table('ticket_activities')->count())->toBe(0);
    Notification::assertNothingSent();
});

it('does not count a staff requester replying to their own ticket as a team response', function () {
    $ticket = makeTicketResponseFixture(['requester_id' => 2]);
    addTicketResponseComment($ticket, 2);
    expect($ticket->fresh()->first_public_reply_at)->toBeNull();

    Carbon::setTestNow('2026-12-02 09:20:00');
    addTicketResponseComment($ticket, 4);
    expect($ticket->fresh()->first_public_reply_at?->format('Y-m-d H:i:s'))->toBe('2026-12-02 09:20:00');
});

it('preserves the first public reply after later replies, comment deletion and author role changes', function () {
    $ticket = makeTicketResponseFixture();
    Carbon::setTestNow('2026-12-02 09:15:00');
    $first = addTicketResponseComment($ticket, 2);

    Carbon::setTestNow('2026-12-02 10:00:00');
    addTicketResponseComment($ticket, 4);
    $first->delete();
    DB::table('model_has_roles')->where('model_id', 2)->update(['role_id' => 1]);
    TicketResponseTracker::backfillLegacyTickets();

    expect($ticket->fresh()->first_public_reply_at?->format('Y-m-d H:i:s'))->toBe('2026-12-02 09:15:00');
});

it('records actual first assignment without treating approval completion as technician assignment', function () {
    $ticket = makeTicketResponseFixture(['status' => 'Pending Approval']);
    Carbon::setTestNow('2026-12-02 09:10:00');
    $ticket->update([
        'status' => 'Assigned',
        'approved_by' => 2,
        'approved_at' => now(),
        'first_response_at' => now(),
    ]);
    expect($ticket->fresh()->first_assigned_at)->toBeNull();
    expect($ticket->fresh()->first_public_reply_at)->toBeNull();

    Carbon::setTestNow('2026-12-02 09:20:00');
    $ticket->update(['assigned_to' => 2, 'first_response_at' => now()]);
    expect($ticket->fresh()->first_assigned_at?->format('Y-m-d H:i:s'))->toBe('2026-12-02 09:20:00');
    expect($ticket->fresh()->first_response_at?->format('Y-m-d H:i:s'))->toBe('2026-12-02 09:20:00');
});

it('records the first assignment when a ticket is created with a technician already assigned', function () {
    Carbon::setTestNow('2026-12-02 09:10:00');
    $ticket = Ticket::create([
        'type' => 'Incident',
        'category_id' => 1,
        'title' => 'Initially assigned ticket',
        'description' => 'The technician was assigned during creation.',
        'location' => 'BSD',
        'requester_id' => 1,
        'requester_unit' => 'IT',
        'assigned_to' => 2,
        'status' => 'Assigned',
    ]);

    expect($ticket->fresh()->first_assigned_at?->format('Y-m-d H:i:s'))->toBe('2026-12-02 09:10:00');
    expect($ticket->fresh()->first_public_reply_at)->toBeNull();
    expect($ticket->fresh()->first_response_at)->toBeNull();
    expect($ticket->fresh()->status)->toBe('Assigned');
});

it('preserves first timestamps when stale model instances try to record later events', function () {
    $ticket = makeTicketResponseFixture();
    $stale = $ticket->fresh();
    Carbon::setTestNow('2026-12-02 09:10:00');
    $ticket->update(['assigned_to' => 2, 'status' => 'Assigned']);
    Carbon::setTestNow('2026-12-02 09:15:00');
    addTicketResponseComment($ticket, 2);

    Carbon::setTestNow('2026-12-02 10:00:00');
    $stale->update(['assigned_to' => 4, 'status' => 'Assigned']);
    $later = addTicketResponseComment($stale, 4);
    $later->setRelation('ticket', $stale);
    TicketResponseTracker::recordPublicReply($later);

    $ticket->refresh();
    expect($ticket->first_assigned_at?->format('Y-m-d H:i:s'))->toBe('2026-12-02 09:10:00');
    expect($ticket->first_public_reply_at?->format('Y-m-d H:i:s'))->toBe('2026-12-02 09:15:00');
});

it('keeps first timestamps through reassignment, real escalation, solving and reopening', function () {
    $ticket = makeTicketResponseFixture();
    Carbon::setTestNow('2026-12-02 09:10:00');
    $ticket->update(['assigned_to' => 2, 'status' => 'Assigned', 'first_response_at' => now()]);
    Carbon::setTestNow('2026-12-02 09:15:00');
    addTicketResponseComment($ticket, 2);
    $ticket->refresh();

    Carbon::setTestNow('2026-12-02 10:00:00');
    $ticket->update(['assigned_to' => 4, 'first_response_at' => now()]);
    $layer = TicketLayer::create(['name' => 'Infrastructure L2', 'role_name' => 'it_infra_l2', 'level' => 2, 'team_key' => 'it_infra']);
    $ticket->escalateToLayer($layer);
    expect($ticket->fresh()->status)->toBe('Escalated');
    expect($ticket->fresh()->assigned_to)->toBeNull();

    $ticket->update(['assigned_to' => 4, 'status' => 'In Progress']);
    $ticket->update(['status' => 'Solved', 'solved_at' => now()]);
    $ticket->update(['status' => 'Reopened', 'solved_at' => null]);
    $ticket->refresh();

    expect($ticket->first_assigned_at?->format('Y-m-d H:i:s'))->toBe('2026-12-02 09:10:00');
    expect($ticket->first_public_reply_at?->format('Y-m-d H:i:s'))->toBe('2026-12-02 09:15:00');
    expect($ticket->first_response_at?->format('Y-m-d H:i:s'))->toBe('2026-12-02 10:00:00');
    expect($ticket->status)->toBe('Reopened');
});

it('backfills provable earliest assignment and public reply without using approval or guessed timestamps', function () {
    $ticket = makeTicketResponseFixture([
        'assigned_to' => 4,
        'status' => 'In Progress',
        'first_response_at' => '2026-12-02 11:00:00',
    ]);
    addTicketResponseActivity($ticket, '2026-12-02 09:05:00', ['assigned_to' => null], ['assigned_to' => null, 'status' => 'Assigned']);
    addTicketResponseActivity($ticket, '2026-12-02 09:10:00', ['assigned_to' => null], ['assigned_to' => 2, 'status' => 'Assigned']);
    addTicketResponseActivity($ticket, '2026-12-02 11:00:00', ['assigned_to' => 2], ['assigned_to' => 4, 'status' => 'Assigned']);
    foreach ([
        [1, false, '09:01:00'],
        [2, true, '09:02:00'],
        [2, false, '09:15:00'],
        [4, false, '10:00:00'],
    ] as [$userId, $internal, $time]) {
        DB::table('ticket_comments')->insert([
            'ticket_id' => $ticket->id,
            'user_id' => $userId,
            'content' => 'Legacy comment',
            'is_internal' => $internal,
            'created_at' => '2026-12-02 '.$time,
            'updated_at' => '2026-12-02 '.$time,
        ]);
    }

    $unknown = makeTicketResponseFixture(['assigned_to' => 4, 'status' => 'Assigned', 'first_response_at' => '2026-12-02 08:00:00']);
    addTicketResponseActivity($unknown, '2026-12-02 10:30:00', ['assigned_to' => 2], ['assigned_to' => 4]);
    $approvalOnly = makeTicketResponseFixture(['status' => 'Assigned', 'first_response_at' => '2026-12-02 08:30:00']);
    addTicketResponseActivity($approvalOnly, '2026-12-02 08:30:00', ['assigned_to' => null], ['assigned_to' => null, 'status' => 'Assigned']);
    $beforeUpdate = $ticket->updated_at->toDateTimeString();

    TicketResponseTracker::backfillLegacyTickets();
    TicketResponseTracker::backfillLegacyTickets();

    $ticket->refresh();
    expect($ticket->first_assigned_at?->format('Y-m-d H:i:s'))->toBe('2026-12-02 09:10:00');
    expect($ticket->first_public_reply_at?->format('Y-m-d H:i:s'))->toBe('2026-12-02 09:15:00');
    expect($ticket->first_response_at?->format('Y-m-d H:i:s'))->toBe('2026-12-02 11:00:00');
    expect($ticket->updated_at->toDateTimeString())->toBe($beforeUpdate);
    expect($unknown->fresh()->first_assigned_at)->toBeNull();
    expect($approvalOnly->fresh()->first_assigned_at)->toBeNull();
    expect($approvalOnly->fresh()->first_public_reply_at)->toBeNull();
    Notification::assertNothingSent();
});
