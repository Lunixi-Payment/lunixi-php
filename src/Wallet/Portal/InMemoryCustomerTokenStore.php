<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet\Portal;

/**
 * Process-local store for tests and long-running workers. It does not survive
 * the request and does not encrypt: not for web integrations.
 */
final class InMemoryCustomerTokenStore implements CustomerTokenStoreInterface
{
    /** @var array<string,CustomerSessionTokens> */
    private array $tokens = [];

    public function load(string $customerKey): ?CustomerSessionTokens
    {
        return $this->tokens[$customerKey] ?? null;
    }

    public function save(string $customerKey, CustomerSessionTokens $tokens): void
    {
        $this->tokens[$customerKey] = $tokens;
    }

    public function clear(string $customerKey): void
    {
        unset($this->tokens[$customerKey]);
    }
}
