<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet\Portal;

use Generator;
use Lunixi\Sdk\ApiClient;
use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Exception\WalletCustomerCredentialException;
use Lunixi\Sdk\Exception\WalletCustomerSessionBindingException;
use Lunixi\Sdk\Exception\WalletCustomerSessionEndedException;
use Lunixi\Sdk\Exception\WalletCustomerSessionUnavailableException;
use Lunixi\Sdk\Http\Envelope;
use Lunixi\Sdk\LunixiClient;
use Lunixi\Sdk\Wallet\WalletCustomerErrors;
use Lunixi\Sdk\Wallet\WalletPage;
use Lunixi\Sdk\Wallet\WalletRoutes;

/**
 * One customer's own wallet (`/api/portal/v1/wallet/me/*`) through a
 * merchant-vouched session — a backend-for-frontend: the customer never holds
 * the tokens, the integration's server calls on their behalf.
 *
 *   $portal = WalletPortalClient::forCustomer($lunixi, 'wp:site:42', $store, $lock);
 *   $balances = $portal->balances();
 *
 * Every call carries `Authorization: Bearer at_cust_…` AND the merchant key's
 * Ed25519 signature: the session is bound to the key that opened it. The
 * customer is resolved from the session, so no method takes an end-user id;
 * identity, tenant, program, channel and code-destination fields are refused
 * before sending ({@see WalletPortalRoutes::FORBIDDEN_FIELDS}).
 *
 * The access token comes from {@see CustomerSessionKeeper} (refreshed under the
 * customer's lock). A 401 for an expired token is refreshed and the call sent
 * once more (a 401 means nothing was executed); a second 401 ends the session.
 * A refused password or code is never retried.
 *
 * Money moves need a step-up: the wallet password plus a code bound to the
 * operation (`PASSWORD_AND_ACTION_OTP`): {@see startOperationStepUp()} →
 * {@see verifyOperationStepUp()} → pass the `trustedActionToken` to the
 * complete call.
 *
 * Phone verification (for the switch of codes to SMS): {@see startPhoneVerification()}
 * → {@see completePhoneVerification()}.
 *
 * Wallet e-mail change (wallet password + a code to the current address + a
 * code to the new address): {@see startEmailChange()} → {@see verifyCurrentEmailChange()}
 * → {@see completeEmailChange()}; completion ends the session.
 *
 * End-user IP: pass the customer's IP as you see it (`$endUserIp`, a signal
 * only) and every portal call carries it as `X-Lunixi-End-User-Ip`, as
 * {@see \Lunixi\Sdk\Wallet\WalletCustomerSessions} does for sign-in. A client
 * serves one customer's request, so the IP is fixed per client.
 *
 * Errors: {@see WalletCustomerSessionUnavailableException} (no session stored,
 * or a refresh in progress elsewhere), {@see WalletCustomerSessionEndedException}
 * (sign in again), {@see WalletCustomerSessionBindingException},
 * {@see WalletCustomerCredentialException}, and {@see ApiException} for the rest.
 */
final class WalletPortalClient
{
    /** 401 codes of the signature verifier: a merchant set-up problem, not an expired customer token. */
    private const SIGNATURE_CODES = [
        'AUTH_HEADERS_MISSING',
        'INVALID_SIGNATURE',
        'INVALID_DIGEST',
        'DIGEST_MISSING',
        'INVALID_DATE',
        'NONCE_REPLAY',
        'INVALID_KID',
    ];

    private ApiClient $api;
    private CustomerSessionKeeper $keeper;
    private string $customerKey;
    private ?string $endUserIp;

    /**
     * @param string|null $endUserIp The customer's IP as you see it (a signal only),
     *   sent as `X-Lunixi-End-User-Ip` on every call; null or '' sends none.
     * @throws ConfigurationException empty customer key, or an end-user IP that is not an IPv4/IPv6 address
     */
    public function __construct(ApiClient $api, CustomerSessionKeeper $keeper, string $customerKey, ?string $endUserIp = null)
    {
        if (trim($customerKey) === '') {
            throw new ConfigurationException('A customer key is required.');
        }
        if ($endUserIp !== null && $endUserIp !== '' && filter_var($endUserIp, FILTER_VALIDATE_IP) === false) {
            throw new ConfigurationException('endUserIp must be an IPv4 or IPv6 address.');
        }
        $this->api = $api;
        $this->keeper = $keeper;
        $this->customerKey = $customerKey;
        $this->endUserIp = $endUserIp !== '' ? $endUserIp : null;
    }

