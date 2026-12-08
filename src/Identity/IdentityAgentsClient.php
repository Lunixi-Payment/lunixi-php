<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Identity;

use Lunixi\Sdk\ApiClient;
use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;

/**
 * Agent verification without a browser — `POST /api/v1/identity/agents/verify`,
 * `$client->identity()->agents`. Call it from your server with your API key
 * (a dashboard session gets 403).
 *
 * The answer is evidence, not an allow / deny decision, and it never starts a
 * payment: your own rule decides. An agent that could not be verified is an
 * answer (`agent.classification` `verification_failed` or `none`), not an
 * error.
 */
final class IdentityAgentsClient
{
    private const PATH = '/api/v1/identity/agents/verify';

    private ApiClient $api;

    public function __construct(ApiClient $api)
    {
        $this->api = $api;
    }

    /**
     * Verifies the agent proof that reached your server and checks (optionally
     * debits) an agent mandate.
     *
     * `$request`: `agentProof` (`['httpSignature' => ['signature', 'signatureInput',
     * 'signatureAgent', 'method', 'authority', 'path', 'query'?]]`, or none),
     * `surface` (`api` | `mcp`), `idempotencyKey`, `mandateId`?, `amount`?,
     * `currency`?, `subjectRef`?, `context`? (`toolName`, `productContext`,
     * `recipientRef`), `consume`?. Only an HTTP message signature is accepted as
     * proof; `agentProof.botTrust` is refused before sending. The idempotency
     * key travels in the body: send the same key for a retry of the same
     * request and the first answer comes back with `replayed: true` (the
     * mandate is not debited twice). The same key with a different request is
     * 409 `identity.agent_verify.idempotency_conflict`.
     *
     * Returns `verificationId`, `snapshotId`, `surface`, `agent`,
     * `mandateConsumption`, `proof`, `computedAt`, `expiresAt`, `replayed`.
     * `proof.token` (the signed evidence) is present only when
     * `proof.verifiable` is true.
     *
     * @param array<string,mixed> $request
     * @return array<string,mixed>
     * @throws ConfigurationException when the request would be refused by the gateway.
     * @throws ApiException
     */
    public function verify(array $request): array
    {
        $body = IdentityAgentRequest::verifyBody($request);

        return IdentityAgentResponse::dataOrThrow($this->api->request('POST', self::PATH, $body));
    }
}
