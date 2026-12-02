<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Sanction;

/**
 * Result tier: a hit on one of the job's headline groups, or on any other list in scope.
 */
final class BatchTier
{
    public const HEADLINE = 'HEADLINE';
    public const OTHER = 'OTHER';

    public const ALL = [self::HEADLINE, self::OTHER];

    private function __construct()
    {
    }
}
