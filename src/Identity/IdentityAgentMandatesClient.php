<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Identity;

use Generator;
use Lunixi\Sdk\ApiClient;
use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;

/**
 * Agent mandates — `/api/v1/identity/agent-mandates`, `$client->identity()->agentMandates`.
 *
 *   create                       POST /api/v1/identity/agent-mandates
 *   createConfirmationChallenge  POST /api/v1/identity/agent-mandates/confirmation-challenges
 *   get                          GET  /api/v1/identity/agent-mandates/{mandateId}
 *   list                         GET  /api/v1/identity/agent-mandates           (keyset: limit, cursor, status)
 *   listReservations             GET  /api/v1/identity/agent-mandates/{mandateId}/reservations
 *   listSessions                 GET  /api/v1/identity/agent-mandates/{mandateId}/sessions
 *   revoke                       POST /api/v1/identity/agent-mandates/{mandateId}/revoke
 *   revokeAll                    POST /api/v1/identity/agent-mandates/revoke-all
 *   search                       POST /api/v1/identity/agent-mandates/search   (one customer; subjectRef in the body)
 *   createDelegation             POST /api/v1/identity/agent-mandates/{mandateId}/delegations
 *   getChain                     GET  /api/v1/identity/agent-mandates/{mandateId}/chain
 *
 * A mandate records what a user allowed an agent to do: for which customer
 * (`subject.id`, stored only as a keyed hash), which agent, the amount limits
 * (minor-unit strings) and the validity window. It is evidence; it does not
 * start or stop a payment. Debiting happens through `agents->verify()` with
 * `consume: true` (or `reserve: true`, then `agents->commitReservation()`).
 * Another merchant's mandate answers as not found
 * ({@see IdentityAgentErrorCode::MANDATE_NOT_FOUND}, raised as an
 * {@see ApiException} with status 404). API key only.
 */
final class IdentityAgentMandatesClient
{
    private const PATH = '/api/v1/identity/agent-mandates';

    private ApiClient $api;

    public function __construct(ApiClient $api)
    {
        $this->api = $api;
    }

    /**
     * `subject` (`['type' => 'account', 'id' => …]`), `agent` (`issuerId`: the
     * publisher's agent; `actorId` is refused before sending, the server
     * refuses it too), `limits`? (`perTransactionMax`, `totalMax` as minor-unit
     * strings, `currency`, `maxCount`?; the three money members may be left
     * out only when `actions` lists catalog actions that carry no amount: a
     * no-money mandate, which refuses every use with an amount,
     * `amount_not_allowed`), `delegation`? (`allowed`, `maxDepth` 1-3: lets the
     * mandate's agent delegate, {@see createDelegation()}), `scope`? (`productContexts`,
     * `recipientRefs`), `validFrom`?, `validUntil` (ISO 8601 string or
     * `DateTimeInterface`), `actions`? (1-50 `['code' => …, 'attributes'? =>
     * […], 'limits'? => […], 'requiresConfirmation'? => bool]`), `tools`?,
     * `audience`?, `velocity`? (1-5 `['windowSeconds' => …, 'maxAmount'? => …,
     * 'maxCount'? => …]`), `confirmationAbove`? (minor-unit string, `"0"`
     * allowed), `confirmation`? (the user's passkey assertion for a challenge
     * of {@see createConfirmationChallenge()} made with the same body). A
     * mandate without `actions`, `tools`, `audience`, `velocity` and
     * `confirmationAbove` behaves as before. A mandate created earlier with an
     * agent actor still shows `agent.actorId` and refuses a call that does not
     * present that actor (`agent_mismatch`). Returns the mandate; `documentJws` is present only
     * when `documentVerifiable` is true. A confirmed mandate reads
     * `userConfirmation` `method: passkey`, `confirmed: true`, `confirmedAt`,
     * `credentialIdHash`. A confirmation that is not accepted throws
     * {@see ApiException} 400 `identity.agent_mandate.confirmation_invalid`
     * (`details.reason`) and no mandate is created.
     *
     * @param array<string,mixed> $request
     * @return array<string,mixed>
     * @throws ConfigurationException when the request would be refused by the gateway.
     * @throws ApiException
     */
    public function create(array $request): array
    {
        $body = IdentityAgentRequest::createMandateBody($request);

        return IdentityAgentResponse::dataOrThrow($this->api->request('POST', self::PATH, $body));
    }