    /**
     * The portal client of one customer, with the session kept in `$store` and
     * refreshed under `$lock`; `$endUserIp` is the customer's IP (a signal only).
     */
    public static function forCustomer(
        LunixiClient $lunixi,
        string $customerKey,
        CustomerTokenStoreInterface $store,
        CustomerSessionLockInterface $lock,
        ?string $endUserIp = null
    ): self {
        $keeper = new CustomerSessionKeeper($lunixi->wallet()->customerSessions, $store, $lock);

        return new self($lunixi->api(), $keeper, $customerKey, $endUserIp);
    }

    public function keeper(): CustomerSessionKeeper
    {
        return $this->keeper;
    }

    // --- Account and balance --------------------------------------------------------------

    /** @return array<string,mixed> identity, program and wallet provisioning state. */
    public function me(): array
    {
        return $this->data('me');
    }

    /** @return array<string,mixed> balances of every account, minor-unit strings. */
    public function balances(): array
    {
        return $this->data('balances');
    }

    /** @return array<string,mixed> */
    public function wallets(): array
    {
        return $this->data('wallets');
    }

    /** @return array<string,mixed> */
    public function createAccount(string $walletId, string $currency, string $idempotencyKey): array
    {
        return $this->data('createAccount', ['walletId' => $walletId], ['currency' => $currency], $idempotencyKey);
    }

    /** @return array<string,mixed> */
    public function programCapabilities(): array
    {
        return $this->data('programCapabilities');
    }

    /** @return array<string,mixed> */
    public function accountCurrencies(): array
    {
        return $this->data('accountCurrencies');
    }

    /**
     * @param array{operationType?:string, currency?:string} $filters
     * @return array<string,mixed>
     */
    public function limits(array $filters = []): array
    {
        return $this->data('limits', [], null, null, $filters);
    }

    /** @return array<string,mixed> */
    public function kycLevel(): array
    {
        return $this->data('kycLevel');
    }

    // --- Operations and receipts -----------------------------------------------------------

    /** @param array<string,mixed> $filters operationType, createdFrom, createdTo, search, statuses, walletAccountId, status, limit, cursor. */
    public function listOperations(array $filters = []): WalletPage
    {
        return new WalletPage($this->send('listOperations', [], null, null, $filters));
    }

    /**
     * @param array<string,mixed> $filters See {@see listOperations()}.
     * @return Generator<int,array<string,mixed>>
     */
    public function iterateOperations(array $filters = []): Generator
    {
        return WalletPage::paginate(fn (array $page): WalletPage => $this->listOperations($page), $filters);
    }

    /** @return array<string,mixed> */
    public function getOperation(string $operationId): array
    {
        return $this->data('getOperation', ['operationId' => $operationId]);
    }

    /** @return array<string,mixed> */
    public function getOperationReceipt(string $operationId): array
    {
        return $this->data('getOperationReceipt', ['operationId' => $operationId]);
    }

    // --- Card top-up -----------------------------------------------------------------------

    /** @return array<string,mixed> */
    public function fundingCards(): array
    {
        return $this->data('fundingCards');
    }

    /**
     * @param array<string,mixed> $request creditWalletAccountId, amount (minor units), currency; returnUrl,
     *   fundingCardId, buyer, billingAddress, shippingAddress as the gateway takes them.
     * @return array<string,mixed> hosted form / 3-D Secure redirect.
     */
    public function startCardTopup(array $request, string $idempotencyKey): array
    {
        return $this->data('startCardTopup', [], $request, $idempotencyKey);
    }

    /** @return array<string,mixed> */
    public function getTopup(string $operationId): array
    {
        return $this->data('getTopup', ['operationId' => $operationId]);
    }

    // --- Wallet-to-wallet transfer ---------------------------------------------------------

