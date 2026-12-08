<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Identity;

use Lunixi\Sdk\Commerce\Money;
use Lunixi\Sdk\Exception\ConfigurationException;

/**
 * Request checks of the agent routes (`agents->verify()`, `agentMandates->*`).
 *
 * The rules mirror the gateway and identity validation of
 * `POST /api/v1/identity/agents/verify` and `/api/v1/identity/agent-mandates`
 * so that a request the gateway would refuse fails before it leaves the
 * process. Errors name the field, never its value: signature headers,
 * customer and recipient references stay out of messages.
 *
 * Amounts are canonical minor-unit strings (`"12500"`); they are never
 * turned into numbers. Same rules as the Node SDK `identity/agent-request.js`.
 *
 * @internal Used by {@see IdentityAgentsClient} and {@see IdentityAgentMandatesClient}.
 */
final class IdentityAgentRequest
{
    private const IDEMPOTENCY_KEY = '/^[A-Za-z0-9._:-]{8,128}$/D';
    private const TOOL_NAME = '~^[A-Za-z0-9._:/-]{1,128}$~D';
    private const AGENT_ID = '~^[A-Za-z0-9._:/@-]{1,128}$~D';
    private const METHOD = '/^[A-Za-z]{1,16}$/D';
    private const CURRENCY = '/^[A-Z]{3}$/D';
    /** No leading or trailing whitespace, 1-256 characters (identity REF pattern). */
    private const REFERENCE = '/(*UCP)^[^\s](?:[^\n\r\x{2028}\x{2029}]{0,254}[^\s])?$/uD';
    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD';
    /** `<family>.<type>` or `custom:<name>`; a well-formed code outside the catalog is accepted. */
    private const ACTION_CODE = '/^(?:[a-z][a-z0-9_]{0,31}\.[a-z][a-z0-9_]{0,63}|custom:[a-z0-9][a-z0-9._-]{0,63})$/D';
    private const ARGUMENTS_DIGEST = '/^sha256:[0-9a-f]{64}$/D';
    /** One `Content-Digest` member computed by you: `sha-256=:<base64>:` or `sha-512=:<base64>:`. */
    private const BODY_DIGEST = '~^(?:sha-256|sha-512)=:[A-Za-z0-9+/]+={0,2}:$~D';
    private const BASE64URL = '/^[A-Za-z0-9_-]+$/D';
    private const VERIFICATION_ID = '/^agv_[0-9a-f]{32}$/D';
    // An agent session token: `ags_` + base64url of 32 bytes. A secret: never echoed in an error.
    private const SESSION_TOKEN = '/^ags_[A-Za-z0-9_-]{43}$/D';
    // The signing key id (`keyid`) of an agent call: 1-128 visible ASCII characters.
    private const AGENT_KEY_ID = '/^[\x21-\x7e]{1,128}$/D';
    // Characters a masked recipient display cannot hold (C0 / C1 controls, line and paragraph separators).
    private const DISPLAY_CONTROL = '/[\x{0000}-\x{001f}\x{007f}-\x{009f}\x{2028}\x{2029}]/u';
    private const DISPLAY_TRIM = '/(*UCP)^[\s\x{FEFF}]+|[\s\x{FEFF}]+$/u';
    private const MIN_SESSION_TTL = 60;
    private const MAX_SESSION_TTL = 86400;
    private const MIN_SESSION_IDLE = 60;
    private const MAX_SESSION_IDLE = 3600;
    private const SESSION_FILTER_STATUSES = ['active', 'ended', 'expired'];
    private const MAX_SIGNATURE_HEADER = 8192;
    private const MAX_BODY_DIGEST = 160;
    private const MAX_AUTHORITY = 255;
    private const MAX_PATH = 2048;
    private const MAX_CURSOR = 512;
    private const MAX_REASON = 256;
    private const MAX_REFERENCE = 256;
    private const MAX_RECIPIENTS = 50;
    private const MAX_COUNT = 1000000;
    private const MAX_PAGE = 100;
    private const MIN_RESERVE_TTL = 10;
    private const MAX_RESERVE_TTL = 900;
    private const MAX_LOOKBACK_DAYS = 3660;
    private const MAX_ACTIONS = 50;
    private const MAX_TOOLS = 50;
    private const MAX_LIST_REFS = 50;
    private const MAX_AUDIENCE = 260;
    private const MAX_VELOCITY_RULES = 5;
    private const MIN_VELOCITY_WINDOW = 60;
    private const MAX_VELOCITY_WINDOW = 2678400;
    /** Passkey assertion and key sizes (base64url characters), as the gateway checks them. */
    private const MAX_CREDENTIAL_ID = 1364;
    private const MAX_CLIENT_DATA = 4096;
    private const MAX_AUTHENTICATOR_DATA = 2048;
    private const MAX_ASSERTION_SIGNATURE = 1024;
    private const MAX_JWK_MEMBER = 700;
    private const MAX_JWK_ALG = 16;
    private const MAX_JWK_KID = 128;
    private const MAX_RP_ID = 253;
    private const JWK_KEY_TYPES = ['EC', 'RSA', 'OKP'];
    private const JWK_CURVES = ['P-256', 'Ed25519'];
    /** The members each algorithm needs (the server checks the key itself). */
    private const JWK_SHAPES = [
        'ES256' => ['kty' => 'EC', 'crv' => 'P-256', 'members' => ['x', 'y']],
        'RS256' => ['kty' => 'RSA', 'crv' => null, 'members' => ['n', 'e']],
        'EdDSA' => ['kty' => 'OKP', 'crv' => 'Ed25519', 'members' => ['x']],
    ];
    /** A mandate is granted to the publisher's agent; the server refuses `agent.actorId` on creation. */
    private const AGENT_ACTOR_NOT_SUPPORTED = "agent.actorId is not supported: a mandate is granted to the publisher's agent (agent.issuerId).";
    /** The `status` filter of a mandate's reservations (`rejected` holds are not listed). */
    private const RESERVATION_FILTER_STATUSES = ['reserved', 'committed', 'released', 'expired'];
    /** A publisher directory entry id (lower case, digits, `.` `_` `-`; at most 64). */
    private const DIRECTORY_ID = '/^[a-z0-9][a-z0-9._-]{0,63}$/D';
    /** One label of an agent endpoint domain (the server's rule). */
    private const DOMAIN_LABEL = '/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D';
    private const MAX_DOMAIN_INPUT = 260;
    private const MAX_DOMAIN_HOST = 253;
    private const NO_MONEY_LIMITS = 'limits.perTransactionMax, limits.totalMax and limits.currency are required unless actions lists only '
        . 'catalog actions that carry no amount (a no-money mandate).';
    private const VERIFICATION_FILTERS = [
        'limit', 'cursor', 'classification', 'mandateId', 'action', 'recommendation', 'sessionId', 'createdFrom', 'createdTo',
    ];
    private const ALLOW_LIST_FIELDS = ['recipientRefs', 'instrumentRefs', 'institutionRefs'];

    private function __construct()
    {
    }

    /**
     * Body of `POST /api/v1/identity/agents/verify`.
     *
     * `surface` and `idempotencyKey` (8-128 of `A-Z a-z 0-9 . _ : -`) are
     * required. `mandateId` needs `amount` unless `action` is given (an action
     * that moves no money); `amount` and `currency` go together. `reserve` and
     * `consume` cannot both be true; `reserveTtlSeconds` (10-900) only with
     * `reserve: true`.
     *
     * @param mixed $request
     * @return array<string,mixed>
     */
    public static function verifyBody($request): array
    {
        $body = self::closed($request, 'agents.verify request', IdentityAgentValues::IDENTITY_AGENT_VERIFY_FIELDS);
        $out = [
            'agentProof' => self::agentProof($body['agentProof'] ?? null),
            'surface' => self::oneOf($body['surface'] ?? null, 'surface', IdentityAgentValues::IDENTITY_AGENT_SURFACES),
            'idempotencyKey' => self::text($body['idempotencyKey'] ?? null, 'idempotencyKey', self::IDEMPOTENCY_KEY, null, true),
        ];
        if (self::given($body['mandateId'] ?? null)) {
            $out['mandateId'] = self::mandateId($body['mandateId']);
        }
        $action = self::text($body['action'] ?? null, 'action', self::ACTION_CODE);
        $hasAmount = self::given($body['amount'] ?? null);
        if (isset($out['mandateId']) && $action === null && !$hasAmount) {
            throw new ConfigurationException('amount is required with mandateId unless action is given.');
        }
        if ($hasAmount !== self::given($body['currency'] ?? null)) {
            throw new ConfigurationException('amount and currency go together.');
        }
        if ($hasAmount) {
            $out['amount'] = Money::positive($body['amount'], 'amount');
            $out['currency'] = self::currency($body['currency'], 'currency');
        }
        $subjectRef = self::reference($body['subjectRef'] ?? null, 'subjectRef', false);
        if ($subjectRef !== null) {
            $out['subjectRef'] = $subjectRef;
        }
        $context = self::verifyContext($body['context'] ?? null);
        if ($context !== null) {
            $out['context'] = $context;
        }
        if (array_key_exists('consume', $body)) {
            $out['consume'] = self::boolean($body['consume'], 'consume');
        }
        if (array_key_exists('reserve', $body)) {
            $out['reserve'] = self::boolean($body['reserve'], 'reserve');
        }
        if (($out['reserve'] ?? false) === true && ($out['consume'] ?? false) === true) {
            throw new ConfigurationException('reserve and consume cannot both be true.');
        }
        if (array_key_exists('reserveTtlSeconds', $body)) {
            if (($out['reserve'] ?? false) !== true) {
                throw new ConfigurationException('reserveTtlSeconds is only accepted with reserve: true.');
            }
            $out['reserveTtlSeconds'] = self::integer($body['reserveTtlSeconds'], 'reserveTtlSeconds', self::MIN_RESERVE_TTL, self::MAX_RESERVE_TTL);
        }
        if ($action !== null) {
            $out['action'] = $action;
        }
        $digest = self::text($body['argumentsDigest'] ?? null, 'argumentsDigest', self::ARGUMENTS_DIGEST);
        if ($digest !== null) {
            $out['argumentsDigest'] = $digest;
        }
        if (self::given($body['sessionToken'] ?? null)) {
            $out['sessionToken'] = self::sessionToken($body['sessionToken']);
        }
        if (array_key_exists('include', $body)) {
            $include = self::verifyInclude($body['include']);
            if ($include !== []) {
                $out['include'] = $include;
            }
        }

        return $out;
    }

