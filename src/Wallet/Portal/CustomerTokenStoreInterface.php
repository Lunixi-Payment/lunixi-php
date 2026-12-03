<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet\Portal;

/**
 * Where an integration keeps each customer's session between requests
 * (stateless PHP rebuilds the SDK on every request). `$customerKey` is the
 * integration's own, stable id of the customer — never a value taken from the
 * request.
 *
 * Implementations must:
 *   - encrypt the tokens at rest (they are a customer's bearer secrets);
 *   - make {@see save()} durable before returning: after a refresh the old
 *     refresh token is dead, and losing the new one ends the session;
 *   - return null from {@see load()} for anything unreadable.
 */
interface CustomerTokenStoreInterface
{
    public function load(string $customerKey): ?CustomerSessionTokens;

    public function save(string $customerKey, CustomerSessionTokens $tokens): void;

    public function clear(string $customerKey): void;
}
