<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Http\Envelope;

/**
 * The end user pays the merchant (`$lunixi->wallet()->payments`, scope
 * `wallet:operation:intervene`).
 *
 * The creditor is the wallet terminal bound to the signing key
 * (403 `WALLET_TERMINAL_*` without one); a `businessAccountId` in the body is
 * refused. approve() names the paying end user as `buyerEndUserId`; a buyer
 * who does not own the operation gets 404 `WALLET_NOT_FOUND`.
 */
final class WalletPayments
{
    private WalletInvoker $invoker;

    public function __construct(WalletInvoker $invoker)
    {
        $this->invoker = $invoker;
    }

    /**
     * Asks the buyer (by wallet number or phone) to pay; approve with approve().
     *
     * `basketItems` is required: at least one item ({@see WalletBasketItem}, an array or a card
     * BasketItem), at most 200, prices adding up to `amount`. `orderDescription` (at most 140
     * characters) is the order title the buyer sees.
     *
     * Optional `couponCode` and `pointsToUse` (positive integer string) apply a coupon and loyalty points
     * at payment; the answer adds `discountTotal`, `customerCharge` (taken from the buyer's balance:
     * buyerTotalCharge − discountTotal) and `discounts`. The business receives the full `amount`.
     *
     * @param array<string,mixed> $request amount, currency, paymentPurpose, basketItems; optional
     *   buyerWalletNo, buyerPhone, orderRef, cashierRef, otpDestination, otpChannel, locale, orderDescription,
     *   couponCode, pointsToUse.
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function request(array $request, string $idempotencyKey): array
    {
        return Envelope::data($this->invoker->call('requestPayment', [], $request, $idempotencyKey));
    }

    /**
     * Platform payment (`POST /wallet/payments/platform/buy`, key permission `wallet:payment:platform`):
     * asks the buyer to pay any business wallet of the program, named by the business's own customer id.
     * Same body as request() without cashierRef (400); same answer. Approve with approve()
     * (`wallet:operation:intervene`); with this permission refund() works only on payments started here.
     *
     * @param array<string,mixed> $request amount, currency, paymentPurpose, basketItems,
     *   businessExternalCustomerId (1-128, a business wallet in the buyer's program); optional
     *   buyerExternalCustomerId, buyerWalletNo, buyerPhone, orderRef, otpDestination, otpChannel, locale,
     *   orderDescription, couponCode, pointsToUse.
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function platformBuy(array $request, string $idempotencyKey): array
    {
        return Envelope::data($this->invoker->call('requestPlatformPayment', [], $request, $idempotencyKey));
    }

    /**
     * Coupon / points preview at payment: coupon discount, points used and their value, remaining amount and
     * the most points usable (`POST /wallet/payments/quote`). Reserves nothing; fees and tax are not part of it.
     *
     * @param array<string,mixed> $request amount, currency; optional buyerWalletNo, buyerPhone, couponCode,
     *   pointsToUse (omit it to read only maxUsablePoints).
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function quote(array $request): array
    {
        return Envelope::data($this->invoker->call('quotePaymentDiscount', [], $request));
    }

    /**
     * @param array<string,mixed> $request buyerEndUserId, integrityHash, nonce; optional otpCode, trustedActionToken.
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function approve(string $operationId, array $request, string $idempotencyKey): array
    {
        return Envelope::data($this->invoker->call('approvePayment', ['operationId' => $operationId], $request, $idempotencyKey));
    }

    /**
     * Collects with the payment code the buyer shows (customer-presented).
     *
     * `basketItems` is required: the lines of the till receipt, prices adding up to `amount`. A
     * basket error is answered before the code is used up. Optional `couponCode` applies a coupon at
     * payment; points are chosen by the customer when creating the code (`pointsToUse` here is refused,
     * 400 WALLET_POINTS_NOT_ACCEPTED). The answer carries `discountTotal`, `customerCharge` and `discounts`.
     *
     * @param array<string,mixed> $request code, amount, currency, basketItems; optional orderRef,
     *   paymentPurpose, locale, orderDescription, couponCode.
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function collect(array $request, string $idempotencyKey): array
    {
        return Envelope::data($this->invoker->call('collectByCode', [], $request, $idempotencyKey));
    }

    /**
     * `operation` carries `basketItems` (each with `lineNo`), `orderDescription`,
     * `basketItemCount` and `basketDigest` ({@see WalletBasketItem::DETAIL_FIELDS}); all four are
     * null without a basket. `discountAmount` is the coupon / points discount ("0" without one) and
     * `discounts` its lines (empty without one).
     *
     * @return array<string,mixed> `{operation, history}`
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function get(string $operationId): array
    {
        return Envelope::data($this->invoker->call('getPayment', ['operationId' => $operationId]));
    }

    /**
     * Refunds a completed payment in full or in part. Without amount and items
     * the remaining amount is refunded; items ([lineNo, amount?, quantity?])
     * names the returned basket lines. The payment becomes REVERSED with the
     * last refund. The key is the refund's identity: retry a timeout or 5xx
     * with the same key; a new key is a new refund.
     *
     * @param array<string,mixed> $request optional amount, items, reason; checks currency, orderRef.
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function refund(string $operationId, array $request, string $idempotencyKey): array
    {
        return Envelope::data($this->invoker->call('refundPayment', ['operationId' => $operationId], $request, $idempotencyKey));
    }

    /**
     * The commission terms of a business account.
     *
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function getCommission(string $businessAccountId): array
    {
        return Envelope::data($this->invoker->call('getBusinessCommission', ['businessAccountId' => $businessAccountId]));
    }
}
