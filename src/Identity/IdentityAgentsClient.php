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
     * `action`?, `argumentsDigest`?. Only an HTTP message signature is accepted as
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
     * `idempotencyKey`, `confirmation`?; `amount` and `argumentsDigest` must be
     * the ones of the hold. `confirmation` is the user's passkey assertion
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
     * hold (its amount, currency, action and arguments digest). Valid for 5
     * minutes and never past the hold's expiry. Returns `challengeId`,
     * `challenge` (base64url: pass it to the passkey prompt on your page),
     * `purpose` (`reservation_commit`) and `expiresAt`; then send the assertion
     * with `challengeId` as `confirmation` to {@see commitReservation()}.
     *
     * @return array<string,mixed>
     * @throws ConfigurationException when the reservation id is not a UUID.
     * @throws ApiException not found: HTTP 404 `identity.agent_mandate.reservation_not_found`;
     *     a hold that is no longer open: HTTP 409 `identity.agent_mandate.reservation_not_open`.
     */
    public function createReservationConfirmationChallenge(string $reservationId): array
    {
        $path = self::RESERVATIONS . rawurlencode(IdentityAgentRequest::reservationId($reservationId)) . '/confirmation-challenge';

        return IdentityAgentResponse::dataOrThrow($this->api->request('POST', $path));
    }

    /**
     * The durable record of your agent verifications, newest first. Filters:
     * `limit` (1-100, default 25), `cursor` (send `nextCursor()` back
     * unchanged), `classification`, `mandateId`, `action`, `recommendation`,
     * `createdFrom`, `createdTo` (ISO 8601 string or `DateTimeInterface`, both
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
}
