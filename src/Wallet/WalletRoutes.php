<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

/**
 * Every merchant wallet route the SDK calls (`/api/v1/wallet/*`): the HTTP
 * method, the path template, whether the gateway requires an
 * `Idempotency-Key`, and the body and query fields the gateway DTO accepts.
 *
 * The sub-clients validate against this table before anything is sent: the
 * gateway runs its ValidationPipe with `forbidNonWhitelisted`, so an unknown
 * body key is a 400 there and a ConfigurationException here. The table mirrors
 * `WALLET_ROUTES` of the Node SDK (`node/src/wallet/wallet-values.js`) route for
 * route and field for field.
 *
 * Source of truth: nest-payment-gateway
 *   apps/api-gateway/src/wallet/wallet-api.controller.ts (routes, idempotency)
 *   apps/api-gateway/src/wallet/dto/wallet.dtos.ts       (fields)
 *
 * Route keys: `method`, `path` (`:name` segments are filled from arguments),
 * `idempotencyKey` (the gateway rejects the call without one), and where they
 * apply `required` / `optional` (body fields), `query` (accepted query
 * parameters) and `binary` (a 2xx answer is an image, not the JSON envelope).
 */
final class WalletRoutes
{
    /** Minor units as a decimal string: `"12550"` is 125.50 TRY. Never a float. */
    public const AMOUNT_PATTERN = '/^(0|[1-9][0-9]*)$/D';

    /** The gateway trims the header and accepts 1-128 characters. */
    public const IDEMPOTENCY_KEY_MAX = 128;

    /** Body fields that carry a minor-unit amount string. */
    public const AMOUNT_FIELDS = ['amount'];

    /** Body fields that are JSON objects even when empty (`{}`, never `[]`). */
    public const OBJECT_FIELDS = [
        'metadata', 'customerContact', 'attributes', 'displayMetadata', 'ruleSet', 'calculatorParams',
        'rewardConfig', 'rewardLimits', 'rewardOptions',
    ];

    /** Fields of `customerContact` on `createEndUser` (the address the customer's codes go to). */
    public const CUSTOMER_CONTACT_FIELDS = ['email'];

    /** Reasons `revokeCustomerSession` accepts; `WALLET_DETACHED` is the gateway default. */
    public const CUSTOMER_SESSION_REVOKE_REASONS = ['USER_DELETED', 'WALLET_DETACHED', 'CREDENTIALS_CHANGED'];

