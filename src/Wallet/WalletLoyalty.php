<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Http\Envelope;

/**
 * Loyalty of an end user: points, points about to expire, tier and distance to the next tier, badges, the
 * points ledger, and converting points into balance on the customer's own wallet account. Permissions
 * wallet:loyalty:read / wallet:loyalty:redeem. Reached as `$lunixi->wallet()->loyalty`.
 */
final class WalletLoyalty
{
    private WalletInvoker $invoker;

    public function __construct(WalletInvoker $invoker)
    {
        $this->invoker = $invoker;
    }

    /**
     * Points balance per loyalty program with the points expiring soon, tier with nextTier, and badges
     * (`GET /wallet/end-users/:endUserId/loyalty`).
     *
     * @param array<string,mixed> $filters loyaltyProgramId, expiringWithinDays (1-366, default 30)
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function getSummary(string $endUserId, array $filters = []): array
    {
        return Envelope::data($this->invoker->call('getLoyaltySummary', ['endUserId' => $endUserId], null, null, $filters));
    }

    /**
     * Points movements, newest first (`GET /wallet/end-users/:endUserId/loyalty/ledger`).
     *
     * @param array<string,mixed> $filters loyaltyProgramId (required when there are several loyalty programs),
     *   limit (1-200), cursor
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function listLedger(string $endUserId, array $filters = []): WalletPage
    {
        return new WalletPage($this->invoker->call('listLoyaltyLedger', ['endUserId' => $endUserId], null, null, $filters));
    }

    /**
     * Converts points into balance on the customer's own wallet account, at the program's rate
     * (`POST /wallet/end-users/:endUserId/loyalty/redeem`).
     *
     * @param array<string,mixed> $request loyaltyProgramId, walletAccountId, points (positive integer string)
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function redeem(string $endUserId, array $request, string $idempotencyKey): array
    {
        return Envelope::data($this->invoker->call('redeemLoyaltyPoints', ['endUserId' => $endUserId], $request, $idempotencyKey));
    }
}
