<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Exception\WalletCustomerCredentialException;
use Lunixi\Sdk\Exception\WalletCustomerSessionBindingException;
use Lunixi\Sdk\Exception\WalletCustomerSessionEndedException;
use Lunixi\Sdk\Exception\WalletCustomerSessionNotIssuedException;
use Lunixi\Sdk\Http\Envelope;

/**
 * Merchant-vouched customer sessions (`$lunixi->wallet()->customerSessions`),
 * `/api/v1/wallet/customer-sessions`. Needs the key permissions
 * `wallet:customer-session:create` and `wallet:enduser:read` (otherwise 403
 * `auth.permission.forbidden`, with `required` / `missing` in the body) and
 * the `WALLET_SERVICE` product.
 *
 * The merchant signs; the customer proves themselves with a one-time code sent
 * to the contact pinned when their end user was created with `customerContact`
 * ({@see WalletEndUsers::create()}). The merchant never picks the channel or
 * the address: the platform's notification policy decides (`deliveryChannel`
 * in the answer is information only), so no call here takes a channel.
 *
 *   $start = $sessions->start([...target, 'clientLabel' => 'Store: example.com', 'locale' => 'tr'], $key);
 *   // show $start['destinationMasked'], ask for the code (and a wallet password
 *   // when $start['passwordSetupRequired'] is true)
 *   $issued = $sessions->complete([...target, 'challengeId' => $start['challengeId'], 'code' => '123456', 'newPassword' => '…']);
 *   $store->save($customerKey, CustomerSessionTokens::fromIssued($issued));
 *
 * A target is `programId`, `externalCustomerId` (the end user's) and
 * `clientInstanceId` (your installation, stable; 8-128 of `[A-Za-z0-9._:-]`).
 * Identity, tenant and channel fields are refused before sending.
 *
 * The tokens are bound to the signing key: every portal call needs the bearer
 * token AND the same key's signature ({@see Portal\WalletPortalClient}). The
 * refresh token is single-use: refresh under a per-customer lock
 * ({@see Portal\CustomerSessionKeeper}); a reused one ends the session.
 *
 * Nothing on these routes is sent twice: a retry would burn another code
 * attempt or replay a one-time refresh token. Errors come as typed
 * exceptions (all {@see ApiException}s): {@see WalletCustomerCredentialException},
 * {@see WalletCustomerSessionNotIssuedException},
 * {@see WalletCustomerSessionBindingException},
 * {@see WalletCustomerSessionEndedException},
 * {@see \Lunixi\Sdk\Exception\WalletCustomerServiceException} (500/502/503),
 * {@see \Lunixi\Sdk\Exception\WalletCustomerRevokeIncompleteException}.
 * Rate limits are 429 `RATE_LIMIT_EXCEEDED` (with Retry-After) or
 * `AUTH_MERCHANT_SESSION_RATE_LIMITED` (without).
 */
final class WalletCustomerSessions
{
    private WalletInvoker $invoker;

    public function __construct(WalletInvoker $invoker)
    {
        $this->invoker = $invoker;
    }

    /**
     * Sends a code to the customer's pinned contact.
     *
     * @param array<string,mixed> $request programId, externalCustomerId, clientInstanceId, clientLabel,
     *   locale; `password` (the wallet password) required for an ACTIVE customer (also one linked to an
     *   existing verified identity, enrollment `LINKED_EXISTING`) and refused (400) while PENDING_ACTIVATION.
     * @param string|null $endUserIp The customer's IP as you see it (a signal only).
     * @return array<string,mixed> challengeId, destinationMasked, deliveryChannel, expiresAt, codeLength,
     *   resendAvailableAt (or null), passwordSetupRequired, otpPurpose.
     * @throws ConfigurationException
     * @throws ApiException 409 `WALLET_CUSTOMER_NOT_ENROLLED`, 429 `RATE_LIMIT_EXCEEDED` (Retry-After) /
     *   `AUTH_MERCHANT_SESSION_RATE_LIMITED`, {@see WalletCustomerCredentialException} for a wrong
     *   password, a locked or inactive account, an expired password.
     * @throws \Lunixi\Sdk\Exception\WalletCustomerServiceException e.g. 503 `WALLET_STORE_NAME_UNAVAILABLE`.
     */
    public function start(array $request, string $idempotencyKey, ?string $endUserIp = null): array
    {
        self::checkTarget($request);
        self::checkPattern($request, 'clientLabel', WalletRoutes::CLIENT_LABEL_PATTERN, '2-64 characters starting with a letter or digit, without < > { } " or line breaks');
        self::checkPattern($request, 'locale', WalletRoutes::LOCALE_PATTERN, 'a language tag such as tr or en-GB');
        if (isset($request['password']) && (!is_string($request['password']) || $request['password'] === '' || strlen($request['password']) > WalletRoutes::CUSTOMER_PASSWORD_MAX)) {
            throw new ConfigurationException('password must be 1-' . WalletRoutes::CUSTOMER_PASSWORD_MAX . ' characters.');
        }

        return $this->send('startCustomerSession', $request, $idempotencyKey, $endUserIp);
    }