    /**
     * @param array<string,mixed> $request sourceWalletAccountId, amount, currency, destinationWalletNo |
     *   destinationPhone, paymentPurpose.
     * @return array<string,mixed>
     */
    public function quoteW2W(array $request): array
    {
        return $this->data('quoteW2W', [], $request);
    }

    /**
     * @param array<string,mixed> $request The quote fields plus description, feeQuoteToken (from the quote:
     *   holds the fee shown), scheduleVersionId, locale.
     * @return array<string,mixed> operationId, integrityHash, nonce, otpRequired, stepUpRequired …
     */
    public function initiateW2W(array $request, string $idempotencyKey): array
    {
        return $this->data('initiateW2W', [], $request, $idempotencyKey);
    }

    /**
     * @param array<string,mixed> $request integrityHash, nonce; otpCode or trustedActionToken.
     * @return array<string,mixed>
     */
    public function completeW2W(string $operationId, array $request, string $idempotencyKey): array
    {
        return $this->data('completeW2W', ['operationId' => $operationId], $request, $idempotencyKey);
    }

    // --- Step-up (wallet password + operation-bound code) ----------------------------------

    /**
     * Sends a code bound to the operation after checking the wallet password.
     * `$requestKey` (8-100 of `[A-Za-z0-9_-]`) makes a repeated start the same request.
     *
     * @return array<string,mixed> challengeId, destinationMasked, expiresAt …
     * @throws WalletCustomerCredentialException wrong password or locked account.
     */
    public function startOperationStepUp(string $operationId, string $password, string $requestKey, ?string $locale = null): array
    {
        if ($password === '' || strlen($password) > WalletRoutes::CUSTOMER_PASSWORD_MAX) {
            throw new ConfigurationException('password must be 1-' . WalletRoutes::CUSTOMER_PASSWORD_MAX . ' characters.');
        }

        return $this->data(
            'startOperationStepUp',
            ['operationId' => $operationId],
            ['password' => $password, 'locale' => $locale],
            $requestKey
        );
    }

    /**
     * @return array<string,mixed> operationId, trustedActionToken (single-use, short-lived), expiresAt.
     * @throws WalletCustomerCredentialException wrong or expired code.
     */
    public function verifyOperationStepUp(string $operationId, string $challengeId, string $code): array
    {
        if (preg_match('/^[0-9]{6,10}$/D', $code) !== 1) {
            throw new ConfigurationException('code must be 6-10 digits.');
        }

        return $this->data('verifyOperationStepUp', ['operationId' => $operationId], ['challengeId' => $challengeId, 'code' => $code]);
    }

    // --- Phone verification ----------------------------------------------------------------

    /**
     * Sends a code by SMS to the wallet's phone, or answers `phoneVerified: true`
     * (with `phoneVerifiedAt`, no code) when it is already verified.
     * `$requestKey` (optional, 16-64 of `[A-Za-z0-9_-]`) makes a repeated start the same request.
     *
     * @return array<string,mixed> phoneVerified, challengeId, destinationMasked, deliveryChannel (SMS),
     *   expiresAt, codeLength, resendAvailableAt — or phoneVerified, phoneVerifiedAt.
     * @throws \Lunixi\Sdk\Exception\WalletCustomerServiceException 503 `AUTH_OTP_CHANNEL_UNAVAILABLE`
     *   while SMS is off (expected), `AUTH_CUSTOMER_PHONE_VERIFICATION_UNAVAILABLE`.
     * @throws WalletCustomerCredentialException locked account, throttled codes.
     */
    public function startPhoneVerification(?string $locale = null, ?string $requestKey = null): array
    {
        return $this->data('startPhoneVerification', [], ['locale' => $locale], $requestKey);
    }

    /**
     * @return array<string,mixed> phoneVerified (true), phoneVerifiedAt.
     * @throws WalletCustomerCredentialException wrong, expired or used code (`requiresNewChallenge()`).
     * @throws ApiException 409 `AUTH_CUSTOMER_PHONE_VERIFICATION_REJECTED` (the phone changed: start again),
     *   403 `AUTH_CUSTOMER_PHONE_VERIFICATION_BINDING_INVALID` (started from another session or device).
     */
    public function completePhoneVerification(string $challengeId, string $code): array
    {
        if (preg_match('/^[0-9]{4,10}$/D', $code) !== 1) {
            throw new ConfigurationException('code must be 4-10 digits.');
        }

        return $this->data('completePhoneVerification', [], ['challengeId' => $challengeId, 'code' => $code]);
    }

