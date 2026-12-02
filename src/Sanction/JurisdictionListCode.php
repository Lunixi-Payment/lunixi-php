<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Sanction;

/**
 * Country risk lists of name screening ({@see JurisdictionRisk}). The
 * subject's countries (`country`, `nationality`, `residenceCountry`,
 * `registrationCountry`) are compared with each list one by one.
 *
 *   FATF_CALL_FOR_ACTION          FATF high-risk jurisdictions subject to a call for
 *                                 action. Effect REVIEW: turns an allow into a review.
 *   FATF_INCREASED_MONITORING     FATF jurisdictions under increased monitoring (INFO).
 *   EU_HIGH_RISK_THIRD_COUNTRIES  EU high-risk third countries, Delegated Regulation
 *                                 (EU) 2016/1675 (INFO).
 *
 * A country never blocks on its own.
 */
final class JurisdictionListCode
{
    public const FATF_CALL_FOR_ACTION = 'FATF_CALL_FOR_ACTION';
    public const FATF_INCREASED_MONITORING = 'FATF_INCREASED_MONITORING';
    public const EU_HIGH_RISK_THIRD_COUNTRIES = 'EU_HIGH_RISK_THIRD_COUNTRIES';

    public const ALL = [
        self::FATF_CALL_FOR_ACTION,
        self::FATF_INCREASED_MONITORING,
        self::EU_HIGH_RISK_THIRD_COUNTRIES,
    ];

    private function __construct()
    {
    }
}