    /**
     * Sends the code of a started challenge again. The answer is the same shape
     * as {@see start()}; respect `resendAvailableAt`.
     *
     * @param array<string,mixed> $request programId, externalCustomerId, clientInstanceId, challengeId; optional locale.
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException 429 `AUTH_OTP_RESEND_THROTTLED` / `RATE_LIMIT_EXCEEDED`.
     */
    public function resend(array $request, ?string $endUserIp = null): array
    {
        self::checkTarget($request);
        self::checkChallenge($request);
        if (isset($request['locale'])) {
            self::checkPattern($request, 'locale', WalletRoutes::LOCALE_PATTERN, 'a language tag such as tr or en-GB');
        }

        return $this->send('resendCustomerSessionCode', $request, null, $endUserIp);
    }

    /**
     * Completes the challenge with the customer's code and returns the session.
     * On first activation (`passwordSetupRequired` in the start answer) send the
     * wallet password the customer chose as `newPassword`; never on a sign-in.
     *
     * @param array<string,mixed> $request programId, externalCustomerId, clientInstanceId, challengeId,
     *   code (4-10 digits); optional newPassword (8-256), locale.
     * @return array<string,mixed> authenticated, tokenType, accessToken, refreshToken, sessionId, expiresIn,
     *   refreshExpiresAt (epoch seconds), activated, customer {status, phoneVerified, emailVerified}.
     *   Persist it with {@see Portal\CustomerSessionTokens::fromIssued()}.
     * @throws ConfigurationException
     * @throws WalletCustomerSessionNotIssuedException the code was used but no session was opened: start again.
     * @throws WalletCustomerCredentialException wrong/expired code, a password policy refusal
     *   (`isPasswordPolicy()`: the code is not used up, send it again with another password), locked account.
     * @throws ApiException
     */
    public function complete(array $request, ?string $endUserIp = null): array
    {
        self::checkTarget($request);
        self::checkChallenge($request);
        self::checkPattern($request, 'code', WalletRoutes::CUSTOMER_CODE_PATTERN, '4-10 digits');
        if (isset($request['newPassword'])) {
            $password = $request['newPassword'];
            $length = is_string($password) ? strlen($password) : 0;
            if ($length < WalletRoutes::CUSTOMER_PASSWORD_MIN || $length > WalletRoutes::CUSTOMER_PASSWORD_MAX) {
                throw new ConfigurationException(sprintf(
                    'newPassword must be %d-%d characters.',
                    WalletRoutes::CUSTOMER_PASSWORD_MIN,
                    WalletRoutes::CUSTOMER_PASSWORD_MAX
                ));
            }
        }
        if (isset($request['locale'])) {
            self::checkPattern($request, 'locale', WalletRoutes::LOCALE_PATTERN, 'a language tag such as tr or en-GB');
        }

        return $this->send('completeCustomerSession', $request, null, $endUserIp);
    }

    /**
     * Rotates a session. The refresh token is single-use: call this under a
     * per-customer lock (or use {@see Portal\CustomerSessionKeeper}) and store
     * the new pair before releasing it.
     *
     * @return array<string,mixed> tokenType, accessToken, refreshToken, sessionId, expiresIn, refreshExpiresAt.
     * @throws ConfigurationException
     * @throws WalletCustomerSessionEndedException the refresh token was reused (`AUTH_REFRESH_REUSED`),
     *   invalid (`AUTH_REFRESH_INVALID`), expired or revoked (`AUTH_SESSION_EXPIRED`).
     * @throws WalletCustomerSessionBindingException signed with another key than the one that opened it.
     * @throws ApiException 409 `AUTH_REFRESH_IN_PROGRESS` when another refresh of the session is running.
     */
    public function refresh(string $refreshToken): array
    {
        $token = trim($refreshToken);
        if (preg_match('/^at_custr_[^\s]{1,191}$/D', $token) !== 1) {
            throw new ConfigurationException('refreshToken is not a customer refresh token (at_custr_…).');
        }

        try {
            return Envelope::data($this->invoker->call('refreshCustomerSession', [], ['refreshToken' => $token]));
        } catch (ApiException $error) {
            $mapped = WalletCustomerErrors::map($error);
            if ($mapped instanceof WalletCustomerSessionBindingException) {
                throw $mapped;
            }
            // Any other refusal of a refresh token means this session cannot be continued.
            if ($error->getStatusCode() === 401) {
                throw WalletCustomerSessionEndedException::from($error);
            }
            throw $mapped;
        }
    }

