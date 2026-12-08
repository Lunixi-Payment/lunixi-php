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
    private const RESERVATIONS = '/api/v1/identity/agents/reservations/';
    private const VERIFICATIONS = '/api/v1/identity/agents/verifications';
    private const POLICY = '/api/v1/identity/agents/policy';
    private const SESSIONS = '/api/v1/identity/agents/sessions';
    private const EMERGENCY_STOP = '/api/v1/identity/agents/policy/emergency-stop';
    private const ISSUERS = '/api/v1/identity/agents/issuers/';
    private const ENDPOINT_DOMAINS = '/api/v1/identity/agents/endpoint-domains';
    private const PUBLISHER_DIRECTORY = '/api/v1/identity/agents/publisher-directory';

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
     * 'signatureAgent', 'method', 'authority', 'path', 'query'?, 'contentDigest'?,
     * 'bodyDigest'?]]`, or none),
     * `surface` (`api` | `mcp`), `idempotencyKey`, `mandateId`?, `amount`?,
     * `currency`?, `subjectRef`?, `context`? (`toolName`, `productContext`,
     * `recipientRef`, `accountRef`, `lookbackDays`, `instrumentRef`,
     * `institutionRef`), `consume`?, `reserve`?, `reserveTtlSeconds`?,
     * `action`?, `argumentsDigest`?, `sessionToken`?. Only an HTTP message signature is accepted as
     * proof; `agentProof.botTrust` is refused before sending. The idempotency
     * key travels in the body: send the same key for a retry of the same
     * request and the first answer comes back with `replayed: true` (the
     * mandate is not debited twice). The same key with a different request is
     * 409 `identity.agent_verify.idempotency_conflict`.
     *
     * `reserve: true` holds the amount (or count) instead of debiting it; the
     * answer then carries `mandateReservation` with `reservationId` and
     * `expiresAt`. Confirm the hold with {@see commitReservation()} once your
     * tool succeeded, give it back with {@see releaseReservation()} when it
     * failed. A hold that is neither is given back when it expires
     * (`reserveTtlSeconds`, 10-900, default 300). `action` names what the agent
     * is about to do (`transfer.fast`, `custom:<name>`); `argumentsDigest`
     * ({@see ArgumentsDigest::of()}) binds the hold to the exact tool arguments.
     *
     * When the agent's signature covers the request body, forward the
     * request's `Content-Digest` header as `httpSignature.contentDigest` and the
     * digest of the body you received as `httpSignature.bodyDigest`
     * ({@see ContentDigest::of()}); the raw body is never sent.
     *
     * Returns `verificationId`, `snapshotId`, `surface`, `agent`,
     * `mandateConsumption`, `mandateReservation`?, `action`?, `proof`,
     * `bodyBound`, `bodyDigestAlgorithm`?, `recommendation`?, `computedAt`,
     * `expiresAt`, `replayed`. `proof.token` (the signed evidence) is present
     * only when `proof.verifiable` is true. `bodyBound` is true when the body
     * you received is the one the agent signed. `recommendation` (`decision`
     * `allow` | `deny` | `require_confirmation`, `reasonCodes`, `policy`,
     * `policyVersion`, `wouldDecide`?, `wouldDecideReasonCodes`?) is present only
     * when you chose an agent policy in the panel: advice about this agent call,
     * not a payment or fraud decision; Lunixi never acts on it and your own
     * rule decides.
     *
     * `sessionToken` is the agent session token (`ags_…`) the agent presented
     * (see {@see openSession()}). The answer then carries `session` (`status`,
     * `binding`?; `binding` is absent when `status` is `not_found`) and the
     * mandate is neither debited nor held unless the session is active and was
     * opened by the agent that signed this call (`skippedReason`
     * `session_not_active` / `session_binding_mismatch`).
     *
     * `include` (a list of `trust` and / or `agentHistory`) adds answer blocks;
     * without it the answer is unchanged. `trust` (`publisher` `verified` |
     * `unverified` | `failed`, `session`, `bodyBound`, `userConfirmed`,
     * `history`) names each trust layer separately: verified is not the same
     * as trusted, and the layers are never combined into a score.
     * `agentHistory` (`issuerId`, `firstSeenAt`, `lastSeenAt`, `last24h`,
     * `last30d`, `windowCapped`, or null) gives facts about this publisher at
     * your account (this call excluded), not a score. While your emergency
     * stop is on nothing is debited or held (`skippedReason`
     * `agent_operations_suspended`) and a chosen policy recommends `deny`.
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

    /**
     * Confirms a hold made by {@see verify()} with `reserve: true`, once your
     * tool succeeded. `$options`: `amount`?, `argumentsDigest`?,
     * `idempotencyKey`, `confirmation`?, `currency`?, `action`?, `recipientRef`?,
     * `agentKeyId`?; `amount` and `argumentsDigest` must be the ones of the
     * hold. `currency`, `action`, `recipientRef` (hashed by the server, never
     * stored) and `agentKeyId` (the `keyid` of the agent call that runs the
     * tool) are checked only when sent: each must match the hold, which is the
     * context the user confirmed (`currency_mismatch`, `action_mismatch`,
     * `recipient_mismatch`, `agent_key_mismatch` otherwise; the hold stays
     * open). A committed hold gets a transaction receipt
     * ({@see getReservationReceipt()}). `confirmation` is the user's passkey assertion
     * (`type` `webauthn`, `challengeId`, `credentialId`, `clientDataJSON`,
     * `authenticatorData`, `signature`) for a challenge of
     * {@see createReservationConfirmationChallenge()}; required when the
     * mandate asks for the user's confirmation, always verified when given.
     *
     * Returns `mandateId`, `reservationId`, `outcome`, `applied`, `replayed`,
     * `reservationStatus`, `releaseReason`?, `status`, `consumedTotal`,
     * `consumedCount`, `availableTotal`, `userConfirmed` (every step answer:
     * whether a verified confirmation is recorded on the hold),
     * `confirmationRequired`?, `confirmationReason`?. A hold confirmed with
     * {@see confirmReservation()} needs no `confirmation` here. A hold that cannot be confirmed
     * (expired, released, different amount or arguments) is an answer with
     * `applied: false` and the `outcome`, not an error. `confirmation_required`
     * (no confirmation) and `confirmation_invalid` (not accepted; why in
     * `confirmationReason`) leave the hold open until it expires.
     *
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     * @throws ConfigurationException when the request would be refused by the gateway.
     * @throws ApiException a reservation that is not found: HTTP 404,
     *     `identity.agent_mandate.reservation_not_found`.
     */
    public function commitReservation(string $reservationId, array $options): array
    {
        $path = self::RESERVATIONS . rawurlencode(IdentityAgentRequest::reservationId($reservationId)) . '/commit';
        $body = IdentityAgentRequest::commitReservationBody($options);

        return IdentityAgentResponse::dataOrThrow($this->api->request('POST', $path, $body));
    }

    /**
     * Verifies the user's passkey confirmation of an open hold BEFORE your tool
     * runs, and records it on the hold. `$options`: `confirmation` (the assertion
     * for a challenge of {@see createReservationConfirmationChallenge()}),
     * `idempotencyKey`. The hold stays open: commit it (no assertion needed any
     * more) once your tool succeeded, or release it when the tool failed (the
     * amount comes back).
     *
     * Returns the step answer of {@see commitReservation()}: `outcome`
     * `confirmed` (`userConfirmed: true`; an already confirmed hold answers
     * `confirmed` with `applied: false`), or, with `applied: false`,
     * `confirmation_invalid` (why in `confirmationReason`), `reservation_expired`,
     * `reservation_committed`, `reservation_released`.
     *
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     * @throws ConfigurationException when the request would be refused by the gateway.
     * @throws ApiException a reservation that is not found: HTTP 404,
     *     `identity.agent_mandate.reservation_not_found`.
     */
    public function confirmReservation(string $reservationId, array $options): array
    {
        $path = self::RESERVATIONS . rawurlencode(IdentityAgentRequest::reservationId($reservationId)) . '/confirm';
        $body = IdentityAgentRequest::confirmReservationBody($options);

        return IdentityAgentResponse::dataOrThrow($this->api->request('POST', $path, $body));
    }

    /**
     * Gives a hold back, when your tool failed or your own rule refused.
     * `$options`: `idempotencyKey`. A confirmed hold is never given back
     * (`applied: false`, `outcome: reservation_committed`). Same answer and
     * not-found rule as {@see commitReservation()}.
     *
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     * @throws ConfigurationException when the request would be refused by the gateway.
     * @throws ApiException
     */
    public function releaseReservation(string $reservationId, array $options): array
    {
        $path = self::RESERVATIONS . rawurlencode(IdentityAgentRequest::reservationId($reservationId)) . '/release';
        $body = IdentityAgentRequest::releaseReservationBody($options);

        return IdentityAgentResponse::dataOrThrow($this->api->request('POST', $path, $body));
    }

    /**
     * A single-use challenge for the user's passkey prompt, bound to this open
     * hold. Valid for 5 minutes and never past the hold's expiry. `$options`
     * (optional): `recipientDisplay`, the recipient as you show it to the user,
     * masked by you (1-128 characters, at most 6 digits; refused before sending
     * otherwise). It comes back in `statement.recipient` and is not stored.
     *
     * Returns `challengeId`, `challenge`, `purpose` (`reservation_commit`),
     * `expiresAt`, `serverNonce`, `contextDigest`, `context` and `statement`.
     * The challenge is derived: `challenge = base64url(SHA-256(serverNonce bytes
     * || contextDigest bytes))`, `contextDigest` = SHA-256 of the canonical JSON
     * of `context`; check it with {@see ConfirmationChallenge::verify()}. Show
     * `statement` (`action`, `amount`, `currency`, `recipient`?,
     * `agentPublisher`) to the user exactly as returned BEFORE the passkey
     * prompt, then pass `challenge` (base64url) to the prompt on your page and
     * send the assertion with `challengeId` to {@see confirmReservation()} (or
     * as `confirmation` to {@see commitReservation()}).
     *
     * @param array<string,mixed>|null $options
     * @return array<string,mixed>
     * @throws ConfigurationException when the reservation id is not a UUID or `recipientDisplay` is refused.
     * @throws ApiException not found: HTTP 404 `identity.agent_mandate.reservation_not_found`;
     *     a hold that is no longer open: HTTP 409 `identity.agent_mandate.reservation_not_open`.
     */
    public function createReservationConfirmationChallenge(string $reservationId, ?array $options = null): array
    {
        $path = self::RESERVATIONS . rawurlencode(IdentityAgentRequest::reservationId($reservationId)) . '/confirmation-challenge';
        $body = IdentityAgentRequest::reservationChallengeBody($options);

        return IdentityAgentResponse::dataOrThrow($body === null ? $this->api->request('POST', $path) : $this->api->request('POST', $path, $body));
    }

    /**
     * The transaction receipt of a committed hold: `reservationId`, `mandateId`,
     * `receipt` (null after the customer's data was erased; the digest and the
     * times stay), `receiptDigest` (SHA-256 hex of the receipt's canonical
     * JSON), `signingAlg`, `verifiable`, `receiptJws`? and `signingKid`? (only
     * when `verifiable` is true: an asymmetric signature), `createdAt`,
     * `subjectErasedAt`?. `receipt` holds `agentVerification` (`verificationId`,
     * `issuerId`, `keyId`, `bodyBound`, `signatureDigest`), `reservation`
     * (`action`, `toolName`, `amount`, `currency`, `recipientHash`,
     * `argumentsDigest`, `reservedAt`, `expiresAt`), `confirmation` (or null)
     * and `committedAt`; never a raw signature, recipient or credential.
     *
     * @return array<string,mixed>
     * @throws ConfigurationException when the reservation id is not a UUID.
     * @throws ApiException HTTP 404 `identity.agent_mandate.reservation_not_found`, or
     *     `identity.agent_mandate.receipt_not_found` when the hold has no receipt (not committed).
     */
    public function getReservationReceipt(string $reservationId): array
    {
        $path = self::RESERVATIONS . rawurlencode(IdentityAgentRequest::reservationId($reservationId)) . '/receipt';

        return IdentityAgentResponse::dataOrThrow($this->api->request('GET', $path));
    }

    /**
     * Opens an agent session: the agent logs in with the user's mandate instead
     * of the user's password. `$request`: `agentProof` (the signature of the
     * agent's login request, replay-protected, as for {@see verify()}),
     * `surface` (`api` | `mcp`), `mandateId`, `subjectRef`, `idempotencyKey`,
     * `ttlSeconds`? (60-86400, default 900), `idleTimeoutSeconds`? (60-3600),
     * `context`? (`toolName`). The mandate must allow `auth.login` (action
     * catalog version 2); one login is debited from it.
     *
     * Returns the evidence of {@see verify()} (`verificationId`, `agent`,
     * `recommendation`?, `replayed`, …) plus `session`: `opened: true`, `id`,
     * `mandateId`, `token`, `tokenReturned: true`, `expiresAt`, `idleExpiresAt`;
     * or `opened: false` with `reason` (`session_limit`,
     * `catalog_version_unsupported`, a skip or mandate reason). Let the agent
     * in only when `session.opened` is true, not on a successful HTTP status.
     *
     * `session.token` is a secret returned ONCE: keep it on your server side,
     * never log it and never put it in a URL. A retry with the same
     * `idempotencyKey` returns the same session id with `tokenReturned: false`
     * and no `token`.
     *
     * @param array<string,mixed> $request
     * @return array<string,mixed>
     * @throws ConfigurationException when the request would be refused by the gateway.
     * @throws ApiException
     */
    public function openSession(array $request): array
    {
        $body = IdentityAgentRequest::openSessionBody($request);

        return IdentityAgentResponse::dataOrThrow($this->api->request('POST', self::SESSIONS, $body));
    }

    /**
     * Is the session still valid, and does it belong to this agent?
     * `$request`: `sessionToken`, `agentProof`? (the signature of the agent's
     * current call). Returns `session` (`status` `active` | `ended` | `expired`
     * | `not_found`, `id`?, `mandateId`?, `expiresAt`?, `idleExpiresAt`?,
     * `endReason`?, `binding`?), `recommendation`?, `checkedAt`. `binding`
     * (`matched`, `issuer_mismatch`, `key_mismatch`, `proof_failed`,
     * `proof_missing`) is present only with `agentProof` and a found session.
     * An unknown token and another merchant's token both answer `not_found`.
     *
     * @param array<string,mixed> $request
     * @return array<string,mixed>
     * @throws ConfigurationException when the token is not well formed (the message names the field, never the token).
     * @throws ApiException
     */
    public function introspectSession(array $request): array
    {
        $body = IdentityAgentRequest::introspectSessionBody($request);

        return IdentityAgentResponse::dataOrThrow($this->api->request('POST', self::SESSIONS . '/introspect', $body));
    }

    /**
     * Extends an active session within the mandate's validity; the token does
     * not change. `$options`: `idempotencyKey`, `ttlSeconds`? (60-86400; the
     * opening lifetime when not given). The mandate must allow
     * `auth.token_refresh` (one use is debited). Returns `refreshed`,
     * `replayed`, `reason`?, `session`; not refreshed is `refreshed: false`
     * with `reason`, not an error.
     *
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     * @throws ConfigurationException when the request would be refused by the gateway.
     * @throws ApiException not found: HTTP 404 `identity.agent_session.not_found`.
     */
    public function refreshSession(string $sessionId, array $options): array
    {
        $path = self::SESSIONS . '/' . rawurlencode(IdentityAgentRequest::sessionId($sessionId)) . '/refresh';
        $body = IdentityAgentRequest::refreshSessionBody($options);

        return IdentityAgentResponse::dataOrThrow($this->api->request('POST', $path, $body));
    }

    /**
     * Ends a session at once (logout). `$options`: `endReason`? (`logout`, the
     * default, or `ended_by_merchant`). Idempotent: returns `ended` (false
     * when the session was already over) and `session`.
     *
     * @param array{endReason?:string} $options
     * @return array<string,mixed>
     * @throws ConfigurationException when the request would be refused by the gateway.
     * @throws ApiException not found: HTTP 404 `identity.agent_session.not_found`.
     */
    public function endSession(string $sessionId, array $options = []): array
    {
        $path = self::SESSIONS . '/' . rawurlencode(IdentityAgentRequest::sessionId($sessionId)) . '/end';
        $body = IdentityAgentRequest::endSessionBody($options);

        return IdentityAgentResponse::dataOrThrow($this->api->request('POST', $path, $body));
    }

    /**
     * The durable record of your agent verifications, newest first. Filters:
     * `limit` (1-100, default 25), `cursor` (send `nextCursor()` back
     * unchanged), `classification`, `mandateId`, `action`, `recommendation`,
     * `sessionId`, `createdFrom`, `createdTo` (ISO 8601 string or `DateTimeInterface`, both
     * inclusive). A record holds ids, the classification, reason codes and the
     * mandate, hold and recommendation outcomes; never signature headers or
     * customer references.
     *
     * @param array<string,mixed> $filters
     * @throws ConfigurationException when a filter would be refused by the gateway.
     * @throws ApiException
     */
    public function listVerifications(array $filters = []): IdentityAgentMandatePage
    {
        $query = IdentityAgentRequest::verificationListQuery($filters);
        $response = $this->api->request('GET', self::VERIFICATIONS, null, $query === [] ? [] : ['query' => $query]);
        IdentityAgentResponse::rejectFailure($response);

        return new IdentityAgentMandatePage($response);
    }

    /**
     * One verification record by `verificationId`.
     *
     * @return array<string,mixed>
     * @throws ConfigurationException when the id is not an `agv_` id.
     * @throws ApiException not found: HTTP 404 `identity.agent_verification.not_found`.
     */
    public function getVerification(string $verificationId): array
    {
        $path = self::VERIFICATIONS . '/' . rawurlencode(IdentityAgentRequest::verificationId($verificationId));

        return IdentityAgentResponse::dataOrThrow($this->api->request('GET', $path));
    }

    /**
     * The agent policy chosen in the panel and its recent changes: `policy`
     * (`preset`, `version`, `changedBy`, `changedAt`, or null when none was
     * chosen: `verify()` then answers without a recommendation) and `history`
     * (newest first). Read only: the policy is changed in the panel.
     *
     * @return array<string,mixed>
     * @throws ApiException
     */
    public function getPolicy(): array
    {
        return IdentityAgentResponse::dataOrThrow($this->api->request('GET', self::POLICY));
    }

    /**
     * The agent emergency stop of your account: `suspended`, `version`,
     * `changedBy`, `changedAt`, `reason` and `history` (recent changes, newest
     * first). Never changed: `suspended` false, the other members null,
     * `history` empty.
     *
     * @return array<string,mixed>
     * @throws ApiException
     */
    public function getEmergencyStop(): array
    {
        return IdentityAgentResponse::dataOrThrow($this->api->request('GET', self::EMERGENCY_STOP));
    }

    /**
     * Turns the agent emergency stop on or off. `$request`: `suspended`,
     * `reason`? (at most 256 characters; required when turning it on). While
     * on, no agent debit, hold, confirmation, commit, session open or session
     * refresh happens (`agent_operations_suspended`); {@see verify()} still
     * returns evidence. Ending sessions, revoking mandates and releasing holds
     * keep working. Returns the stop view plus `changed` (false when it already
     * was in that state).
     *
     * @param array{suspended:bool, reason?:string} $request
     * @return array<string,mixed>
     * @throws ConfigurationException when `reason` is missing while turning the stop on.
     * @throws ApiException
     */
    public function setEmergencyStop(array $request): array
    {
        $body = IdentityAgentRequest::emergencyStopBody($request);

        return IdentityAgentResponse::dataOrThrow($this->api->request('PUT', self::EMERGENCY_STOP, $body));
    }

    /**
     * Facts about one agent publisher registered for your account, not a
     * score: `issuerId`, `keyId`, `firstSeenAt`, `lastSeenAt`, `last24h`,
     * `last30d`, `windowCapped`, `mandateRefusals` and `sessionsEnded` (counts
     * by reason), `invalidConfirmations`, `computedAt`. `$options`: `keyId`?
     * (facts for that signing key only).
     *
     * @param array{keyId?:string} $options
     * @return array<string,mixed>
     * @throws ConfigurationException when the id is not well formed.
     * @throws ApiException a publisher that is not registered: HTTP 404 `identity.agent_history.issuer_not_found`.
     */
    public function getIssuerHistory(string $issuerId, array $options = []): array
    {
        $path = self::ISSUERS . rawurlencode(IdentityAgentRequest::issuerId($issuerId)) . '/history';
        $query = IdentityAgentRequest::issuerHistoryQuery($options);

        return IdentityAgentResponse::dataOrThrow($this->api->request('GET', $path, null, $query === [] ? [] : ['query' => $query]));
    }

    /**
     * The host names of your agent endpoints (MCP / API servers): `items`
     * (`id`, `domain`, `createdBy`, `createdAt`) and `maxItems`. A verify
     * signature whose `@authority` is one of them (or one of your identity SDK
     * origins) is accepted. Passkey origins are not affected.
     *
     * @return array<string,mixed>
     * @throws ApiException
     */
    public function listEndpointDomains(): array
    {
        return IdentityAgentResponse::dataOrThrow($this->api->request('GET', self::ENDPOINT_DOMAINS));
    }

    /**
     * Adds an agent endpoint domain. `$request`: `domain`, a host name with an
     * optional port; no scheme, path, wildcard or IP address (refused before
     * sending). Returns `added` (false when already registered) and `domain`.
     *
     * @param array{domain:string} $request
     * @return array<string,mixed>
     * @throws ConfigurationException when the domain would be refused by the server.
     * @throws ApiException at most 50 per account: HTTP 409 `identity.agent_endpoint_domain.limit_reached`.
     */
    public function addEndpointDomain(array $request): array
    {
        $body = IdentityAgentRequest::endpointDomainBody($request);

        return IdentityAgentResponse::dataOrThrow($this->api->request('POST', self::ENDPOINT_DOMAINS, $body));
    }

    /**
     * Removes an agent endpoint domain (by its `id`); the next verification no
     * longer accepts it. Returns `removed` and `domain`.
     *
     * @return array<string,mixed>
     * @throws ConfigurationException when the id is not a UUID.
     * @throws ApiException not found: HTTP 404 `identity.agent_endpoint_domain.not_found`.
     */
    public function removeEndpointDomain(string $domainId): array
    {
        $path = self::ENDPOINT_DOMAINS . '/' . rawurlencode(IdentityAgentRequest::endpointDomainId($domainId));

        return IdentityAgentResponse::dataOrThrow($this->api->request('DELETE', $path));
    }

    /**
     * The shared agent publisher directory kept by Lunixi: `items`
     * (`directoryId`, `displayName`, `issuerId`, `signatureAgent`,
     * `keyDirectoryUrl`, `status` `listed` | `suspended`, `enabled`,
     * `issuerStatus`, `updatedAt`), listed entries plus the ones your account
     * enabled.
     *
     * @return array<string,mixed>
     * @throws ApiException
     */
    public function listPublisherDirectory(): array
    {
        return IdentityAgentResponse::dataOrThrow($this->api->request('GET', self::PUBLISHER_DIRECTORY));
    }

    /**
     * Enables a directory publisher for your account (registers it without
     * manual setup). Returns `changed` (false when already enabled) and `entry`.
     *
     * @return array<string,mixed>
     * @throws ConfigurationException when the id is not well formed.
     * @throws ApiException HTTP 404 `identity.agent_publisher_directory.not_found`, 409
     *     `identity.agent_publisher_directory.entry_suspended` or `identity.agent_publisher_directory.issuer_conflict`.
     */
    public function enablePublisherDirectoryEntry(string $directoryId): array
    {
        $path = self::PUBLISHER_DIRECTORY . '/' . rawurlencode(IdentityAgentRequest::directoryId($directoryId)) . '/enable';

        return IdentityAgentResponse::dataOrThrow($this->api->request('POST', $path));
    }

    /**
     * Disables a directory publisher for your account (the publisher becomes
     * inactive). Returns `changed` and `directoryId`.
     *
     * @return array<string,mixed>
     * @throws ConfigurationException when the id is not well formed.
     * @throws ApiException an entry your account did not enable: HTTP 404 `identity.agent_publisher_directory.not_enabled`.
     */
    public function disablePublisherDirectoryEntry(string $directoryId): array
    {
        $path = self::PUBLISHER_DIRECTORY . '/' . rawurlencode(IdentityAgentRequest::directoryId($directoryId));

        return IdentityAgentResponse::dataOrThrow($this->api->request('DELETE', $path));
    }
}
