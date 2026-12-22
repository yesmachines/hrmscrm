<?php

namespace App\Support;

enum NotificationRecipientType: string
{
    case Employee = 'employee';
    case Hr = 'hr';

    public function label(): string
    {
        return match ($this) {
            self::Employee => 'Employee',
            self::Hr => 'HR / Admin / Finance',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $case): array => [
                'value' => $case->value,
                'label' => $case->label(),
            ],
            self::cases(),
        );
    }
}
