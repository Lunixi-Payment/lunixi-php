<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Payment;

use Lunixi\Sdk\Exception\ConfigurationException;

/**
 * Body of POST /api/v1/payments/split (SplitPaymentDto): one payment funded by
 * several legs (PaymentClient::createSplitPayment()).
 *
 *   - addCardLeg($cardToken, $amount, $force3D, $installment, $quoteToken): a
 *     stored card of `ownerRef`. `$force3D` runs the leg with 3D Secure (then
 *     withCallbackUrl() is required). From 2 installments `$quoteToken` is
 *     required: a quote from installmentOptions() with this leg's amount.
 *   - addMethodLeg($method, $providerCode, $amount, $fields): a non-card method
 *     with the same block as direct/payment. `$providerCode` is required: a
 *     provider with splitEligible() from listPaymentMethods(). A
 *     promissory-note leg gives the number of notes as `noteCount` in
 *     `$fields` (no schedule).
 *
 * Leg amounts are minor units and must add up to `totalAmount`. The order in
 * which legs are added does not matter: the platform sets the order of the
 * steps (credit approval, card holds, reversible charges, the non-reversible
 * charge last). The rules are checked before sending, with the gateway's
 * limits (same as the Node SDK's `assertSplitPaymentPayload`).
 */
final class SplitPaymentRequest
{
    /** Body fields of POST /payments/split (gateway SplitPaymentDto). The order details are required (OrderDetails). */
    public const FIELDS = [
        'totalAmount', 'currency', 'ownerRef', 'legs', 'orderId', 'ownerScope', 'callbackUrl',
        'buyer', 'billingAddress', 'shippingAddress', 'basketItems',
    ];

    /**
     * Method blocks a non-card leg can carry (gateway SplitPaymentLegDto). Meal
     * card, open banking and shopping loan cannot be split payment legs: open
     * banking and shopping loan send the buyer to the provider's page and may
     * wait for the bank, which the leg order does not carry.
     */
    public const LEG_BLOCK_FIELDS = ['mobileBilling', 'wallet', 'promissoryNote'];

    /** Fields of one leg (gateway SplitPaymentLegDto). */
    public const LEG_FIELDS = [
        'paymentMethod', 'cardToken', 'card', 'cardRewardSelection', 'amount', 'force3D', 'installment', 'installmentQuoteToken',
        'methodFeeQuoteToken', 'routing', 'mobileBilling', 'wallet', 'promissoryNote',
    ];

    public const MIN_LEGS = 1;
    public const MAX_LEGS = 5;
    public const MAX_INSTALLMENT = 36;

    private const CARD_TOKEN_MAX_LENGTH = 256;
    private const QUOTE_TOKEN_MAX_LENGTH = 4096;
    private const CALLBACK_URL_MAX_LENGTH = 2048;

    /** @var array<string,mixed> */
    private array $data;

    /** @var list<array<string,mixed>> */
    private array $legs = [];

    /**
     * @param mixed $totalAmount Minor units; the sum of the leg amounts.
     * @param string $ownerRef    Your customer's card owner key (cardUserKey); required also without a card leg.
     */
    public function __construct($totalAmount, string $currency, string $ownerRef)
    {
        \Lunixi\Sdk\Commerce\Money::positive($totalAmount);
        $currency = strtoupper($currency);
        if (!Currency::isSupported($currency)) {
            throw new ConfigurationException("Unsupported currency '{$currency}'.");
        }
        if (trim($ownerRef) === '') {
            throw new ConfigurationException("SplitPaymentRequest 'ownerRef' is required.");
        }

        $this->data = [
            'totalAmount' => $totalAmount,
            'currency' => $currency,
            'ownerRef' => $ownerRef,
        ];
    }

    public function withOrderId(string $orderId): self
    {
        if (trim($orderId) === '') {
            throw new ConfigurationException("SplitPaymentRequest 'orderId' must not be empty.");
        }
        $this->data['orderId'] = $orderId;

        return $this;
    }

    /** Where the buyer returns after a card leg's 3D Secure step. Required when a card leg uses 3D Secure. */
    public function withCallbackUrl(string $url): self
    {
        if ($url === '' || strlen($url) > self::CALLBACK_URL_MAX_LENGTH || preg_match('#^https?://#i', $url) !== 1) {
            throw new ConfigurationException(sprintf('callbackUrl must be an http(s) URL of at most %d characters.', self::CALLBACK_URL_MAX_LENGTH));
        }
        $this->data['callbackUrl'] = $url;

        return $this;
    }

