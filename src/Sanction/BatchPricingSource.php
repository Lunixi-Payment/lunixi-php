<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Sanction;

/**
 * How a bulk screening estimate was priced.
 */
final class BatchPricingSource
{
    public const PLAN_UNIT_FEE = 'PLAN_UNIT_FEE';
    public const UNPRICED = 'UNPRICED';
    public const UNLIMITED = 'UNLIMITED';
    public const NO_ACCESS = 'NO_ACCESS';

    public const ALL = [self::PLAN_UNIT_FEE, self::UNPRICED, self::UNLIMITED, self::NO_ACCESS];

    private function __construct()
    {
    }
}
