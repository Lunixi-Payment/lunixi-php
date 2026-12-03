<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Payment;

/**
 * Answer of PaymentClient::refundToWalletEligibility(): whether a refund of
 * this payment can be offered to the buyer's wallet, to whom (masked) and how
 * strong the match is. Read-only: nothing is moved, and the default
 * destination is always the card — money goes to the wallet only when
 * refundToWallet() is called.
 *
 *   matchStrength  STRONG (found by your `customerId`) | WEAK (only by the phone
 *                  recorded on the order) | NONE
 *   reason         why it is not eligible, e.g. WALLET_REQUIRES_LIVE_PAYMENT,
 *                  MARKETPLACE_EXCLUDED
 */
final class RefundToWalletEligibility
{
    public const MATCH_STRONG = 'STRONG';
    public const MATCH_WEAK = 'WEAK';
    public const MATCH_NONE = 'NONE';

    public const REASON_REQUIRES_LIVE_PAYMENT = 'WALLET_REQUIRES_LIVE_PAYMENT';
    public const REASON_MARKETPLACE_EXCLUDED = 'MARKETPLACE_EXCLUDED';

    /** @var array<string,mixed> */
    private array $fields;

    /** @param array<string,mixed> $response The response body (flat, or with the fields under `data`). */
    public function __construct(array $response)
    {
        $this->fields = isset($response['data']) && is_array($response['data']) ? $response['data'] : $response;
    }

    public function eligible(): bool
    {
        return ($this->fields['eligible'] ?? false) === true;
    }

    /** STRONG | WEAK | NONE. */
    public function matchStrength(): string
    {
        return $this->text('matchStrength', self::MATCH_NONE);
    }

    /** Evidence the candidate was found by (e.g. CUSTOMER_ID, PHONE), NONE when not eligible. */
    public function matchedBy(): string
    {
        return $this->text('matchedBy', 'NONE');
    }

    /** The candidate wallet holder, masked; '' when not eligible. */
    public function maskedTarget(): string
    {
        return $this->text('maskedTarget', '');
    }

    /** Always CARD: an eligible payment is still refunded to the card unless refundToWallet() is called. */
    public function defaultDestination(): string
    {
        return $this->text('defaultDestination', 'CARD');
    }

    public function reason(): string
    {
        return $this->text('reason', '');
    }

    /** @return array<string,mixed> */
    public function raw(): array
    {
        return $this->fields;
    }

    private function text(string $key, string $default): string
    {
        $value = $this->fields[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : $default;
    }
}
