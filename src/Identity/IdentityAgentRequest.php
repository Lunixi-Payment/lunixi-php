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
    private const MAX_SIGNATURE_HEADER = 8192;
    private const MAX_AUTHORITY = 255;
    private const MAX_PATH = 2048;
    private const MAX_CURSOR = 512;
    private const MAX_REASON = 256;
    private const MAX_REFERENCE = 256;
    private const MAX_RECIPIENTS = 50;
    private const MAX_COUNT = 1000000;
    private const MAX_PAGE = 100;

    private const SIGNATURE_FIELDS = ['signature', 'signatureInput', 'signatureAgent', 'method', 'authority', 'path', 'query'];
    private const CONTEXT_FIELDS = ['toolName', 'productContext', 'recipientRef'];

    private function __construct()
    {
    }

    /**
     * Body of `POST /api/v1/identity/agents/verify`.
     *
     * `surface` and `idempotencyKey` (8-128 of `A-Z a-z 0-9 . _ : -`) are
     * required. `mandateId` needs `amount`; `amount` and `currency` go together.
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
        $hasAmount = self::given($body['amount'] ?? null);
        if (isset($out['mandateId']) && !$hasAmount) {
            throw new ConfigurationException('amount is required with mandateId.');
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
            if (!is_bool($body['consume'])) {
                throw new ConfigurationException('consume must be a boolean.');
            }
            $out['consume'] = $body['consume'];
        }

        return $out;
    }

    /**
     * Body of `POST /api/v1/identity/agent-mandates`:
     * `{ subject: { type: 'account', id }, agent: { issuerId, actorId? },
     *    limits: { perTransactionMax, totalMax, currency, maxCount? },
     *    scope?: { productContexts?, recipientRefs? }, validFrom?, validUntil }`.
     * `perTransactionMax` cannot exceed `totalMax` (compared exactly).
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

        return $out;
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
            $limit = $query['limit'];
            if (!is_int($limit) || $limit < 1 || $limit > self::MAX_PAGE) {
                throw new ConfigurationException('limit must be an integer from 1 to ' . self::MAX_PAGE . '.');
            }
            $out['limit'] = $limit;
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
        if (!is_string($value) || preg_match(self::UUID, trim($value)) !== 1) {
            throw new ConfigurationException('mandateId must be a UUID.');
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
        $proof = self::closed($value, 'agentProof.httpSignature', self::SIGNATURE_FIELDS);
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
        $context = self::closed($value, 'context', self::CONTEXT_FIELDS);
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
        $recipientRef = self::reference($context['recipientRef'] ?? null, 'context.recipientRef', false);
        if ($recipientRef !== null) {
            $out['recipientRef'] = $recipientRef;
        }

        return $out === [] ? null : $out;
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
    private static function listOf($value, string $field, int $max): array
    {
        if (!is_array($value) || !self::isList($value) || count($value) > $max) {
            throw new ConfigurationException($field . ' must be a list of at most ' . $max . ' entries.');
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
