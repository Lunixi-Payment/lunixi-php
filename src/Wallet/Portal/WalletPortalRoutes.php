<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet\Portal;

/**
 * The customer's own portal routes (`/api/portal/v1/wallet/me/*`) the SDK
 * calls with a merchant-vouched session ({@see WalletPortalClient}): method,
 * path template, whether the SDK requires an `Idempotency-Key`, the body
 * fields it requires before sending, and the accepted query parameters.
 *
 * The portal resolves the customer from the session: no route takes an end
 * user, identity or tenant id, and none takes a delivery channel or a code
 * destination (the platform's policy and the pinned contact decide). Those
 * fields are refused before sending ({@see FORBIDDEN_FIELDS}). Other body
 * fields are passed to the gateway, which validates them.
 *
 * Source of truth: nest-payment-gateway
 *   apps/api-gateway/src/wallet/portal/wallet-portal-me.controller.ts
 *   apps/api-gateway/src/wallet/portal/wallet-portal-action.controller.ts
 *   apps/api-gateway/src/wallet/portal/wallet-portal-contact.controller.ts
 *   apps/api-gateway/src/wallet/portal/dto/wallet-portal-me.dtos.ts
 */
final class WalletPortalRoutes
{
    public const BASE = '/api/portal/v1/wallet';

    /** Fields the portal takes from the session or the platform policy, never from the integration. */
    public const FORBIDDEN_FIELDS = [
        'endUserId',
        'customerIdentityId',
        'tenantId',
        'programId',
        'otpChannel',
        'otpDestination',
        'channel',
    ];

    /** Body fields that carry a minor-unit amount string. */
    public const AMOUNT_FIELDS = ['amount'];

    /** Step-up request key: 8-100 of `[A-Za-z0-9_-]`. */
    public const STEP_UP_KEY_PATTERN = '/^[A-Za-z0-9_-]{8,100}$/D';

    /** Phone verification request key (optional): 16-64 of `[A-Za-z0-9_-]`. */
    public const PHONE_VERIFICATION_KEY_PATTERN = '/^[A-Za-z0-9_-]{16,64}$/D';

    /** Contact (e-mail) change request key (required): 16-64 of `[A-Za-z0-9_-]`. */
    public const CONTACT_CHANGE_KEY_PATTERN = '/^[A-Za-z0-9_-]{16,64}$/D';

