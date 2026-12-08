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
 *   create   POST /api/v1/identity/agent-mandates
 *   get      GET  /api/v1/identity/agent-mandates/{mandateId}
 *   list     GET  /api/v1/identity/agent-mandates           (keyset: limit, cursor, status)
 *   revoke   POST /api/v1/identity/agent-mandates/{mandateId}/revoke
 *
 * A mandate records what a user allowed an agent to do: for which customer
 * (`subject.id`, stored only as a keyed hash), which agent, the amount limits
 * (minor-unit strings) and the validity window. It is evidence; it does not
 * start or stop a payment. Debiting happens through `agents->verify()` with
 * `consume: true`. Another merchant's mandate answers as not found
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
     * `subject` (`['type' => 'account', 'id' => …]`), `agent` (`issuerId`,
     * `actorId`?), `limits` (`perTransactionMax`, `totalMax` as minor-unit
     * strings, `currency`, `maxCount`?), `scope`? (`productContexts`,
     * `recipientRefs`), `validFrom`?, `validUntil` (ISO 8601 string or
     * `DateTimeInterface`). Returns the mandate; `documentJws` is present only
     * when `documentVerifiable` is true.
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
     * `exhausted`, `expired`).
     *
     * @param array{limit?:int, cursor?:string, status?:string} $filters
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
     * Revokes a mandate; revoking a revoked mandate returns it unchanged.
     * `$options`: `reason`? (at most 256 characters).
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
}
