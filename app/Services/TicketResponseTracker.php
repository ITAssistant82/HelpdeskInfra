<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\TicketComment;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class TicketResponseTracker
{
    public static function recordAssignment(Ticket $ticket): void
    {
        if (! $ticket->assigned_to || $ticket->first_assigned_at) {
            return;
        }

        $activities = $ticket->activities()->orderBy('created_at')->orderBy('id')->get();
        $firstAssignmentAt = static::firstAssignmentAt($activities);

        if ($firstAssignmentAt) {
            static::recordOnce($ticket, 'first_assigned_at', $firstAssignmentAt);

            return;
        }

        // An existing assignee without its original assignment event is legacy
        // history we cannot date reliably. Never label a reassignment as first.
        if ($ticket->getRawOriginal('assigned_to') || $activities->contains(fn ($activity) => filled($activity->old_values['assigned_to'] ?? null)
            || filled($activity->new_values['assigned_to'] ?? null)
        )) {
            return;
        }

        static::recordOnce($ticket, 'first_assigned_at', $ticket->updated_at ?? now());
    }

    public static function recordPublicReply(TicketComment $comment): void
    {
        $ticket = $comment->ticket;

        if (! $ticket || $ticket->first_public_reply_at || ! static::isPublicStaffReply($comment, $ticket)) {
            return;
        }

        // Also consider surviving legacy replies before recording a newer one.
        $comments = $ticket->comments()->with('user.roles')->orderBy('created_at')->orderBy('id')->get();
        $firstReply = $comments->first(fn (TicketComment $candidate): bool => static::isPublicStaffReply($candidate, $ticket));

        if ($firstReply?->created_at) {
            static::recordOnce($ticket, 'first_public_reply_at', $firstReply->created_at);
        }
    }

    public static function backfillLegacyTickets(): void
    {
        Ticket::withTrashed()
            ->where(fn ($query) => $query->whereNull('first_assigned_at')->orWhereNull('first_public_reply_at'))
            ->with([
                'activities' => fn ($query) => $query->orderBy('created_at')->orderBy('id'),
                'comments' => fn ($query) => $query->with('user.roles')->orderBy('created_at')->orderBy('id'),
            ])
            ->chunkById(100, function ($tickets): void {
                foreach ($tickets as $ticket) {
                    if (! $ticket->first_assigned_at && ($assignedAt = static::firstAssignmentAt($ticket->activities))) {
                        static::recordOnce($ticket, 'first_assigned_at', $assignedAt);
                    }

                    if (! $ticket->first_public_reply_at) {
                        $reply = $ticket->comments->first(fn (TicketComment $comment): bool => static::isPublicStaffReply($comment, $ticket));

                        if ($reply?->created_at) {
                            static::recordOnce($ticket, 'first_public_reply_at', $reply->created_at);
                        }
                    }
                }
            });
    }

    private static function firstAssignmentAt(Collection $activities): ?Carbon
    {
        foreach ($activities as $activity) {
            $oldValues = $activity->old_values ?? [];
            $newValues = $activity->new_values ?? [];

            // A prior assignee proves that the first assignment predates the
            // surviving event; its actual time must remain unknown.
            if (filled($oldValues['assigned_to'] ?? null)) {
                return null;
            }

            if (! filled($newValues['assigned_to'] ?? null)) {
                continue;
            }

            if ($activity->action === 'created' || array_key_exists('assigned_to', $oldValues)) {
                return $activity->created_at;
            }

            return null;
        }

        return null;
    }

    private static function isPublicStaffReply(TicketComment $comment, Ticket $ticket): bool
    {
        return ! $comment->is_internal
            && filled($comment->content)
            && (string) $comment->user_id !== (string) $ticket->requester_id
            && ($comment->user?->isStaff() ?? false);
    }

    private static function recordOnce(Ticket $ticket, string $column, Carbon $at): void
    {
        // Use the base query so presentation metadata does not change updated_at
        // or trigger status notifications, SLA logic, and audit events.
        $query = $ticket->newQueryWithoutScopes()->whereKey($ticket->getKey())->toBase();
        $written = (clone $query)->whereNull($column)->update([$column => $at]);
        $value = $written ? $at : $query->value($column);

        $ticket->setAttribute($column, $value);
        $ticket->syncOriginalAttribute($column);
    }
}
