<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Sanction;

/**
 * Why a decision was reached for a bulk screening row or hit.
 */
final class BatchReasonCode
{
    public const BLOCK_IDENTIFIER_MATCH = 'BLOCK_IDENTIFIER_MATCH';
    public const BLOCK_EXACT_NAME_DOB = 'BLOCK_EXACT_NAME_DOB';
    public const REVIEW_EXACT_NAME_UNCONFIRMED = 'REVIEW_EXACT_NAME_UNCONFIRMED';
    public const REVIEW_SIMILARITY = 'REVIEW_SIMILARITY';
    /** The subject's country is on the FATF call-for-action list (no hit made the row a review). */
    public const REVIEW_HIGH_RISK_JURISDICTION = 'REVIEW_HIGH_RISK_JURISDICTION';
    public const ALLOW_BELOW_THRESHOLD = 'ALLOW_BELOW_THRESHOLD';

    public const ALL = [
        self::BLOCK_IDENTIFIER_MATCH,
        self::BLOCK_EXACT_NAME_DOB,
        self::REVIEW_EXACT_NAME_UNCONFIRMED,
        self::REVIEW_SIMILARITY,
        self::REVIEW_HIGH_RISK_JURISDICTION,
        self::ALLOW_BELOW_THRESHOLD,
    ];

    private function __construct()
    {
    }
}
