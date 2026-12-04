<?php

use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Services\TicketFollowUpHistory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

uses(TestCase::class);

function followUpHistoryActivity(int $id, string $at, array $oldValues, array $newValues, string $action = 'status_updated'): TicketActivity
{
    $activity = new TicketActivity([
        'ticket_id' => 99,
        'user_id' => 2,
        'action' => $action,
        'description' => '<strong>Private investigation and confidential internal details</strong>',
        'old_values' => $oldValues,
        'new_values' => $newValues,
    ]);
    $activity->id = $id;
    $activity->created_at = $at;

    return $activity;
}

function followUpHistoryTicket(array $activities = [], array $attributes = []): Ticket
{
    $ticket = new Ticket;
    $ticket->forceFill(array_merge([
        'id' => 99,
        'status' => 'In Progress',
        'assigned_to' => 2,
        'created_at' => '2026-12-02 09:00:00',
        'updated_at' => '2026-12-02 23:59:00',
    ], $attributes));
    $ticket->setRelation('publicHandlingActivities', new Collection($activities));

    return $ticket;
}

it('projects chronological assignment and start events without depending on comments or mutating tickets', function () {
    $ticket = followUpHistoryTicket([
        followUpHistoryActivity(3, '2026-12-02 09:20:00', ['status' => 'Assigned'], ['status' => 'In Progress']),
        followUpHistoryActivity(1, '2026-12-02 09:00:00', [], ['status' => 'New', 'assigned_to' => null], 'created'),
        followUpHistoryActivity(2, '2026-12-02 09:10:00', ['assigned_to' => null, 'status' => 'New'], ['assigned_to' => 2, 'status' => 'Assigned'], 'assigned'),
    ]);
    $before = $ticket->getAttributes();

    $timeline = TicketFollowUpHistory::timeline($ticket);

    expect(array_column($timeline, 'kind'))->toBe(['created', 'assigned', 'started']);
    expect(array_map(fn ($event) => $event['at']?->format('H:i'), $timeline))->toBe(['09:00', '09:10', '09:20']);
    expect(TicketFollowUpHistory::latest($ticket)['kind'])->toBe('started');
    expect($ticket->getAttributes())->toBe($before);
});

it('does not let internal notes, helper summons or administrative edits replace real follow-up', function () {
    $ticket = followUpHistoryTicket([
        followUpHistoryActivity(1, '2026-12-02 09:20:00', ['status' => 'Assigned'], ['status' => 'In Progress']),
        followUpHistoryActivity(2, '2026-12-02 10:00:00', ['status' => 'In Progress', 'sla_deadline' => null], ['status' => 'In Progress', 'sla_deadline' => '2026-12-04 17:00:00', 'resolution_note' => 'Secret technical note'], 'updated'),
        followUpHistoryActivity(3, '2026-12-02 10:30:00', [], ['helper_id' => 8, 'content' => 'Another private note'], 'system'),
        followUpHistoryActivity(4, '2026-12-02 11:00:00', ['assigned_to' => 2, 'status' => 'In Progress'], ['assigned_to' => 2, 'status' => 'In Progress', 'first_response_at' => '2026-12-02 11:00:00'], 'updated'),
    ]);

    $timeline = TicketFollowUpHistory::timeline($ticket);
    $latest = TicketFollowUpHistory::latest($ticket);

    expect($latest['kind'])->toBe('started');
    expect($latest['at']?->format('H:i'))->toBe('09:20');
    expect(json_encode($timeline))->not->toContain('Private investigation', 'Secret technical note', 'Another private note', 'resolution_note', 'sla_deadline');
    foreach ($timeline as $event) {
        expect(array_keys($event))->toEqualCanonicalizing(['label', 'at', 'color', 'kind']);
    }
});

it('preserves each actual pending, escalation, resolution and reopening transition', function (string $oldStatus, string $status, string $kind) {
    $ticket = followUpHistoryTicket([
        followUpHistoryActivity(1, '2026-12-02 09:30:00', ['status' => $oldStatus], ['status' => $status]),
    ], ['status' => $status]);

    $latest = TicketFollowUpHistory::latest($ticket);

    expect($latest['kind'])->toBe($kind);
    expect($latest['at']?->format('H:i'))->toBe('09:30');
})->with([
    ['In Progress', 'Pending User', 'pending_user'],
    ['In Progress', 'Pending Vendor', 'pending_vendor'],
    ['In Progress', 'Pending Procurement', 'pending_procurement'],
    ['New', 'Pending Approval', 'pending_approval'],
    ['In Progress', 'Escalated', 'escalated'],
    ['In Progress', 'Solved', 'solved'],
    ['Solved', 'Closed', 'closed'],
    ['Closed', 'Reopened', 'reopened'],
    ['Pending Approval', 'Rejected/Out of Scope', 'rejected'],
]);

