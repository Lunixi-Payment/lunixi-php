<?php

declare(strict_types=1);

namespace Lunixi\Sdk\BankConnect;

/**
 * POS account webhook event types (product BANK_CONNECT), delivered in the same
 * signed envelope as every Lunixi webhook. Read the payload with BankPosDayClosed.
 */
final class BankPosEvents
{
    /**
     * A POS account's day closed: the bank's end of day was read for the first
     * time. Once per account and day, usually after 01:30 the next day.
     */
    public const DAY_CLOSED = 'bank_pos.day_closed';

    /** Subscription pattern covering every POS account event. */
    public const ALL_EVENTS = 'bank_pos.*';

    public const ALL = [
        self::DAY_CLOSED,
    ];

    private function __construct()
    {
    }
}
