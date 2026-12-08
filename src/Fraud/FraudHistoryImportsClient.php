<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Fraud;

use Lunixi\Sdk\ApiClient;
use Lunixi\Sdk\Exception\ConfigurationException;

/**
 * History import: send up to 13 months of past events, outcome labels, block /
 * trusted list entries and declared customer profiles before going live, so
 * customer history, amount rules and outcome-based checks work from the first
 * decision. Imported rows are not billed and raise no alerts.
 *
 *   create                  POST /api/v1/fraud/history-imports
 *   get                     GET  /api/v1/fraud/history-imports/{id}
 *   list                    GET  /api/v1/fraud/history-imports
 *   listRejections          GET  /api/v1/fraud/history-imports/{id}/rejections
 *   recordEvents            POST /api/v1/fraud/history-imports/{id}/events
 *   recordLabels            POST /api/v1/fraud/history-imports/{id}/labels
 *   recordListEntries       POST /api/v1/fraud/history-imports/{id}/list-entries
 *   recordCustomerProfiles  POST /api/v1/fraud/history-imports/{id}/customer-profiles
 *   seal | cancel | rollback | retryRebuild
 *                           POST /api/v1/fraud/history-imports/{id}/{seal|cancel|rollback|retry-rebuild}
 *
 * Writes need the `fraud:override` permission and `$actorId` (sent as
 * `X-Actor-Id`: the person in your organization running the import); reads
 * need `fraud:view_decisions`. A batch is identified by kind + `batchSeq`;
 * sending the same batch again returns the stored result (`replayed: true`).
 * A bad row is rejected with a code (`rejections[]`), the rest of the batch is
 * kept.
 */
final class FraudHistoryImportsClient
{
    private const PATH = '/api/v1/fraud/history-imports';
    private const ACTOR_ID_PATTERN = '/^[A-Za-z0-9._@+-]{1,64}$/D';
    private const COUNTERS = ['received', 'inserted', 'deduplicated', 'rejected'];

    private ApiClient $api;

    public function __construct(ApiClient $api)
    {
        $this->api = $api;
    }

    /**
     * Opens a job. `rangeFrom` is required and at most 13 months before
     * `cutoverAt` (default: now). Timestamps need an explicit offset.
     *
     * @param array{rangeFrom:string, cutoverAt?:string, kinds?:list<string>, label?:string} $job
     * @return array<string,mixed> The job.
     */
    public function create(array $job, string $actorId, ?string $idempotencyKey = null): array
    {
        $actor = self::actor($actorId);
        $body = HistoryImportRequest::createBody($job);
        $options = ['actorId' => $actor];
        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $options['idempotencyKey'] = $idempotencyKey;
        }

