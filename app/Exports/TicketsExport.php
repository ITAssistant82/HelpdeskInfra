<?php

namespace App\Exports;

use App\Models\Ticket;
use App\Support\Tickets\TicketUrgency;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class TicketsExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping
{
    public function query()
    {
        return Ticket::query()->with(['category', 'requester', 'assignee']);
    }

    public function map($ticket): array
    {
        return [
            $ticket->ticket_number,
            $ticket->type,
            $ticket->description,
            filled($ticket->work_category) ? $ticket->work_category : $ticket->category?->main_category,
            $ticket->requester?->name,
            $ticket->requester?->email,
            $ticket->requester_unit,
            $ticket->location,
            $ticket->impact,
            TicketUrgency::label($ticket->urgency),
            $ticket->resolution_note,
            TicketUrgency::label($ticket->priority),
            $ticket->assignee?->name,
            $ticket->assigned_group,
            $ticket->created_at?->format('Y-m-d H:i:s'),
            $ticket->first_response_at?->format('Y-m-d H:i:s'),
            $ticket->sla_deadline?->format('Y-m-d H:i:s'),
            $ticket->sla_achieved ? 'Ya' : 'Tidak',
            $ticket->solved_at?->format('Y-m-d H:i:s'),
            $ticket->closed_at?->format('Y-m-d H:i:s'),
        ];
    }

    public function headings(): array
    {
        return [
            'Nomor Tiket',
            'Tipe',
            'Deskripsi',
            'Kategori',
            'Pemohon',
            'Email Pemohon',
            'Unit / Departemen',
            'Lokasi',
            'Dampak',
            'Urgensi',
            'Catatan Solusi',
            'Prioritas',
            'Teknisi',
            'Grup Penugasan',
            'Dibuat Pada',
            'Respons Pertama',
            'Deadline SLA',
            'SLA Tercapai',
            'Diselesaikan Pada',
            'Ditutup Pada',
        ];
    }
}
