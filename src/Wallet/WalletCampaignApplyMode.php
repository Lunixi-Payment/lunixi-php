<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

/**
 * `applyMode` of a campaign: CASHBACK (default) is credited after the payment; INSTANT is deducted
 * at the till before payment (priceBasket → priceQuoteId), wallet payments only.
 */
final class WalletCampaignApplyMode
{
    public const CASHBACK = 'CASHBACK';
    public const INSTANT = 'INSTANT';

    private function __construct()
    {
    }
}
