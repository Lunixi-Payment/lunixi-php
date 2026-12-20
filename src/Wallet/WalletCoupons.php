<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Http\Envelope;

/**
 * Coupons: redeem, the end user's coupons, campaign coupon codes and redemptions. Reached as
 * `$lunixi->wallet()->coupons`.
 */
final class WalletCoupons
{
    private WalletInvoker $invoker;

    public function __construct(WalletInvoker $invoker)
    {
        $this->invoker = $invoker;
    }

    /**
     * Redeems a coupon code (or coupon QR) for an end user (`POST /wallet/coupons/redeem`).
     *
     * @param array<string,mixed> $request programId, endUserId; optional couponCode, qrPayload, channel, requestRef
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function redeem(array $request, string $idempotencyKey): array
    {
        return Envelope::data($this->invoker->call('redeemCoupon', [], $request, $idempotencyKey));
    }

    /**
     * The end user's coupons (`GET /wallet/end-users/:endUserId/coupons`).
     *
     * @param array<string,mixed> $filters programId, language (programId required)
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function listForEndUser(string $endUserId, array $filters): WalletPage
    {
        return new WalletPage($this->invoker->call('listEndUserCoupons', ['endUserId' => $endUserId], null, null, $filters));
    }

    /**
     * Adds a coupon code to a coupon campaign (`POST /wallet/campaigns/:campaignId/coupon-codes`).
     *
     * @param array<string,mixed> $request code; optional maxRedemptions, validFrom, validUntil
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function createCode(string $campaignId, array $request): array
    {
        return Envelope::data($this->invoker->call('createCouponCode', ['campaignId' => $campaignId], $request));
    }

    /**
     * Generates a batch of coupon codes. The same key never generates a second batch
     * (`POST /wallet/campaigns/:campaignId/coupon-codes/generate`).
     *
     * @param array<string,mixed> $request count; optional length, prefix, validFrom, validUntil
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function generateCodes(string $campaignId, array $request, string $idempotencyKey): array
    {
        return Envelope::data($this->invoker->call('generateCouponCodes', ['campaignId' => $campaignId], $request, $idempotencyKey));
    }

    /**
     * The coupon codes of a campaign (`GET /wallet/campaigns/:campaignId/coupon-codes`).
     *
     * @param array<string,mixed> $filters status, batchId, beforeId, limit
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function listCodes(string $campaignId, array $filters = []): WalletPage
    {
        return new WalletPage($this->invoker->call('listCouponCodes', ['campaignId' => $campaignId], null, null, $filters));
    }

    /**
     * Activates or deactivates a coupon code (`POST /wallet/coupon-codes/:couponCodeId/status`).
     *
     * @param array<string,mixed> $request status
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function setCodeStatus(string $couponCodeId, array $request): array
    {
        return Envelope::data($this->invoker->call('setCouponCodeStatus', ['couponCodeId' => $couponCodeId], $request));
    }

    /**
     * The QR payload of a coupon code (`GET /wallet/coupon-codes/:couponCodeId/qr`).
     *
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function getCodeQr(string $couponCodeId): array
    {
        return Envelope::data($this->invoker->call('getCouponCodeQr', ['couponCodeId' => $couponCodeId]));
    }

    /**
     * Coupon redemptions (`GET /wallet/coupon-redemptions`).
     *
     * @param array<string,mixed> $filters campaignId, endUserId, status, limit
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function listRedemptions(array $filters = []): WalletPage
    {
        return new WalletPage($this->invoker->call('listCouponRedemptions', [], null, null, $filters));
    }
}
