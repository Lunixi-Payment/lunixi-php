<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Sanction;

/**
 * Why a website hit matched.
 *
 *   EXACT_HOST     the screened host is the listed host (score 100).
 *   PARENT_DOMAIN  the screened host is a subdomain of a listed host (score 80).
 */
final class WebsiteMatchType
{
    public const EXACT_HOST = 'EXACT_HOST';
    public const PARENT_DOMAIN = 'PARENT_DOMAIN';

    public const ALL = [self::EXACT_HOST, self::PARENT_DOMAIN];

    private function __construct()
    {
    }
}