    /** The buyer (required). Every leg goes to the payment provider with it. */
    public function withBuyer(Buyer $buyer): self
    {
        $this->data['buyer'] = $buyer->toArray();

        return $this;
    }

    /** The billing address (required). */
    public function withBillingAddress(Address $address): self
    {
        $this->data['billingAddress'] = $address->toArray();

        return $this;
    }

    /** The shipping address; required when a basket item is `PHYSICAL`. */
    public function withShippingAddress(Address $address): self
    {
        $this->data['shippingAddress'] = $address->toArray();

        return $this;
    }

    /**
     * Basket items (at least one); their `price` values add up to `totalAmount`.
     *
     * @param list<BasketItem> $items
     */
    public function withBasketItems(array $items): self
    {
        $this->data['basketItems'] = array_map(static fn (BasketItem $item): array => $item->toArray(), $items);

        return $this;
    }

    /**
     * A stored card leg (`cardToken` of a card saved for `ownerRef`).
     * `$routing` pins this leg to a provider and/or one of your connections.
     * @param mixed $amount Canonical money string; other types are rejected before coercion.
     */
    public function addCardLeg(
        string $cardToken,
        $amount,
        bool $force3D = false,
        ?int $installment = null,
        ?string $installmentQuoteToken = null,
        ?RoutingPin $routing = null
    ): self {
        $path = sprintf('legs[%d]', count($this->legs));
        if (trim($cardToken) === '' || strlen($cardToken) > self::CARD_TOKEN_MAX_LENGTH) {
            throw new ConfigurationException(sprintf('%s.cardToken must be a non-empty string of at most %d characters.', $path, self::CARD_TOKEN_MAX_LENGTH));
        }
        foreach ($this->legs as $leg) {
            if (($leg['cardToken'] ?? null) === $cardToken) {
                throw new ConfigurationException(sprintf('%s: the same card is used in more than one leg.', $path));
            }
        }
        $leg = ['cardToken' => $cardToken, 'amount' => self::requireAmount($amount, $path)];
        if ($force3D) {
            $leg['force3D'] = true;
        }
        if ($installment !== null) {
            if ($installment < 1 || $installment > self::MAX_INSTALLMENT) {
                throw new ConfigurationException(sprintf('%s.installment must be from 1 to %d.', $path, self::MAX_INSTALLMENT));
            }
            $leg['installment'] = $installment;
        }
        if ($installmentQuoteToken !== null) {
            if (trim($installmentQuoteToken) === '' || strlen($installmentQuoteToken) > self::QUOTE_TOKEN_MAX_LENGTH) {
                throw new ConfigurationException(sprintf('%s.installmentQuoteToken must be a non-empty string of at most %d characters.', $path, self::QUOTE_TOKEN_MAX_LENGTH));
            }
            $leg['installmentQuoteToken'] = $installmentQuoteToken;
        }
        if ($installment !== null && $installment >= 2 && $installmentQuoteToken === null) {
            throw new ConfigurationException(sprintf(
                '%s: an installment of 2 or more needs installmentQuoteToken (installmentOptions() with this leg\'s amount).',
                $path
            ));
        }
        if ($routing !== null) {
            $leg['routing'] = $routing->toArray();
        }
        $this->legs[] = $leg;

        return $this;
    }

    /** A 2D reward sale on a new card, within the existing split payment. @param mixed $amount @param mixed $rewardAmountMinor */
    public function addRewardCardLeg(CardDetails $card, $amount, string $selectionId, $rewardAmountMinor, int $installment = 1, ?string $quoteToken = null): self
    {
        $raw = $card->toArray();
        $leg = ['card' => $raw, 'amount' => self::requireAmount($amount, 'reward leg'),
            'cardRewardSelection' => CardRewards::selection($selectionId, $rewardAmountMinor), 'installment' => $installment];
        CardRewards::assertSelection($leg);
        if ($installment < 1 || $installment > self::MAX_INSTALLMENT || ($installment > 1 && !$quoteToken))
            throw new ConfigurationException('An installment reward leg requires a valid installment and quote token.');
        $leg['card'] = array_intersect_key($raw, array_flip(['cardHolderName', 'cardNumber', 'expireMonth', 'expireYear', 'cvcNumber']));
        if ($quoteToken !== null) $leg['installmentQuoteToken'] = $quoteToken;
        $this->legs[] = $leg;
        return $this;
    }

