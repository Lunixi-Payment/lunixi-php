<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

/**
 * `calculatorType` of a campaign; the basket calculators (nth_item_discount, fixed_price, bundle)
 * work on the payment's basket lines, CASHBACK campaigns only.
 */
final class WalletCampaignCalculatorType
{
    public const FIXED_AMOUNT = 'fixed_amount';
    public const PERCENTAGE = 'percentage';
    public const TIERED = 'tiered';
    public const MULTIPLIER = 'multiplier';
    public const FEE_BASED = 'fee_based';
    public const PROGRESSIVE = 'progressive';
    /** {nth 2..100, bps 1..10000, repeat?, pick? CHEAPEST|MOST_EXPENSIVE, capMinor?} */
    public const NTH_ITEM_DISCOUNT = 'nth_item_discount';
    /** {priceMinor, quantity 1..100, repeat?, capMinor?} */
    public const FIXED_PRICE = 'fixed_price';
    /** {trigger, reward (basket conditions), rewardPriceMinor, maxPerBasket 1..100, capMinor?} */
    public const BUNDLE = 'bundle';

    private function __construct()
    {
    }
}