    /**
     * `include` of `agents->verify()`: a list of distinct `trust` /
     * `agentHistory`. An empty list is not sent.
     *
     * @param mixed $value
     * @return list<string>
     */
    public static function verifyInclude($value): array
    {
        $values = IdentityAgentValues::IDENTITY_AGENT_VERIFY_INCLUDE_VALUES;
        $entries = self::listOf($value, 'include', count($values));
        $seen = [];
        foreach ($entries as $index => $entry) {
            $field = 'include[' . $index . ']';
            self::oneOf($entry, $field, $values);
            if (in_array($entry, $seen, true)) {
                throw new ConfigurationException($field . ' is listed twice.');
            }
            $seen[] = $entry;
        }

        return $seen;
    }

    /**
     * An agent session token (`ags_` + 43 base64url characters), as the agent
     * presented it. The error names the field only: the token is a secret.
     *
     * @param mixed $value
     */
    public static function sessionToken($value, string $field = 'sessionToken'): string
    {
        if (!is_string($value) || preg_match(self::SESSION_TOKEN, $value) !== 1) {
            throw new ConfigurationException($field . ' has an invalid format.');
        }

        return $value;
    }

    /**
     * An agent session id: the `session.id` of `agents->openSession()`.
     *
     * @param mixed $value
     */
    public static function sessionId($value): string
    {
        return self::uuid($value, 'sessionId');
    }

    /**
     * Body of `POST /api/v1/identity/agents/sessions`: `{ agentProof, surface,
     * mandateId, subjectRef, idempotencyKey, ttlSeconds?, idleTimeoutSeconds?,
     * context?: { toolName? } }`. `ttlSeconds` 60-86400 (server default 900),
     * `idleTimeoutSeconds` 60-3600.
     *
     * @param mixed $request
     * @return array<string,mixed>
     */
    public static function openSessionBody($request): array
    {
        $body = self::closed($request, 'agents.openSession request', IdentityAgentValues::IDENTITY_AGENT_SESSION_OPEN_FIELDS);
        if (!array_key_exists('agentProof', $body)) {
            throw new ConfigurationException('agentProof is required.');
        }
        $out = [
            'agentProof' => self::agentProof($body['agentProof']),
            'surface' => self::oneOf($body['surface'] ?? null, 'surface', IdentityAgentValues::IDENTITY_AGENT_SURFACES),
            'mandateId' => self::mandateId($body['mandateId'] ?? null),
            'subjectRef' => (string) self::reference($body['subjectRef'] ?? null, 'subjectRef', true),
            'idempotencyKey' => (string) self::text($body['idempotencyKey'] ?? null, 'idempotencyKey', self::IDEMPOTENCY_KEY, null, true),
        ];
        if (array_key_exists('ttlSeconds', $body)) {
            $out['ttlSeconds'] = self::integer($body['ttlSeconds'], 'ttlSeconds', self::MIN_SESSION_TTL, self::MAX_SESSION_TTL);
        }
        if (array_key_exists('idleTimeoutSeconds', $body)) {
            $out['idleTimeoutSeconds'] = self::integer($body['idleTimeoutSeconds'], 'idleTimeoutSeconds', self::MIN_SESSION_IDLE, self::MAX_SESSION_IDLE);
        }
        if (array_key_exists('context', $body)) {
            $context = self::closed($body['context'], 'context', IdentityAgentValues::IDENTITY_AGENT_SESSION_OPEN_CONTEXT_FIELDS);
            $toolName = self::text($context['toolName'] ?? null, 'context.toolName', self::TOOL_NAME);
            if ($toolName !== null) {
                $out['context'] = ['toolName' => $toolName];
            }
        }

        return $out;
    }

    /**
     * Body of `POST /api/v1/identity/agents/sessions/introspect`:
     * `{ sessionToken, agentProof? }`.
     *
     * @param mixed $request
     * @return array<string,mixed>
     */
    public static function introspectSessionBody($request): array
    {
        $body = self::closed($request, 'agents.introspectSession request', IdentityAgentValues::IDENTITY_AGENT_SESSION_INTROSPECT_FIELDS);
        if (!self::given($body['sessionToken'] ?? null)) {
            throw new ConfigurationException('sessionToken is required.');
        }
        $out = ['sessionToken' => self::sessionToken($body['sessionToken'])];
        if (array_key_exists('agentProof', $body)) {
            $out['agentProof'] = self::agentProof($body['agentProof']);
        }

        return $out;
    }

    /**
     * Body of `POST /api/v1/identity/agents/sessions/{sessionId}/refresh`:
     * `{ idempotencyKey, ttlSeconds? }` (60-86400).
     *
     * @param mixed $options
     * @return array<string,int|string>
     */
    public static function refreshSessionBody($options): array
    {
        $body = self::closed($options, 'agents.refreshSession options', IdentityAgentValues::IDENTITY_AGENT_SESSION_REFRESH_FIELDS);
        $out = ['idempotencyKey' => (string) self::text($body['idempotencyKey'] ?? null, 'idempotencyKey', self::IDEMPOTENCY_KEY, null, true)];
        if (array_key_exists('ttlSeconds', $body)) {
            $out['ttlSeconds'] = self::integer($body['ttlSeconds'], 'ttlSeconds', self::MIN_SESSION_TTL, self::MAX_SESSION_TTL);
        }

        return $out;
    }

    /**
     * Body of `POST /api/v1/identity/agents/sessions/{sessionId}/end`:
     * `{ endReason? }` (`logout` by default, or `ended_by_merchant`). Without a
     * reason the body is `{}`.
     *
     * @param mixed $options
     * @return array<string,string>|\stdClass
     */
    public static function endSessionBody($options)
    {
        $body = self::closed($options ?? [], 'agents.endSession options', IdentityAgentValues::IDENTITY_AGENT_SESSION_END_FIELDS);
        if (!self::given($body['endReason'] ?? null)) {
            return new \stdClass();
        }

        return ['endReason' => self::oneOf($body['endReason'], 'endReason', IdentityAgentValues::IDENTITY_AGENT_SESSION_REQUESTED_END_REASONS)];
    }

    /**
     * Filters of `agentMandates->listSessions()`: `limit` (1-100), `cursor`,
     * `status` (`active`, `ended`, `expired`).
     *
     * @param mixed $filters
     * @return array<string,int|string>
     */
    public static function sessionListQuery($filters): array
    {
        $query = self::closed($filters ?? [], 'agentMandates.listSessions filters', ['limit', 'cursor', 'status']);
        $out = [];
        if (array_key_exists('limit', $query)) {
            $out['limit'] = self::pageLimit($query['limit']);
        }
        $cursor = self::text($query['cursor'] ?? null, 'cursor', null, self::MAX_CURSOR);
        if ($cursor !== null) {
            $out['cursor'] = $cursor;
        }
        if (self::given($query['status'] ?? null)) {
            $out['status'] = self::oneOf($query['status'], 'status', self::SESSION_FILTER_STATUSES);
        }

        return $out;
    }