    /**
     * A single-use challenge (5 minutes) for the user's passkey prompt, bound to
     * the create body you are about to send. Pass the exact body of
     * {@see create()} (a `confirmation` member is not sent). Returns
     * `challengeId`, `challenge`, `purpose` (`mandate_create`) and `expiresAt`;
     * then call {@see create()} with the same body plus `confirmation`.
     *
     * @param array<string,mixed> $createRequest
     * @return array<string,mixed>
     * @throws ConfigurationException when the body would be refused by the gateway.
     * @throws ApiException
     */
    public function createConfirmationChallenge(array $createRequest): array
    {
        $body = IdentityAgentRequest::mandateChallengeBody($createRequest);

        return IdentityAgentResponse::dataOrThrow($this->api->request('POST', self::PATH . '/confirmation-challenges', $body));
    }

    /**
     * The holds of a mandate, newest first; each row `id`, `status`,
     * `releaseReason`, `action`, `toolName`, `amount`, `currency`,
     * `confirmationRequired`, `userConfirmed`, `createdAt`, `expiresAt`,
     * `committedAt`, `releasedAt`. Filters: `limit` (1-100), `cursor`, `status`
     * (`reserved`, `committed`, `released`, `expired`).
     *
     * @param array{limit?:int, cursor?:string, status?:string} $filters
     * @throws ConfigurationException when a filter would be refused by the gateway.
     * @throws ApiException a mandate that is not found: HTTP 404 `identity.agent_mandate.not_found`.
     */
    public function listReservations(string $mandateId, array $filters = []): IdentityAgentMandatePage
    {
        $path = self::PATH . '/' . rawurlencode(IdentityAgentRequest::mandateId($mandateId)) . '/reservations';
        $query = IdentityAgentRequest::reservationListQuery($filters);
        $response = $this->api->request('GET', $path, null, $query === [] ? [] : ['query' => $query]);
        IdentityAgentResponse::rejectFailure($response);

        return new IdentityAgentMandatePage($response);
    }

    /**
     * The agent sessions of a mandate, newest first; each row `id`,
     * `mandateId`, `status`, `endReason`, `agent` (`issuerId`, `keyId`),
     * `createdAt`, `expiresAt`, `idleExpiresAt`, `lastSeenAt`, `endedAt`,
     * `endedBy`, `verificationId`, `subjectErased` (never the token). Filters:
     * `limit` (1-100), `cursor`, `status` (`active`, `ended`, `expired`).
     *
     * @param array{limit?:int, cursor?:string, status?:string} $filters
     * @throws ConfigurationException when a filter would be refused by the gateway.
     * @throws ApiException a mandate that is not found: HTTP 404 `identity.agent_mandate.not_found`.
     */
    public function listSessions(string $mandateId, array $filters = []): IdentityAgentMandatePage
    {
        $path = self::PATH . '/' . rawurlencode(IdentityAgentRequest::mandateId($mandateId)) . '/sessions';
        $query = IdentityAgentRequest::sessionListQuery($filters);
        $response = $this->api->request('GET', $path, null, $query === [] ? [] : ['query' => $query]);
        IdentityAgentResponse::rejectFailure($response);

        return new IdentityAgentMandatePage($response);
    }

    /**
     * One mandate. Not found (or another merchant's) throws {@see ApiException}
     * with status 404 and code `identity.agent_mandate.not_found`.
     *
     * @return array<string,mixed>
     * @throws ApiException
     */
    public function get(string $mandateId): array
    {
        $path = self::PATH . '/' . rawurlencode(IdentityAgentRequest::mandateId($mandateId));

        return IdentityAgentResponse::dataOrThrow($this->api->request('GET', $path));
    }

    /**
     * One page, newest first. Filters: `limit` (1-100), `cursor` (send
     * `nextCursor()` back unchanged), `status` (`active`, `revoked`,
     * `exhausted`, `expired`), `parentMandateId` (the direct delegated
     * mandates of one mandate).
     *
     * @param array{limit?:int, cursor?:string, status?:string, parentMandateId?:string} $filters
     * @throws ApiException
     */
    public function list(array $filters = []): IdentityAgentMandatePage
    {
        $query = IdentityAgentRequest::mandateListQuery($filters);
        $response = $this->api->request('GET', self::PATH, null, $query === [] ? [] : ['query' => $query]);
        IdentityAgentResponse::rejectFailure($response);

        return new IdentityAgentMandatePage($response);
    }

    /**
     * Every mandate one customer granted (delegated mandates of the same
     * customer included), newest first, in the same page shape as
     * {@see list()}. `$request`: `subjectRef` (required, your customer id; sent
     * in the body, never in a URL, and not stored by Lunixi), `status`?
     * (`active`, `revoked`, `exhausted`, `expired`), `issuerId`? (one agent
     * publisher), `limit`? (1-100), `cursor`? (send `nextCursor()` back with
     * the same request). Mandates of an erased customer are not matched.
     *
     * @param array{subjectRef:string, status?:string, issuerId?:string, limit?:int, cursor?:string} $request
     * @throws ConfigurationException when the request would be refused by the gateway.
     * @throws ApiException
     */
    public function search(array $request): IdentityAgentMandatePage
    {
        $body = IdentityAgentRequest::mandateSearchBody($request);
        $response = $this->api->request('POST', self::PATH . '/search', $body);
        IdentityAgentResponse::rejectFailure($response);

        return new IdentityAgentMandatePage($response);
    }

