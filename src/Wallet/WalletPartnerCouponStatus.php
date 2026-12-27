<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

/**
 * `status` of a partner coupon (WalletCoupons::verifyPartner() / redeemPartner()).
 */
final class WalletPartnerCouponStatus
{
    public const VALID = 'VALID';
    public const REDEEMED = 'REDEEMED';
    public const EXPIRED = 'EXPIRED';
    public const INACTIVE = 'INACTIVE';
    public const NOT_CLAIMED = 'NOT_CLAIMED';

    private function __construct()
    {
    }
}
