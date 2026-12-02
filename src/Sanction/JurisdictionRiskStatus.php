<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Sanction;

/**
 * Whether the country risk of a name screening was assessed.
 *
 *   ASSESSED     at least one country was compared with the lists.
 *   NO_COUNTRY   the request gave no country to compare.
 *   UNAVAILABLE  the lists could not be read; the country was not assessed
 *                (`coverageReasons` has JURISDICTION_LISTS_UNAVAILABLE).
 */
final class JurisdictionRiskStatus
{
    public const ASSESSED = 'ASSESSED';
    public const NO_COUNTRY = 'NO_COUNTRY';
    public const UNAVAILABLE = 'UNAVAILABLE';

    public const ALL = [self::ASSESSED, self::NO_COUNTRY, self::UNAVAILABLE];

    private function __construct()
    {
    }
}
