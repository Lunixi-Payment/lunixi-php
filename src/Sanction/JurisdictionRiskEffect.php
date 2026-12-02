<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Sanction;

/**
 * Effect of a country risk match. REVIEW turns an allow into a review; INFO
 * is shown and decides nothing. `JurisdictionRisk::effect()` is the strongest
 * match's effect, NONE without a match.
 */
final class JurisdictionRiskEffect
{
    public const REVIEW = 'REVIEW';
    public const INFO = 'INFO';
    public const NONE = 'NONE';

    public const ALL = [self::REVIEW, self::INFO, self::NONE];

    private function __construct()
    {
    }
}
