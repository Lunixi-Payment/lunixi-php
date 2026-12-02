<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Sanction;

/**
 * Bulk screening job states: DRAFT → UPLOADED → VALIDATING → VALIDATED → QUEUED →
 * RUNNING → REPORTING → COMPLETED; a job can also end FAILED (see `failureCode`),
 * CANCELLED or ERASED.
 */
final class BatchStatus
{
    public const DRAFT = 'DRAFT';
    public const UPLOADED = 'UPLOADED';
    public const VALIDATING = 'VALIDATING';
    public const VALIDATED = 'VALIDATED';
    public const QUEUED = 'QUEUED';
    public const RUNNING = 'RUNNING';
    public const REPORTING = 'REPORTING';
    public const COMPLETED = 'COMPLETED';
    public const FAILED = 'FAILED';
    public const CANCELLED = 'CANCELLED';
    public const ERASED = 'ERASED';

    public const ALL = [
        self::DRAFT,
        self::UPLOADED,
        self::VALIDATING,
        self::VALIDATED,
        self::QUEUED,
        self::RUNNING,
        self::REPORTING,
        self::COMPLETED,
        self::FAILED,
        self::CANCELLED,
        self::ERASED,
    ];

    private function __construct()
    {
    }
}