    /**
     * `idempotencyKey`: true = required (1-128 characters), `'step-up'` =
     * required in the step-up format ({@see STEP_UP_KEY_PATTERN}),
     * `'contact-change'` = required in its format ({@see CONTACT_CHANGE_KEY_PATTERN}),
     * `'phone-verification'` = optional, in its format
     * ({@see PHONE_VERIFICATION_KEY_PATTERN}), false = not taken.
     *
     * @var array<string,array{method:string,path:string,idempotencyKey:bool|string,required?:string[],query?:string[],requiredQuery?:string[]}>
     */
    public const ROUTES = [
        // Account and balance
        'me' => ['method' => 'GET', 'path' => '/me', 'idempotencyKey' => false],
        'balances' => ['method' => 'GET', 'path' => '/me/balances', 'idempotencyKey' => false],
        'wallets' => ['method' => 'GET', 'path' => '/me/wallets', 'idempotencyKey' => false],
        'createAccount' => ['method' => 'POST', 'path' => '/me/wallets/:walletId/accounts', 'idempotencyKey' => true, 'required' => ['currency']],
        'programCapabilities' => ['method' => 'GET', 'path' => '/me/program-capabilities', 'idempotencyKey' => false],
        'accountCurrencies' => ['method' => 'GET', 'path' => '/me/account-currencies', 'idempotencyKey' => false],
        'limits' => ['method' => 'GET', 'path' => '/me/limits', 'idempotencyKey' => false, 'query' => ['operationType', 'currency']],
        'kycLevel' => ['method' => 'GET', 'path' => '/me/kyc-level', 'idempotencyKey' => false],

        // Operations and receipts
        'listOperations' => [
            'method' => 'GET', 'path' => '/me/operations', 'idempotencyKey' => false,
            'query' => ['operationType', 'createdFrom', 'createdTo', 'search', 'statuses', 'walletAccountId', 'status', 'limit', 'cursor'],
        ],
        'getOperation' => ['method' => 'GET', 'path' => '/me/operations/:operationId', 'idempotencyKey' => false],
        'getOperationReceipt' => ['method' => 'GET', 'path' => '/me/operations/:operationId/receipt', 'idempotencyKey' => false],

        // Card top-up into the customer's own wallet
        'fundingCards' => ['method' => 'GET', 'path' => '/me/funding-cards', 'idempotencyKey' => false],
        'startCardTopup' => [
            'method' => 'POST', 'path' => '/me/topups/card', 'idempotencyKey' => true,
            'required' => ['creditWalletAccountId', 'amount', 'currency'],
        ],
        'getTopup' => ['method' => 'GET', 'path' => '/me/topups/:operationId', 'idempotencyKey' => false],

        // Wallet-to-wallet transfer
        'quoteW2W' => [
            'method' => 'POST', 'path' => '/me/transfers/w2w/quote', 'idempotencyKey' => false,
            'required' => ['sourceWalletAccountId', 'amount', 'currency'],
        ],
        'initiateW2W' => [
            'method' => 'POST', 'path' => '/me/transfers/w2w', 'idempotencyKey' => true,
            'required' => ['sourceWalletAccountId', 'amount', 'currency'],
        ],
        'completeW2W' => [
            'method' => 'POST', 'path' => '/me/transfers/w2w/:operationId/complete', 'idempotencyKey' => true,
            'required' => ['integrityHash', 'nonce'],
        ],

        // Step-up for a money operation: wallet password + operation-bound code (PASSWORD_AND_ACTION_OTP)
        'startOperationStepUp' => [
            'method' => 'POST', 'path' => '/me/operations/:operationId/step-up', 'idempotencyKey' => 'step-up',
            'required' => ['password'],
        ],
        'verifyOperationStepUp' => [
            'method' => 'POST', 'path' => '/me/operations/:operationId/step-up/verify', 'idempotencyKey' => false,
            'required' => ['challengeId', 'code'],
        ],

        // Phone verification (B-S5): the code always goes by SMS to the wallet's phone.
        // 503 AUTH_OTP_CHANNEL_UNAVAILABLE while SMS is off; it works once the channel is on.
        'startPhoneVerification' => [
            'method' => 'POST', 'path' => '/me/phone-verification/start', 'idempotencyKey' => 'phone-verification',
        ],
        'completePhoneVerification' => [
            'method' => 'POST', 'path' => '/me/phone-verification/complete', 'idempotencyKey' => false,
            'required' => ['challengeId', 'code'],
        ],

        // Wallet e-mail change: wallet password + a code to the current address, then a
        // code to the new address. Completion ends the session (sign in again).
        'startEmailChange' => [
            'method' => 'POST', 'path' => '/auth/email-change', 'idempotencyKey' => 'contact-change',
            'required' => ['newEmail', 'password'],
        ],
        'getEmailChange' => ['method' => 'GET', 'path' => '/auth/email-change/:changeId', 'idempotencyKey' => false],
        'resendEmailChange' => ['method' => 'POST', 'path' => '/auth/email-change/:changeId/resend', 'idempotencyKey' => false],
        'verifyCurrentEmailChange' => [
            'method' => 'POST', 'path' => '/auth/email-change/:changeId/current', 'idempotencyKey' => false,
            'required' => ['code'],
        ],
        'completeEmailChange' => [
            'method' => 'POST', 'path' => '/auth/email-change/:changeId/complete', 'idempotencyKey' => false,
            'required' => ['code'],
        ],

        // Paying
        'mintPaymentCode' => ['method' => 'POST', 'path' => '/me/payment-code', 'idempotencyKey' => false, 'required' => ['currency']],
        'revokePaymentCode' => ['method' => 'DELETE', 'path' => '/me/payment-code', 'idempotencyKey' => false],
        'approvePayment' => [
            'method' => 'POST', 'path' => '/me/payments/:requestId/approve', 'idempotencyKey' => true,
            'required' => ['integrityHash', 'nonce'],
        ],
        'getPayment' => ['method' => 'GET', 'path' => '/me/payments/:paymentId', 'idempotencyKey' => false],
        'parseQr' => ['method' => 'POST', 'path' => '/me/qr/parse', 'idempotencyKey' => false, 'required' => ['payload']],
        // Instant discount quote for a business dynamic QR (static QR refused): quoteId → payQr priceQuoteId.
        'priceQrPay' => [
            'method' => 'POST', 'path' => '/me/qr/pay/price', 'idempotencyKey' => false,
            'required' => ['payload', 'sourceWalletAccountId'],
        ],
        'payQr' => [
            'method' => 'POST', 'path' => '/me/qr/pay', 'idempotencyKey' => true,
            'required' => ['payload', 'sourceWalletAccountId'],
        ],
        'completeQrPay' => [
            'method' => 'POST', 'path' => '/me/qr/pay/:qrId/complete', 'idempotencyKey' => true,
            'required' => ['operationId', 'integrityHash', 'nonce'],
        ],

        // Loyalty and cashback
        'cashback' => ['method' => 'GET', 'path' => '/me/cashback', 'idempotencyKey' => false, 'query' => ['limit']],
        'eligibleCashback' => ['method' => 'GET', 'path' => '/me/cashback/eligible', 'idempotencyKey' => false],
        'loyaltyPrograms' => ['method' => 'GET', 'path' => '/me/loyalty/programs', 'idempotencyKey' => false],
        'loyaltyBalance' => [
            'method' => 'GET', 'path' => '/me/loyalty/balance', 'idempotencyKey' => false,
            'query' => ['loyaltyProgramId', 'lotLimit'], 'requiredQuery' => ['loyaltyProgramId'],
        ],
        'loyaltyHistory' => [
            'method' => 'GET', 'path' => '/me/loyalty/history', 'idempotencyKey' => false,
            'query' => ['loyaltyProgramId', 'limit'], 'requiredQuery' => ['loyaltyProgramId'],
        ],
        'redeemPoints' => [
            'method' => 'POST', 'path' => '/me/loyalty/redeem', 'idempotencyKey' => false,
            'required' => ['loyaltyProgramId', 'walletAccountId', 'points', 'idempotencyKey'],
        ],
        'tier' => ['method' => 'GET', 'path' => '/me/tier', 'idempotencyKey' => false],
        'badges' => ['method' => 'GET', 'path' => '/me/badges', 'idempotencyKey' => false, 'query' => ['limit']],

        // Fees
        'quoteFees' => [
            'method' => 'POST', 'path' => '/fees/quote', 'idempotencyKey' => false,
            'required' => ['operationType', 'currency', 'amount'],
        ],
    ];

    private function __construct()
    {
    }
}
