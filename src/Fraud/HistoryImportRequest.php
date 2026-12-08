<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Fraud;

use Lunixi\Sdk\Exception\ConfigurationException;

/**
 * Local validation of the history import calls before they are sent, so a
 * mistake fails with the offending key name instead of a 400. Rows are checked
 * to be objects with known fields (event rows follow the live event contract
 * and are only checked to be objects); everything else is checked by the
 * server row by row. Used by {@see FraudHistoryImportsClient}; not a public API.
 *
 * @internal
 */
final class HistoryImportRequest
{
    private const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD';
    private const NONNEGATIVE_MINOR = '/^(0|[1-9][0-9]*)$/D';
    private const REJECTIONS_CURSOR = '/^\d{1,19}$/D';

    /** Per kind: batch endpoint path segment, body key and batch size. */
    public const BATCH_KINDS = [
        'events' => [
            'path' => 'events',
            'key' => 'events',
            'max' => HistoryImportValues::HISTORY_IMPORT_LIMITS['eventsPerBatch'],
        ],
        'labels' => [
            'path' => 'labels',
            'key' => 'labels',
            'max' => HistoryImportValues::HISTORY_IMPORT_LIMITS['labelsPerBatch'],
        ],
        'list_entries' => [
            'path' => 'list-entries',
            'key' => 'entries',
            'max' => HistoryImportValues::HISTORY_IMPORT_LIMITS['listEntriesPerBatch'],
        ],
        'customer_profiles' => [
            'path' => 'customer-profiles',
            'key' => 'profiles',
            'max' => HistoryImportValues::HISTORY_IMPORT_LIMITS['customerProfilesPerBatch'],
        ],
    ];

    private function __construct()
    {
    }

    /** Validates a job id (UUID) and returns it URL-encoded for the path. */
    public static function jobId(string $jobId): string
    {
        if (preg_match(self::UUID_PATTERN, $jobId) !== 1) {
            throw new ConfigurationException("jobId must be the history import job's UUID.");
        }

        return rawurlencode($jobId);
    }

    /**
     * `POST /history-imports` body.
     *
     * @param array<array-key,mixed> $job
     * @return array<array-key,mixed>
     */
    public static function createBody(array $job): array
    {
        self::rejectUnknown($job, HistoryImportValues::HISTORY_IMPORT_CREATE_FIELDS, 'history import job');
        self::timestamp($job['rangeFrom'] ?? null, 'rangeFrom');
        if (array_key_exists('cutoverAt', $job)) {
            self::timestamp($job['cutoverAt'], 'cutoverAt');
        }
        if (array_key_exists('kinds', $job)) {
            $kinds = $job['kinds'];
            $all = HistoryImportValues::HISTORY_IMPORT_KINDS;
            if (!self::isList($kinds) || $kinds === [] || count($kinds) > count($all)
                || !self::allStrings($kinds) || array_diff($kinds, $all) !== []) {
                throw new ConfigurationException('kinds must be a non-empty list of: ' . implode(', ', $all) . '.');
            }
        }
        if (array_key_exists('label', $job)) {
            $max = HistoryImportValues::HISTORY_IMPORT_LIMITS['labelLength'];
            $label = $job['label'];
            if (!is_string($label) || (function_exists('mb_strlen') ? mb_strlen($label, 'UTF-8') : strlen($label)) > $max) {
                throw new ConfigurationException("label must be a string of at most {$max} characters.");
            }
        }

        return $job;
    }

    /** @param mixed $batchSeq */
    public static function batchSeq($batchSeq): int
    {
        $max = HistoryImportValues::HISTORY_IMPORT_LIMITS['batchSeqMax'];
        if (!is_int($batchSeq) || $batchSeq < 1 || $batchSeq > $max) {
            throw new ConfigurationException("batchSeq must be an integer from 1 to {$max}.");
        }

        return $batchSeq;
    }

    /** Batch size of a kind; an unknown kind is rejected. */
    public static function batchMax(string $kind): int
    {
        return self::spec($kind)['max'];
    }

    /** Batch endpoint path segment of a kind. */
    public static function batchPath(string $kind): string
    {
        return self::spec($kind)['path'];
    }

    /**
     * Batch body for one kind: `{ batchSeq, <events|labels|entries|profiles> }`.
     *
     * @param array<array-key,mixed> $rows
     * @return array<string,mixed>
     */
    public static function batchBody(string $kind, int $batchSeq, array $rows): array
    {
        $spec = self::spec($kind);
        if (!self::isList($rows) || $rows === [] || count($rows) > $spec['max']) {
            throw new ConfigurationException("A {$kind} batch must hold 1-{$spec['max']} rows.");
        }
        $fields = self::rowFields($kind);
        foreach ($rows as $index => $row) {
            if (!is_array($row) || ($row !== [] && self::isList($row))) {
                throw new ConfigurationException("Row {$index} of the {$kind} batch must be an object.");
            }
            if ($fields !== null) {
                self::rejectUnknown($row, $fields, "{$kind} row {$index}");
            }
            if ($kind === 'customer_profiles') {
                self::money($row, 'declaredMonthlyIncome', $index);
                self::money($row, 'expectedMonthlyVolume', $index);
            }
        }

        return ['batchSeq' => self::batchSeq($batchSeq), $spec['key'] => $rows];
    }

