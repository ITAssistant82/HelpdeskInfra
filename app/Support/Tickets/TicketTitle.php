<?php

namespace App\Support\Tickets;

use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class TicketTitle
{
    public static function prepare(array $data): array
    {
        $description = $data['description'] ?? null;

        if (is_string($description)) {
            $description = Str::trim($description);
        }

        $validated = Validator::make(['data' => ['description' => $description]], [
            'data.description' => ['required', 'string'],
        ], [
            'data.description.required' => 'Deskripsi masalah wajib diisi.',
            'data.description.string' => 'Deskripsi masalah harus berupa teks.',
        ])->validate()['data'];

        $plainText = Str::squish(strip_tags(html_entity_decode($validated['description'], ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        $data['description'] = $validated['description'];
        $data['title'] = Str::limit($plainText !== '' ? $plainText : 'Laporan masalah', 252, '...');

        return $data;
    }
}
