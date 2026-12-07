<?php

namespace App\Support\Tickets;

use App\Models\TicketCategory;
use App\Models\TicketType;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TicketCategoryManagement
{
    public static function apply(array $data, ?TicketCategory $record = null): array
    {
        $name = $data['category_name'] ?? null;

        if (is_string($name)) {
            $name = Str::trim($name);
        }

        $unchanged = $record !== null && $name === TicketCategorySelection::label($record);
        $rules = ['required', 'string'];

        if (! $unchanged) {
            $rules[] = 'max:255';
        }

        $input = ['category_name' => $name];
        if (array_key_exists('it_only', $data)) {
            $input['it_only'] = $data['it_only'];
        }

        $validated = Validator::make(['data' => $input], [
            'data.category_name' => $rules,
            'data.it_only' => ['sometimes', 'boolean'],
        ], [
            'data.category_name.required' => 'Nama kategori wajib diisi.',
            'data.category_name.string' => 'Nama kategori harus berupa teks.',
            'data.category_name.max' => 'Nama kategori maksimal 255 karakter.',
            'data.it_only.boolean' => 'Pengaturan Khusus IT harus aktif atau nonaktif.',
        ])->validate()['data'];
        $name = $validated['category_name'];
        $data['it_only'] = array_key_exists('it_only', $validated)
            ? (bool) $validated['it_only']
            : (bool) ($record?->it_only ?? false);

        unset($data['category_name']);

        if ($unchanged) {
            $data['type'] = $record->type;
            $data['main_category'] = $record->main_category;
            $data['sub_category'] = $record->sub_category;

            return $data;
        }

        if ($record !== null) {
            $type = $record->type;
        } else {
            $types = TicketType::query()
                ->where('is_active', true)
                ->where('it_only', false)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->pluck('name');
            $type = $types->contains('Incident') ? 'Incident' : $types->first();

            if ($type === null) {
                throw ValidationException::withMessages([
                    'data.category_name' => 'Kategori baru belum dapat dibuat. Hubungi administrator untuk mengaktifkan layanan tiket.',
                ]);
            }
        }

        $duplicates = TicketCategory::withTrashed();

        if ($record !== null) {
            $duplicates->where('id', '!=', $record->getKey());
        }

        if ($duplicates->get(['id', 'main_category', 'sub_category'])->contains(
            fn (TicketCategory $category): bool => Str::lower(TicketCategorySelection::label($category)) === Str::lower($name),
        )) {
            throw ValidationException::withMessages([
                'data.category_name' => 'Nama kategori sudah digunakan. Pilih nama yang berbeda.',
            ]);
        }

        $data['type'] = $type;
        $data['main_category'] = $name;
        $data['sub_category'] = $name;

        return $data;
    }
}
