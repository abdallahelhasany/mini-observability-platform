<?php

namespace App\Enums;

use Carbon\CarbonInterface;

enum Period: string
{
    case Hour = '1h';
    case SixHours = '6h';
    case Day = '24h';
    case Week = '7d';
    case Month = '30d';

    public static function fromInput(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::Day;
    }

    public function minutes(): int
    {
        return match ($this) {
            self::Hour => 60,
            self::SixHours => 360,
            self::Day => 1440,
            self::Week => 10080,
            self::Month => 43200,
        };
    }

    /** Width of one trend bucket in minutes. */
    public function bucketMinutes(): int
    {
        return match ($this) {
            self::Hour => 5,
            self::SixHours => 30,
            self::Day => 60,
            self::Week => 360,
            self::Month => 1440,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Hour => 'Last hour',
            self::SixHours => 'Last 6 hours',
            self::Day => 'Last 24 hours',
            self::Week => 'Last 7 days',
            self::Month => 'Last 30 days',
        };
    }

    public function start(CarbonInterface $now): CarbonInterface
    {
        return $now->copy()->subMinutes($this->minutes());
    }
}
