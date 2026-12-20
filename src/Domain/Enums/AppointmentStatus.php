<?php

declare(strict_types=1);

namespace Pediacare\Domain\Enums;

/** Spec 002 §4.2 (AC-17): Scheduled can move once to Completed, Cancelled or No-show; the others are final. */
enum AppointmentStatus: string
{
    case SCHEDULED = 'SCHEDULED';
    case COMPLETED = 'COMPLETED';
    case CANCELLED = 'CANCELLED';
    case NO_SHOW = 'NO_SHOW';

    public function label(): string
    {
        return match ($this) {
            self::SCHEDULED => 'Scheduled',
            self::COMPLETED => 'Completed',
            self::CANCELLED => 'Cancelled',
            self::NO_SHOW => 'No-show',
        };
    }

    public function canMoveTo(self $next): bool
    {
        return $this === self::SCHEDULED && $next !== self::SCHEDULED;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        $labels = [];
        foreach (self::cases() as $case) {
            $labels[$case->value] = $case->label();
        }

        return $labels;
    }
}