    /**
     * Body of `POST /api/v1/identity/agents/reservations/{reservationId}/commit`:
     * `{ amount?, argumentsDigest?, idempotencyKey, confirmation?, currency?,
     * action?, recipientRef?, agentKeyId? }`. `amount` and `argumentsDigest`
     * must be the ones the reservation was made with; `confirmation` is the
     * passkey assertion of a challenge made for this reservation. `currency`,
     * `action`, `recipientRef` (hashed by the server, not stored) and
     * `agentKeyId` (the signing key id of the agent call that runs the tool)
     * are checked only when sent: each must match the hold.
     *
     * @param mixed $options
     * @return array<string,mixed>
     */
    public static function commitReservationBody($options): array
    {
        $body = self::closed($options, 'agents.commitReservation options', IdentityAgentValues::IDENTITY_AGENT_RESERVATION_COMMIT_FIELDS);
        $out = [];
        if (self::given($body['amount'] ?? null)) {
            $out['amount'] = Money::positive($body['amount'], 'amount');
        }
        $digest = self::text($body['argumentsDigest'] ?? null, 'argumentsDigest', self::ARGUMENTS_DIGEST);
        if ($digest !== null) {
            $out['argumentsDigest'] = $digest;
        }
        $out['idempotencyKey'] = (string) self::text($body['idempotencyKey'] ?? null, 'idempotencyKey', self::IDEMPOTENCY_KEY, null, true);
        if (array_key_exists('confirmation', $body)) {
            $out['confirmation'] = self::confirmation($body['confirmation']);
        }
        $binding = [
            'currency' => self::text($body['currency'] ?? null, 'currency', self::CURRENCY),
            'action' => self::text($body['action'] ?? null, 'action', self::ACTION_CODE),
            'recipientRef' => self::reference($body['recipientRef'] ?? null, 'recipientRef', false),
            'agentKeyId' => self::text($body['agentKeyId'] ?? null, 'agentKeyId', self::AGENT_KEY_ID),
        ];
        foreach ($binding as $key => $value) {
            if ($value !== null) {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    /**
     * Body of `POST /api/v1/identity/agents/reservations/{reservationId}/confirmation-challenge`:
     * `{ recipientDisplay? }`. Null (or no `recipientDisplay`) sends no body.
     *
     * @param mixed $options
     * @return array<string,string>|null
     */
    public static function reservationChallengeBody($options): ?array
    {
        if ($options === null) {
            return null;
        }
        $body = self::closed(
            $options,
            'agents.createReservationConfirmationChallenge options',
            IdentityAgentValues::IDENTITY_AGENT_RESERVATION_CHALLENGE_FIELDS
        );
        if (!array_key_exists('recipientDisplay', $body)) {
            return null;
        }

        return ['recipientDisplay' => self::recipientDisplay($body['recipientDisplay'])];
    }

    /**
     * `recipientDisplay`: the recipient as you show it to the user, masked by
     * you (`TR** **** **** **** **** **26`, `A*** Y****`). A string of 1-128
     * characters (UTF-16 units, after trimming), no control characters and at
     * most 6 digits: an unmasked account, card or phone number is refused. The
     * error never contains the value. Sent as given.
     *
     * @param mixed $value
     */
    public static function recipientDisplay($value): string
    {
        if (!is_string($value)) {
            throw new ConfigurationException('recipientDisplay must be a string.');
        }
        $max = IdentityAgentValues::IDENTITY_AGENT_RECIPIENT_DISPLAY_MAX_LENGTH;
        $display = preg_replace(self::DISPLAY_TRIM, '', $value);
        if (!is_string($display)) {
            throw new ConfigurationException('recipientDisplay has an invalid format.');
        }
        if ($display === '' || self::utf16Length($value) > $max) {
            throw new ConfigurationException('recipientDisplay must be 1 to ' . $max . ' characters.');
        }
        if (preg_match(self::DISPLAY_CONTROL, $display) !== 0) {
            throw new ConfigurationException('recipientDisplay has an invalid format.');
        }
        $digits = preg_match_all('/\p{Nd}/u', $display);
        $maxDigits = IdentityAgentValues::IDENTITY_AGENT_RECIPIENT_DISPLAY_MAX_DIGITS;
        if ($digits === false || $digits > $maxDigits) {
            throw new ConfigurationException('recipientDisplay must be masked: at most ' . $maxDigits . ' digits.');
        }

        return $value;
    }

    private static function utf16Length(string $value): int
    {
        if (function_exists('mb_convert_encoding')) {
            return intdiv(strlen((string) mb_convert_encoding($value, 'UTF-16LE', 'UTF-8')), 2);
        }

        return self::length($value);
    }

    /**
     * Body of `POST /api/v1/identity/agents/reservations/{reservationId}/confirm`:
     * `{ confirmation, idempotencyKey }`. `confirmation` is required here.
     *
     * @param mixed $options
     * @return array<string,mixed>
     */
    public static function confirmReservationBody($options): array
    {
        $body = self::closed($options, 'agents.confirmReservation options', IdentityAgentValues::IDENTITY_AGENT_RESERVATION_CONFIRM_FIELDS);
        if (!array_key_exists('confirmation', $body)) {
            throw new ConfigurationException('confirmation is required.');
        }

        return [
            'confirmation' => self::confirmation($body['confirmation']),
            'idempotencyKey' => (string) self::text($body['idempotencyKey'] ?? null, 'idempotencyKey', self::IDEMPOTENCY_KEY, null, true),
        ];
    }

    /**
     * `confirmation`: the passkey assertion your page obtained from the user,
     * `{ type: 'webauthn', challengeId, credentialId, clientDataJSON,
     * authenticatorData, signature }`. The SDK checks the shape and the sizes
     * only; the server verifies the assertion.
     *
     * @param mixed $value
     * @return array<string,string>
     */
    public static function confirmation($value, string $field = 'confirmation'): array
    {
        $confirmation = self::closed($value, $field, IdentityAgentValues::IDENTITY_AGENT_CONFIRMATION_FIELDS);
        if (($confirmation['type'] ?? null) !== 'webauthn') {
            throw new ConfigurationException($field . '.type must be webauthn.');
        }

        return [
            'type' => 'webauthn',
            'challengeId' => self::uuid($confirmation['challengeId'] ?? null, $field . '.challengeId'),
            'credentialId' => (string) self::base64url($confirmation['credentialId'] ?? null, $field . '.credentialId', self::MAX_CREDENTIAL_ID),
            'clientDataJSON' => (string) self::base64url($confirmation['clientDataJSON'] ?? null, $field . '.clientDataJSON', self::MAX_CLIENT_DATA),
            'authenticatorData' => (string) self::base64url($confirmation['authenticatorData'] ?? null, $field . '.authenticatorData', self::MAX_AUTHENTICATOR_DATA),
            'signature' => (string) self::base64url($confirmation['signature'] ?? null, $field . '.signature', self::MAX_ASSERTION_SIGNATURE),
        ];
    }

    /**
     * Body of `POST /api/v1/identity/agents/reservations/{reservationId}/release`:
     * `{ idempotencyKey }`.
     *
     * @param mixed $options
     * @return array<string,string>
     */
    public static function releaseReservationBody($options): array
    {
        $body = self::closed($options, 'agents.releaseReservation options', IdentityAgentValues::IDENTITY_AGENT_RESERVATION_RELEASE_FIELDS);

        return ['idempotencyKey' => (string) self::text($body['idempotencyKey'] ?? null, 'idempotencyKey', self::IDEMPOTENCY_KEY, null, true)];
    }

    /**
     * A reservation id: the `mandateReservation.reservationId` of `agents->verify()`.
     *
     * @param mixed $value
     */
    public static function reservationId($value): string
    {
        return self::uuid($value, 'reservationId');
    }

    /**
     * Body of `POST /api/v1/identity/agent-mandates`:
     * `{ subject: { type: 'account', id }, agent: { issuerId },
     *    limits: { perTransactionMax, totalMax, currency, maxCount? },
     *    scope?: { productContexts?, recipientRefs? }, validFrom?, validUntil,
     *    actions?, tools?, audience?, velocity?, confirmationAbove?, integrity?,
     *    confirmation? }`.
     * `perTransactionMax` cannot exceed `totalMax` (compared exactly). A
     * mandate without `actions`, `tools`, `audience`, `velocity` and
     * `confirmationAbove` behaves as before. `integrity: { requireBodyBound }`
     * (a boolean, required inside `integrity`) asks for agent signatures that
     * cover the request body. `confirmation` is the passkey assertion of a
     * challenge made with the same body.
     *
     * @param mixed $request
     * @return array<string,mixed>
     */
    public static function createMandateBody($request): array
    {
        $body = self::closed($request, 'agentMandates.create request', IdentityAgentValues::IDENTITY_AGENT_MANDATE_CREATE_FIELDS);

        $subject = self::closed($body['subject'] ?? null, 'subject', ['type', 'id']);
        if (($subject['type'] ?? null) !== 'account') {
            throw new ConfigurationException('subject.type must be account.');
        }
        $subjectId = self::reference($subject['id'] ?? null, 'subject.id', true);

        $rawAgent = $body['agent'] ?? null;
        if (($rawAgent instanceof \stdClass && property_exists($rawAgent, 'actorId'))
            || (is_array($rawAgent) && array_key_exists('actorId', $rawAgent))) {
            throw new ConfigurationException(self::AGENT_ACTOR_NOT_SUPPORTED);
        }
        $agent = self::closed($rawAgent, 'agent', ['issuerId']);
        $outAgent = ['issuerId' => self::text($agent['issuerId'] ?? null, 'agent.issuerId', self::AGENT_ID, null, true)];

        $outLimits = self::mandateLimits($body);

        $out = ['subject' => ['type' => 'account', 'id' => $subjectId], 'agent' => $outAgent];
        if ($outLimits !== null) {
            $out['limits'] = $outLimits;
        }
        if (array_key_exists('scope', $body)) {
            $out['scope'] = self::scope($body['scope']);
        }
        $validFrom = self::instant($body['validFrom'] ?? null, 'validFrom', false);
        if ($validFrom !== null) {
            $out['validFrom'] = $validFrom;
        }
        $out['validUntil'] = self::instant($body['validUntil'] ?? null, 'validUntil', true);
        if (array_key_exists('actions', $body)) {
            $out['actions'] = self::actions($body['actions']);
        }
        if (array_key_exists('tools', $body)) {
            $tools = self::listOf($body['tools'], 'tools', self::MAX_TOOLS, 1);
            foreach ($tools as $index => $tool) {
                self::text($tool, 'tools[' . $index . ']', self::TOOL_NAME, null, true);
            }
            $out['tools'] = $tools;
        }
        $audience = self::text($body['audience'] ?? null, 'audience', null, self::MAX_AUDIENCE);
        if ($audience !== null) {
            $out['audience'] = $audience;
        }
        if (array_key_exists('velocity', $body)) {
            $out['velocity'] = self::velocity($body['velocity']);
        }
        if (array_key_exists('confirmationAbove', $body)) {
            $out['confirmationAbove'] = self::nonnegativeMinor($body['confirmationAbove'], 'confirmationAbove');
        }
        if (array_key_exists('integrity', $body)) {
            $integrity = self::closed($body['integrity'], 'integrity', IdentityAgentValues::IDENTITY_AGENT_MANDATE_INTEGRITY_FIELDS);
            $out['integrity'] = [
                'requireBodyBound' => self::boolean($integrity['requireBodyBound'] ?? null, 'integrity.requireBodyBound'),
            ];
        }
        if (array_key_exists('delegation', $body)) {
            $out['delegation'] = self::delegationSettings($body['delegation']);
        }
        if (!isset($out['limits']['perTransactionMax'])) {
            self::checkNoMoneyRules($out);
        }
        if (array_key_exists('confirmation', $body)) {
            $out['confirmation'] = self::confirmation($body['confirmation']);
        }

        return $out;
    }

    /**
     * `limits` of a mandate. `perTransactionMax`, `totalMax` and `currency` go
     * together; all three (or `limits` itself) may be left out only when
     * `actions` lists catalog actions alone (a no-money mandate; the server
     * checks that none carries an amount). Null when nothing is to be sent.
     *
     * @param array<string,mixed> $body
     * @return array<string,int|string>|null
     */
    private static function mandateLimits(array $body): ?array
    {
        $limits = array_key_exists('limits', $body)
            ? self::closed($body['limits'], 'limits', IdentityAgentValues::IDENTITY_AGENT_MANDATE_LIMITS_FIELDS)
            : [];
        $out = [];
        if (array_key_exists('perTransactionMax', $limits) || array_key_exists('totalMax', $limits) || array_key_exists('currency', $limits)) {
            $out['perTransactionMax'] = Money::positive($limits['perTransactionMax'] ?? null, 'limits.perTransactionMax');
            $out['totalMax'] = Money::positive($limits['totalMax'] ?? null, 'limits.totalMax');
            if (Money::compare($out['perTransactionMax'], $out['totalMax']) > 0) {
                throw new ConfigurationException('limits.perTransactionMax cannot exceed limits.totalMax.');
            }
            $out['currency'] = self::currency($limits['currency'] ?? null, 'limits.currency');
        } elseif (!self::onlyCatalogActions($body['actions'] ?? null)) {
            throw new ConfigurationException(self::NO_MONEY_LIMITS);
        }
        if (array_key_exists('maxCount', $limits)) {
            $count = $limits['maxCount'];
            if (!is_int($count) || $count < 1 || $count > self::MAX_COUNT) {
                throw new ConfigurationException('limits.maxCount must be an integer from 1 to ' . self::MAX_COUNT . '.');
            }
            $out['maxCount'] = $count;
        }

        return $out === [] ? null : $out;
    }

    /**
     * True for a non-empty `actions` list whose every code is in the action
     * catalog (no `custom:` code).
     *
     * @param mixed $actions
     */
    private static function onlyCatalogActions($actions): bool
    {
        if (!is_array($actions) || $actions === [] || !self::isList($actions)) {
            return false;
        }
        foreach ($actions as $action) {
            if ($action instanceof \stdClass) {
                $action = get_object_vars($action);
            }
            if (!is_array($action) || !in_array($action['code'] ?? null, IdentityAgentValues::IDENTITY_AGENT_ACTIONS, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * A no-money mandate cannot carry `confirmationAbove` or
     * `velocity[].maxAmount` (the server refuses them).
     *
     * @param array<string,mixed> $out
     */
    private static function checkNoMoneyRules(array $out): void
    {
        if (array_key_exists('confirmationAbove', $out)) {
            throw new ConfigurationException('confirmationAbove needs the money limits (limits.perTransactionMax, totalMax, currency).');
        }
        foreach ($out['velocity'] ?? [] as $index => $rule) {
            if (is_array($rule) && array_key_exists('maxAmount', $rule)) {
                throw new ConfigurationException(
                    'velocity[' . $index . '].maxAmount needs the money limits (limits.perTransactionMax, totalMax, currency).'
                );
            }
        }
    }

    /**
     * `delegation`: `allowed`, `maxDepth`? — `allowed: true` needs `maxDepth`
     * (1-3); `allowed: false` takes none.
     *
     * @param mixed $value
     * @return array<string,bool|int>
     */
    private static function delegationSettings($value): array
    {
        $delegation = self::closed($value, 'delegation', IdentityAgentValues::IDENTITY_AGENT_MANDATE_DELEGATION_FIELDS);
        $allowed = self::boolean($delegation['allowed'] ?? null, 'delegation.allowed');
        if (!$allowed) {
            if (array_key_exists('maxDepth', $delegation)) {
                throw new ConfigurationException('delegation.maxDepth is only accepted with allowed: true.');
            }

            return ['allowed' => false];
        }
        if (!array_key_exists('maxDepth', $delegation)) {
            throw new ConfigurationException('delegation.maxDepth is required with allowed: true.');
        }

        return [
            'allowed' => true,
            'maxDepth' => self::integer(
                $delegation['maxDepth'],
                'delegation.maxDepth',
                IdentityAgentValues::IDENTITY_AGENT_DELEGATION_MIN_DEPTH,
                IdentityAgentValues::IDENTITY_AGENT_DELEGATION_MAX_DEPTH
            ),
        ];
    }

    /**
     * Body of `POST /api/v1/identity/agent-mandates/{mandateId}/delegations`:
     * the create body of the delegated mandate, checked as
     * {@see createMandateBody()} does (`confirmation` is not accepted), plus
     * `agentProof` (the delegating agent's HTTP message signature, required)
     * and `idempotencyKey` (required).
     *
     * @param mixed $request
     * @return array<string,mixed>
     */
    public static function delegationBody($request): array
    {
        $body = self::closed($request, 'agentMandates.createDelegation request', IdentityAgentValues::IDENTITY_AGENT_DELEGATION_CREATE_FIELDS);
        if (!array_key_exists('agentProof', $body)) {
            throw new ConfigurationException('agentProof is required.');
        }
        $agentProof = self::agentProof($body['agentProof']);
        if (!is_array($agentProof) || !isset($agentProof['httpSignature'])) {
            throw new ConfigurationException('agentProof.httpSignature is required: the delegating agent signs the request.');
        }
        $idempotencyKey = self::text($body['idempotencyKey'] ?? null, 'idempotencyKey', self::IDEMPOTENCY_KEY, null, true);
        unset($body['agentProof'], $body['idempotencyKey']);
        $out = self::createMandateBody($body);
        $out['agentProof'] = $agentProof;
        $out['idempotencyKey'] = $idempotencyKey;

        return $out;
    }

    /**
     * Body of `POST /api/v1/identity/agent-mandates/confirmation-challenges`:
     * the create body you are about to send, checked as
     * {@see createMandateBody()} does. A `confirmation` member is not sent: the
     * challenge is bound to the body without it.
     *
     * @param mixed $request
     * @return array<string,mixed>
     */
    public static function mandateChallengeBody($request): array
    {
        if ($request instanceof \stdClass) {
            $request = get_object_vars($request);
        }
        if (is_array($request)) {
            unset($request['confirmation']);
        }

        return self::createMandateBody($request);
    }

    /**
     * Filters of `agentMandates->list()`: `limit` (1-100), `cursor`, `status`,
     * `parentMandateId` (the direct delegated mandates of one mandate).
     *
     * @param mixed $filters
     * @return array<string,int|string>
     */
    public static function mandateListQuery($filters): array
    {
        $query = self::closed($filters ?? [], 'agentMandates.list filters', ['limit', 'cursor', 'status', 'parentMandateId']);
        $out = [];
        if (array_key_exists('limit', $query)) {
            $out['limit'] = self::pageLimit($query['limit']);
        }
        $cursor = self::text($query['cursor'] ?? null, 'cursor', null, self::MAX_CURSOR);
        if ($cursor !== null) {
            $out['cursor'] = $cursor;
        }
        if (self::given($query['status'] ?? null)) {
            $out['status'] = self::oneOf($query['status'], 'status', IdentityAgentValues::IDENTITY_AGENT_MANDATE_STATUSES);
        }
        if (self::given($query['parentMandateId'] ?? null)) {
            $out['parentMandateId'] = self::uuid($query['parentMandateId'], 'parentMandateId');
        }

        return $out;
    }

    /**
     * Filters of `agentMandates->listReservations()`: `limit` (1-100),
     * `cursor`, `status` (`reserved`, `committed`, `released`, `expired`).
     *
     * @param mixed $filters
     * @return array<string,int|string>
     */
    public static function reservationListQuery($filters): array
    {
        $query = self::closed($filters ?? [], 'agentMandates.listReservations filters', ['limit', 'cursor', 'status']);
        $out = [];
        if (array_key_exists('limit', $query)) {
            $out['limit'] = self::pageLimit($query['limit']);
        }
        $cursor = self::text($query['cursor'] ?? null, 'cursor', null, self::MAX_CURSOR);
        if ($cursor !== null) {
            $out['cursor'] = $cursor;
        }
        if (self::given($query['status'] ?? null)) {
            $out['status'] = self::oneOf($query['status'], 'status', self::RESERVATION_FILTER_STATUSES);
        }

        return $out;
    }

    /**
     * Filters of `agents->listVerifications()`: `limit` (1-100), `cursor`,
     * `classification`, `mandateId`, `action`, `recommendation`, `sessionId`,
     * `createdFrom`, `createdTo` (ISO 8601 string or `DateTimeInterface`;
     * `createdFrom` not after `createdTo`).
     *
     * @param mixed $filters
     * @return array<string,int|string>
     */
    public static function verificationListQuery($filters): array
    {
        $query = self::closed($filters ?? [], 'agents.listVerifications filters', self::VERIFICATION_FILTERS);
        $out = [];
        if (array_key_exists('limit', $query)) {
            $out['limit'] = self::pageLimit($query['limit']);
        }
        $cursor = self::text($query['cursor'] ?? null, 'cursor', null, self::MAX_CURSOR);
        if ($cursor !== null) {
            $out['cursor'] = $cursor;
        }
        if (self::given($query['classification'] ?? null)) {
            $out['classification'] = self::oneOf($query['classification'], 'classification', IdentityAgentValues::IDENTITY_AGENT_CLASSIFICATIONS);
        }
        if (self::given($query['mandateId'] ?? null)) {
            $out['mandateId'] = self::mandateId($query['mandateId']);
        }
        $action = self::text($query['action'] ?? null, 'action', self::ACTION_CODE);
        if ($action !== null) {
            $out['action'] = $action;
        }
        if (self::given($query['recommendation'] ?? null)) {
            $out['recommendation'] = self::oneOf(
                $query['recommendation'],
                'recommendation',
                IdentityAgentValues::IDENTITY_AGENT_RECOMMENDATION_DECISIONS
            );
        }
        if (self::given($query['sessionId'] ?? null)) {
            $out['sessionId'] = self::sessionId($query['sessionId']);
        }
        foreach (['createdFrom', 'createdTo'] as $name) {
            $instant = self::instant($query[$name] ?? null, $name, false);
            if ($instant !== null) {
                $out[$name] = $instant;
            }
        }
        if (isset($out['createdFrom'], $out['createdTo'])
            && new \DateTimeImmutable((string) $out['createdFrom']) > new \DateTimeImmutable((string) $out['createdTo'])) {
            throw new ConfigurationException('createdFrom cannot be after createdTo.');
        }

        return $out;
    }

    /**
     * A verification id: the `verificationId` of `agents->verify()` (`agv_` +
     * 32 lowercase hex).
     *
     * @param mixed $value
     */
    public static function verificationId($value): string
    {
        if (!is_string($value) || preg_match(self::VERIFICATION_ID, trim($value)) !== 1) {
            throw new ConfigurationException('verificationId has an invalid format.');
        }

        return trim($value);
    }

    /**
     * A confirmation key id: the `id` `agentConfirmationKeys->register()` returned.
     *
     * @param mixed $value
     */
    public static function confirmationKeyId($value): string
    {
        return self::uuid($value, 'keyId');
    }

    /**
     * Body of `POST /api/v1/identity/agent-confirmation-keys`:
     * `{ subject: { type: 'account', id }, credentialId, publicKey, algorithm,
     * rpId }`. `credentialId` is the passkey's raw id (base64url); `rpId` is the
     * domain the passkey belongs to, one of your registered domains.
     *
     * @param mixed $request
     * @return array<string,mixed>
     */
    public static function confirmationKeyRegisterBody($request): array
    {
        $body = self::closed($request, 'agentConfirmationKeys.register request', IdentityAgentValues::IDENTITY_AGENT_CONFIRMATION_KEY_REGISTER_FIELDS);
        $subject = self::subject($body['subject'] ?? null);
        $credentialId = (string) self::base64url($body['credentialId'] ?? null, 'credentialId', self::MAX_CREDENTIAL_ID);
        $algorithm = self::oneOf($body['algorithm'] ?? null, 'algorithm', IdentityAgentValues::IDENTITY_AGENT_CONFIRMATION_ALGORITHMS);
        $publicKey = self::publicKey($body['publicKey'] ?? null, $algorithm);
        $rpId = (string) self::text($body['rpId'] ?? null, 'rpId', null, self::MAX_RP_ID, true);

        return ['subject' => $subject, 'credentialId' => $credentialId, 'publicKey' => $publicKey, 'algorithm' => $algorithm, 'rpId' => $rpId];
    }

    /**
     * Body of `POST /api/v1/identity/agent-confirmation-keys/query`:
     * `{ subject, status?, limit?, cursor? }`. The customer id travels in the
     * body, never in the URL.
     *
     * @param mixed $request
     * @return array<string,mixed>
     */
    public static function confirmationKeyQuery($request): array
    {
        $body = self::closed($request, 'agentConfirmationKeys.list request', ['subject', 'status', 'limit', 'cursor']);
        $out = ['subject' => self::subject($body['subject'] ?? null)];
        if (self::given($body['status'] ?? null)) {
            $out['status'] = self::oneOf($body['status'], 'status', IdentityAgentValues::IDENTITY_AGENT_CONFIRMATION_KEY_STATUSES);
        }
        if (array_key_exists('limit', $body)) {
            $out['limit'] = self::pageLimit($body['limit']);
        }
        $cursor = self::text($body['cursor'] ?? null, 'cursor', null, self::MAX_CURSOR);
        if ($cursor !== null) {
            $out['cursor'] = $cursor;
        }

        return $out;
    }

    /**
     * @param mixed $value
     * @return array{type:string,id:string}
     */
    private static function subject($value): array
    {
        $subject = self::closed($value, 'subject', ['type', 'id']);
        if (($subject['type'] ?? null) !== 'account') {
            throw new ConfigurationException('subject.type must be account.');
        }

        return ['type' => 'account', 'id' => (string) self::reference($subject['id'] ?? null, 'subject.id', true)];
    }

    /**
     * `publicKey` of a confirmation key: a public JWK. A private member (`d` …)
     * is refused; `kty` and `crv` must match the algorithm (ES256: EC P-256 with
     * `x`, `y`; RS256: RSA with `n`, `e`; EdDSA: OKP Ed25519 with `x`).
     *
     * @param mixed $value
     * @return array<string,string>
     */
    private static function publicKey($value, string $algorithm): array
    {
        $jwk = self::closed($value, 'publicKey', IdentityAgentValues::IDENTITY_AGENT_CONFIRMATION_KEY_PUBLIC_KEY_FIELDS);
        $out = ['kty' => self::oneOf($jwk['kty'] ?? null, 'publicKey.kty', self::JWK_KEY_TYPES)];
        if (array_key_exists('crv', $jwk)) {
            $out['crv'] = self::oneOf($jwk['crv'], 'publicKey.crv', self::JWK_CURVES);
        }
        foreach (['x', 'y', 'n', 'e'] as $member) {
            $entry = self::base64url($jwk[$member] ?? null, 'publicKey.' . $member, self::MAX_JWK_MEMBER, false);
            if ($entry !== null) {
                $out[$member] = $entry;
            }
        }
        $alg = self::text($jwk['alg'] ?? null, 'publicKey.alg', null, self::MAX_JWK_ALG);
        if ($alg !== null) {
            $out['alg'] = $alg;
        }
        if (array_key_exists('use', $jwk)) {
            $out['use'] = self::oneOf($jwk['use'], 'publicKey.use', ['sig']);
        }
        $kid = self::text($jwk['kid'] ?? null, 'publicKey.kid', null, self::MAX_JWK_KID);
        if ($kid !== null) {
            $out['kid'] = $kid;
        }
        $shape = self::JWK_SHAPES[$algorithm];
        if ($out['kty'] !== $shape['kty'] || ($shape['crv'] !== null && ($out['crv'] ?? null) !== $shape['crv'])) {
            throw new ConfigurationException('publicKey does not match algorithm ' . $algorithm . '.');
        }
        foreach ($shape['members'] as $member) {
            if (!isset($out[$member])) {
                throw new ConfigurationException('publicKey.' . $member . ' is required for ' . $algorithm . '.');
            }
        }

        return $out;
    }

    /** @param mixed $value */
    private static function pageLimit($value): int
    {
        if (!is_int($value) || $value < 1 || $value > self::MAX_PAGE) {
            throw new ConfigurationException('limit must be an integer from 1 to ' . self::MAX_PAGE . '.');
        }

        return $value;
    }

    /** @param mixed $value */
    private static function base64url($value, string $field, int $max, bool $required = true): ?string
    {
        return self::text($value, $field, self::BASE64URL, $max, $required);
    }

    /**
     * Body of `POST /api/v1/identity/agent-mandates/search`: `subjectRef`
     * (required, your customer id), `status`?, `issuerId`?, `limit`? (1-100),
     * `cursor`?. The customer id travels in the body, never in the URL; the
     * error never contains it.
     *
     * @param mixed $request
     * @return array<string,mixed>
     */
    public static function mandateSearchBody($request): array
    {
        $body = self::closed($request, 'agentMandates.search request', IdentityAgentValues::IDENTITY_AGENT_MANDATE_SEARCH_FIELDS);
        $out = ['subjectRef' => (string) self::reference($body['subjectRef'] ?? null, 'subjectRef', true)];
        if (self::given($body['status'] ?? null)) {
            $out['status'] = self::oneOf($body['status'], 'status', IdentityAgentValues::IDENTITY_AGENT_MANDATE_STATUSES);
        }
        $issuerId = self::text($body['issuerId'] ?? null, 'issuerId', self::AGENT_ID);
        if ($issuerId !== null) {
            $out['issuerId'] = $issuerId;
        }
        if (array_key_exists('limit', $body)) {
            $out['limit'] = self::pageLimit($body['limit']);
        }
        $cursor = self::text($body['cursor'] ?? null, 'cursor', null, self::MAX_CURSOR);
        if ($cursor !== null) {
            $out['cursor'] = $cursor;
        }

        return $out;
    }

    /**
     * Body of `POST /api/v1/identity/agent-mandates/revoke-all`: exactly one of
     * `subjectRef` (your customer id; hashed by the server, never stored) or
     * `issuerId`, plus `reason`? (at most 256 characters). The error never
     * contains the customer id.
     *
     * @param mixed $request
     * @return array<string,string>
     */
    public static function revokeAllBody($request): array
    {
        $body = self::closed($request, 'agentMandates.revokeAll request', IdentityAgentValues::IDENTITY_AGENT_REVOKE_ALL_FIELDS);
        $subjectRef = self::reference($body['subjectRef'] ?? null, 'subjectRef', false);
        $issuerId = self::text($body['issuerId'] ?? null, 'issuerId', self::AGENT_ID);
        if (($subjectRef === null) === ($issuerId === null)) {
            throw new ConfigurationException('Exactly one of subjectRef or issuerId is required.');
        }
        $out = $subjectRef !== null ? ['subjectRef' => $subjectRef] : ['issuerId' => (string) $issuerId];
        $reason = self::text($body['reason'] ?? null, 'reason', null, self::MAX_REASON);
        if ($reason !== null) {
            $out['reason'] = $reason;
        }

        return $out;
    }

    /**
     * Body of `PUT /api/v1/identity/agents/policy/emergency-stop`: `suspended`,
     * `reason`? (at most 256 characters; required when turning the stop on).
     *
     * @param mixed $request
     * @return array<string,bool|string>
     */
    public static function emergencyStopBody($request): array
    {
        $body = self::closed($request, 'agents.setEmergencyStop request', IdentityAgentValues::IDENTITY_AGENT_EMERGENCY_STOP_FIELDS);
        $out = ['suspended' => self::boolean($body['suspended'] ?? null, 'suspended')];
        $reason = self::text($body['reason'] ?? null, 'reason', null, self::MAX_REASON, $out['suspended']);
        if ($reason !== null && trim($reason) !== '') {
            $out['reason'] = $reason;
        } elseif ($out['suspended']) {
            throw new ConfigurationException('reason is required.');
        }

        return $out;
    }

    /**
     * An agent publisher id: 1-128 of `A-Z a-z 0-9 . _ : / @ -`.
     *
     * @param mixed $value
     */
    public static function issuerId($value): string
    {
        return (string) self::text(is_string($value) ? trim($value) : $value, 'issuerId', self::AGENT_ID, null, true);
    }

    /**
     * Query of `agents->getIssuerHistory()`: `keyId`? (a signing key id of the
     * publisher, same format as `issuerId`).
     *
     * @param mixed $options
     * @return array<string,string>
     */
    public static function issuerHistoryQuery($options): array
    {
        $query = self::closed($options ?? [], 'agents.getIssuerHistory options', ['keyId']);
        $keyId = self::text($query['keyId'] ?? null, 'keyId', self::AGENT_ID);

        return $keyId === null ? [] : ['keyId' => $keyId];
    }

    /**
     * An agent endpoint domain, checked as the server does: a host name with
     * an optional port (`mcp.shop.example`, `api.shop.example:8443`); no
     * scheme, path, query, user info, whitespace, wildcard or IP address; at
     * least two labels of 1-63 `a-z 0-9 -` (not starting or ending with `-`),
     * at most 253 characters, the last label not all digits; port 1-65535
     * without a leading zero. Upper case and a trailing dot are accepted.
     * Returns the value as given.
     *
     * @param mixed $raw
     */
    public static function endpointDomain($raw): string
    {
        if (!is_string($raw) || trim($raw) === '') {
            throw new ConfigurationException('domain is required.');
        }
        if (self::length($raw) > self::MAX_DOMAIN_INPUT) {
            throw new ConfigurationException('domain is longer than ' . self::MAX_DOMAIN_INPUT . ' characters.');
        }
        $value = strtolower(trim($raw));
        if (strpos($value, '://') !== false) {
            throw new ConfigurationException('domain must not have a scheme (https://).');
        }
        if (preg_match('/\s/u', $value) === 1) {
            throw new ConfigurationException('domain must not contain whitespace.');
        }
        if (strpos($value, '*') !== false) {
            throw new ConfigurationException('domain must not be a wildcard.');
        }
        if (strpos($value, '@') !== false) {
            throw new ConfigurationException('domain must not contain user info.');
        }
        if (preg_match('~[/?#]~', $value) === 1) {
            throw new ConfigurationException('domain must not have a path, query or fragment.');
        }
        if (substr($value, 0, 1) === '[') {
            throw new ConfigurationException('domain must be a host name, not an IP address.');
        }
        $colon = strrpos($value, ':');
        if ($colon !== false) {
            $port = substr($value, $colon + 1);
            $value = substr($value, 0, $colon);
            if (preg_match('/^[0-9]{1,5}$/D', $port) !== 1 || (int) $port < 1 || (int) $port > 65535 || $port[0] === '0') {
                throw new ConfigurationException('domain has an invalid port.');
            }
            if (strpos($value, ':') !== false) {
                throw new ConfigurationException('domain must be a host name, not an IP address.');
            }
        }
        if (substr($value, -1) === '.') {
            $value = substr($value, 0, -1);
        }
        if (filter_var($value, FILTER_VALIDATE_IP) !== false) {
            throw new ConfigurationException('domain must be a host name, not an IP address.');
        }
        $labels = explode('.', $value);
        $invalid = $value === '' || strlen($value) > self::MAX_DOMAIN_HOST || count($labels) < 2
            || preg_match('/^[0-9]+$/D', $labels[count($labels) - 1]) === 1;
        foreach ($labels as $label) {
            if (preg_match(self::DOMAIN_LABEL, $label) !== 1) {
                $invalid = true;
            }
        }
        if ($invalid) {
            throw new ConfigurationException('domain has an invalid host name.');
        }

        return $raw;
    }

    /**
     * Body of `POST /api/v1/identity/agents/endpoint-domains`: `domain`.
     *
     * @param mixed $request
     * @return array<string,string>
     */
    public static function endpointDomainBody($request): array
    {
        $body = self::closed($request, 'agents.addEndpointDomain request', IdentityAgentValues::IDENTITY_AGENT_ENDPOINT_DOMAIN_FIELDS);

        return ['domain' => self::endpointDomain($body['domain'] ?? null)];
    }

    /**
     * An endpoint domain id: the `id` of a listed or added domain.
     *
     * @param mixed $value
     */
    public static function endpointDomainId($value): string
    {
        return self::uuid($value, 'domainId');
    }

    /**
     * A publisher directory entry id: 1-64 of `a-z 0-9 . _ -`, starting with a
     * letter or digit.
     *
     * @param mixed $value
     */
    public static function directoryId($value): string
    {
        return (string) self::text(is_string($value) ? trim($value) : $value, 'directoryId', self::DIRECTORY_ID, null, true);
    }

    /**
     * Body of `agentMandates->revoke()`: `{ reason? }` (at most 256 characters).
     * Without a reason the body is `{}`.
     *
     * @param mixed $options
     * @return array<string,string>|\stdClass
     */
    public static function revokeBody($options)
    {
        $body = self::closed($options ?? [], 'agentMandates.revoke options', ['reason']);
        $reason = self::text($body['reason'] ?? null, 'reason', null, self::MAX_REASON);

        return $reason === null ? new \stdClass() : ['reason' => $reason];
    }

    /**
     * A mandate id: the UUID the create call returned.
     *
     * @param mixed $value
     */
    public static function mandateId($value): string
    {
        return self::uuid($value, 'mandateId');
    }

    /** @param mixed $value */
    private static function uuid($value, string $field): string
    {
        if (!is_string($value) || preg_match(self::UUID, trim($value)) !== 1) {
            throw new ConfigurationException($field . ' must be a UUID.');
        }

        return trim($value);
    }

    /**
     * `agentProof`: only an HTTP message signature forwarded exactly as it
     * reached your server. None (or an empty array) means "no proof" and is
     * sent as `{}`: the answer then carries classification `none`.
     *
     * @param mixed $value
     * @return array<string,mixed>|\stdClass
     */
    private static function agentProof($value)
    {
        if ($value === null) {
            return new \stdClass();
        }
        if ((!is_array($value) && !$value instanceof \stdClass) || (is_array($value) && $value !== [] && self::isList($value))) {
            throw new ConfigurationException('agentProof must be an object.');
        }
        $members = $value instanceof \stdClass ? get_object_vars($value) : $value;
        if (isset($members['botTrust'])) {
            throw new ConfigurationException(
                'agentProof.botTrust is not accepted by agents.verify: only an HTTP message signature (agentProof.httpSignature) is '
                . '(the gateway answers 400 identity.agent_verify.proof_type_unsupported).'
            );
        }
        $proof = self::closed($members, 'agentProof', ['httpSignature', 'botTrust']);

        return isset($proof['httpSignature']) ? ['httpSignature' => self::httpSignature($proof['httpSignature'])] : new \stdClass();
    }

    /**
     * @param mixed $value
     * @return array<string,string>
     */
    private static function httpSignature($value): array
    {
        $proof = self::closed($value, 'agentProof.httpSignature', IdentityAgentValues::IDENTITY_AGENT_HTTP_SIGNATURE_FIELDS);
        $out = [];
        foreach (['signature', 'signatureInput', 'signatureAgent'] as $header) {
            $entry = self::text($proof[$header] ?? null, 'agentProof.httpSignature.' . $header, null, self::MAX_SIGNATURE_HEADER);
            if ($entry !== null) {
                $out[$header] = $entry;
            }
        }
        $out['method'] = strtoupper((string) self::text($proof['method'] ?? null, 'agentProof.httpSignature.method', self::METHOD, null, true));
        $out['authority'] = (string) self::text($proof['authority'] ?? null, 'agentProof.httpSignature.authority', null, self::MAX_AUTHORITY, true);
        $path = (string) self::text($proof['path'] ?? null, 'agentProof.httpSignature.path', null, self::MAX_PATH, true);
        if ($path[0] !== '/') {
            throw new ConfigurationException('agentProof.httpSignature.path must start with "/".');
        }
        $out['path'] = $path;
        $query = self::text($proof['query'] ?? null, 'agentProof.httpSignature.query', null, self::MAX_PATH);
        if ($query !== null) {
            $out['query'] = $query[0] === '?' ? substr($query, 1) : $query;
        }
        $contentDigest = self::text($proof['contentDigest'] ?? null, 'agentProof.httpSignature.contentDigest', null, self::MAX_SIGNATURE_HEADER);
        if ($contentDigest !== null) {
            $out['contentDigest'] = $contentDigest;
        }
        $bodyDigest = self::text($proof['bodyDigest'] ?? null, 'agentProof.httpSignature.bodyDigest', self::BODY_DIGEST, self::MAX_BODY_DIGEST);
        if ($bodyDigest !== null) {
            $out['bodyDigest'] = $bodyDigest;
        }

        return $out;
    }

    /**
     * @param mixed $value
     * @return array<string,string>|null
     */
    private static function verifyContext($value): ?array
    {
        if ($value === null) {
            return null;
        }
        $context = self::closed($value, 'context', IdentityAgentValues::IDENTITY_AGENT_VERIFY_CONTEXT_FIELDS);
        $out = [];
        $toolName = self::text($context['toolName'] ?? null, 'context.toolName', self::TOOL_NAME);
        if ($toolName !== null) {
            $out['toolName'] = $toolName;
        }
        if (self::given($context['productContext'] ?? null)) {
            $out['productContext'] = self::oneOf(
                $context['productContext'],
                'context.productContext',
                IdentityAgentValues::IDENTITY_AGENT_PRODUCT_CONTEXTS
            );
        }
        foreach (['recipientRef', 'accountRef'] as $name) {
            $reference = self::reference($context[$name] ?? null, 'context.' . $name, false);
            if ($reference !== null) {
                $out[$name] = $reference;
            }
        }
        if (array_key_exists('lookbackDays', $context)) {
            $out['lookbackDays'] = self::integer($context['lookbackDays'], 'context.lookbackDays', 0, self::MAX_LOOKBACK_DAYS);
        }
        foreach (['instrumentRef', 'institutionRef'] as $name) {
            $reference = self::reference($context[$name] ?? null, 'context.' . $name, false);
            if ($reference !== null) {
                $out[$name] = $reference;
            }
        }

        return $out === [] ? null : $out;
    }

    /**
     * `actions`: 1-50 `{ code, attributes?, limits?, requiresConfirmation?, requireBodyBound? }`,
     * each code once.
     *
     * @param mixed $value
     * @return list<array<string,mixed>>
     */
    private static function actions($value): array
    {
        $entries = self::listOf($value, 'actions', self::MAX_ACTIONS, 1);
        $seen = [];
        $out = [];
        foreach ($entries as $index => $entry) {
            $field = 'actions[' . $index . ']';
            $action = self::closed($entry, $field, IdentityAgentValues::IDENTITY_AGENT_MANDATE_ACTION_FIELDS);
            $code = (string) self::text($action['code'] ?? null, $field . '.code', self::ACTION_CODE, null, true);
            if (isset($seen[$code])) {
                throw new ConfigurationException($field . '.code is listed twice.');
            }
            $seen[$code] = true;
            $rule = ['code' => $code];
            if (array_key_exists('attributes', $action)) {
                $rule['attributes'] = self::actionAttributes($action['attributes'], $field . '.attributes');
            }
            if (array_key_exists('limits', $action)) {
                $rule['limits'] = self::actionLimits($action['limits'], $field . '.limits');
            }
            if (array_key_exists('requiresConfirmation', $action)) {
                $rule['requiresConfirmation'] = self::boolean($action['requiresConfirmation'], $field . '.requiresConfirmation');
            }
            if (array_key_exists('requireBodyBound', $action)) {
                $rule['requireBodyBound'] = self::boolean($action['requireBodyBound'], $field . '.requireBodyBound');
            }
            $out[] = $rule;
        }

        return $out;
    }

    /**
     * `attributes` of an action outside the catalog: `{ nature?, limitForms?, risk?, reversible? }`.
     *
     * @param mixed $value
     * @return array<string,mixed>|\stdClass
     */
    private static function actionAttributes($value, string $field)
    {
        $attributes = self::closed($value, $field, ['nature', 'limitForms', 'risk', 'reversible']);
        $out = [];
        if (array_key_exists('nature', $attributes)) {
            $out['nature'] = self::oneOf($attributes['nature'], $field . '.nature', IdentityAgentValues::IDENTITY_AGENT_ACTION_NATURES);
        }
        if (array_key_exists('limitForms', $attributes)) {
            $forms = IdentityAgentValues::IDENTITY_AGENT_ACTION_LIMIT_FORMS;
            $entries = self::listOf($attributes['limitForms'], $field . '.limitForms', count($forms), 1);
            foreach ($entries as $index => $entry) {
                self::oneOf($entry, $field . '.limitForms[' . $index . ']', $forms);
            }
            $out['limitForms'] = $entries;
        }
        if (array_key_exists('risk', $attributes)) {
            $out['risk'] = self::oneOf($attributes['risk'], $field . '.risk', IdentityAgentValues::IDENTITY_AGENT_ACTION_RISKS);
        }
        if (array_key_exists('reversible', $attributes)) {
            $out['reversible'] = self::boolean($attributes['reversible'], $field . '.reversible');
        }

        return $out === [] ? new \stdClass() : $out;
    }

    /**
     * `limits` of one action: `{ perTransactionMax?, totalMax?, maxCount?,
     * dataScope?: { accountRefs?, lookbackDays? }, allowList?: { recipientRefs?,
     * instrumentRefs?, institutionRefs? } }`. Amounts in the mandate currency.
     *
     * @param mixed $value
     * @return array<string,mixed>|\stdClass
     */
    private static function actionLimits($value, string $field)
    {
        $limits = self::closed($value, $field, ['perTransactionMax', 'totalMax', 'maxCount', 'dataScope', 'allowList']);
        $out = [];
        if (array_key_exists('perTransactionMax', $limits)) {
            $out['perTransactionMax'] = Money::positive($limits['perTransactionMax'], $field . '.perTransactionMax');
        }
        if (array_key_exists('totalMax', $limits)) {
            $out['totalMax'] = Money::positive($limits['totalMax'], $field . '.totalMax');
        }
        if (isset($out['perTransactionMax'], $out['totalMax']) && Money::compare($out['perTransactionMax'], $out['totalMax']) > 0) {
            throw new ConfigurationException($field . '.perTransactionMax cannot exceed ' . $field . '.totalMax.');
        }
        if (array_key_exists('maxCount', $limits)) {
            $out['maxCount'] = self::integer($limits['maxCount'], $field . '.maxCount', 1, self::MAX_COUNT);
        }
        if (array_key_exists('dataScope', $limits)) {
            $scope = self::closed($limits['dataScope'], $field . '.dataScope', ['accountRefs', 'lookbackDays']);
            $outScope = [];
            if (array_key_exists('accountRefs', $scope)) {
                $outScope['accountRefs'] = self::referenceList($scope['accountRefs'], $field . '.dataScope.accountRefs');
            }
            if (array_key_exists('lookbackDays', $scope)) {
                $outScope['lookbackDays'] = self::integer($scope['lookbackDays'], $field . '.dataScope.lookbackDays', 1, self::MAX_LOOKBACK_DAYS);
            }
            if ($outScope === []) {
                throw new ConfigurationException($field . '.dataScope needs accountRefs or lookbackDays.');
            }
            $out['dataScope'] = $outScope;
        }
        if (array_key_exists('allowList', $limits)) {
            $list = self::closed($limits['allowList'], $field . '.allowList', self::ALLOW_LIST_FIELDS);
            $outList = [];
            foreach (self::ALLOW_LIST_FIELDS as $name) {
                if (array_key_exists($name, $list)) {
                    $outList[$name] = self::referenceList($list[$name], $field . '.allowList.' . $name);
                }
            }
            if ($outList === []) {
                throw new ConfigurationException($field . '.allowList needs recipientRefs, instrumentRefs or institutionRefs.');
            }
            $out['allowList'] = $outList;
        }

        return $out === [] ? new \stdClass() : $out;
    }

    /**
     * `velocity`: 1-5 `{ windowSeconds, maxAmount?, maxCount? }`, each window
     * once, at least one limit.
     *
     * @param mixed $value
     * @return list<array<string,int|string>>
     */
    private static function velocity($value): array
    {
        $entries = self::listOf($value, 'velocity', self::MAX_VELOCITY_RULES, 1);
        $windows = [];
        $out = [];
        foreach ($entries as $index => $entry) {
            $field = 'velocity[' . $index . ']';
            $rule = self::closed($entry, $field, ['windowSeconds', 'maxAmount', 'maxCount']);
            $window = self::integer($rule['windowSeconds'] ?? null, $field . '.windowSeconds', self::MIN_VELOCITY_WINDOW, self::MAX_VELOCITY_WINDOW);
            if (isset($windows[$window])) {
                throw new ConfigurationException($field . '.windowSeconds is listed twice.');
            }
            $windows[$window] = true;
            $outRule = ['windowSeconds' => $window];
            if (array_key_exists('maxAmount', $rule)) {
                $outRule['maxAmount'] = Money::positive($rule['maxAmount'], $field . '.maxAmount');
            }
            if (array_key_exists('maxCount', $rule)) {
                $outRule['maxCount'] = self::integer($rule['maxCount'], $field . '.maxCount', 1, self::MAX_COUNT);
            }
            if (count($outRule) === 1) {
                throw new ConfigurationException($field . ' needs maxAmount or maxCount.');
            }
            $out[] = $outRule;
        }

        return $out;
    }

    /**
     * A list of 1-50 references.
     *
     * @param mixed $value
     * @return list<string>
     */
    private static function referenceList($value, string $field): array
    {
        $entries = self::listOf($value, $field, self::MAX_LIST_REFS, 1);
        foreach ($entries as $index => $entry) {
            self::reference($entry, $field . '[' . $index . ']', true);
        }

        return $entries;
    }

    /** @param mixed $value */
    private static function nonnegativeMinor($value, string $field): string
    {
        if (!is_string($value) || preg_match('/^(0|[1-9][0-9]*)$/D', $value) !== 1) {
            throw new ConfigurationException($field . ' must be a canonical minor-unit integer string.');
        }

        return Money::nonnegative($value, $field);
    }

    /** @param mixed $value */
    private static function integer($value, string $field, int $min, int $max): int
    {
        if (!is_int($value) || $value < $min || $value > $max) {
            throw new ConfigurationException($field . ' must be an integer from ' . $min . ' to ' . $max . '.');
        }

        return $value;
    }

    /** @param mixed $value */
    private static function boolean($value, string $field): bool
    {
        if (!is_bool($value)) {
            throw new ConfigurationException($field . ' must be a boolean.');
        }

        return $value;
    }

    /**
     * @param mixed $value
     * @return array<string,list<string>>|\stdClass
     */
    private static function scope($value)
    {
        $scope = self::closed($value, 'scope', ['productContexts', 'recipientRefs']);
        $out = [];
        $contexts = IdentityAgentValues::IDENTITY_AGENT_PRODUCT_CONTEXTS;
        if (array_key_exists('productContexts', $scope)) {
            $entries = self::listOf($scope['productContexts'], 'scope.productContexts', count($contexts));
            foreach ($entries as $index => $entry) {
                self::oneOf($entry, 'scope.productContexts[' . $index . ']', $contexts);
            }
            $out['productContexts'] = $entries;
        }
        if (array_key_exists('recipientRefs', $scope)) {
            $entries = self::listOf($scope['recipientRefs'], 'scope.recipientRefs', self::MAX_RECIPIENTS);
            foreach ($entries as $index => $entry) {
                self::reference($entry, 'scope.recipientRefs[' . $index . ']', true);
            }
            $out['recipientRefs'] = $entries;
        }

        return $out === [] ? new \stdClass() : $out;
    }

    /**
     * An ISO 8601 timestamp: a `DateTimeInterface` (sent in UTC with
     * milliseconds) or a string as given.
     *
     * @param mixed $value
     */
    private static function instant($value, string $field, bool $required): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return (clone $value)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
        }
        $instant = self::text($value, $field, null, 40, $required);
        if ($instant !== null && strtotime($instant) === false) {
            throw new ConfigurationException($field . ' must be an ISO 8601 timestamp.');
        }

        return $instant;
    }

    /**
     * @param mixed $value
     * @return list<mixed>
     */
    private static function listOf($value, string $field, int $max, int $min = 0): array
    {
        if (!is_array($value) || !self::isList($value) || count($value) > $max || count($value) < $min) {
            throw new ConfigurationException(
                $min > 0
                    ? $field . ' must be a list of ' . $min . ' to ' . $max . ' entries.'
                    : $field . ' must be a list of at most ' . $max . ' entries.'
            );
        }

        return array_values($value);
    }

    /**
     * An associative array (or `stdClass`) with only the listed keys; null
     * members are dropped.
     *
     * @param mixed        $value
     * @param list<string> $allowed
     * @return array<string,mixed>
     */
    private static function closed($value, string $field, array $allowed): array
    {
        if ($value instanceof \stdClass) {
            $value = get_object_vars($value);
        }
        if (!is_array($value) || ($value !== [] && self::isList($value))) {
            throw new ConfigurationException($field . ' must be an object.');
        }
        $out = [];
        foreach ($value as $key => $entry) {
            if (!is_string($key) || !in_array($key, $allowed, true)) {
                throw new ConfigurationException($field . ' does not accept ' . (is_string($key) ? $key : 'numeric keys') . '.');
            }
            if ($entry !== null) {
                $out[$key] = $entry;
            }
        }

        return $out;
    }

    /**
     * A string field: absent / null / '' is null (or "is required").
     *
     * @param mixed $value
     */
    private static function text($value, string $field, ?string $pattern = null, ?int $max = null, bool $required = false): ?string
    {
        if (!self::given($value)) {
            if ($required) {
                throw new ConfigurationException($field . ' is required.');
            }

            return null;
        }
        if (!is_string($value)) {
            throw new ConfigurationException($field . ' must be a string.');
        }
        if ($max !== null && self::length($value) > $max) {
            throw new ConfigurationException($field . ' is longer than ' . $max . ' characters.');
        }
        if ($pattern !== null && preg_match($pattern, $value) !== 1) {
            throw new ConfigurationException($field . ' has an invalid format.');
        }

        return $value;
    }

    /** @param mixed $value */
    private static function reference($value, string $field, bool $required): ?string
    {
        return self::text($value, $field, self::REFERENCE, self::MAX_REFERENCE, $required);
    }

    /** @param mixed $value */
    private static function currency($value, string $field): string
    {
        return (string) self::text($value, $field, self::CURRENCY, null, true);
    }

    /**
     * @param mixed        $value
     * @param list<string> $allowed
     */
    private static function oneOf($value, string $field, array $allowed): string
    {
        if (!is_string($value) || !in_array($value, $allowed, true)) {
            throw new ConfigurationException($field . ' must be one of ' . implode(', ', $allowed) . '.');
        }

        return $value;
    }

    /** @param mixed $value */
    private static function given($value): bool
    {
        return $value !== null && $value !== '';
    }

    private static function length(string $value): int
    {
        return function_exists('mb_strlen') ? (int) mb_strlen($value, 'UTF-8') : strlen($value);
    }

    /** @param array<mixed> $value */
    private static function isList(array $value): bool
    {
        $expected = 0;
        foreach ($value as $key => $_) {
            if ($key !== $expected++) {
                return false;
            }
        }

        return true;
    }
}