    /**
     * `GET /history-imports` query.
     *
     * @param array<array-key,mixed> $filters
     * @return array<string,scalar>
     */
    public static function listQuery(array $filters): array
    {
        self::rejectUnknown($filters, ['limit', 'cursor', 'status'], 'history import filter');
        $query = [];
        if (array_key_exists('limit', $filters)) {
            $query['limit'] = self::limit($filters['limit'], HistoryImportValues::HISTORY_IMPORT_LIMITS['listPageSizeMax']);
        }
        $cursor = $filters['cursor'] ?? null;
        if ($cursor !== null && $cursor !== '') {
            if (!is_string($cursor)) {
                throw new ConfigurationException('cursor must be the nextCursor string.');
            }
            $query['cursor'] = $cursor;
        }
        if (array_key_exists('status', $filters)) {
            $statuses = HistoryImportValues::HISTORY_IMPORT_STATUSES;
            if (!in_array($filters['status'], $statuses, true)) {
                throw new ConfigurationException('status must be one of: ' . implode(', ', $statuses) . '.');
            }
            $query['status'] = $filters['status'];
        }

        return $query;
    }

    /**
     * `GET /history-imports/{id}/rejections` query.
     *
     * @param array<array-key,mixed> $filters
     * @return array<string,scalar>
     */
    public static function rejectionsQuery(array $filters): array
    {
        self::rejectUnknown($filters, ['limit', 'cursor'], 'rejection filter');
        $query = [];
        if (array_key_exists('limit', $filters)) {
            $query['limit'] = self::limit($filters['limit'], HistoryImportValues::HISTORY_IMPORT_LIMITS['rejectionsPageSizeMax']);
        }
        $cursor = $filters['cursor'] ?? null;
        if ($cursor !== null && $cursor !== '') {
            if (!is_string($cursor) || preg_match(self::REJECTIONS_CURSOR, $cursor) !== 1) {
                throw new ConfigurationException('cursor must be the nextCursor string of the previous page.');
            }
            $query['cursor'] = $cursor;
        }

        return $query;
    }

    /** @return array{path:string, key:string, max:int} */
    private static function spec(string $kind): array
    {
        if (!isset(self::BATCH_KINDS[$kind])) {
            throw new ConfigurationException(
                'kind must be one of: ' . implode(', ', HistoryImportValues::HISTORY_IMPORT_KINDS) . '.'
            );
        }

        return self::BATCH_KINDS[$kind];
    }

    /** @return list<string>|null */
    private static function rowFields(string $kind): ?array
    {
        switch ($kind) {
            case 'labels':
                return HistoryImportValues::HISTORY_IMPORT_LABEL_FIELDS;
            case 'list_entries':
                return HistoryImportValues::HISTORY_IMPORT_LIST_ENTRY_FIELDS;
            case 'customer_profiles':
                return HistoryImportValues::HISTORY_IMPORT_CUSTOMER_PROFILE_FIELDS;
            default:
                return null;
        }
    }

    /**
     * @param array<array-key,mixed> $row
     * @param int|string $index
     */
    private static function money(array $row, string $field, $index): void
    {
        if (!array_key_exists($field, $row)) {
            return;
        }
        $money = $row[$field];
        if (!is_array($money)
            || !is_string($money['amount'] ?? null) || preg_match(self::NONNEGATIVE_MINOR, $money['amount']) !== 1
            || !is_string($money['currency'] ?? null) || $money['currency'] === '') {
            throw new ConfigurationException(
                "Row {$index}: {$field} must be { amount, currency } with a minor-unit integer string amount (e.g. \"2500000\"), not a number."
            );
        }
    }

    /** @param mixed $value */
    private static function timestamp($value, string $field): void
    {
        if (!is_string($value) || preg_match(HistoryImportValues::HISTORY_IMPORT_TIMESTAMP_PATTERN, $value) !== 1) {
            throw new ConfigurationException("{$field} must be an ISO-8601 timestamp with an explicit offset (Z or ±hh:mm).");
        }
    }

    /** @param mixed $value */
    private static function limit($value, int $max): int
    {
        if (!is_int($value) || $value < 1 || $value > $max) {
            throw new ConfigurationException("limit must be an integer from 1 to {$max}.");
        }

        return $value;
    }

    /**
     * @param array<array-key,mixed> $object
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

    /** @param mixed $value */
    private static function isList($value): bool
    {
        return is_array($value) && ($value === [] || array_keys($value) === range(0, count($value) - 1));
    }

    /** @param array<array-key,mixed> $values */
    private static function allStrings(array $values): bool
    {
        foreach ($values as $value) {
            if (!is_string($value)) {
                return false;
            }
        }

        return true;
    }
}
