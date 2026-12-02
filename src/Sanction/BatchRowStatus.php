<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Sanction;

/**
 * Row status in the bulk screening results (`status` filter).
 */
final class BatchRowStatus
{
    public const SCREENED = 'SCREENED';
    public const INVALID = 'INVALID';
    public const ERROR = 'ERROR';

    public const ALL = [self::SCREENED, self::INVALID, self::ERROR];

    private function __construct()
    {
    }
}