    /** `clientInstanceId`: the integration installation (8-128 characters, starts with a letter or digit). */
    public const CLIENT_INSTANCE_ID_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._:-]{7,127}$/D';

    /**
     * `clientLabel`: device name shown to the customer, 2-64 characters, starts
     * with a letter or digit, no `< > { } "`, no line break or control character.
     */
    public const CLIENT_LABEL_PATTERN = '/^[\p{L}\p{N}][^<>{}"\x00-\x1F\x7F]{1,63}$/uD';

    /** `locale`: a language tag such as `tr` or `en-GB`. */
    public const LOCALE_PATTERN = '/^[a-z]{2,3}(-[A-Za-z]{2,4})?$/D';

    /** A customer session code: 4-10 digits. */
    public const CUSTOMER_CODE_PATTERN = '/^[0-9]{4,10}$/D';

    /** Wallet password length the gateway accepts when it is set (`newPassword`). */
    public const CUSTOMER_PASSWORD_MIN = 8;
    public const CUSTOMER_PASSWORD_MAX = 256;

    /**
     * `customerCredential` marks the merchant-vouched customer session routes:
     * their 401 is about the customer's code, password or session, so it is
     * never answered with a merchant re-auth and nothing is sent twice.
     * `requiredQuery` lists query parameters the route cannot be sent without.
     *
     * @var array<string,array{method:string,path:string,idempotencyKey:bool,required?:string[],optional?:string[],query?:string[],requiredQuery?:string[],binary?:bool,customerCredential?:bool}>
     */
    public const ROUTES = [
        'ping' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/ping',
            'idempotencyKey' => false,
        ],

        // Programs
        'listMyPrograms' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/programs/me',
            'idempotencyKey' => false,
        ],
        'setCollectionAnchor' => [
            'method' => 'PUT',
            'path' => '/api/v1/wallet/programs/:programId/collection-anchor',
            'idempotencyKey' => false,
            'optional' => ['collectionEndUserId', 'reason', 'expectedVersion'],
        ],

        // End users
        'createEndUser' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/end-users',
            'idempotencyKey' => true,
            // phone: required for PERSONAL; a BUSINESS end user without it needs externalCustomerId.
            'required' => ['programId', 'accountType'],
            'optional' => ['phone', 'externalCustomerId', 'kycRef', 'kycLevelCache', 'displayName', 'corporateAccountId', 'defaultCurrency', 'customerContact', 'referralCode', 'deviceRef'],
        ],
        // Merchant-vouched customer sessions (`wallet:customer-session:create`).
        // No channel, identity or tenant field: the code goes to the contact
        // pinned at end-user creation, over the platform's channel policy.
        'startCustomerSession' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/customer-sessions',
            'idempotencyKey' => true,
            'required' => ['programId', 'externalCustomerId', 'clientInstanceId', 'clientLabel', 'locale'],
            'optional' => ['password'],
            'customerCredential' => true,
        ],
        'resendCustomerSessionCode' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/customer-sessions/resend',
            'idempotencyKey' => false,
            'required' => ['programId', 'externalCustomerId', 'clientInstanceId', 'challengeId'],
            'optional' => ['locale'],
            'customerCredential' => true,
        ],
        'completeCustomerSession' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/customer-sessions/complete',
            'idempotencyKey' => false,
            'required' => ['programId', 'externalCustomerId', 'clientInstanceId', 'challengeId', 'code'],
            'optional' => ['newPassword', 'locale'],
            'customerCredential' => true,
        ],
        'refreshCustomerSession' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/customer-sessions/refresh',
            'idempotencyKey' => false,
            'required' => ['refreshToken'],
            'customerCredential' => true,
        ],
        'revokeCustomerSession' => [
            'method' => 'DELETE',
            'path' => '/api/v1/wallet/customer-sessions',
            'idempotencyKey' => false,
            'query' => ['programId', 'externalCustomerId', 'clientInstanceId', 'reason'],
            'requiredQuery' => ['programId', 'externalCustomerId', 'clientInstanceId'],
            'customerCredential' => true,
        ],
        'listEndUsers' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/end-users',
            'idempotencyKey' => false,
            'query' => ['programId', 'accountType', 'status', 'corporateAccountId', 'merchantCategoryState', 'limit', 'cursor'],
        ],
        'getEndUserByExternalId' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/end-users/by-external/:externalCustomerId',
            'idempotencyKey' => false,
            'query' => ['programId'],
        ],
        'getEndUser' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/end-users/:endUserId',
            'idempotencyKey' => false,
        ],
        'freezeEndUser' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/end-users/:endUserId/freeze',
            'idempotencyKey' => true,
            'optional' => ['reason'],
        ],
        // Close: every balance zero and nothing pending. Reopen: a CLOSED end user comes back,
        // optionally under a new externalCustomerId (409 WALLET_ENDUSER_EXISTS when another has it).
        'closeEndUser' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/end-users/:endUserId/close',
            'idempotencyKey' => true,
            'optional' => ['reason'],
        ],
        'reopenEndUser' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/end-users/:endUserId/reopen',
            'idempotencyKey' => true,
            'optional' => ['reason', 'externalCustomerId'],
        ],
        'getBalances' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/end-users/:endUserId/balances',
            'idempotencyKey' => false,
        ],
        'getKycLevel' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/end-users/:endUserId/kyc-level',
            'idempotencyKey' => false,
        ],
        'updateKycLevel' => [
            'method' => 'PUT',
            'path' => '/api/v1/wallet/end-users/:endUserId/kyc-level',
            'idempotencyKey' => true,
            'required' => ['kycLevel', 'sourceRef'],
            'optional' => ['externalCustomerId', 'programId', 'reason', 'effectiveAt', 'expectedCurrentLevel'],
        ],
        'getLimits' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/end-users/:endUserId/limits',
            'idempotencyKey' => false,
            'query' => ['operationType', 'currency'],
        ],
        'createWallet' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/end-users/:endUserId/wallets',
            'idempotencyKey' => true,
            'optional' => ['name', 'currencies'],
        ],
        // Funding cards: a card added without a charge (hosted card page, 3-D Secure); buyer and
        // billing address as for a card top-up. Result: wallet.funding_card.added / .failed.
        'startFundingCardSetup' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/end-users/:endUserId/funding-cards/setup',
            'idempotencyKey' => true,
            'required' => ['buyer', 'billingAddress'],
            'optional' => ['returnUrl', 'shippingAddress'],
        ],
        'getFundingCardSetup' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/end-users/:endUserId/funding-cards/setups/:setupId',
            'idempotencyKey' => false,
        ],
        'listFundingCards' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/end-users/:endUserId/funding-cards',
            'idempotencyKey' => false,
        ],
        'deleteFundingCard' => [
            'method' => 'DELETE',
            'path' => '/api/v1/wallet/end-users/:endUserId/funding-cards/:cardId',
            'idempotencyKey' => false,
        ],

        // Wallets and accounts
        'createWalletAccount' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/wallets/:walletId/accounts',
            'idempotencyKey' => true,
            'required' => ['currency'],
        ],
        'lookupWallet' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/wallets/lookup',
            'idempotencyKey' => false,
            'optional' => ['programId', 'phone', 'walletNo'],
        ],

        // Deposits (bank transfer in)
        'listDepositInstructions' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/end-users/:endUserId/deposit-instructions',
            'idempotencyKey' => false,
        ],
        'createDepositInstruction' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/end-users/:endUserId/deposit-instructions',
            'idempotencyKey' => false,
            'required' => ['walletAccountId'],
            'optional' => ['currency'],
        ],
        'simulateInboundCredit' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/bank-integrations/inbound-credits',
            'idempotencyKey' => false,
            'required' => ['programId', 'railId', 'amount', 'currency', 'rawReference'],
            'optional' => ['senderName', 'senderIban', 'creditedIban', 'receiptNumber'],
        ],

        // Corporate accounts
        'createCorporateAccount' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/corporate-accounts',
            'idempotencyKey' => true,
            'required' => ['programId', 'code', 'name', 'ownerEndUserId'],
            'optional' => ['fundingCurrency'],
        ],
        'listCorporateAccounts' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/corporate-accounts',
            'idempotencyKey' => false,
            'query' => ['programId', 'status', 'limit', 'cursor'],
        ],
        'importCorporateEmployees' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/corporate-accounts/:corporateAccountId/employees/import',
            'idempotencyKey' => true,
            'required' => ['rows'],
        ],
        'offboardCorporateEmployees' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/corporate-accounts/:corporateAccountId/employees/offboard',
            'idempotencyKey' => true,
            'required' => ['rows'],
            'optional' => ['reason'],
        ],

        // Fees
        'quoteFees' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/fees/quote',
            'idempotencyKey' => false,
            'required' => ['programId', 'operationType', 'currency', 'amount'],
            // endUserId: fee rules for this customer + a signed `feeQuoteToken` in the
            // answer. rail, recipientType, merchantEndUserId: context of the fee rules.
            // merchantCode (4 digits), spendRegion, cardEntryMode: card spending
            // (operationType CARD_AUTH) only; the gateway refuses them otherwise.
            'optional' => [
                'at', 'endUserId', 'rail', 'recipientType', 'merchantEndUserId',
                'merchantCode', 'spendRegion', 'cardEntryMode',
            ],
        ],

        // Wallet-to-wallet transfers
        'quoteW2W' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/transfers/w2w/quote',
            'idempotencyKey' => false,
            'required' => ['endUserId', 'sourceWalletAccountId', 'amount', 'currency'],
            'optional' => ['destinationWalletNo', 'destinationPhone', 'paymentPurpose'],
        ],
        'initiateW2W' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/transfers/w2w',
            'idempotencyKey' => true,
            'required' => ['endUserId', 'sourceWalletAccountId', 'amount', 'currency'],
            'optional' => ['destinationWalletNo', 'destinationPhone', 'paymentPurpose', 'scheduleVersionId', 'feeQuoteToken', 'otpDestination', 'otpChannel', 'locale'],
        ],
        'completeW2W' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/transfers/w2w/:operationId/complete',
            'idempotencyKey' => true,
            'required' => ['endUserId', 'operationId', 'integrityHash', 'nonce'],
            'optional' => ['otpCode', 'trustedActionToken'],
        ],
        // Sends the code again: merchant-API transfers waiting for the code only; no key.
        'resendW2WOtp' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/transfers/w2w/:operationId/otp/resend',
            'idempotencyKey' => false,
            'required' => ['endUserId'],
            'optional' => ['otpDestination', 'locale'],
        ],
        // Cancels a merchant-API transfer that is not completed (FAILED, WALLET_TRANSFER_CANCELLED); no key.
        'cancelW2W' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/transfers/w2w/:operationId/cancel',
            'idempotencyKey' => false,
            'required' => ['endUserId'],
        ],

        // Transfers to an IBAN
        'quoteW2Iban' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/transfers/w2iban/quote',
            'idempotencyKey' => false,
            'required' => ['endUserId', 'sourceWalletAccountId', 'beneficiaryName', 'iban', 'amount', 'currency'],
            'optional' => ['bankCode', 'paymentPurpose'],
        ],
        'initiateW2Iban' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/transfers/w2iban',
            'idempotencyKey' => true,
            'required' => ['endUserId', 'sourceWalletAccountId', 'beneficiaryName', 'iban', 'amount', 'currency'],
            'optional' => ['bankCode', 'paymentPurpose', 'scheduleVersionId', 'feeQuoteToken', 'otpDestination', 'otpChannel', 'locale'],
        ],
        'completeW2Iban' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/transfers/w2iban/:operationId/complete',
            'idempotencyKey' => true,
            'required' => ['endUserId', 'operationId', 'integrityHash', 'nonce'],
            'optional' => ['otpCode', 'trustedActionToken'],
        ],

        // Withdrawals to the end user's own bank account
        'quoteBankWithdrawal' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/withdrawals/bank/quote',
            'idempotencyKey' => false,
            'required' => ['endUserId', 'sourceWalletAccountId', 'beneficiaryName', 'iban', 'amount', 'currency'],
            'optional' => ['bankCode', 'paymentPurpose'],
        ],
        'initiateBankWithdrawal' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/withdrawals/bank',
            'idempotencyKey' => true,
            'required' => ['endUserId', 'sourceWalletAccountId', 'beneficiaryName', 'iban', 'amount', 'currency'],
            'optional' => ['bankCode', 'paymentPurpose', 'scheduleVersionId', 'feeQuoteToken', 'otpDestination', 'otpChannel', 'locale'],
        ],
        'completeBankWithdrawal' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/withdrawals/bank/:operationId/complete',
            'idempotencyKey' => true,
            'required' => ['endUserId', 'operationId', 'integrityHash', 'nonce'],
            'optional' => ['otpCode', 'trustedActionToken'],
        ],
        'getWithdrawal' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/withdrawals/:operationId',
            'idempotencyKey' => false,
        ],

        // Operations
        'listOperations' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/operations',
            'idempotencyKey' => false,
            'query' => ['endUserId', 'walletAccountId', 'status', 'operationType', 'destinationWalletAccountId', 'participantWalletAccountId', 'createdFrom', 'createdTo', 'orderRefPrefix', 'idempotencyKey', 'limit', 'cursor'],
        ],
        'getOperation' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/operations/:operationId',
            'idempotencyKey' => false,
        ],
        'getOperationReceipt' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/operations/:operationId/receipt',
            'idempotencyKey' => false,
        ],

        // Top-ups
        // The payment provider requires the buyer and billing address (`buyer.ip`: the user's browser IP);
        // a missing field is 400 `payment.order.field_required` with the paths in `details.fields`.
        'startCardTopup' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/topups/card',
            'idempotencyKey' => true,
            'required' => ['creditWalletAccountId', 'amount', 'currency', 'buyer', 'billingAddress'],
            'optional' => ['fundingMerchantId', 'savedCardUserKey', 'savedCardToken', 'savedConsumerToken', 'savedPublicCardStorageToken', 'returnUrl', 'shippingAddress', 'paymentMethods', 'fundingCardId', 'endUserId', 'force3D'],
        ],
        'getTopup' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/topups/:operationId',
            'idempotencyKey' => false,
        ],
        'refundTopup' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/topups/:operationId/refund',
            'idempotencyKey' => false,
            // The gateway DTO marks approverPrincipal optional, but wallet-service
            // refuses the refund without it (400 WALLET_VALIDATION).
            'required' => ['reason', 'requesterPrincipal', 'approverPrincipal'],
        ],
        'agentTopup' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/agent-topups',
            'idempotencyKey' => true,
            'required' => ['agentId', 'creditWalletAccountId', 'amount', 'currency'],
        ],

        // Payments to the merchant (Wallet2Buy, payment code)
        'requestPayment' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/payments/buy',
            'idempotencyKey' => true,
            'required' => ['amount', 'currency', 'paymentPurpose', 'basketItems'],
            'optional' => ['buyerWalletNo', 'buyerPhone', 'orderRef', 'cashierRef', 'otpDestination', 'otpChannel', 'locale', 'orderDescription', 'couponCode', 'pointsToUse', 'priceQuoteId'],
        ],
        // Platform payment (wallet:payment:platform): no cashierRef, no businessAccountId.
        'requestPlatformPayment' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/payments/platform/buy',
            'idempotencyKey' => true,
            'required' => ['amount', 'currency', 'paymentPurpose', 'basketItems', 'businessExternalCustomerId'],
            'optional' => ['buyerWalletNo', 'buyerPhone', 'buyerExternalCustomerId', 'orderRef', 'otpDestination', 'otpChannel', 'locale', 'orderDescription', 'couponCode', 'pointsToUse', 'priceQuoteId'],
        ],
        // Coupon / points preview at payment: reserves nothing; fees and tax are not part of it.
        'quotePaymentDiscount' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/payments/quote',
            'idempotencyKey' => false,
            'required' => ['amount', 'currency'],
            'optional' => ['buyerWalletNo', 'buyerPhone', 'couponCode', 'pointsToUse'],
        ],
        // Instant discount at the till: quoteId (2 minutes, single use) for the payment's priceQuoteId.
        // No businessAccountId (400); a paymentCode is only read, not used up.
        'priceBasket' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/baskets/price',
            'idempotencyKey' => false,
            'required' => ['amount', 'currency', 'basketItems'],
            'optional' => ['buyerWalletNo', 'buyerPhone', 'paymentCode', 'orderDescription'],
        ],
        'approvePayment' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/payments/:operationId/approve',
            'idempotencyKey' => true,
            'required' => ['buyerEndUserId', 'integrityHash', 'nonce'],
            'optional' => ['otpCode', 'trustedActionToken'],
        ],
        'collectByCode' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/collect',
            'idempotencyKey' => true,
            'required' => ['code', 'amount', 'currency', 'basketItems'],
            // No pointsToUse: the customer attaches points to the payment code in the app
            // (400 WALLET_POINTS_NOT_ACCEPTED).
            'optional' => ['orderRef', 'paymentPurpose', 'locale', 'orderDescription', 'couponCode', 'priceQuoteId'],
        ],
        'getPayment' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/payments/:operationId',
            'idempotencyKey' => false,
        ],
        'refundPayment' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/payments/:operationId/refund',
            'idempotencyKey' => true,
            'optional' => ['amount', 'currency', 'orderRef', 'reason', 'items'],
        ],
        'getBusinessCommission' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/business-accounts/:businessAccountId/commission',
            'idempotencyKey' => false,
        ],

        // QR codes
        'createQr' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/qr',
            'idempotencyKey' => true,
            'required' => ['qrType', 'currency'],
            // basketItems (with orderDescription): required on a MERCHANT_DYNAMIC QR, refused on the others.
            'optional' => ['targetEndUserId', 'targetExternalCustomerId', 'programId', 'amount', 'expiresInSeconds', 'metadata', 'basketItems', 'orderDescription'],
        ],
        'listQr' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/qr',
            'idempotencyKey' => false,
            'query' => ['programId', 'qrType', 'status', 'targetEndUserId', 'limit', 'cursor'],
        ],
        'getQr' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/qr/:qrId',
            'idempotencyKey' => false,
        ],
        'getQrImage' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/qr/:qrId/image',
            'idempotencyKey' => false,
            'query' => ['format', 'scale'],
            'binary' => true,
        ],
        'revokeQr' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/qr/:qrId/revoke',
            'idempotencyKey' => false,
        ],
        'parseQr' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/qr/parse',
            'idempotencyKey' => false,
            'required' => ['payload'],
        ],

        // Bulk payouts
        'createBulkPayout' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/bulk-payouts',
            'idempotencyKey' => true,
            'required' => ['programId', 'sourceWalletAccountId', 'currency', 'items'],
            'optional' => ['reason'],
        ],
        'listBulkPayouts' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/bulk-payouts',
            'idempotencyKey' => false,
            'query' => ['programId', 'status', 'limit'],
        ],
        'getBulkPayout' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/bulk-payouts/:batchId',
            'idempotencyKey' => false,
        ],
        'listBulkPayoutItems' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/bulk-payouts/:batchId/items',
            'idempotencyKey' => false,
            'query' => ['status', 'limit'],
        ],
        'submitBulkPayout' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/bulk-payouts/:batchId/submit',
            'idempotencyKey' => false,
        ],
        'approveBulkPayout' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/bulk-payouts/:batchId/approve',
            'idempotencyKey' => false,
            'required' => ['approve'],
            'optional' => ['reason'],
        ],
        'rejectBulkPayout' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/bulk-payouts/:batchId/reject',
            'idempotencyKey' => false,
            'optional' => ['reason'],
        ],
        'processBulkPayout' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/bulk-payouts/:batchId/process',
            'idempotencyKey' => false,
        ],
        'retryFailedBulkPayout' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/bulk-payouts/:batchId/retry-failed',
            'idempotencyKey' => false,
        ],
        // Event rewards (reads and event reports).
        'listRewardEventTypes' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/reward-event-types',
            'idempotencyKey' => false,
            'query' => ['programId', 'status'],
        ],
        'submitRewardEvent' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/reward-events',
            'idempotencyKey' => false,
            'required' => ['programId', 'eventTypeCode', 'eventId', 'endUserId', 'occurredAt'],
            'optional' => ['attributes', 'triggeringOperationId', 'deviceRef', 'attestation'],
        ],
        'dryRunRewardEvent' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/reward-events/dry-run',
            'idempotencyKey' => false,
            'required' => ['programId', 'eventTypeCode', 'eventId', 'endUserId', 'occurredAt'],
            'optional' => ['attributes', 'triggeringOperationId', 'deviceRef', 'attestation'],
        ],
        'attestRewardEvent' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/reward-events/:rewardEventId/attestation',
            'idempotencyKey' => false,
            'required' => ['attestation'],
        ],
        'listRewardEvents' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/reward-events',
            'idempotencyKey' => false,
            'query' => ['programId', 'endUserId', 'status', 'eventTypeCode', 'limit'],
        ],
        'getRewardEvent' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/reward-events/:rewardEventId',
            'idempotencyKey' => false,
        ],
        'cancelRewardEvent' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/reward-events/:rewardEventId/cancel',
            'idempotencyKey' => false,
            'optional' => ['reason'],
        ],
        'listRewardAwards' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/reward-awards',
            'idempotencyKey' => false,
            'query' => ['campaignId', 'status', 'endUserId', 'beneficiaryRole', 'limit'],
        ],
        'listRewardGrants' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/reward-grants',
            'idempotencyKey' => false,
            'query' => ['campaignId', 'endUserId', 'status', 'sourceKind', 'limit'],
        ],
        'exportRewardGrants' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/reward-grants/export',
            'idempotencyKey' => false,
            'query' => ['from', 'to', 'campaignId', 'limit', 'cursor'],
        ],
        'getEarnOpportunities' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/end-users/:endUserId/earn-opportunities',
            'idempotencyKey' => false,
            'query' => ['programId', 'language', 'merchantId'],
            'requiredQuery' => ['programId'],
        ],
        // The end user's reward movements, newest first, cursor paged; kinds comma-separated.
        'listEndUserRewardHistory' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/end-users/:endUserId/reward-history',
            'idempotencyKey' => false,
            'query' => ['language', 'limit', 'cursor', 'kinds'],
        ],
        // Promo credit, granted from a campaign budget.
        'grantPromoCredit' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/promo-credits',
            'idempotencyKey' => true,
            'required' => ['programId', 'campaignId', 'endUserId', 'amountMinor', 'reasonCode', 'externalRef'],
            'optional' => ['reasonText'],
        ],
        'listPromoCredits' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/promo-credits',
            'idempotencyKey' => false,
            'query' => ['campaignId', 'endUserId', 'status', 'limit'],
        ],
        'reversePromoCredit' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/promo-credits/:promoCreditId/reverse',
            'idempotencyKey' => false,
            'optional' => ['reason'],
        ],
        // Referrals (invite and earn).
        'exportRewardLedger' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/reward-ledger/export',
            'idempotencyKey' => false,
            'query' => ['from', 'to', 'campaignId', 'endUserId', 'types', 'limit', 'cursor'],
        ],
        'listSegments' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/segments',
            'idempotencyKey' => false,
            'query' => ['programId'],
        ],
        'listSegmentMembers' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/segments/:segmentId/members',
            'idempotencyKey' => false,
            'query' => ['limit', 'cursor'],
        ],
        'addSegmentMembers' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/segments/:segmentId/members',
            'idempotencyKey' => true,
            'required' => ['endUserIds', 'reason'],
        ],
        'removeSegmentMembers' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/segments/:segmentId/members/remove',
            'idempotencyKey' => true,
            'required' => ['endUserIds', 'reason'],
        ],
        'getLoyaltySummary' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/end-users/:endUserId/loyalty',
            'idempotencyKey' => false,
            'query' => ['loyaltyProgramId', 'expiringWithinDays'],
        ],
        'listLoyaltyLedger' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/end-users/:endUserId/loyalty/ledger',
            'idempotencyKey' => false,
            'query' => ['loyaltyProgramId', 'limit', 'cursor'],
        ],
        'redeemLoyaltyPoints' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/end-users/:endUserId/loyalty/redeem',
            'idempotencyKey' => true,
            'required' => ['loyaltyProgramId', 'walletAccountId', 'points'],
        ],
        'getOrCreateReferralCode' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/end-users/:endUserId/referral-code',
            'idempotencyKey' => false,
        ],
        'setCustomReferralCode' => [
            'method' => 'PUT',
            'path' => '/api/v1/wallet/end-users/:endUserId/referral-code',
            'idempotencyKey' => false,
            'required' => ['referralCode'],
            'optional' => ['campaignId'],
        ],
        'getEndUserReferral' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/end-users/:endUserId/referral',
            'idempotencyKey' => false,
            'query' => ['language'],
        ],
        'createReferralInvite' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/end-users/:endUserId/referral-invites',
            'idempotencyKey' => false,
            'required' => ['phone'],
            // sendSms: true — Lunixi sends the invite SMS with the business's SMS provider.
            'optional' => ['sendSms', 'language'],
        ],
        'listReferralInvites' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/end-users/:endUserId/referral-invites',
            'idempotencyKey' => false,
            'query' => ['limit'],
        ],
        'validateReferralCode' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/referral-codes/:code',
            'idempotencyKey' => false,
            'query' => ['programId', 'language'],
            'requiredQuery' => ['programId'],
        ],
        'attachReferral' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/referrals/attach',
            'idempotencyKey' => false,
            'required' => ['refereeEndUserId'],
            'optional' => ['referralCode', 'referrerEndUserId', 'deviceRef'],
        ],
        'getReferralFunnel' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/referrals/funnel',
            'idempotencyKey' => false,
            'query' => ['programId', 'campaignId', 'from', 'to'],
        ],
        'listTopReferrers' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/referrals/top-referrers',
            'idempotencyKey' => false,
            'query' => ['programId', 'campaignId', 'from', 'to', 'limit'],
            'requiredQuery' => ['programId'],
        ],
        'listReferrals' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/referrals',
            'idempotencyKey' => false,
            'query' => ['programId', 'campaignId', 'status', 'reason', 'referrerEndUserId', 'refereeEndUserId', 'from', 'to', 'cursor', 'limit'],
        ],
        'getReferral' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/referrals/:referralId',
            'idempotencyKey' => false,
        ],
        // Coupons.
        'redeemCoupon' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/coupons/redeem',
            'idempotencyKey' => true,
            'required' => ['programId', 'endUserId'],
            'optional' => ['couponCode', 'qrPayload', 'channel', 'requestRef'],
        ],
        // "Get code" (wallet:reward:event): the same requestRef returns the same code.
        'claimCouponCode' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/campaigns/:campaignId/claim-code',
            'idempotencyKey' => false,
            'required' => ['programId', 'endUserId'],
            'optional' => ['requestRef', 'language'],
        ],
        'listEndUserCoupons' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/end-users/:endUserId/coupons',
            'idempotencyKey' => false,
            'query' => ['programId', 'language'],
            'requiredQuery' => ['programId'],
        ],
        'createCouponCode' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/campaigns/:campaignId/coupon-codes',
            'idempotencyKey' => false,
            'required' => ['code'],
            'optional' => ['maxRedemptions', 'validFrom', 'validUntil'],
        ],
        'generateCouponCodes' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/campaigns/:campaignId/coupon-codes/generate',
            'idempotencyKey' => true,
            'required' => ['count'],
            'optional' => ['length', 'prefix', 'validFrom', 'validUntil'],
        ],
        'listCouponCodes' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/campaigns/:campaignId/coupon-codes',
            'idempotencyKey' => false,
            'query' => ['status', 'batchId', 'beforeId', 'limit'],
        ],
        'setCouponCodeStatus' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/coupon-codes/:couponCodeId/status',
            'idempotencyKey' => false,
            'required' => ['status'],
        ],
        'getCouponCodeQr' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/coupon-codes/:couponCodeId/qr',
            'idempotencyKey' => false,
        ],
        'listCouponRedemptions' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/coupon-redemptions',
            'idempotencyKey' => false,
            'query' => ['campaignId', 'endUserId', 'status', 'limit', 'channel'],
        ],
        // Partner codes: the partner's key (wallet:coupon:partner) sees only that partner's codes.
        'verifyPartnerCoupon' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/coupons/partner/verify',
            'idempotencyKey' => false,
            'required' => ['programId', 'couponCode'],
        ],
        'redeemPartnerCoupon' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/coupons/partner/redeem',
            'idempotencyKey' => true,
            'required' => ['programId', 'couponCode'],
            'optional' => ['partnerReference'],
        ],
        // Quests.
        'listEndUserQuests' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/end-users/:endUserId/quests',
            'idempotencyKey' => false,
            'query' => ['programId', 'language'],
            'requiredQuery' => ['programId'],
        ],
        'listQuestProgress' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/quest-progress',
            'idempotencyKey' => false,
            'query' => ['campaignId', 'endUserId', 'status', 'limit'],
        ],
        // Leaderboards.
        'getLeaderboard' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/leaderboards/:campaignId',
            'idempotencyKey' => false,
            'query' => ['periodId', 'endUserId'],
        ],
        'listLeaderboardPeriods' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/campaigns/:campaignId/leaderboard-periods',
            'idempotencyKey' => false,
            'query' => ['limit'],
        ],
        'listLeaderboardStandings' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/leaderboard-periods/:periodId/standings',
            'idempotencyKey' => false,
            'query' => ['afterRank', 'limit'],
        ],
        // Campaigns through the API (`wallet:campaign:api`). Approval stays in the panel (four
        // eyes); a business-funded budget is confirmed with the business's one-time code.
        'listCampaignTemplates' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/campaign-templates',
            'idempotencyKey' => false,
        ],
        'createCampaignFromTemplate' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/campaign-templates/campaigns',
            'idempotencyKey' => false,
            'required' => ['templateKey', 'programId', 'name', 'asset', 'rewardQuantity'],
            'optional' => ['eventTypeCode', 'minAmountMinor', 'rewardType', 'rewardOptions', 'payerType', 'payerAccountRef', 'totalBudgetMinor', 'startsAt', 'endsAt', 'displayMetadata', 'refereeRewardQuantity', 'bonusQuantity', 'tierEveryN', 'basketMatch', 'rewardBasketMatch'],
        ],
        'listCampaigns' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/campaigns',
            'idempotencyKey' => false,
            'query' => ['programId', 'kind', 'merchantId'],
        ],
        'createCampaign' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/campaigns',
            'idempotencyKey' => false,
            'required' => ['programId', 'name', 'asset'],
            'optional' => ['payerType', 'payerAccountRef', 'accrualTiming', 'accrualDelayDays', 'startsAt', 'endsAt', 'stackable', 'priority', 'exclusiveGroup', 'perOperationCapMinor', 'minTransactionAmountMinor', 'totalBudgetMinor', 'perUserCapMinor', 'displayMetadata', 'ruleSet', 'calculatorType', 'calculatorParams', 'kind', 'rewardForm', 'rewardTransferable', 'rewardExpiryDays', 'rewardConfig', 'rewardLimits', 'reviewTimeoutHours', 'reviewTimeoutAction', 'budgetAlertPercent', 'paidRewardOnReversal', 'rewardType', 'rewardOptions', 'variants', 'ownerMerchantId', 'rewardSpendScope', 'applyMode', 'redemptionChannel', 'partnerName'],
        ],
        'getCampaign' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/campaigns/:campaignId',
            'idempotencyKey' => false,
        ],
        'copyCampaign' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/campaigns/:campaignId/copy',
            'idempotencyKey' => false,
            'optional' => ['name', 'startsAt', 'endsAt'],
        ],
        'createCampaignVersion' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/campaigns/:campaignId/versions',
            'idempotencyKey' => false,
            'optional' => ['ruleSet', 'calculatorType', 'calculatorParams', 'rewardConfig', 'rewardSpendScope', 'applyMode'],
        ],
        'updateCampaignVersion' => [
            'method' => 'PATCH',
            'path' => '/api/v1/wallet/campaign-versions/:versionId',
            'idempotencyKey' => false,
            'optional' => ['ruleSet', 'calculatorType', 'calculatorParams', 'rewardConfig', 'rewardSpendScope', 'applyMode'],
        ],
        'submitCampaignVersion' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/campaign-versions/:versionId/submit',
            'idempotencyKey' => false,
        ],
        'setCampaignStatus' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/campaigns/:campaignId/status',
            'idempotencyKey' => false,
            'required' => ['targetStatus'],
        ],
        // Resumes a paused campaign on its approved version (not a new go-live).
        'resumeCampaign' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/campaigns/:campaignId/resume',
            'idempotencyKey' => false,
        ],
        'updateCampaignDisplay' => [
            'method' => 'PUT',
            'path' => '/api/v1/wallet/campaigns/:campaignId/display',
            'idempotencyKey' => false,
            'required' => ['displayMetadata'],
        ],
        'updateCampaignEngagementSettings' => [
            'method' => 'PUT',
            'path' => '/api/v1/wallet/campaigns/:campaignId/engagement-settings',
            'idempotencyKey' => false,
            'optional' => ['rewardType', 'rewardOptions', 'variants'],
        ],
        // Payment-time use of a coupon campaign's coupons (also on a live campaign).
        'updateCampaignCouponPaymentSettings' => [
            'method' => 'PUT',
            'path' => '/api/v1/wallet/campaigns/:campaignId/coupon-payment',
            'idempotencyKey' => false,
            'required' => ['usableAtPayment'],
            'optional' => ['minPaymentAmountMinor'],
        ],
        'requestSponsorActivation' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/campaign-versions/:versionId/sponsor-activation',
            'idempotencyKey' => false,
        ],
        'resendSponsorCode' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/sponsor-requests/:requestId/resend',
            'idempotencyKey' => false,
        ],
        'confirmSponsorCode' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/sponsor-requests/:requestId/confirm',
            'idempotencyKey' => false,
            'required' => ['code'],
        ],
        'cancelSponsorRequest' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/sponsor-requests/:requestId/cancel',
            'idempotencyKey' => false,
        ],
        'getSponsorBudget' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/campaigns/:campaignId/sponsor-budget',
            'idempotencyKey' => false,
        ],
        'increaseSponsorBudget' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/campaigns/:campaignId/sponsor-budget/increase',
            'idempotencyKey' => false,
            'required' => ['newTotalBudgetMinor'],
        ],
        'decreaseSponsorBudget' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/campaigns/:campaignId/sponsor-budget/decrease',
            'idempotencyKey' => false,
            'required' => ['newTotalBudgetMinor'],
        ],
        'getCampaignEngagementReport' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/campaigns/:campaignId/engagement-report',
            'idempotencyKey' => false,
            'query' => ['from', 'to'],
        ],
        // Budget change of a live campaign you fund yourself (not business-funded); another person
        // approves it in the panel.
        'requestCampaignBudgetChange' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/campaigns/:campaignId/budget-changes',
            'idempotencyKey' => false,
            'required' => ['newBudgetMinor', 'reason'],
        ],
        'listCampaignBudgetChanges' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/campaigns/:campaignId/budget-changes',
            'idempotencyKey' => false,
            'query' => ['status', 'limit'],
        ],
        // Campaign announcement: sent once when the campaign first goes live; changeable only before that.
        'getCampaignAnnouncement' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/campaigns/:campaignId/announcement',
            'idempotencyKey' => false,
        ],
        'setCampaignAnnouncement' => [
            'method' => 'PUT',
            'path' => '/api/v1/wallet/campaigns/:campaignId/announcement',
            'idempotencyKey' => false,
            'required' => ['channels', 'audience', 'title', 'body'],
            'optional' => ['segmentId', 'sendAt'],
        ],
        'removeCampaignAnnouncement' => [
            'method' => 'DELETE',
            'path' => '/api/v1/wallet/campaigns/:campaignId/announcement',
            'idempotencyKey' => false,
        ],
        'previewCampaignAnnouncement' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/campaigns/:campaignId/announcement/preview',
            'idempotencyKey' => false,
            'required' => ['channels', 'audience', 'title', 'body'],
            'optional' => ['segmentId', 'sendAt'],
        ],
        // Top-up by open banking / request-to-pay / shopping loan (`method`); the loan steps
        // follow the operation the method top-up returned.
        'getProgramTopupMethods' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/programs/:programId/topup-methods',
            'idempotencyKey' => false,
        ],
        'listMethodTopupBanks' => [
            'method' => 'GET',
            'path' => '/api/v1/wallet/topups/method/banks',
            'idempotencyKey' => false,
            'query' => ['programId', 'method'],
            'requiredQuery' => ['programId', 'method'],
        ],
        'startMethodTopup' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/topups/method',
            'idempotencyKey' => true,
            'required' => ['method', 'creditWalletAccountId', 'amount', 'currency'],
            'optional' => ['returnUrl', 'bankCode', 'iban', 'accountHolderName', 'buyer', 'billingAddress', 'shippingAddress'],
        ],
        'startLoanTopupVerification' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/topups/:operationId/loan/verification',
            'idempotencyKey' => false,
            'required' => ['identityNumber', 'birthDate', 'phone'],
        ],
        'resendLoanTopupVerification' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/topups/:operationId/loan/verification/resend',
            'idempotencyKey' => false,
        ],
        'getLoanTopupOffers' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/topups/:operationId/loan/offers',
            'idempotencyKey' => false,
            'required' => ['verificationId', 'code'],
        ],
        'startLoanTopupOffer' => [
            'method' => 'POST',
            'path' => '/api/v1/wallet/topups/:operationId/loan/start',
            'idempotencyKey' => true,
            'required' => ['offerId'],
            'optional' => ['consent'],
        ],
    ];

    /** Fields of the nested rows/items the gateway validates element by element. */
    public const NESTED_FIELDS = [
        'importCorporateEmployees' => ['required' => ['phone'], 'optional' => ['displayName', 'externalCustomerId', 'kycRef']],
        'offboardCorporateEmployees' => ['required' => [], 'optional' => ['endUserId', 'externalCustomerId']],
        'createBulkPayout' => ['required' => ['targetType', 'targetRef', 'amount'], 'optional' => ['beneficiaryName']],
    ];

    /** The body field that holds the nested list of each route in NESTED_FIELDS. */
    public const NESTED_LIST_FIELDS = [
        'importCorporateEmployees' => 'rows',
        'offboardCorporateEmployees' => 'rows',
        'createBulkPayout' => 'items',
    ];

    private function __construct()
    {
    }
}
