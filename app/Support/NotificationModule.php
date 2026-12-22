<?php

namespace App\Support;

enum NotificationModule: string
{
    case Leave = 'leave';
    case Wfh = 'wfh';
    case Benefit = 'benefit';
    case Document = 'document';
    case Letter = 'letter';
    case Salary = 'salary';
    case Asset = 'asset';
    case Visit = 'visit';
    case Reward = 'reward';
    case Idea = 'idea';
    case Event = 'event';
    case Social = 'social';

    public function label(): string
    {
        return match ($this) {
            self::Leave => 'Leave',
            self::Wfh => 'Work From Home',
            self::Benefit => 'Benefits',
            self::Document => 'Documents',
            self::Letter => 'Letter Requests',
            self::Salary => 'Salaries',
            self::Asset => 'Assets',
            self::Visit => 'Visits',
            self::Reward => 'Rewards',
            self::Idea => 'Ideas',
            self::Event => 'Events',
            self::Social => 'Socials',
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

    /**
     * Modules that generate HR/Admin/Finance operational notifications.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function hrOptions(): array
    {
        $hrModules = [
            self::Leave,
            self::Wfh,
            self::Benefit,
            self::Document,
            self::Letter,
            self::Asset,
            self::Visit,
            self::Reward,
            self::Idea,
        ];

        return array_map(
            fn (self $case): array => [
                'value' => $case->value,
                'label' => $case->label(),
            ],
            $hrModules,
        );
    }
}