    // --- Wallet e-mail change ----------------------------------------------------------------

    /**
     * Starts changing the wallet's e-mail address (the address codes go to):
     * checks the wallet password and sends a code to the CURRENT address
     * (`phase: CURRENT`). `$requestKey` (16-64 of `[A-Za-z0-9_-]`) makes a
     * repeated start the same request.
     *
     * @return array<string,mixed> changeId, phase, destinationMasked, targetMasked, otpExpiresAt,
     *   otpCodeLength, otpResendAvailableAt, expiresAt.
     * @throws WalletCustomerCredentialException wrong password or locked account.
     */
    public function startEmailChange(string $newEmail, string $password, string $requestKey, ?string $locale = null): array
    {
        if (filter_var($newEmail, FILTER_VALIDATE_EMAIL) === false || strlen($newEmail) > 160) {
            throw new ConfigurationException('newEmail must be an e-mail address of at most 160 characters.');
        }
        if ($password === '' || strlen($password) > WalletRoutes::CUSTOMER_PASSWORD_MAX) {
            throw new ConfigurationException('password must be 1-' . WalletRoutes::CUSTOMER_PASSWORD_MAX . ' characters.');
        }

        return $this->data('startEmailChange', [], ['newEmail' => $newEmail, 'password' => $password, 'locale' => $locale], $requestKey);
    }

    /** @return array<string,mixed> the change request: changeId, phase (CURRENT | NEW | COMPLETED | EXPIRED …), masks. */
    public function getEmailChange(string $changeId): array
    {
        return $this->data('getEmailChange', ['changeId' => $changeId]);
    }

    /** @return array<string,mixed> a new code to the address of the current phase. */
    public function resendEmailChange(string $changeId, ?string $locale = null): array
    {
        return $this->data('resendEmailChange', ['changeId' => $changeId], ['locale' => $locale]);
    }

    /**
     * The code sent to the current address; the answer moves to `phase: NEW`
     * and a code is sent to the new address.
     *
     * @return array<string,mixed>
     * @throws WalletCustomerCredentialException wrong or expired code.
     */
    public function verifyCurrentEmailChange(string $changeId, string $code, ?string $locale = null): array
    {
        self::assertContactCode($code);

        return $this->data('verifyCurrentEmailChange', ['changeId' => $changeId], ['code' => $code, 'locale' => $locale]);
    }

    /**
     * The code sent to the new address. On success (`phase: COMPLETED`,
     * `reauthRequired: true`) the platform ends the customer's sessions: the
     * stored session is forgotten here and the customer signs in again (codes
     * now go to the new address).
     *
     * @return array<string,mixed>
     * @throws WalletCustomerCredentialException wrong or expired code.
     */
    public function completeEmailChange(string $changeId, string $code, ?string $locale = null): array
    {
        self::assertContactCode($code);
        $answer = $this->data('completeEmailChange', ['changeId' => $changeId], ['code' => $code, 'locale' => $locale]);
        if (($answer['reauthRequired'] ?? false) === true) {
            $this->keeper->forget($this->customerKey);
        }

        return $answer;
    }

    private static function assertContactCode(string $code): void
    {
        if (preg_match('/^[0-9]{6,10}$/D', $code) !== 1) {
            throw new ConfigurationException('code must be 6-10 digits.');
        }
    }

    // --- Paying ----------------------------------------------------------------------------

    /** @return array<string,mixed> the one-time code (only in this answer). */
    public function mintPaymentCode(string $currency): array
    {
        return $this->data('mintPaymentCode', [], ['currency' => $currency]);
    }

    /** @return array<string,mixed> */
    public function revokePaymentCode(): array
    {
        return $this->data('revokePaymentCode');
    }

