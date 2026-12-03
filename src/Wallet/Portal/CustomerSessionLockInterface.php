<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet\Portal;

/**
 * Per-customer mutual exclusion for refreshing a session, supplied by the
 * integration (database row, `add_option`, Redis `SET NX PX`, flock…). A
 * refresh token is single-use and a reused one ends the session on the
 * platform, so two requests of the same customer must never refresh at once.
 *
 * {@see acquire()} does not wait: it returns false at once when another holder
 * has the lock. A holder that dies must not block the customer for longer than
 * `$ttlSeconds`: after it, the lock may be taken over.
 */
interface CustomerSessionLockInterface
{
    /** Takes the customer's lock for at most `$ttlSeconds`; false when it is held. */
    public function acquire(string $customerKey, int $ttlSeconds): bool;

    /** Releases a lock this process took. */
    public function release(string $customerKey): void;
}