    /**
     * Every mandate matching the filters, page by page (the next page is read
     * only when needed).
     *
     * @param array{limit?:int, cursor?:string, status?:string} $filters
     * @return Generator<int,array<string,mixed>>
     * @throws ApiException
     */
    public function iterate(array $filters = []): Generator
    {
        while (true) {
            $page = $this->list($filters);
            foreach ($page->items() as $mandate) {
                yield $mandate;
            }
            $cursor = $page->nextCursor();
            if (!$page->hasMore() || $cursor === null) {
                return;
            }
            $filters['cursor'] = $cursor;
        }
    }

    /**
     * Revokes a mandate; revoking a revoked mandate returns it unchanged. The
     * open agent sessions of the mandate end, its open holds are released
     * (`releaseReason` `mandate_revoked`) and its delegated mandates are
     * revoked too, at once. `$options`: `reason`? (at most 256 characters).
     *
     * @param array{reason?:string} $options
     * @return array<string,mixed>
     * @throws ApiException
     */
    public function revoke(string $mandateId, array $options = []): array
    {
        $path = self::PATH . '/' . rawurlencode(IdentityAgentRequest::mandateId($mandateId)) . '/revoke';
        $body = IdentityAgentRequest::revokeBody($options);

        return IdentityAgentResponse::dataOrThrow($this->api->request('POST', $path, $body));
    }

    /**
     * Revokes every mandate of one customer or of one agent publisher, each
     * exactly like {@see revoke()}. `$request`: exactly one of `subjectRef`
     * (your customer id; hashed by the server, never stored) or `issuerId`,
     * plus `reason`?. At most 500 mandates per call: while the answer says
     * `hasMore` true, call again with the same request. Returns `selector`
     * (`subject` | `issuer`), `mandatesRevoked`, `alreadyRevoked`,
     * `reservationsReleased`, `sessionsEnded`, `processed`, `hasMore`,
     * `batchLimit`. Idempotent.
     *
     * @param array{subjectRef?:string, issuerId?:string, reason?:string} $request
     * @return array<string,mixed>
     * @throws ConfigurationException when not exactly one selector is given.
     * @throws ApiException
     */
    public function revokeAll(array $request): array
    {
        $body = IdentityAgentRequest::revokeAllBody($request);

        return IdentityAgentResponse::dataOrThrow($this->api->request('POST', self::PATH . '/revoke-all', $body));
    }

    /**
     * Lets another publisher's agent act under a narrower (delegated) mandate
     * of mandate `$mandateId`, whose `delegation.allowed` is true. Call it on
     * behalf of the delegating agent: `$request` is the create body of the
     * delegated mandate (no `confirmation`) plus `agentProof` (the delegating
     * agent's HTTP message signature, forwarded as for `agents->verify()`) and
     * `idempotencyKey`. The delegated mandate must fit inside the parent (same
     * customer and currency, a subset of scope, limits and validity, depth at
     * most `delegation.maxDepth`); what you leave out is inherited. Returns
     * the mandate plus `replayed`.
     *
     * @param array<string,mixed> $request
     * @return array<string,mixed>
     * @throws ConfigurationException when the request would be refused by the gateway.
     * @throws ApiException a broken rule: HTTP 400 `identity.agent_mandate.delegation_refused`
     *     (`details.field`, `details.reason`); parent not found: 404 `identity.agent_mandate.not_found`.
     */
    public function createDelegation(string $mandateId, array $request): array
    {
        $path = self::PATH . '/' . rawurlencode(IdentityAgentRequest::mandateId($mandateId)) . '/delegations';
        $body = IdentityAgentRequest::delegationBody($request);

        return IdentityAgentResponse::dataOrThrow($this->api->request('POST', $path, $body));
    }

    /**
     * The delegation chain of a mandate: `mandateId`, `depth`, `ancestors`
     * (root first), `children` (the direct delegated mandates),
     * `childrenHasMore`; each link `id`, `depth`, `status`, `agentIssuerId`,
     * `delegatedByIssuerId`, `validUntil`.
     *
     * @return array<string,mixed>
     * @throws ApiException not found: HTTP 404 `identity.agent_mandate.not_found`.
     */
    public function getChain(string $mandateId): array
    {
        $path = self::PATH . '/' . rawurlencode(IdentityAgentRequest::mandateId($mandateId)) . '/chain';

        return IdentityAgentResponse::dataOrThrow($this->api->request('GET', $path));
    }
}
