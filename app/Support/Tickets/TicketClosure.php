<?php

namespace App\Support\Tickets;

use App\Filament\Resources\TicketResource;
use App\Models\Ticket;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TicketClosure
{
    public static function options(): array
    {
        return [
            'Helpdesk & User Support' => 'Helpdesk & User Support',
            'Email / Account Management' => 'Email / Account Management',
            'Troubleshoot / Migrasi Sistem' => 'Troubleshoot / Migrasi Sistem',
            'Server & Infrastruktur' => 'Server & Infrastruktur',
            'SOC / Keamanan Informasi' => 'SOC / Keamanan Informasi',
            'Printer' => 'Printer',
            'Network & Eskalasi' => 'Network & Eskalasi',
            'Koordinasi, Project & Reporting' => 'Koordinasi, Project & Reporting',
        ];
    }

    public static function close(Ticket $ticket, mixed $category): void
    {
        $validated = Validator::make(['work_category' => $category], [
            'work_category' => ['required', 'string', Rule::in(array_keys(static::options()))],
        ], [
            'work_category.required' => 'Kategori pekerjaan wajib dipilih sebelum menutup tiket.',
            'work_category.string' => 'Pilih kategori pekerjaan yang tersedia.',
            'work_category.in' => 'Pilih kategori pekerjaan yang tersedia.',
        ])->validate();

        DB::transaction(function () use ($ticket, $validated): void {
            if (! (Auth::user()?->isStaff() ?? false)) {
                throw new AuthorizationException('Anda tidak memiliki akses untuk menutup tiket ini.');
            }

            $current = Ticket::query()->lockForUpdate()->findOrFail($ticket->getKey());

            if (! TicketResource::getEloquentQuery()->whereKey($current->getKey())->exists()
                || ! TicketResource::canEdit($current)) {
                throw new AuthorizationException('Anda tidak memiliki akses untuk menutup tiket ini.');
            }

            if ($current->status !== 'Solved') {
                throw ValidationException::withMessages([
                    'work_category' => 'Tiket sudah berubah. Hanya tiket berstatus Solved yang dapat ditutup.',
                ]);
            }

            $current->update([
                'status' => 'Closed',
                'closed_at' => now(),
                'work_category' => $validated['work_category'],
            ]);
        });

        $ticket->refresh();
    }
}