    /**
     * @param array<string,mixed> $request integrityHash, nonce; otpCode or trustedActionToken.
     * @return array<string,mixed>
     */
    public function approvePayment(string $requestId, array $request, string $idempotencyKey): array
    {
        return $this->data('approvePayment', ['requestId' => $requestId], $request, $idempotencyKey);
    }

    /** @return array<string,mixed> */
    public function getPayment(string $paymentId): array
    {
        return $this->data('getPayment', ['paymentId' => $paymentId]);
    }

    /** @return array<string,mixed> */
    public function parseQr(string $payload): array
    {
        return $this->data('parseQr', [], ['payload' => $payload]);
    }

    /**
     * Instant discount quote for a business dynamic QR before paying it (no key): quoteId (null when no
     * campaign applies; 2 minutes, single use), currency, amount, discountTotal, payableAmount, expiresAt,
     * discounts. Pass quoteId to payQr() as priceQuoteId. A static QR is refused.
     *
     * @param array<string,mixed> $request payload, sourceWalletAccountId.
     * @return array<string,mixed>
     */
    public function priceQrPay(array $request): array
    {
        return $this->data('priceQrPay', [], $request);
    }

    /**
     * @param array<string,mixed> $request payload, sourceWalletAccountId; amount (dynamic QR), description, locale,
     *   priceQuoteId (from priceQrPay()).
     * @return array<string,mixed>
     */
    public function payQr(array $request, string $idempotencyKey): array
    {
        return $this->data('payQr', [], $request, $idempotencyKey);
    }

    /**
     * @param array<string,mixed> $request operationId, integrityHash, nonce; otpCode or trustedActionToken.
     * @return array<string,mixed>
     */
    public function completeQrPay(string $qrId, array $request, string $idempotencyKey): array
    {
        return $this->data('completeQrPay', ['qrId' => $qrId], $request, $idempotencyKey);
    }

    // --- Loyalty and cashback --------------------------------------------------------------

    /** @return array<string,mixed> */
    public function cashback(?int $limit = null): array
    {
        return $this->data('cashback', [], null, null, ['limit' => $limit]);
    }

    /** @return array<string,mixed> */
    public function eligibleCashback(): array
    {
        return $this->data('eligibleCashback');
    }

    /** @return array<string,mixed> */
    public function loyaltyPrograms(): array
    {
        return $this->data('loyaltyPrograms');
    }

    /** @return array<string,mixed> */
    public function loyaltyBalance(string $loyaltyProgramId, ?int $lotLimit = null): array
    {
        return $this->data('loyaltyBalance', [], null, null, ['loyaltyProgramId' => $loyaltyProgramId, 'lotLimit' => $lotLimit]);
    }

    /** @return array<string,mixed> */
    public function loyaltyHistory(string $loyaltyProgramId, ?int $limit = null): array
    {
        return $this->data('loyaltyHistory', [], null, null, ['loyaltyProgramId' => $loyaltyProgramId, 'limit' => $limit]);
    }

    /**
     * @param array<string,mixed> $request loyaltyProgramId, walletAccountId, points, idempotencyKey (in the body).
     * @return array<string,mixed>
     */
    public function redeemPoints(array $request): array
    {
        return $this->data('redeemPoints', [], $request);
    }

    /** @return array<string,mixed> */
    public function tier(): array
    {
        return $this->data('tier');
    }

    /** @return array<string,mixed> */
    public function badges(?int $limit = null): array
    {
        return $this->data('badges', [], null, null, ['limit' => $limit]);
    }

    // --- Fees ------------------------------------------------------------------------------

    /**
     * @param array<string,mixed> $request operationType, currency, amount (minor units).
     * @return array<string,mixed> feeAmount, taxTotal, totalCharge, appliedRuleName, feeReason
     *   ({@see \Lunixi\Sdk\Wallet\WalletFeeReason}), feeQuoteToken, allowance {unit, period, limit, remaining},
     *   amountTooLow (TOPUP_CARD only: fee + tax is not less than the amount, so starting that top-up is
     *   refused with 422 WALLET_TOPUP_AMOUNT_TOO_LOW). expenseAmount is no longer returned.
     */
    public function quoteFees(array $request): array
    {
        return $this->data('quoteFees', [], $request);
    }

    // --- Transport -------------------------------------------------------------------------