    /**
     * A non-card leg. `$fields` are the provider's `inputFields` values (for
     * Faturana Yansıt `['gsmNumber' => '+905321234567']`), as in
     * DirectMethodPaymentRequest::withMethodFields(). `$routing` pins the leg
     * to one of the provider's connections; a `providerCode` in it must equal
     * `$providerCode`. `$methodFeeQuoteToken` is the quote token of the method's
     * `pricing` listed with this leg's amount; required when it has `pricing`.
     *
     * @param array<string,mixed> $fields
     * @param mixed $amount Canonical money string; other types are rejected before coercion.
     */
    public function addMethodLeg(string $paymentMethod, string $providerCode, $amount, array $fields = [], ?RoutingPin $routing = null, ?string $methodFeeQuoteToken = null): self
    {
        $path = sprintf('legs[%d]', count($this->legs));
        $code = PaymentMethod::normalize($paymentMethod);
        if ($code === PaymentMethod::CARD) {
            throw new ConfigurationException('Use addCardLeg() for a card leg.');
        }
        $blockName = PaymentMethod::blockName($code);
        if (!in_array($blockName, self::LEG_BLOCK_FIELDS, true)) {
            throw new ConfigurationException(sprintf(
                '%s: paymentMethod %s cannot be a split payment leg; a non-card leg carries one of the blocks %s.',
                $path,
                $code,
                implode(', ', self::LEG_BLOCK_FIELDS)
            ));
        }
        $providerCode = PaymentMethod::requireProviderCode($providerCode);
        foreach ($this->legs as $leg) {
            $other = $leg[PaymentMethod::blockName((string) ($leg['paymentMethod'] ?? PaymentMethod::CARD))] ?? null;
            if (is_array($other) && ($other['providerCode'] ?? null) === $providerCode) {
                throw new ConfigurationException(sprintf('%s: provider %s is used in more than one leg; one leg per provider.', $path, $providerCode));
            }
        }
        $block = PaymentMethod::requireFields($fields, $path . '.' . $blockName);
        if ($code === PaymentMethod::PROMISSORY_NOTE) {
            if (array_key_exists('schedule', $block)) {
                throw new ConfigurationException(sprintf('%s.%s.schedule cannot be sent in a split payment leg; give the number of notes with noteCount.', $path, $blockName));
            }
            $block['noteCount'] = PromissoryNotePlan::requireNoteCount($block['noteCount'] ?? null, $path . '.' . $blockName . '.noteCount');
        }

        $leg = [
            'paymentMethod' => $code,
            'amount' => self::requireAmount($amount, $path),
            $blockName => ['providerCode' => $providerCode] + $block,
        ];
        if ($methodFeeQuoteToken !== null) {
            $leg['methodFeeQuoteToken'] = DirectMethodPaymentRequest::requireMethodFeeQuoteToken($methodFeeQuoteToken, $path . '.methodFeeQuoteToken');
        }
        if ($routing !== null) {
            $leg['routing'] = $routing->toArray();
            RoutingPin::assertBodyField($leg, $path . '.routing', $code, $providerCode);
        }
        $this->legs[] = $leg;

        return $this;
    }

    /**
     * @return array<string,mixed>
     */
    public function toArray(): array
    {
        $count = count($this->legs);
        if ($count < self::MIN_LEGS || $count > self::MAX_LEGS) {
            throw new ConfigurationException(sprintf('A split payment has %d to %d legs; %d given.', self::MIN_LEGS, self::MAX_LEGS, $count));
        }
        $sum = '0';
        $force3D = false;
        foreach ($this->legs as $leg) {
            $sum = \Lunixi\Sdk\Commerce\Money::add($sum, $leg['amount']);
            $force3D = $force3D || (($leg['force3D'] ?? false) === true);
        }
        if ($sum !== $this->data['totalAmount']) {
            throw new ConfigurationException(sprintf(
                'The legs add up to %s but totalAmount is %s; they must be equal.',
                $sum,
                $this->data['totalAmount']
            ));
        }
        if ($force3D && !isset($this->data['callbackUrl'])) {
            throw new ConfigurationException('callbackUrl is required when a card leg uses 3D Secure (withCallbackUrl()).');
        }
        OrderDetails::assertComplete($this->data, 'A split payment');

        return $this->data + ['legs' => $this->legs];
    }

    /**
     * @param mixed $amount Canonical money string; other types are rejected before coercion.
     */
    private static function requireAmount($amount, string $path): string
    {
        \Lunixi\Sdk\Commerce\Money::positive($amount);

        return $amount;
    }
}
