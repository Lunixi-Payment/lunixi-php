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
    /** The `status` filter of a mandate's reservations (`rejected` holds are not listed). */
    private const RESERVATION_FILTER_STATUSES = ['reserved', 'committed', 'released', 'expired'];
    private const VERIFICATION_FILTERS = ['limit', 'cursor', 'classification', 'mandateId', 'action', 'recommendation', 'createdFrom', 'createdTo'];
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

        return $out;
    }

    /**
     * Body of `POST /api/v1/identity/agents/reservations/{reservationId}/commit`:
     * `{ amount?, argumentsDigest?, idempotencyKey, confirmation? }`. `amount`
     * and `argumentsDigest` must be the ones the reservation was made with;
     * `confirmation` is the passkey assertion of a challenge made for this
     * reservation.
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

        return $out;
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
     * `{ subject: { type: 'account', id }, agent: { issuerId, actorId? },
     *    limits: { perTransactionMax, totalMax, currency, maxCount? },
     *    scope?: { productContexts?, recipientRefs? }, validFrom?, validUntil,
     *    actions?, tools?, audience?, velocity?, confirmationAbove?, confirmation? }`.
     * `perTransactionMax` cannot exceed `totalMax` (compared exactly). A
     * mandate without `actions`, `tools`, `audience`, `velocity` and
     * `confirmationAbove` behaves as before. `confirmation` is the passkey
     * assertion of a challenge made with the same body.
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

        $agent = self::closed($body['agent'] ?? null, 'agent', ['issuerId', 'actorId']);
        $outAgent = ['issuerId' => self::text($agent['issuerId'] ?? null, 'agent.issuerId', self::AGENT_ID, null, true)];
        $actorId = self::text($agent['actorId'] ?? null, 'agent.actorId', self::AGENT_ID);
        if ($actorId !== null) {
            $outAgent['actorId'] = $actorId;
        }

        $limits = self::closed($body['limits'] ?? null, 'limits', ['perTransactionMax', 'totalMax', 'currency', 'maxCount']);
        $perTransactionMax = Money::positive($limits['perTransactionMax'] ?? null, 'limits.perTransactionMax');
        $totalMax = Money::positive($limits['totalMax'] ?? null, 'limits.totalMax');
        if (Money::compare($perTransactionMax, $totalMax) > 0) {
            throw new ConfigurationException('limits.perTransactionMax cannot exceed limits.totalMax.');
        }
        $outLimits = [
            'perTransactionMax' => $perTransactionMax,
            'totalMax' => $totalMax,
            'currency' => self::currency($limits['currency'] ?? null, 'limits.currency'),
        ];
        if (array_key_exists('maxCount', $limits)) {
            $count = $limits['maxCount'];
            if (!is_int($count) || $count < 1 || $count > self::MAX_COUNT) {
                throw new ConfigurationException('limits.maxCount must be an integer from 1 to ' . self::MAX_COUNT . '.');
            }
            $outLimits['maxCount'] = $count;
        }

        $out = ['subject' => ['type' => 'account', 'id' => $subjectId], 'agent' => $outAgent, 'limits' => $outLimits];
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
        if (array_key_exists('confirmation', $body)) {
            $out['confirmation'] = self::confirmation($body['confirmation']);
        }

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
     * Filters of `agentMandates->list()`: `limit` (1-100), `cursor`, `status`.
     *
     * @param mixed $filters
     * @return array<string,int|string>
     */
    public static function mandateListQuery($filters): array
    {
        $query = self::closed($filters ?? [], 'agentMandates.list filters', ['limit', 'cursor', 'status']);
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
     * `classification`, `mandateId`, `action`, `recommendation`, `createdFrom`,
     * `createdTo` (ISO 8601 string or `DateTimeInterface`; `createdFrom` not
     * after `createdTo`).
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
     * `actions`: 1-50 `{ code, attributes?, limits?, requiresConfirmation? }`,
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
            $action = self::closed($entry, $field, ['code', 'attributes', 'limits', 'requiresConfirmation']);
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