    /**
     * @param array<string,string>     $pathParams
     * @param array<string,mixed>|null $body
     * @param array<string,mixed>|null $query
     * @return array<string,mixed>
     */
    private function data(string $routeName, array $pathParams = [], ?array $body = null, ?string $idempotencyKey = null, ?array $query = null): array
    {
        return Envelope::data($this->send($routeName, $pathParams, $body, $idempotencyKey, $query));
    }

    /**
     * @param array<string,string>     $pathParams
     * @param array<string,mixed>|null $body
     * @param array<string,mixed>|null $query
     * @return array<string,mixed>
     */
    private function send(string $routeName, array $pathParams, ?array $body, ?string $idempotencyKey, ?array $query): array
    {
        [$method, $path, $payload, $options] = self::prepare($routeName, $pathParams, $body, $idempotencyKey, $query);
        if ($this->endUserIp !== null) {
            $options['endUserIp'] = $this->endUserIp;
        }

        $token = $this->keeper->accessToken($this->customerKey);
        try {
            return $this->api->request($method, $path, $payload, $options + ['bearer' => $token]);
        } catch (ApiException $error) {
            $mapped = $this->settle($error);
            if (!$this->refreshable($mapped)) {
                throw $mapped;
            }
        }

        // The access token was refused before anything ran: refresh once and send again.
        $token = $this->keeper->refreshAfterRejection($this->customerKey, $token);
        try {
            return $this->api->request($method, $path, $payload, $options + ['bearer' => $token]);
        } catch (ApiException $error) {
            $mapped = $this->settle($error);
            if ($this->refreshable($mapped)) {
                $this->keeper->forget($this->customerKey);
                throw WalletCustomerSessionEndedException::from($mapped);
            }
            throw $mapped;
        }
    }

    /** Types the answer; a session this key cannot use is forgotten. */
    private function settle(ApiException $error): ApiException
    {
        $mapped = WalletCustomerErrors::map($error);
        if ($mapped instanceof WalletCustomerSessionBindingException || $mapped instanceof WalletCustomerSessionEndedException) {
            $this->keeper->forget($this->customerKey);
        }

        return $mapped;
    }

    /** A 401 about the customer's access token (not a password, code, binding or signature problem). */
    private function refreshable(ApiException $error): bool
    {
        if ($error->getStatusCode() !== 401) {
            return false;
        }
        if ($error instanceof WalletCustomerCredentialException
            || $error instanceof WalletCustomerSessionBindingException
            || $error instanceof WalletCustomerSessionEndedException) {
            return false;
        }

        return !in_array((string) $error->getErrorCode(), self::SIGNATURE_CODES, true);
    }

