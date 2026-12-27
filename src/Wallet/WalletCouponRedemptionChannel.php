<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

/**
 * `redemptionChannel` of a COUPON campaign, fixed at creation: PARTNER codes are used only at a partner.
 */
final class WalletCouponRedemptionChannel
{
    public const WALLET = 'WALLET';
    public const PARTNER = 'PARTNER';

    private function __construct()
    {
    }
}
