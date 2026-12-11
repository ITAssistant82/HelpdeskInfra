<?php

namespace App\Imports;

use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketLayer;
use App\Models\TicketType;
use App\Models\User;
use App\Support\Tickets\TicketClosure;
use App\Support\Tickets\TicketTitle;
use App\Support\Tickets\TicketUrgency;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class TicketsImport implements SkipsEmptyRows, ToCollection, WithHeadingRow
{
    public int $created = 0;

    public int $updated = 0;

    public function collection(Collection $rows): void
    {
        DB::transaction(function () use ($rows): void {
            foreach ($rows as $index => $row) {
                $this->importRow($row, $index + 2);
            }
        });
    }

    private function importRow(Collection $row, int $rowNumber): void
    {
        $ticketNumber = $this->nullableString($row->get('nomor_tiket'));
        $ticket = $ticketNumber ? Ticket::withTrashed()->with('category')->where('ticket_number', $ticketNumber)->first() : null;

        $unifiedCategory = $row->has('kategori');
        $categoryHeading = $unifiedCategory ? 'kategori' : 'kategori_utama';
        $required = ['tipe', 'deskripsi', $categoryHeading, 'email_pemohon', 'lokasi'];
        foreach ($required as $heading) {
            if (blank($row->get($heading))) {
                $this->invalid($rowNumber, "Kolom {$heading} wajib diisi.");
            }
        }

        $type = trim((string) $row['tipe']);
        $mainCategory = trim((string) $row[$categoryHeading]);
        $subCategory = $unifiedCategory ? null : $this->nullableString($row->get('subkategori'));
        $isWorkCategory = $unifiedCategory && array_key_exists($mainCategory, TicketClosure::options());
        $currentCategory = $ticket?->category;
        $status = $row->has('status')
            ? ($this->nullableString($row->get('status')) ?: 'New')
            : ($ticket?->status ?: 'New');
        $currentDisplayCategory = filled($ticket?->work_category)
            ? trim((string) $ticket->work_category)
            : trim((string) $currentCategory?->main_category);
        $unchangedUnifiedCategory = $unifiedCategory && $ticket !== null
            && $ticket->type === $type
            && $mainCategory === $currentDisplayCategory
            && ! ($status === 'Closed' && $ticket->status !== 'Closed');

        if ($currentCategory !== null
            && $ticket->type === $type
            && ($unchangedUnifiedCategory || $isWorkCategory || (trim((string) $currentCategory->main_category) === $mainCategory
                && ($subCategory === null || trim((string) $currentCategory->sub_category) === $subCategory)))) {
            $category = $currentCategory;
        } else {
            $candidates = TicketCategory::query()
                ->where('type', $type)
                ->where('main_category', $mainCategory)
                ->when($subCategory !== null, fn ($query) => $query->where('sub_category', $subCategory))
                ->limit(2)
                ->get();

            if ($candidates->isEmpty()) {
                if ($isWorkCategory) {
                    $this->invalid($rowNumber, 'Kategori pekerjaan belum dapat menentukan kategori awal tiket. Gunakan nomor tiket yang sesuai atau file lama dengan kategori utama dan subkategori.');
                }

                $this->invalid($rowNumber, 'Kombinasi tipe dan kategori tidak ditemukan. Periksa kategori utama dan subkategori jika digunakan.');
            }

            if ($candidates->count() !== 1) {
                $this->invalid($rowNumber, 'Kategori utama memiliki lebih dari satu rincian. Gunakan nomor tiket yang sesuai atau lengkapi subkategori dari file lama.');
            }

            $category = $candidates->sole();
        }

        $requester = User::query()->where('email', trim((string) $row['email_pemohon']))->first();
        if (! $requester) {
            $this->invalid($rowNumber, 'Email pemohon tidak terdaftar.');
        }

        $assignee = filled($row->get('teknisi'))
            ? User::query()->where('name', trim((string) $row['teknisi']))->first()
            : null;
        if (filled($row->get('teknisi')) && ! $assignee) {
            $this->invalid($rowNumber, 'Teknisi tidak ditemukan.');
        }

        if (! TicketType::query()->where('name', $type)->exists()) {
            $this->invalid($rowNumber, "Tipe '{$type}' tidak ditemukan di master Tipe Tiket.");
        }

        $assignedGroup = $this->nullableString($row->get('grup_penugasan')) ?: $category->assigned_team;
        $layer = $assignedGroup
            ? TicketLayer::query()->where('role_name', $assignedGroup)->first()
            : null;

        $description = trim((string) $row['deskripsi']);
        $title = $this->nullableString($row->get('judul'));
        if ($title === null) {
            $title = $ticket ? $ticket->title : TicketTitle::prepare(['description' => $description])['title'];
        }

        $attributes = [
            'type' => $type,
            'category_id' => $category->id,
            'title' => $title,
            'description' => $description,
            'location' => trim((string) $row['lokasi']),
            'requester_id' => $requester->id,
            'requester_unit' => $this->nullableString($row->get('unit_departemen')),
            'impact' => $this->nullableString($row->get('dampak')) ?: 'Medium',
            'urgency' => TicketUrgency::fromLabel($this->nullableString($row->get('urgensi')), $ticket?->urgency),
            'status' => $status,
            'assigned_to' => $assignee?->id,
            'assigned_group' => $assignedGroup,
            'team_key' => $layer?->team_key,
            'current_layer' => $layer?->level,
            'first_response_at' => $this->date($row->get('respons_pertama'), $rowNumber),
            'sla_deadline' => $this->date($row->get('deadline_sla'), $rowNumber),
            'sla_achieved' => $this->boolean($row->get('sla_tercapai')),
            'solved_at' => $this->date($row->get('diselesaikan_pada'), $rowNumber),
            'closed_at' => $this->date($row->get('ditutup_pada'), $rowNumber),
            'resolution_note' => $this->nullableString($row->get('catatan_solusi')),
        ];

        if ($row->has('catatan_penutupan')) {
            $attributes['closure_note'] = $this->nullableString($row->get('catatan_penutupan'));
        }

        $hasWorkCategory = $unifiedCategory || $row->has('kategori_pekerjaan');
        $workCategory = $unifiedCategory
            ? ($unchangedUnifiedCategory ? $ticket->work_category : ($isWorkCategory ? $mainCategory : null))
            : ($hasWorkCategory ? $this->nullableString($row->get('kategori_pekerjaan')) : $ticket?->work_category);

        if ($workCategory !== null && ! array_key_exists($workCategory, TicketClosure::options())) {
            $this->invalid($rowNumber, 'Kategori pekerjaan tidak tersedia. Pilih salah satu dari delapan kategori pekerjaan.');
        }

        $requiresWorkCategory = $attributes['status'] === 'Closed'
            && ($ticket === null || $ticket->status !== 'Closed' || ($hasWorkCategory && $workCategory !== $ticket->work_category));

        if ($requiresWorkCategory && $workCategory === null) {
            $this->invalid($rowNumber, 'Kategori pekerjaan wajib diisi sebelum tiket ditutup.');
        }

        if ($hasWorkCategory) {
            $attributes['work_category'] = $workCategory;
        }

        if ($ticket) {
            $ticket->restore();
            $ticket->update($attributes);
            $this->updated++;
        } else {
            if (blank($attributes['requester_unit'])) {
                $this->invalid($rowNumber, 'Kolom unit_departemen (Unit / Departemen) wajib diisi.');
            }

            Ticket::create($attributes);
            $this->created++;
        }
    }

    private function nullableString(mixed $value): ?string
    {
        return blank($value) ? null : trim((string) $value);
    }

    private function boolean(mixed $value): ?bool
    {
        if (blank($value)) {
            return null;
        }

        return in_array(strtolower(trim((string) $value)), ['ya', 'yes', '1', 'true'], true);
    }

    private function date(mixed $value, int $rowNumber): ?Carbon
    {
        if (blank($value)) {
            return null;
        }

        try {
            return is_numeric($value)
                ? Carbon::instance(Date::excelToDateTimeObject($value))
                : Carbon::parse((string) $value);
        } catch (\Throwable) {
            $this->invalid($rowNumber, "Format tanggal '{$value}' tidak valid.");
        }
    }

    private function invalid(int $rowNumber, string $message): never
    {
        throw ValidationException::withMessages([
            'file' => "Baris {$rowNumber}: {$message}",
        ]);
    }
}