    /**
     * Checks the call against its route before anything is sent.
     *
     * @param array<string,string>     $pathParams
     * @param array<string,mixed>|null $body
     * @param array<string,mixed>|null $query
     * @return array{0:string,1:array<string,mixed>|null,2:array{stepUp:bool,retry?:bool,idempotencyKey?:string,query?:array<string,scalar>}}
     * @throws ConfigurationException
     */
    private static function prepare(string $routeName, array $pathParams, ?array $body, ?string $idempotencyKey, ?array $query): array
    {
        $route = WalletPortalRoutes::ROUTES[$routeName] ?? null;
        if ($route === null) {
            throw new ConfigurationException("Unknown wallet portal route '{$routeName}'.");
        }

        $path = WalletPortalRoutes::BASE . (string) preg_replace_callback('/:([A-Za-z]+)/', static function (array $match) use ($pathParams): string {
            $value = $pathParams[$match[1]] ?? null;
            if (!is_string($value) || trim($value) === '') {
                throw new ConfigurationException("'{$match[1]}' is required.");
            }

            return rawurlencode(trim($value));
        }, $route['path']);

        $payload = null;
        if ($body !== null) {
            $payload = array_filter($body, static fn ($value): bool => $value !== null);
            $forbidden = array_values(array_intersect(array_map('strval', array_keys($payload)), WalletPortalRoutes::FORBIDDEN_FIELDS));
            if ($forbidden !== []) {
                throw new ConfigurationException(
                    "{$routeName} does not take " . implode(', ', $forbidden) . ': the portal resolves the customer from the session and the channel from the platform policy.'
                );
            }
            $missing = array_values(array_filter(
                $route['required'] ?? [],
                static fn (string $field): bool => !array_key_exists($field, $payload) || $payload[$field] === ''
            ));
            if ($missing !== []) {
                throw new ConfigurationException("{$routeName} requires " . implode(', ', $missing) . '.');
            }
            foreach (WalletPortalRoutes::AMOUNT_FIELDS as $field) {
                if (array_key_exists($field, $payload)
                    && (!is_string($payload[$field]) || preg_match(WalletRoutes::AMOUNT_PATTERN, $payload[$field]) !== 1)) {
                    throw new ConfigurationException("{$routeName}.{$field} must be minor units as a digit string (e.g. \"12550\").");
                }
            }
            if ($payload === []) {
                $payload = null;
            }
        } elseif (($route['required'] ?? []) !== []) {
            throw new ConfigurationException("{$routeName} requires " . implode(', ', $route['required']) . '.');
        }

        $options = ['stepUp' => true];
        $picked = self::pickQuery($routeName, $route['query'] ?? [], $query ?? []);
        $missingQuery = array_values(array_diff($route['requiredQuery'] ?? [], array_keys($picked)));
        if ($missingQuery !== []) {
            throw new ConfigurationException("{$routeName} requires " . implode(', ', $missingQuery) . '.');
        }
        if ($picked !== []) {
            $options['query'] = $picked;
        }

        $mode = $route['idempotencyKey'];
        if ($mode === false) {
            if ($idempotencyKey !== null) {
                throw new ConfigurationException("{$routeName} does not take an Idempotency-Key.");
            }
        } elseif ($mode === 'phone-verification') {
            if ($idempotencyKey !== null) {
                if (preg_match(WalletPortalRoutes::PHONE_VERIFICATION_KEY_PATTERN, $idempotencyKey) !== 1) {
                    throw new ConfigurationException("{$routeName} takes a request key of 16-64 characters [A-Za-z0-9_-].");
                }
                $options['idempotencyKey'] = $idempotencyKey;
            }
        } else {
            $key = trim((string) $idempotencyKey);
            if ($mode === 'step-up') {
                $valid = preg_match(WalletPortalRoutes::STEP_UP_KEY_PATTERN, $key) === 1;
                $problem = "{$routeName} needs a stable request key of 8-100 characters [A-Za-z0-9_-].";
            } elseif ($mode === 'contact-change') {
                $valid = preg_match(WalletPortalRoutes::CONTACT_CHANGE_KEY_PATTERN, $key) === 1;
                $problem = "{$routeName} needs a stable request key of 16-64 characters [A-Za-z0-9_-].";
            } else {
                $valid = preg_match('/^[^\x00-\x1F\x7F]{1,' . WalletRoutes::IDEMPOTENCY_KEY_MAX . '}$/u', $key) === 1;
                $problem = "A stable Idempotency-Key is required for {$routeName}. Reuse the same key when retrying the same operation.";
            }
            if (!$valid) {
                throw new ConfigurationException($problem);
            }
            $options['idempotencyKey'] = $key;
        }
        if ($route['method'] !== 'GET' && !isset($options['idempotencyKey'])) {
            // A write without a key is never sent twice: a lost answer may have changed state.
            $options['retry'] = false;
        }

        return [$route['method'], $path, $payload, $options];
    }

    /**
     * @param string[]            $allowed
     * @param array<string,mixed> $filters
     * @return array<string,scalar>
     */
    private static function pickQuery(string $routeName, array $allowed, array $filters): array
    {
        $picked = [];
        foreach ($filters as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            if (!in_array((string) $key, $allowed, true)) {
                throw new ConfigurationException("{$routeName} does not accept the filter '{$key}'.");
            }
            if (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            } elseif (!is_scalar($value)) {
                throw new ConfigurationException("{$routeName} filter '{$key}' must be a scalar.");
            }
            $picked[(string) $key] = $value;
        }

        $ordered = [];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $picked)) {
                $ordered[$key] = $picked[$key];
            }
        }

        return $ordered;
    }
}
