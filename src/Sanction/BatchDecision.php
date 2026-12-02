<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Sanction;

/**
 * Decision of a bulk screening row or hit.
 */
final class BatchDecision
{
    public const BLOCK = 'block';
    public const REVIEW = 'review';
    public const ALLOW = 'allow';

    public const ALL = [self::BLOCK, self::REVIEW, self::ALLOW];

    private function __construct()
    {
    }
}
