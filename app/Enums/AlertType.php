<?php

namespace App\Enums;

enum AlertType: string
{
    case ErrorRate = 'error_rate';
    case P95Latency = 'p95_latency';
    case IssueFrequency = 'issue_frequency';

    public function label(): string
    {
        return match ($this) {
            self::ErrorRate => 'Error rate above',
            self::P95Latency => 'p95 latency above',
            self::IssueFrequency => 'Issue occurs more than',
        };
    }

    public function unit(): string
    {
        return match ($this) {
            self::ErrorRate => '%',
            self::P95Latency => 'ms',
            self::IssueFrequency => 'times',
        };
    }
}