        return self::dataOf($this->api->request('POST', self::PATH, $body, $options));
    }

    /**
     * Job status, per-kind counters, imported time range and field coverage.
     *
     * @return array<string,mixed>
     */
    public function get(string $jobId): array
    {
        $path = self::PATH . '/' . HistoryImportRequest::jobId($jobId);

        return self::dataOf($this->api->request('GET', $path));
    }

    /**
     * Your jobs, newest first.
     *
     * @param array{limit?:int, cursor?:string, status?:string} $filters
     * @return array{items:list<array<string,mixed>>, hasMore:bool, nextCursor:?string, totalCount:?int}
     */
    public function list(array $filters = []): array
    {
        $query = HistoryImportRequest::listQuery($filters);

        return self::page($this->api->request('GET', self::PATH, null, $query === [] ? [] : ['query' => $query]));
    }

    /**
     * Rejected rows of a job (your `eventId` / `ref` and a code; values are not stored).
     *
     * @param array{limit?:int, cursor?:string} $filters
     * @return array{items:list<array<string,mixed>>, hasMore:bool, nextCursor:?string, totalCount:?int}
     */
    public function listRejections(string $jobId, array $filters = []): array
    {
        $path = self::PATH . '/' . HistoryImportRequest::jobId($jobId) . '/rejections';
        $query = HistoryImportRequest::rejectionsQuery($filters);

        return self::page($this->api->request('GET', $path, null, $query === [] ? [] : ['query' => $query]));
    }

    /**
     * Uploads up to 500 past events in the live event format. Events must be
     * before the job's `cutoverAt` and not before `rangeFrom`.
     *
     * @param list<array<string,mixed>> $events
     * @return array<string,mixed> The batch result.
     */
    public function recordEvents(string $jobId, int $batchSeq, array $events, string $actorId, ?string $idempotencyKey = null): array
    {
        return $this->recordBatch('events', $jobId, $batchSeq, $events, $actorId, $idempotencyKey);
    }

    /**
     * Uploads up to 1,000 outcome labels (`fraud`, `legit`, `loss_non_fraud`),
     * each bound to one of your events by `eventId` (or the `paymentId` of an
     * imported event). Needs the `labels` kind on the job.
     *
     * @param list<array<string,mixed>> $labels
     * @return array<string,mixed>
     */
    public function recordLabels(string $jobId, int $batchSeq, array $labels, string $actorId, ?string $idempotencyKey = null): array
    {
        return $this->recordBatch('labels', $jobId, $batchSeq, $labels, $actorId, $idempotencyKey);
    }

    /**
     * Uploads up to 1,000 block / trusted list entries. They take effect on
     * live decisions as soon as they are written. Needs the `list_entries` kind.
     *
     * @param list<array<string,mixed>> $entries
     * @return array<string,mixed>
     */
    public function recordListEntries(string $jobId, int $batchSeq, array $entries, string $actorId, ?string $idempotencyKey = null): array
    {
        return $this->recordBatch('list_entries', $jobId, $batchSeq, $entries, $actorId, $idempotencyKey);
    }

    /**
     * Uploads up to 1,000 declared customer profiles (monthly income and/or
     * expected monthly volume as `['amount' => '2500000', 'currency' => 'TRY']`,
     * minor-unit strings). For each customer the latest `declaredAt` wins.
     * Needs the `customer_profiles` kind.
     *
     * @param list<array<string,mixed>> $profiles
     * @return array<string,mixed>
     */
    public function recordCustomerProfiles(string $jobId, int $batchSeq, array $profiles, string $actorId, ?string $idempotencyKey = null): array
    {
        return $this->recordBatch('customer_profiles', $jobId, $batchSeq, $profiles, $actorId, $idempotencyKey);
    }

    /**
     * Splits `$rows` of one kind into batches of the largest allowed size and
     * uploads them one after another, numbering them from `$startBatchSeq`.
     * To resume after an error, call again with the remaining rows and the
     * next `batchSeq`; an already uploaded batch with the same content is
     * returned as stored, not written twice.
     *
     * @param string $kind One of HistoryImportValues::HISTORY_IMPORT_KINDS.
     * @param list<array<string,mixed>> $rows
     * @return array{batches:int, lastBatchSeq:?int, received:int, inserted:int, deduplicated:int, rejected:int, rejections:list<array<string,mixed>>}
     */
    public function upload(string $jobId, string $kind, array $rows, string $actorId, int $startBatchSeq = 1): array
    {
        $max = HistoryImportRequest::batchMax($kind);
        if ($rows === []) {
            throw new ConfigurationException('rows must be a non-empty list.');
        }
        $actor = self::actor($actorId);
        $batchSeq = HistoryImportRequest::batchSeq($startBatchSeq);
        $summary = [
            'batches' => 0,
            'lastBatchSeq' => null,
            'received' => 0,
            'inserted' => 0,
            'deduplicated' => 0,
            'rejected' => 0,
            'rejections' => [],
        ];
        foreach (array_chunk(array_values($rows), $max) as $chunk) {
            $result = $this->recordBatch($kind, $jobId, $batchSeq, $chunk, $actor, null);
            $summary['batches']++;
            $summary['lastBatchSeq'] = $batchSeq;
            foreach (self::COUNTERS as $key) {
                $summary[$key] += is_int($result[$key] ?? null) ? $result[$key] : 0;
            }
            $rejections = isset($result['rejections']) && is_array($result['rejections']) ? $result['rejections'] : [];
            foreach ($rejections as $rejection) {
                if (is_array($rejection)) {
                    $summary['rejections'][] = array_merge($rejection, ['batchSeq' => $batchSeq]);
                }
            }
            $batchSeq++;
        }

        return $summary;
    }

    /**
     * Marks the upload as finished; counters are built in the background.
     *
     * @return array<string,mixed> The job.
     */
    public function seal(string $jobId, string $actorId): array
    {
        return $this->jobAction($jobId, 'seal', $actorId);
    }

    /**
     * Stops an open job. Imported rows are kept; use rollback() to remove them.
     *
     * @return array<string,mixed> The job.
     */
    public function cancel(string $jobId, string $actorId): array
    {
        return $this->jobAction($jobId, 'cancel', $actorId);
    }

    /**
     * Removes the rows written by this job (live data is never touched).
     * Allowed before counters are built. Large jobs are removed in parts: call
     * again while the result's `completed` is false.
     *
     * @return array<string,mixed> `job`, `deletedRows`, `deletedByKind`, `completed`.
     */
    public function rollback(string $jobId, string $actorId): array
    {
        return $this->jobAction($jobId, 'rollback', $actorId);
    }

    /**
     * Queues a failed job again; building continues from the last completed step.
     *
     * @return array<string,mixed> The job.
     */
    public function retryRebuild(string $jobId, string $actorId): array
    {
        return $this->jobAction($jobId, 'retry-rebuild', $actorId);
    }

    /**
     * @param array<array-key,mixed> $rows
     * @return array<string,mixed>
     */
    private function recordBatch(string $kind, string $jobId, int $batchSeq, array $rows, string $actorId, ?string $idempotencyKey): array
    {
        $path = self::PATH . '/' . HistoryImportRequest::jobId($jobId) . '/' . HistoryImportRequest::batchPath($kind);
        $actor = self::actor($actorId);
        $body = HistoryImportRequest::batchBody($kind, $batchSeq, $rows);
        $options = ['actorId' => $actor];
        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $options['idempotencyKey'] = $idempotencyKey;
        }

        return self::dataOf($this->api->request('POST', $path, $body, $options));
    }

    /** @return array<string,mixed> */
    private function jobAction(string $jobId, string $action, string $actorId): array
    {
        $path = self::PATH . '/' . HistoryImportRequest::jobId($jobId) . '/' . $action;
        $actor = self::actor($actorId);

        return self::dataOf($this->api->request('POST', $path, null, ['actorId' => $actor]));
    }

    private static function actor(string $actorId): string
    {
        $actor = trim($actorId);
        if (preg_match(self::ACTOR_ID_PATTERN, $actor) !== 1) {
            throw new ConfigurationException(
                'actorId (X-Actor-Id) is required: the person in your organization running the import, 1-64 characters of letters, digits and . _ @ + -'
            );
        }

        return $actor;
    }

    /**
     * Reads the list envelope. `pageInfo` is a SIBLING of `data`, not nested inside it.
     *
     * @param array<string,mixed> $response
     * @return array{items:list<array<string,mixed>>, hasMore:bool, nextCursor:?string, totalCount:?int}
     */
    private static function page(array $response): array
    {
        $data = isset($response['data']) && is_array($response['data']) ? $response['data'] : [];
        $items = [];
        foreach ($data as $row) {
            if (is_array($row)) {
                $items[] = $row;
            }
        }
        $pageInfo = isset($response['pageInfo']) && is_array($response['pageInfo']) ? $response['pageInfo'] : [];
        $cursor = $pageInfo['nextCursor'] ?? null;
        $total = $pageInfo['totalCount'] ?? null;

        return [
            'items' => $items,
            'hasMore' => (bool) ($pageInfo['hasMore'] ?? false),
            'nextCursor' => is_string($cursor) && $cursor !== '' ? $cursor : null,
            'totalCount' => is_int($total) ? $total : null,
        ];
    }

    /**
     * @param array<string,mixed> $response
     * @return array<string,mixed>
     */
    private static function dataOf(array $response): array
    {
        return isset($response['data']) && is_array($response['data']) ? $response['data'] : $response;
    }
}
