<?php

namespace App\Services;

use App\Filament\Resources\TicketResource;
use App\Models\Ticket;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class TicketConversation
{
    public static function canParticipate(Ticket $ticket): bool
    {
        if (! $ticket->exists || ! Auth::check() || ! TicketResource::canViewAny() || ! TicketResource::canView($ticket)) {
            return false;
        }

        // Verify current ownership or team/layer access even when the component
        // still holds a snapshot from before a routing or requester change.
        return TicketResource::getEloquentQuery()->whereKey($ticket->getKey())->exists();
    }

    public static function messageAttributes(Ticket $ticket, array $data): array
    {
        // Recheck access at submission rather than retaining a mounted modal's access.
        $ticket = $ticket->fresh();

        if (! $ticket || ! static::canParticipate($ticket)) {
            throw new AuthorizationException('Anda tidak memiliki akses ke chat tiket ini.');
        }

        $validated = Validator::make($data, [
            'content' => ['required', 'string', 'max:10000'],
        ], [
            'content.required' => 'Pesan wajib diisi.',
            'content.max' => 'Pesan maksimal 10.000 karakter.',
        ])->validate();

        return [
            'ticket_id' => $ticket->getKey(),
            'user_id' => Auth::id(),
            'content' => trim($validated['content']),
            'is_internal' => Auth::user()->isStaff()
                && filter_var($data['is_internal'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ];
    }
}
