<?php

namespace App\Support\Tickets;

final class TicketUrgency
{
    public static function options(): array
    {
        return ['Low' => 'Minor', 'Medium' => 'Moderate', 'High' => 'Major'];
    }

    public static function label(?string $value): ?string
    {
        return match ($value) {
            'Low', 'Minor' => 'Minor',
            'Medium', 'Moderate' => 'Moderate',
            'High', 'Critical', 'Major' => 'Major',
            default => $value,
        };
    }

    public static function fromLabel(?string $value, ?string $current = null): ?string
    {
        return match ($value) {
            'Minor' => 'Low',
            'Moderate' => 'Medium',
            // An unchanged export must retain a legacy ticket's higher priority.
            'Major' => $current === 'Critical' ? 'Critical' : 'High',
            default => $value,
        };
    }

    public static function formValue(?string $value): ?string
    {
        return $value === 'Critical' ? 'High' : self::fromLabel($value);
    }

    public static function fromForm(?string $value, ?string $current = null): ?string
    {
        return $value === 'High' && $current === 'Critical'
            ? $current
            : self::fromLabel($value, $current);
    }
}
