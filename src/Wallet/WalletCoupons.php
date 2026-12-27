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
     * "Get code": gives the customer one of the coupon campaign's free codes
     * (`POST /wallet/campaigns/:campaignId/claim-code`, permission `wallet:reward:event`). The same requestRef
     * returns the same code; no codes left is 409 WALLET_COUPON_OUT_OF_STOCK. Sends `wallet.coupon.claimed`.
     *
     * @param array<string,mixed> $request programId, endUserId; optional requestRef, language
     * @return array<string,mixed> coupon (code, campaignId, title, description, imageUrl, validUntil,
     *   redemptionChannel, partnerName) or null, alreadyClaimed
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function claimCode(string $campaignId, array $request): array
    {
        return Envelope::data($this->invoker->call('claimCouponCode', ['campaignId' => $campaignId], $request));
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
     * @param array<string,mixed> $filters campaignId, endUserId, status, limit, channel (APP, QR, API, PANEL,
     *   PAYMENT, PARTNER)
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function listRedemptions(array $filters = []): WalletPage
    {
        return new WalletPage($this->invoker->call('listCouponRedemptions', [], null, null, $filters));
    }

    /**
     * Partner: checks a partner coupon code without using it (`POST /wallet/coupons/partner/verify`, the
     * partner's key with `wallet:coupon:partner`). Only this partner's codes are visible.
     *
     * @param array<string,mixed> $request programId, couponCode
     * @return array<string,mixed> coupon (couponCode, campaignId, campaignName, partnerName, status
     *   {@see WalletPartnerCouponStatus}, validUntil, claimedAt, redemptionId, redeemedAt, partnerReference) or null
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function verifyPartner(array $request): array
    {
        return Envelope::data($this->invoker->call('verifyPartnerCoupon', [], $request));
    }

    /**
     * Partner: marks a partner coupon code as used (`POST /wallet/coupons/partner/redeem`, key required).
     * The same code with the same partnerReference returns the same use with `replayed: true`; another
     * reference is 409 WALLET_COUPON_ALREADY_REDEEMED.
     *
     * @param array<string,mixed> $request programId, couponCode; optional partnerReference
     * @return array<string,mixed> coupon, replayed
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function redeemPartner(array $request, string $idempotencyKey): array
    {
        return Envelope::data($this->invoker->call('redeemPartnerCoupon', [], $request, $idempotencyKey));
    }
}
