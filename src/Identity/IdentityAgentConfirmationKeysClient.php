<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Identity;

use Lunixi\Sdk\ApiClient;
use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;

/**
 * User confirmation keys — `/api/v1/identity/agent-confirmation-keys`,
 * `$client->identity()->agentConfirmationKeys`.
 *
 *   register  POST /api/v1/identity/agent-confirmation-keys
 *   list      POST /api/v1/identity/agent-confirmation-keys/query   (the customer id in the body)
 *   revoke    POST /api/v1/identity/agent-confirmation-keys/{keyId}/revoke
 *
 * Your user creates a passkey on your domain (the registration runs on your
 * page; Lunixi does not check attestation) and you register its public key
 * here. A mandate or a hold that asks for the user's confirmation is then
 * confirmed with a passkey assertion of that user. Customer ids and credential
 * ids are stored only as keyed hashes; another merchant's key answers as not
 * found. API key only.
 */
final class IdentityAgentConfirmationKeysClient
{
    private const PATH = '/api/v1/identity/agent-confirmation-keys';

    private ApiClient $api;

    public function __construct(ApiClient $api)
    {
        $this->api = $api;
    }

    /**
     * `subject` (`['type' => 'account', 'id' => …]`), `credentialId` (the
     * passkey's raw id, base64url), `publicKey` (its public JWK: `ES256` EC
     * P-256 `x`/`y`; `RS256` RSA `n`/`e`, at least 2048 bits; `EdDSA` OKP
     * Ed25519 `x`), `algorithm`, `rpId` (the domain the passkey belongs to, one
     * of your registered domains). Returns the key: `id`, `status`, `subject`
     * (`type`, `hash`), `credentialIdHash`, `algorithm`, `rpId`, `createdBy`,
     * `createdAt`, `lastUsedAt`, `revokedAt`.
     *
     * @param array<string,mixed> $request
     * @return array<string,mixed>
     * @throws ConfigurationException when the request would be refused by the gateway.
     * @throws ApiException the same credential registered while active: 409
     *     `identity.agent_confirmation_key.already_registered`; an `rpId` that is
     *     not one of your domains: 400 `identity.agent_confirmation_key.rp_id_not_registered`.
     */
    public function register(array $request): array
    {
        $body = IdentityAgentRequest::confirmationKeyRegisterBody($request);

        return IdentityAgentResponse::dataOrThrow($this->api->request('POST', self::PATH, $body));
    }

    /**
     * The keys of one customer, newest first. `$request`: `subject`
     * (`['type' => 'account', 'id' => …]`), `status`? (`active` | `revoked`),
     * `limit`? (1-100), `cursor`?. The customer id is sent in the body, never in
     * the URL.
     *
     * @param array<string,mixed> $request
     * @throws ConfigurationException when the request would be refused by the gateway.
     * @throws ApiException
     */
    public function list(array $request): IdentityAgentMandatePage
    {
        $body = IdentityAgentRequest::confirmationKeyQuery($request);
        $response = $this->api->request('POST', self::PATH . '/query', $body);
        IdentityAgentResponse::rejectFailure($response);

        return new IdentityAgentMandatePage($response);
    }

    /**
     * Revokes a key; a revoked key verifies nothing. Revoking a revoked key
     * returns it unchanged.
     *
     * @return array<string,mixed>
     * @throws ConfigurationException when the key id is not a UUID.
     * @throws ApiException not found: HTTP 404 `identity.agent_confirmation_key.not_found`.
     */
    public function revoke(string $keyId): array
    {
        $path = self::PATH . '/' . rawurlencode(IdentityAgentRequest::confirmationKeyId($keyId)) . '/revoke';

        return IdentityAgentResponse::dataOrThrow($this->api->request('POST', $path));
    }
}
