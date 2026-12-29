<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Http\Envelope;

/**
 * Top-ups by card and through an agent (`$lunixi->wallet()->topups`, scope
 * `wallet:operation:intervene`).
 */
final class WalletTopups
{
    private WalletInvoker $invoker;

    public function __construct(WalletInvoker $invoker)
    {
        $this->invoker = $invoker;
    }

    /**
     * Starts a card top-up. Render `checkoutFormContent` (or follow
     * `redirectUrl` / `threeDsHtml`); the wallet is credited when the payment
     * completes (`wallet.topup.completed`).
     *
     * Optional `fundingCardId` pays with a saved funding card of the credited account's owner
     * (WalletEndUsers::listFundingCards()): not with the `saved*` fields (400 `WALLET_VALIDATION`), the key
     * also needs `wallet:enduser:manage` (403), an unknown or removed card is 404 `WALLET_NOT_FOUND`.
     * Optional `endUserId` names the owner (another end user is 400). A new card always goes through 3-D Secure; a
     * saved funding card may be 2D when the POS limits allow it. `force3D: true` forces 3-D Secure (`false`: 400).
     * On the form path the answer also carries `checkoutToken` (the form session), `checkoutTokenExpiresAt`
     * (ISO-8601; start a new top-up after it), `threeDsRequired` (true: send the card to `payments/form/3d`,
     * false: `payments/form/2d`) and `cvcRequired` (ask for the CVC unless it is false).
     *
     * @param array<string,mixed> $request creditWalletAccountId, amount, currency; optional fundingMerchantId,
     *   savedCardUserKey, savedCardToken, savedConsumerToken, savedPublicCardStorageToken, returnUrl,
     *   paymentMethods ({@see WalletTopupFormMethod}; only narrows the program's top-up form, 400 otherwise),
     *   fundingCardId, endUserId, force3D (only true).
     * @return array<string,mixed> operationId, paymentId, status, checkoutFormContent, threeDsHtml, redirectUrl,
     *   paymentPageUrl, checkoutToken (form path), checkoutTokenExpiresAt, threeDsRequired, cvcRequired
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function startCard(array $request, string $idempotencyKey): array
    {
        return Envelope::data($this->invoker->call('startCardTopup', [], $request, $idempotencyKey));
    }

    /**
     * A refused top-up carries the bank's reason as `operation.declineCode` (a normalized key such as
     * `INSUFFICIENT_FUNDS`; null otherwise); `failureCode` stays as it was.
     *
     * @return array<string,mixed> `{operation, history}`
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function get(string $operationId): array
    {
        return Envelope::data($this->invoker->call('getTopup', ['operationId' => $operationId]));
    }

    /**
     * Refunds a card top-up to the card. Four eyes: `approverPrincipal` is
     * required and must differ from `requesterPrincipal`; binding them to two
     * real people is your approval flow's job.
     *
     * @param array{reason:string, requesterPrincipal:string, approverPrincipal:string} $request
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function refund(string $operationId, array $request): array
    {
        return Envelope::data($this->invoker->call('refundTopup', ['operationId' => $operationId], $request));
    }

    /**
     * Cash top-up through an agent of the program.
     *
     * @param array{agentId:string, creditWalletAccountId:string, amount:string|int, currency:string} $request
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function agent(array $request, string $idempotencyKey): array
    {
        return Envelope::data($this->invoker->call('agentTopup', [], $request, $idempotencyKey));
    }

    /**
     * The top-up methods of a program (`GET /wallet/programs/:programId/topup-methods`): `topupMethods` for
     * startMethod() (OPEN_BANKING, REQUEST_TO_PAY, SHOPPING_LOAN; empty when none) and `topupFormMethods` for
     * the card top-up form ({@see WalletTopupFormMethod}; `["CARD"]` without a setting).
     *
     * @return array<string,mixed> topupMethods, topupFormMethods
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function getMethods(string $programId): array
    {
        return Envelope::data($this->invoker->call('getProgramTopupMethods', ['programId' => $programId]));
    }

    /**
     * Banks the customer can choose for a method top-up (`GET /wallet/topups/method/banks`); empty when the
     * program does not offer the method.
     *
     * @param array<string,mixed> $filters programId, method (both required)
     * @return array<string,mixed> items (bankCode, bankName)
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function listMethodBanks(array $filters): array
    {
        return Envelope::data($this->invoker->call('listMethodTopupBanks', [], null, null, $filters));
    }

    /**
     * Starts a top-up by open banking, request-to-pay or shopping loan (method) (`POST /wallet/topups/method`).
     *
     * @param array<string,mixed> $request method, creditWalletAccountId, amount, currency; optional returnUrl,
     *   bankCode, iban, accountHolderName, buyer, billingAddress, shippingAddress
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function startMethod(array $request, string $idempotencyKey): array
    {
        return Envelope::data($this->invoker->call('startMethodTopup', [], $request, $idempotencyKey));
    }

    /**
     * Shopping-loan top-up: starts the customer's verification (a code is sent)
     * (`POST /wallet/topups/:operationId/loan/verification`).
     *
     * @param array<string,mixed> $request identityNumber, birthDate, phone
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function startLoanVerification(string $operationId, array $request): array
    {
        return Envelope::data($this->invoker->call('startLoanTopupVerification', ['operationId' => $operationId], $request));
    }

    /**
     * Shopping-loan top-up: sends the started verification's code again, no body
     * (`POST /wallet/topups/:operationId/loan/verification/resend`). Within 60 seconds 429
     * `WALLET_OTP_COOLDOWN` (`details.retryAfterSeconds`); after five codes 429 `WALLET_OTP_RESEND_LIMIT`.
     *
     * @return array<string,mixed> verificationId, maskedPhone, expiresAt, resendAvailableAt
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function resendLoanVerification(string $operationId): array
    {
        return Envelope::data($this->invoker->call('resendLoanTopupVerification', ['operationId' => $operationId]));
    }

    /**
     * Shopping-loan top-up: the loan offers after the code (`POST /wallet/topups/:operationId/loan/offers`).
     *
     * @param array<string,mixed> $request verificationId, code
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function getLoanOffers(string $operationId, array $request): array
    {
        return Envelope::data($this->invoker->call('getLoanTopupOffers', ['operationId' => $operationId], $request));
    }

    /**
     * Shopping-loan top-up: starts the chosen offer (`POST /wallet/topups/:operationId/loan/start`).
     * Errors of the loan steps: {@see WalletLoanTopupErrorCode}.
     *
     * @param array<string,mixed> $request offerId; optional consent (textId ≤ 128, version ≤ 32, acceptedAt:
     *   ISO-8601 with a time zone) — the consent text the customer accepted
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function startLoan(string $operationId, array $request, string $idempotencyKey): array
    {
        return Envelope::data($this->invoker->call('startLoanTopupOffer', ['operationId' => $operationId], $request, $idempotencyKey));
    }
}
