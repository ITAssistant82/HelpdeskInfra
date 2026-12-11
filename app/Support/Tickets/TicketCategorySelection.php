<?php

namespace App\Support\Tickets;

use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TicketCategorySelection
{
    public static function options(?Ticket $record = null): array
    {
        $query = TicketCategory::withTrashed()
            ->where(function (Builder $query) use ($record): void {
                $query->where(fn (Builder $available): Builder => $available
                    ->whereNull('deleted_at')
                    ->where('is_active', true)
                    ->whereIn('type', TicketType::query()->select('name')->where('is_active', true))
                    ->when(! (auth()->user()?->isITStaff() ?? false), fn (Builder $available): Builder => $available->where('it_only', false)));

                // Keep the current historical category in its normal display position.
                if ($record?->category_id) {
                    $query->orWhere('id', $record->category_id);
                }
            });

        return static::orderForDisplay($query)->get()
            ->mapWithKeys(fn (TicketCategory $category): array => [$category->id => static::label($category)])
            ->all();
    }

    public static function orderForDisplay(Builder $query): Builder
    {
        return $query->orderByRaw('CASE
                WHEN LOWER(TRIM(main_category)) LIKE ? THEN 0
                WHEN LOWER(TRIM(main_category)) = ? THEN 1
                WHEN LOWER(TRIM(main_category)) = ? THEN 2
                WHEN LOWER(TRIM(main_category)) = ? THEN 4
                ELSE 3
            END', ['email%', 'hardware', 'software', 'lainnya'])
            ->orderBy('main_category')
            ->orderBy('sub_category')
            ->orderBy('id');
    }

    public static function label(TicketCategory $category): string
    {
        $parts = array_filter([
            Str::trim((string) $category->main_category),
            Str::trim((string) $category->sub_category),
        ], fn (string $part): bool => $part !== '');

        return implode(' — ', array_unique($parts));
    }

    public static function isAvailable(TicketCategory $category): bool
    {
        return ! $category->trashed()
            && $category->is_active
            && (! $category->it_only || (auth()->user()?->isITStaff() ?? false))
            && TicketType::query()->where('name', $category->type)->where('is_active', true)->exists();
    }

    public static function apply(array $data, ?Ticket $record = null): array
    {
        $selected = $data['category_id'] ?? null;
        $categoryId = is_int($selected) || is_string($selected)
            ? filter_var($selected, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;

        if ($categoryId === false) {
            throw ValidationException::withMessages([
                'data.category_id' => 'Kategori wajib dipilih dari pilihan yang tersedia.',
            ]);
        }

        $category = TicketCategory::withTrashed()->find($categoryId);
        $unchanged = $record !== null && (int) $record->category_id === $categoryId;

        if ($category === null || (! $unchanged && ! static::isAvailable($category))) {
            throw ValidationException::withMessages([
                'data.category_id' => 'Pilih kategori yang tersedia untuk akun Anda.',
            ]);
        }

        $data['category_id'] = $category->id;
        $data['type'] = $unchanged ? $record->type : $category->type;

        return $data;
    }
}
