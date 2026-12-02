<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Fraud;

use Lunixi\Sdk\ApiClient;
use Lunixi\Sdk\Exception\ConfigurationException;

/**
 * UK APP reimbursement claims.
 *
 * Opening a claim is the only claim action available with an API key; the
 * assessment, approval, milestones and clock stops are done in the panel.
 */
final class FraudUkClaimsClient
{
    private const PATH = '/api/v1/fraud/uk-claims';
    private const ACTOR_ID_PATTERN = '/^[A-Za-z0-9._@+-]{1,64}$/';
    private const POSITIVE_MINOR = '/^[1-9][0-9]*$/';
    private const NONNEGATIVE_MINOR = '/^(0|[1-9][0-9]*)$/';

    private ApiClient $api;

    public function __construct(ApiClient $api)
    {
        $this->api = $api;
    }

    /**
     * Records a UK APP reimbursement claim and returns the claim view (`id`,
     * `caseId`, `regime`, `claimState`, `amounts`, `deadlines`, `deadlineAlerts`,
     * `channel: "api"`).
     *
     * `$actorId` is sent as `X-Actor-Id`: the analyst recording the claim. It is
     * required with an API key and is stored as your declaration. Sending the
     * same `externalClaimRef` again returns the existing claim.
     *
     * @param array<string,mixed> $claim
     * @return array<string,mixed>
     */
    public function open(array $claim, string $actorId): array
    {
        $actor = trim($actorId);
        if (preg_match(self::ACTOR_ID_PATTERN, $actor) !== 1) {
            throw new ConfigurationException(
                'actorId (X-Actor-Id) is required: the analyst recording the claim, 1-64 characters of letters, digits and . _ @ + -'
            );
        }
        self::validate($claim);

        $response = $this->api->request('POST', self::PATH, $claim, ['actorId' => $actor]);

        return isset($response['data']) && is_array($response['data']) ? $response['data'] : [];
    }

    /** @param array<string,mixed> $claim */
    private static function validate(array $claim): void
    {
        self::rejectUnknown($claim, UkClaimValues::UK_CLAIM_FIELDS, 'UK claim');
        if (!isset($claim['role'])) {
            throw new ConfigurationException('role is required (sending | receiving).');
        }
        self::oneOf($claim['role'], UkClaimValues::UK_CLAIM_ROLES, 'role');
        self::iso($claim['reportedAt'] ?? null, 'reportedAt');
        foreach ([
            'payerType' => UkClaimValues::UK_CLAIM_PAYER_TYPES,
            'reportedBy' => UkClaimValues::UK_CLAIM_REPORTED_BY,
            'scamType' => UkClaimValues::UK_CLAIM_SCAM_TYPES,
        ] as $field => $values) {
            if (array_key_exists($field, $claim)) {
                self::oneOf($claim[$field], $values, $field);
            }
        }
        if (array_key_exists('currency', $claim) && $claim['currency'] !== 'GBP') {
            throw new ConfigurationException('UK reimbursement claims are GBP only.');
        }
        if (array_key_exists('payerStaffCount', $claim)
            && (!is_int($claim['payerStaffCount']) || $claim['payerStaffCount'] < 0)) {
            throw new ConfigurationException('payerStaffCount must be a non-negative integer.');
        }
        foreach (['payerTurnoverOrBalanceEurMinor', 'payerAnnualIncomeGbpMinor'] as $field) {
            if (array_key_exists($field, $claim)) {
                self::minor($claim[$field], self::NONNEGATIVE_MINOR, $field);
            }
        }
        if (array_key_exists('linkedClaimIds', $claim)
            && (!is_array($claim['linkedClaimIds']) || count($claim['linkedClaimIds']) > 20)) {
            throw new ConfigurationException('linkedClaimIds must be an array of at most 20 ids.');
        }
        $payments = $claim['payments'] ?? null;
        if (!is_array($payments) || array_keys($payments) !== range(0, count($payments) - 1) || count($payments) < 1 || count($payments) > 200) {
            throw new ConfigurationException('payments must be a list of 1 to 200 payments.');
        }
        foreach ($payments as $index => $payment) {
            $where = "payments[{$index}]";
            if (!is_array($payment)) {
                throw new ConfigurationException("{$where} must be an object.");
            }
            self::rejectUnknown($payment, UkClaimValues::UK_CLAIM_PAYMENT_FIELDS, $where);
            self::iso($payment['executedAt'] ?? null, "{$where}.executedAt");
            if (!array_key_exists('amountMinor', $payment)) {
                throw new ConfigurationException("{$where}.amountMinor is required.");
            }
            self::minor($payment['amountMinor'], self::POSITIVE_MINOR, "{$where}.amountMinor");
            if (array_key_exists('scheme', $payment)) {
                self::oneOf($payment['scheme'], UkClaimValues::UK_CLAIM_SCHEMES, "{$where}.scheme");
            }
        }
    }

    /**
     * @param array<string,mixed> $object
     * @param list<string> $allowed
     */
    private static function rejectUnknown(array $object, array $allowed, string $where): void
    {
        foreach (array_keys($object) as $key) {
            if (!in_array($key, $allowed, true)) {
                throw new ConfigurationException("Unknown {$where} field \"{$key}\"; the gateway rejects it with 400.");
            }
        }
    }

    /**
     * @param mixed $value
     * @param list<string> $values
     */
    private static function oneOf($value, array $values, string $field): void
    {
        if (!in_array($value, $values, true)) {
            throw new ConfigurationException("{$field} must be one of: " . implode(', ', $values) . '.');
        }
    }

    /** @param mixed $value */
    private static function iso($value, string $field): void
    {
        if (!is_string($value) || strtotime($value) === false) {
            throw new ConfigurationException("{$field} must be an ISO 8601 date-time string.");
        }
    }

    /** @param mixed $value */
    private static function minor($value, string $pattern, string $field): void
    {
        if (!is_string($value) || preg_match($pattern, $value) !== 1) {
            throw new ConfigurationException("{$field} must be a minor-unit integer string (e.g. \"250000\"), not a number.");
        }
    }
}
