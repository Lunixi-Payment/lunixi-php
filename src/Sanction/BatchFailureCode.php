<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Sanction;

/**
 * Why a bulk screening job ended FAILED (`failureCode`).
 */
final class BatchFailureCode
{
    public const INPUT_UNREADABLE = 'INPUT_UNREADABLE';
    public const INPUT_LIMIT_EXCEEDED = 'INPUT_LIMIT_EXCEEDED';
    public const NO_VALID_ROWS = 'NO_VALID_ROWS';
    public const LIST_STALE = 'LIST_STALE';
    public const PIN_LOST = 'PIN_LOST';
    public const COVERAGE_PARTIAL = 'COVERAGE_PARTIAL';
    public const COVERAGE_DEGRADED_RATE = 'COVERAGE_DEGRADED_RATE';
    public const ERROR_RATE_EXCEEDED = 'ERROR_RATE_EXCEEDED';
    public const INVARIANT_BROKEN = 'INVARIANT_BROKEN';
    public const REPORT_LEAK_BLOCKED = 'REPORT_LEAK_BLOCKED';
    public const INTERNAL = 'INTERNAL';

    public const ALL = [
        self::INPUT_UNREADABLE,
        self::INPUT_LIMIT_EXCEEDED,
        self::NO_VALID_ROWS,
        self::LIST_STALE,
        self::PIN_LOST,
        self::COVERAGE_PARTIAL,
        self::COVERAGE_DEGRADED_RATE,
        self::ERROR_RATE_EXCEEDED,
        self::INVARIANT_BROKEN,
        self::REPORT_LEAK_BLOCKED,
        self::INTERNAL,
    ];

    private function __construct()
    {
    }
}
