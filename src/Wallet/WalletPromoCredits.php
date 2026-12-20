<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Http\Envelope;

/**
 * Promo credit: grant a campaign credit to an end user, list and reverse it. Reached as
 * `$lunixi->wallet()->promoCredits`.
 */
final class WalletPromoCredits
{
    private WalletInvoker $invoker;

    public function __construct(WalletInvoker $invoker)
    {
        $this->invoker = $invoker;
    }

    /**
     * Grants promo credit to an end user from a campaign budget. The same externalRef never grants twice
     * (`POST /wallet/promo-credits`).
     *
     * @param array<string,mixed> $request programId, campaignId, endUserId, amountMinor, reasonCode, externalRef;
     *   optional reasonText
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function grant(array $request, string $idempotencyKey): array
    {
        return Envelope::data($this->invoker->call('grantPromoCredit', [], $request, $idempotencyKey));
    }

    /**
     * Promo credits (`GET /wallet/promo-credits`).
     *
     * @param array<string,mixed> $filters campaignId, endUserId, status, limit
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function list(array $filters = []): WalletPage
    {
        return new WalletPage($this->invoker->call('listPromoCredits', [], null, null, $filters));
    }

    /**
     * Reverses a promo credit (`POST /wallet/promo-credits/:promoCreditId/reverse`).
     *
     * @param array<string,mixed> $request optional reason
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function reverse(string $promoCreditId, array $request = []): array
    {
        return Envelope::data($this->invoker->call('reversePromoCredit', ['promoCreditId' => $promoCreditId], $request));
    }
}
