<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet\Portal;

/**
 * Process-local lock for tests and single-process workers. It does not
 * exclude other PHP processes: web integrations supply a shared lock.
 */
final class InMemoryCustomerSessionLock implements CustomerSessionLockInterface
{
    /** @var array<string,int> customer key => expiry (epoch seconds) */
    private array $held = [];

    /** @var callable(): int */
    private $clock;

    /** @param (callable(): int)|null $clock */
    public function __construct(?callable $clock = null)
    {
        $this->clock = $clock ?? static fn (): int => time();
    }

    public function acquire(string $customerKey, int $ttlSeconds): bool
    {
        $now = ($this->clock)();
        if (isset($this->held[$customerKey]) && $this->held[$customerKey] > $now) {
            return false;
        }
        $this->held[$customerKey] = $now + max(1, $ttlSeconds);

        return true;
    }

    public function release(string $customerKey): void
    {
        unset($this->held[$customerKey]);
    }
}
