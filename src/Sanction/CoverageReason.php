<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Sanction;

/**
 * Why a screening's coverage is not COMPLETE (`coverageReasons`).
 * JURISDICTION_LISTS_UNAVAILABLE is informational: the country risk lists
 * could not be read, so the country was not assessed; the name result and
 * `coverageStatus` are unchanged.
 */
final class CoverageReason
{
    public const NO_APPLICABLE_DOMAIN = 'NO_APPLICABLE_DOMAIN';
    public const DOMAIN_NOT_PUBLISHED = 'DOMAIN_NOT_PUBLISHED';
    public const DATASET_NOT_PUBLISHED = 'DATASET_NOT_PUBLISHED';
    public const JURISDICTION_LISTS_UNAVAILABLE = 'JURISDICTION_LISTS_UNAVAILABLE';

    public const ALL = [
        self::NO_APPLICABLE_DOMAIN,
        self::DOMAIN_NOT_PUBLISHED,
        self::DATASET_NOT_PUBLISHED,
        self::JURISDICTION_LISTS_UNAVAILABLE,
    ];

    private function __construct()
    {
    }
}