it('does not describe approval completion without an assignee as technician assignment', function () {
    $ticket = followUpHistoryTicket([
        followUpHistoryActivity(1, '2026-12-02 09:30:00', ['status' => 'Pending Approval', 'assigned_to' => null, 'approved_at' => null], ['status' => 'Assigned', 'assigned_to' => null, 'approved_by' => 2, 'approved_at' => '2026-12-02 09:30:00'], 'assigned'),
    ], ['status' => 'Assigned', 'assigned_to' => null]);

    $timeline = TicketFollowUpHistory::timeline($ticket);

    expect(array_column($timeline, 'kind'))->not->toContain('assigned');
    expect(TicketFollowUpHistory::latest($ticket)['label'])->toContain('Persetujuan');
    expect(TicketFollowUpHistory::latest($ticket)['at']?->format('H:i'))->toBe('09:30');
});

it('keeps reassignment and repeated progress episodes in history', function () {
    $ticket = followUpHistoryTicket([
        followUpHistoryActivity(1, '2026-12-02 09:10:00', ['assigned_to' => null], ['assigned_to' => 2, 'status' => 'Assigned'], 'assigned'),
        followUpHistoryActivity(2, '2026-12-02 09:20:00', ['status' => 'Assigned'], ['status' => 'In Progress']),
        followUpHistoryActivity(3, '2026-12-02 10:00:00', ['assigned_to' => 2], ['assigned_to' => 4, 'status' => 'Assigned'], 'assigned'),
        followUpHistoryActivity(4, '2026-12-02 10:10:00', ['status' => 'Assigned'], ['status' => 'In Progress']),
    ], ['assigned_to' => 4]);

    $timeline = TicketFollowUpHistory::timeline($ticket);

    expect(array_column($timeline, 'kind'))->toBe(['created', 'assigned', 'started', 'assigned', 'started']);
    expect(TicketFollowUpHistory::latest($ticket)['at']?->format('H:i'))->toBe('10:10');
});

it('leaves current-state time unknown when history cannot substantiate it', function () {
    $ticket = followUpHistoryTicket([], [
        'status' => 'In Progress',
        'first_assigned_at' => '2026-12-02 09:10:00',
        'first_response_at' => '2026-12-02 09:15:00',
    ]);

    $latest = TicketFollowUpHistory::latest($ticket);

    expect($latest['kind'])->toBe('started');
    expect($latest['at'])->toBeNull();
});

it('batch-loads only operational history without leaking audit descriptions or adding per-ticket queries', function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
    DB::purge('sqlite');
    Schema::create('tickets', function ($table) {
        $table->id();
        $table->string('status');
        $table->unsignedBigInteger('assigned_to')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('ticket_activities', function ($table) {
        $table->id();
        $table->unsignedBigInteger('ticket_id');
        $table->string('action');
        $table->text('description');
        $table->json('old_values')->nullable();
        $table->json('new_values')->nullable();
        $table->timestamps();
    });

    foreach ([1, 2, 3] as $id) {
        DB::table('tickets')->insert(['id' => $id, 'status' => 'In Progress', 'assigned_to' => 2, 'created_at' => '2026-12-02 09:00:00', 'updated_at' => '2026-12-02 23:59:00']);
        DB::table('ticket_activities')->insert([
            'ticket_id' => $id,
            'action' => 'status_updated',
            'description' => 'Confidential internal details',
            'old_values' => json_encode(['status' => 'Assigned']),
            'new_values' => json_encode(['status' => 'In Progress']),
            'created_at' => '2026-12-02 09:20:00',
            'updated_at' => '2026-12-02 09:20:00',
        ]);
    }

    DB::enableQueryLog();
    try {
        $tickets = Ticket::query()->with('publicHandlingActivities')->get();
        $queriesAfterLoad = count(DB::getQueryLog());
        foreach ($tickets as $ticket) {
            expect($ticket->relationLoaded('publicHandlingActivities'))->toBeTrue();
            expect($ticket->publicHandlingActivities->first()->getAttributes())->not->toHaveKey('description');
            expect(TicketFollowUpHistory::latest($ticket)['kind'])->toBe('started');
        }
        expect($queriesAfterLoad)->toBe(2);
        expect(count(DB::getQueryLog()))->toBe($queriesAfterLoad);
    } finally {
        DB::disableQueryLog();
        DB::disconnect('sqlite');
    }
});
