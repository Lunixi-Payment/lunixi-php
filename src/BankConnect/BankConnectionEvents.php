<?php

declare(strict_types=1);

namespace Lunixi\Sdk\BankConnect;

/**
 * Bank-connection webhook event types (product BANK_CONNECT), delivered in the
 * same signed envelope as every Lunixi webhook. Read the payload with
 * BankConnectionProviderChanged.
 */
final class BankConnectionEvents
{
    /**
     * A connection moved to another provider (chosen in the Lunixi dashboard).
     * The connection is replaced: the old one is DISCONNECTED with the status
     * reason `provider_migrated` and the event names the new one; its account
     * links map each old account id to the new one. The event id is the same
     * on every redelivery: dedupe on it.
     */
    public const PROVIDER_CHANGED = 'bank_connection.provider_changed';

    /** Subscription pattern covering every bank-connection event. */
    public const ALL_EVENTS = 'bank_connection.*';

    public const ALL = [
        self::PROVIDER_CHANGED,
    ];

    private function __construct()
    {
    }
}
