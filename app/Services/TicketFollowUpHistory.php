<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\TicketActivity;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class TicketFollowUpHistory
{
    public const ACTIVITY_ACTIONS = [
        'created', 'assigned', 'escalated', 'solved', 'closed',
        'reopened', 'rejected', 'status_updated', 'updated',
    ];

    /**
     * Only deliberately selected operational facts are public. Audit descriptions
     * and notes can contain internal information and must never be rendered here.
     *
     * @return array<int, array{kind: string, label: string, at: ?CarbonInterface, color: string}>
     */
    public static function timeline(Ticket $ticket): array
    {
        $activities = static::activities($ticket);
        $events = [];

        foreach ($activities as $activity) {
            foreach (static::activityEvents($activity) as $event) {
                $event['_order'] = count($events);
                $events[] = $event;
            }
        }

        if (! collect($events)->contains('kind', 'created')) {
            $events[] = static::event('created', 'Tiket dikirim', $ticket->created_at, 'info', 'New') + ['_order' => -2];
        }

        // These explicit dates are evidence of an event even when older audit
        // records are incomplete. updated_at and first_response_at are not.
        foreach ([
            ['assigned', 'Pertama ditugaskan', $ticket->first_assigned_at, 'primary', null],
            ['approval', 'Persetujuan selesai', $ticket->approved_at, 'success', 'Assigned'],
            ['solved', 'Selesai ditangani', $ticket->solved_at, 'success', 'Solved'],
            ['closed', 'Tiket ditutup', $ticket->closed_at, 'gray', 'Closed'],
        ] as [$kind, $label, $at, $color, $status]) {
            if ($at && ! static::containsEvent($events, $kind, $at)) {
                $events[] = static::event($kind, $label, $at, $color, $status) + ['_order' => -1];
            }
        }

        $events = collect($events)->sortBy(fn (array $event): array => [
            $event['at']?->getTimestamp() ?? PHP_INT_MAX,
            $event['_order'],
        ])->values()->all();

        $lastKnownStatus = collect($events)->last(fn (array $event): bool => filled($event['_status']));
        if (($lastKnownStatus['_status'] ?? null) !== $ticket->status) {
            $current = static::statusEvent((string) $ticket->status, null, $ticket->assigned_to, null);
            if ($current) {
                $events[] = $current;
            }
        }

        return array_map(function (array $event): array {
            unset($event['_status'], $event['_order']);

            return $event;
        }, $events);
    }

    /** @return array{kind: string, label: string, at: ?CarbonInterface, color: string}|null */
    public static function latest(Ticket $ticket): ?array
    {
        $events = static::timeline($ticket);

        return $events ? $events[array_key_last($events)] : null;
    }

    private static function activities(Ticket $ticket): Collection
    {
        if ($ticket->relationLoaded('publicHandlingActivities')) {
            $activities = $ticket->getRelation('publicHandlingActivities');
        } elseif ($ticket->relationLoaded('activities')) {
            $activities = $ticket->getRelation('activities');
        } elseif ($ticket->exists) {
            $ticket->loadMissing('publicHandlingActivities');
            $activities = $ticket->getRelation('publicHandlingActivities');
        } else {
            $activities = collect();
        }

        return $activities->sortBy(fn (TicketActivity $activity): array => [
            $activity->created_at?->getTimestamp() ?? PHP_INT_MAX,
            $activity->id ?? 0,
        ])->values();
    }

    private static function activityEvents(TicketActivity $activity): array
    {
        if (! in_array($activity->action, static::ACTIVITY_ACTIONS, true)) {
            return [];
        }

        $old = $activity->old_values ?? [];
        $new = $activity->new_values ?? [];
        $at = $activity->created_at;
        $status = $new['status'] ?? null;

        if ($activity->action === 'created') {
            $events = [static::event('created', 'Tiket dikirim', $at, 'info', $status === 'New' ? 'New' : null)];
            if (filled($new['assigned_to'] ?? null)) {
                $events[] = static::event('assigned', 'Ditugaskan ke teknisi', $at, 'primary', $status);
            }

            return $events;
        }

        $events = [];
        $approvalCompleted = static::changed($old, $new, 'approved_at') && filled($new['approved_at']);
        if ($approvalCompleted) {
            $events[] = static::event('approval', 'Persetujuan selesai', $at, 'success', $status);
        } elseif (static::changed($old, $new, 'current_approver_sequence')) {
            $events[] = static::event('approval', 'Persetujuan dilanjutkan', $at, 'info', $status);
        }

        $assignmentChanged = static::changed($old, $new, 'assigned_to');
        $assigned = $assignmentChanged && filled($new['assigned_to']);
        if ($assigned) {
            $events[] = static::event('assigned', 'Ditugaskan ke teknisi', $at, 'primary', $status);
        }

        $routingChanged = static::changed($old, $new, 'current_layer')
            || static::changed($old, $new, 'assigned_group')
            || static::changed($old, $new, 'team_key');
        $statusChanged = static::changed($old, $new, 'status');
        $escalated = $routingChanged && ($activity->action === 'escalated' || $status === 'Escalated');
        if ($escalated) {
            $events[] = static::event('escalated', 'Tiket dieskalasi', $at, 'warning', $status);
        } elseif ($routingChanged) {
            $events[] = static::event('routed', 'Dialihkan ke tim penanganan', $at, 'info', $status);
        }

        if ($statusChanged
            && ! ($status === 'Assigned' && ($assigned || $approvalCompleted))
            && ! ($status === 'Escalated' && $escalated)) {
            $stateEvent = static::statusEvent((string) $status, $at, $new['assigned_to'] ?? null, $old['status'] ?? null);
            if ($stateEvent) {
                $events[] = $stateEvent;
            }
        }

        if ($assignmentChanged && ! $assigned && ! $statusChanged && ! $routingChanged && filled($old['assigned_to'])) {
            $events[] = static::event('unassigned', 'Menunggu penugasan ulang', $at, 'gray', $status);
        }

        return $events;
    }

    private static function statusEvent(string $status, ?CarbonInterface $at, mixed $assignee, ?string $previous): ?array
    {
        return match ($status) {
            'New' => static::event('waiting', 'Menunggu penugasan', $at, 'gray', $status),
            'Assigned' => static::event($assignee ? 'assigned' : 'waiting', $assignee ? 'Ditugaskan ke teknisi' : 'Menunggu penugasan teknisi', $at, $assignee ? 'primary' : 'gray', $status),
            'In Progress' => static::event('started', in_array($previous, ['Pending User', 'Pending Vendor', 'Pending Procurement'], true) ? 'Pengerjaan dilanjutkan' : 'Mulai dikerjakan', $at, 'warning', $status),
            'Pending User' => static::event('pending_user', 'Menunggu informasi dari pemohon', $at, 'warning', $status),
            'Pending Vendor' => static::event('pending_vendor', 'Menunggu tindak lanjut vendor', $at, 'warning', $status),
            'Pending Procurement' => static::event('pending_procurement', 'Menunggu proses pengadaan', $at, 'warning', $status),
            'Pending Approval' => static::event('pending_approval', 'Menunggu persetujuan', $at, 'warning', $status),
            'Escalated' => static::event('escalated', 'Tiket dieskalasi', $at, 'warning', $status),
            'Solved' => static::event('solved', 'Selesai ditangani', $at, 'success', $status),
            'Closed' => static::event('closed', 'Tiket ditutup', $at, 'gray', $status),
            'Reopened' => static::event('reopened', 'Tiket dibuka kembali', $at, 'info', $status),
            'Rejected/Out of Scope' => static::event('rejected', 'Tiket ditolak / di luar cakupan', $at, 'danger', $status),
            default => null,
        };
    }

    private static function changed(array $old, array $new, string $key): bool
    {
        return array_key_exists($key, $old)
            && array_key_exists($key, $new)
            && (string) ($old[$key] ?? '') !== (string) ($new[$key] ?? '');
    }

    private static function containsEvent(array $events, string $kind, CarbonInterface $at): bool
    {
        return collect($events)->contains(fn (array $event): bool => $event['kind'] === $kind
            && $event['at']?->getTimestamp() === $at->getTimestamp()
        );
    }

    private static function event(string $kind, string $label, ?CarbonInterface $at, string $color, ?string $status): array
    {
        return ['kind' => $kind, 'label' => $label, 'at' => $at, 'color' => $color, '_status' => $status];
    }
}