    /**
     * Revokes this installation's access to the customer's wallet (the
     * installation's device and every session on it). The wallet link is kept.
     * Use it when the customer is deleted, detaches the wallet, or changes their
     * e-mail or password on your side — not on logout.
     *
     * @param array<string,mixed> $target programId, externalCustomerId, clientInstanceId.
     * @param string $reason One of {@see WalletRoutes::CUSTOMER_SESSION_REVOKE_REASONS}.
     * Only this installation's device is revoked: the customer's own portal
     * session and other installations are not. Idempotent (an already revoked
     * device answers 200); the next sign-in verifies the device again.
     *
     * @return array<string,mixed> `{ revoked: true }`
     * @throws ConfigurationException
     * @throws \Lunixi\Sdk\Exception\WalletCustomerRevokeIncompleteException 503: send the same revoke again.
     * @throws ApiException
     */
    public function revoke(array $target, string $reason = 'WALLET_DETACHED'): array
    {
        self::checkTarget($target);
        if (!in_array($reason, WalletRoutes::CUSTOMER_SESSION_REVOKE_REASONS, true)) {
            throw new ConfigurationException(
                'reason must be one of ' . implode(', ', WalletRoutes::CUSTOMER_SESSION_REVOKE_REASONS) . '.'
            );
        }
        $unknown = array_diff(array_keys($target), ['programId', 'externalCustomerId', 'clientInstanceId']);
        if ($unknown !== []) {
            throw new ConfigurationException('revokeCustomerSession does not accept ' . implode(', ', $unknown) . '.');
        }

        try {
            return Envelope::data($this->invoker->call('revokeCustomerSession', [], null, null, [
                'programId' => $target['programId'],
                'externalCustomerId' => $target['externalCustomerId'],
                'clientInstanceId' => $target['clientInstanceId'],
                'reason' => $reason,
            ]));
        } catch (ApiException $error) {
            throw WalletCustomerErrors::map($error);
        }
    }

    /**
     * @param array<string,mixed> $request
     * @return array<string,mixed>
     */
    private function send(string $route, array $request, ?string $idempotencyKey, ?string $endUserIp): array
    {
        try {
            return Envelope::data($this->invoker->call($route, [], $request, $idempotencyKey, null, ['endUserIp' => $endUserIp]));
        } catch (ApiException $error) {
            throw WalletCustomerErrors::map($error);
        }
    }

    /** @param array<string,mixed> $request */
    private static function checkTarget(array $request): void
    {
        foreach (['programId', 'externalCustomerId', 'clientInstanceId'] as $field) {
            if (!isset($request[$field]) || !is_string($request[$field]) || trim($request[$field]) === '') {
                throw new ConfigurationException("{$field} is required.");
            }
        }
        if (strlen(trim($request['externalCustomerId'])) > 128) {
            throw new ConfigurationException('externalCustomerId must be at most 128 characters.');
        }
        self::checkPattern($request, 'clientInstanceId', WalletRoutes::CLIENT_INSTANCE_ID_PATTERN, '8-128 characters of [A-Za-z0-9._:-]');
    }

    /** @param array<string,mixed> $request */
    private static function checkChallenge(array $request): void
    {
        $id = $request['challengeId'] ?? null;
        if (!is_string($id) || preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/D', $id) !== 1) {
            throw new ConfigurationException('challengeId must be the uuid from the start answer.');
        }
    }

    /** @param array<string,mixed> $request */
    private static function checkPattern(array $request, string $field, string $pattern, string $rule): void
    {
        $value = $request[$field] ?? null;
        if (!is_string($value) || preg_match($pattern, $value) !== 1) {
            throw new ConfigurationException("{$field} must be {$rule}.");
        }
    }
}
