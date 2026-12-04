<?php

declare(strict_types=1);

namespace Lunixi\Sdk\BankConnect;

/**
 * How a connection through a provider is set up
 * (BankConnectProvider::onboardingMode()): API (set up online while
 * connecting in the Lunixi dashboard) or MANUAL (set up with the bank; the
 * details are entered after the connection is opened). Unknown values may
 * appear: pass them through.
 */
final class BankOnboardingMode
{
    public const MANUAL = 'MANUAL';
    public const API = 'API';

    public const ALL = [
        self::MANUAL,
        self::API,
    ];

    private function __construct()
    {
    }
}
