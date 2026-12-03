<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet\Portal;

use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\WalletCustomerErrorCode;
use Lunixi\Sdk\Exception\WalletCustomerSessionBindingException;
use Lunixi\Sdk\Exception\WalletCustomerSessionEndedException;
use Lunixi\Sdk\Exception\WalletCustomerSessionUnavailableException;
use Lunixi\Sdk\Wallet\WalletCustomerSessions;

/**
 * Hands out a valid access token for one customer, refreshing the session
 * when needed — single-flight per customer:
 *
 *   1. The stored access token is still valid → it is used, nothing is sent.
 *   2. Otherwise the customer's lock is taken ({@see CustomerSessionLockInterface}),
 *      the store is read again (another request may have rotated the pair
 *      meanwhile, and its fresh pair is used), and only then is the refresh
 *      token sent, once. The new pair is saved before the lock is released.
 *   3. When the lock is held by another request, this one waits a little and
 *      re-reads the store; it never refreshes in parallel. If no fresh pair
 *      appears in time: {@see WalletCustomerSessionUnavailableException} (busy).
 *
 * A refresh the platform refuses (reused, expired or revoked refresh token, or
 * a session bound to another key) clears the stored pair and throws
 * {@see WalletCustomerSessionEndedException} / {@see WalletCustomerSessionBindingException}:
 * the customer signs in again. A transport error or 5xx keeps the pair (the
 * refresh may not have happened) and is rethrown.
 */
final class CustomerSessionKeeper
{
    /** How long one refresh may hold the customer's lock. */
    public const LOCK_TTL_SECONDS = 20;

    private const WAIT_STEP_MICROSECONDS = 150000;
    private const WAIT_STEPS = 20;

    private WalletCustomerSessions $sessions;
    private CustomerTokenStoreInterface $store;
    private CustomerSessionLockInterface $lock;

    /** @var callable(): int */
    private $clock;

    /** @var callable(int): void */
    private $sleep;

    /**
     * @param (callable(): int)|null      $clock Epoch seconds (tests pin it).
     * @param (callable(int): void)|null  $sleep Waits the given microseconds (tests skip it).
     */
    public function __construct(
        WalletCustomerSessions $sessions,
        CustomerTokenStoreInterface $store,
        CustomerSessionLockInterface $lock,
        ?callable $clock = null,
        ?callable $sleep = null
    ) {
        $this->sessions = $sessions;
        $this->store = $store;
        $this->lock = $lock;
        $this->clock = $clock ?? static fn (): int => time();
        $this->sleep = $sleep ?? static function (int $microseconds): void {
            usleep($microseconds);
        };
    }

    /** A session is stored for the customer and can still be refreshed. */
    public function hasSession(string $customerKey): bool
    {
        $tokens = $this->store->load($customerKey);

        return $tokens !== null && !$tokens->refreshExpired(($this->clock)());
    }

    /**
     * A valid access token for the customer, refreshing first when it expired.
     *
     * @throws WalletCustomerSessionUnavailableException nothing stored, or another refresh did not finish in time.
     * @throws WalletCustomerSessionEndedException
     * @throws WalletCustomerSessionBindingException
     * @throws ApiException transport or gateway failure of the refresh (the stored pair is kept).
     */
    public function accessToken(string $customerKey): string
    {
        $tokens = $this->stored($customerKey);
        if (!$tokens->accessExpired(($this->clock)())) {
            return $tokens->accessToken();
        }

        return $this->rotate($customerKey, $tokens)->accessToken();
    }

    /**
     * Refreshes after the gateway refused `$rejectedAccessToken` (401), unless
     * another request already rotated the pair. Returns the access token to
     * retry with.
     *
     * @throws WalletCustomerSessionUnavailableException
     * @throws WalletCustomerSessionEndedException
     * @throws WalletCustomerSessionBindingException
     * @throws ApiException
     */
    public function refreshAfterRejection(string $customerKey, string $rejectedAccessToken): string
    {
        $tokens = $this->stored($customerKey);
        if (!hash_equals($tokens->accessToken(), $rejectedAccessToken) && !$tokens->accessExpired(($this->clock)())) {
            return $tokens->accessToken();
        }

        return $this->rotate($customerKey, $tokens, true)->accessToken();
    }

    /** Drops the stored session (after a revoke, or when it ended). */
    public function forget(string $customerKey): void
    {
        $this->store->clear($customerKey);
    }

    private function stored(string $customerKey): CustomerSessionTokens
    {
        $tokens = $this->store->load($customerKey);
        if ($tokens === null) {
            throw WalletCustomerSessionUnavailableException::missing();
        }

        return $tokens;
    }

    /**
     * @throws WalletCustomerSessionUnavailableException
     * @throws WalletCustomerSessionEndedException
     * @throws WalletCustomerSessionBindingException
     * @throws ApiException
     */
    private function rotate(string $customerKey, CustomerSessionTokens $stale, bool $force = false): CustomerSessionTokens
    {
        for ($step = 0; $step <= self::WAIT_STEPS; $step++) {
            if ($this->lock->acquire($customerKey, self::LOCK_TTL_SECONDS)) {
                try {
                    return $this->rotateLocked($customerKey, $stale, $force);
                } finally {
                    $this->lock->release($customerKey);
                }
            }

            // Someone else is refreshing: wait for their pair instead of sending ours.
            ($this->sleep)(self::WAIT_STEP_MICROSECONDS);
            $current = $this->store->load($customerKey);
            if ($current === null) {
                throw WalletCustomerSessionUnavailableException::missing();
            }
            if (!$current->sameRefreshToken($stale) && !$current->accessExpired(($this->clock)())) {
                return $current;
            }
        }

        throw WalletCustomerSessionUnavailableException::busy();
    }

    /**
     * Runs under the customer's lock.
     *
     * @throws WalletCustomerSessionUnavailableException
     * @throws WalletCustomerSessionEndedException
     * @throws WalletCustomerSessionBindingException
     * @throws ApiException
     */
    private function rotateLocked(string $customerKey, CustomerSessionTokens $stale, bool $force): CustomerSessionTokens
    {
        $now = ($this->clock)();
        $current = $this->stored($customerKey);
        if (!$current->sameRefreshToken($stale)) {
            // Rotated by another request while we waited for the lock: never send the old token again.
            if (!$current->accessExpired($now)) {
                return $current;
            }
        } elseif (!$force && !$current->accessExpired($now)) {
            return $current;
        }
        if ($current->refreshExpired($now)) {
            $this->store->clear($customerKey);
            throw new WalletCustomerSessionEndedException('The wallet customer session expired.', 401);
        }

        try {
            $answer = $this->sessions->refresh($current->refreshToken());
        } catch (WalletCustomerSessionEndedException | WalletCustomerSessionBindingException $ended) {
            $this->store->clear($customerKey);
            throw $ended;
        } catch (ApiException $error) {
            if (WalletCustomerErrorCode::of($error) === WalletCustomerErrorCode::REFRESH_IN_PROGRESS) {
                // Another refresh of this session runs elsewhere: keep the pair, the caller retries.
                throw WalletCustomerSessionUnavailableException::busy();
            }
            throw $error;
        }

        $fresh = CustomerSessionTokens::fromIssued($answer, ($this->clock)());
        $this->store->save($customerKey, $fresh);

        return $fresh;
    }
}
