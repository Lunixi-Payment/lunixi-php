<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Sanction;

use Generator;
use Lunixi\Sdk\ApiClient;
use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Http\CurlHttpClient;
use Lunixi\Sdk\Http\Envelope;
use Lunixi\Sdk\Http\HttpClientInterface;

/**
 * Sanctions screening against the gateway (`/api/v1/sanction/*`).
 *
 * Calls carry the access token minted from the API key (no per-request
 * signature). The key needs the `SANCTION_SERVICE` product and
 * `sanction:view_results`. The routes of {@see SanctionRoutes::ROUTES} (the
 * same table as the Node SDK's `SANCTION_ROUTES`) are checked before sending.
 *
 * Screening returns matches, not verdicts: read `isClear()` on the result,
 * which is true only with complete coverage. A screening that cannot run
 * (no list publication can be pinned) is answered 503 and throws an
 * ApiException; it never comes back as an empty result.
 *
 * The name, wallet, website, account, transaction and public procurement ban screenings
 * take an optional `$idempotencyKey`, sent as the `Idempotency-Key` header
 * (8–120 printable ASCII characters; 400 `sanction.idempotency_key.invalid`
 * from the gateway otherwise). Nothing is sent without it.
 *
 * Screening:
 *   screenName                  POST /screening/name                      → ScreenResult
 *   screenWallet                POST /screening/wallet                    → WalletScreenResult
 *   screenWebsite               POST /screening/website                   → WebsiteScreenResult
 *   screenAccount               POST /screening/account                   → ScreenOutcome
 *   screenTransaction           POST /screening/transaction               → ScreenOutcome
 *   screenPublicProcurementBan  POST /intelligence/public-procurement-ban → ProcurementBanScreenResult
 *   screenAdverseMedia          POST /intelligence/adverse-media          → ScreenOutcome
 *   evaluateBehavioralAlert     POST /intelligence/behavioral-alert
 *   listScreeningHistory        GET  /screening/history                   → SanctionPage
 * Ongoing monitoring:
 *   registerMonitoring          POST /monitoring/register
 *   listMonitoringAlerts        GET  /monitoring/alerts                   → SanctionPage
 *   listMonitoredEntities       GET  /monitoring/entities                 → SanctionPage
 *   listMonitoringMatches       GET  /monitoring/matches                  → SanctionPage
 *   getDatasetFreshness         GET  /monitoring/dataset-freshness
 * Entity intelligence:
 *   searchEntities              GET  /intelligence/entity-search
 *   getEntityProfile            GET  /intelligence/entity-profiles/{id}
 *   getEntityGraph              GET  /intelligence/entity-graph/{id}
 *   getIndirectExposure         GET  /intelligence/indirect-exposure/{id}
 *   getOwnershipAggregation     GET  /intelligence/ownership-aggregation/{id}
 * Deny list (read):
 *   listBlacklistEntries        GET  /blacklist                           → SanctionPage
 * Bulk screening (writes: `sanction:batch_screen` + `$actorId`; reads: `sanction:batch_view`):
 *   listCatalog                 GET    /lists
 *   createBatch                 POST   /batches                           (Idempotency-Key)
 *   appendBatchRows             POST   /batches/{id}/rows
 *   createBatchUploadSession    POST   /batches/{id}/upload-session
 *   completeBatchUpload         POST   /batches/{id}/upload-complete
 *   uploadBatchFile             the whole file upload (session, part PUTs, completion)
 *   setBatchColumnMapping       POST   /batches/{id}/column-mapping
 *   getBatchValidation          GET    /batches/{id}/validation
 *   getBatchEstimate            GET    /batches/{id}/estimate
 *   submitBatch                 POST   /batches/{id}/submit
 *   cancelBatch                 POST   /batches/{id}/cancel
 *   listBatches                 GET    /batches                           → SanctionPage
 *   getBatch                    GET    /batches/{id}
 *   listBatchResults            GET    /batches/{id}/results              → SanctionPage
 *   getBatchResultRow           GET    /batches/{id}/results/{rowNo}
 *   getBatchReportUrl           GET    /batches/{id}/reports/{format}
 *   eraseBatch                  DELETE /batches/{id}
 *   getBatchErasureCertificate  GET    /batches/{id}/erasure-certificate
 *
 * `$actorId` of a bulk screening write is sent as `X-Actor-Id`: the person
 * in your organization acting (required with an API key; 1–64 characters of
 * letters, digits and `. _ @ + -`). Heavy writes may answer 503
 * `sanction.batch.capacity_busy`; {@see ApiException::getRetryAfter()} holds
 * the seconds to wait.
 *
 * The analyst, deny-list write and source-sync methods at the end of this
 * class call operator routes. They need `sanction:adjudicate`,
 * `sanction:assign_case`, `sanction:add_list_entry` or `sanction:source_sync`
 * / `sanction:override`; the sanction plan does not give an API key the first
 * three, so with an API key those calls are answered 403
 * `auth.permission.forbidden`.
 */
final class SanctionClient
{
    private const BASE = '/api/v1/sanction';

    private ApiClient $api;

    private SanctionInvoker $invoker;

    /** Transport for the batch file part PUTs to the storage host only; gateway calls go through ApiClient. */
    private HttpClientInterface $storage;

    private float $storageTimeout;

    /**
     * @param HttpClientInterface|null $storage        Transport for the batch file part PUTs to the storage
     *                                                 host (LunixiClient passes its own transport). Defaults to cURL.
     * @param float                    $storageTimeout Seconds allowed for each PUT.
     */
    public function __construct(ApiClient $api, ?HttpClientInterface $storage = null, float $storageTimeout = 30.0)
    {
        $this->api = $api;
        $this->invoker = new SanctionInvoker($api);
        $this->storage = $storage ?? new CurlHttpClient();
        $this->storageTimeout = $storageTimeout;
    }

    // ── Screening ────────────────────────────────────────────────────────────

    /**
     * @param string|null $idempotencyKey Sent as `Idempotency-Key` (8–120 printable characters); none when null.
     */
    public function screenName(ScreenNameRequest $request, ?string $idempotencyKey = null): ScreenResult
    {
        return new ScreenResult($this->invoker->call('screenName', [], $request->toArray(), null, self::screeningKey($idempotencyKey)));
    }

    /**
     * Screens a crypto wallet address: exact match against the addresses the
     * lists of the active publication carry, plus your own wallet list.
     *
     * @param array{mode?:string, customerReference?:string} $opts mode: {@see WalletScreenMode}
     */
    public function screenWallet(string $walletAddress, string $chain = '', array $opts = [], ?string $idempotencyKey = null): WalletScreenResult
    {
        $body = array_merge(['walletAddress' => $walletAddress, 'chain' => $chain === '' ? null : $chain], $opts);

        return new WalletScreenResult($this->invoker->call('screenWallet', [], $body, null, self::screeningKey($idempotencyKey)));
    }

    /**
     * Screens a website or host against the websites of the active list
     * publication (e.g. the SPK access-ban decisions). The host is compared in
     * canonical form: a hit is the listed host itself (EXACT_HOST) or a
     * subdomain of it (PARENT_DOMAIN). The decision is `review` or `allow`,
     * never a block.
     *
     * `$idempotencyKey` (8–120 printable characters) is sent as the
     * `Idempotency-Key` header; none is sent when null.
     *
     * @param string $website A URL or a host, at most 2048 characters.
     * @param array{customerReference?:string} $opts
     */
    public function screenWebsite(string $website, array $opts = [], ?string $idempotencyKey = null): WebsiteScreenResult
    {
        $body = array_merge(['website' => $website], $opts);

        return new WebsiteScreenResult($this->invoker->call('screenWebsite', [], $body, null, self::screeningKey($idempotencyKey)));
    }

    /**
     * Screens a bank account / IBAN against your own deny list and account
     * risk data. Sanctions lists publish no IBANs: screen the holder's name
     * with {@see screenName()} as well.
     *
     * @param array{providerCode?:string, productChannel?:string, customerReference?:string} $opts
     */
    public function screenAccount(string $accountValue, string $accountScheme, array $opts = [], ?string $idempotencyKey = null): ScreenOutcome
    {
        $body = array_merge(['accountValue' => $accountValue, 'accountScheme' => $accountScheme], $opts);

        return new ScreenOutcome($this->invoker->call('screenAccount', [], $body, null, self::screeningKey($idempotencyKey)));
    }

    /**
     * Transaction-level screening: every party and account against one list
     * publication. At least one party or account.
     *
     * @param array<string,mixed> $request transactionType, direction, amount, currency,
     *   channel, occurredAt, parties[] (name, role, subjectType, countryCode, customerId,
     *   dateOfBirth, nationalId), accounts[] (accountType, value, role, providerCode, chain),
     *   metadataJson
     */
    public function screenTransaction(array $request, ?string $idempotencyKey = null): ScreenOutcome
    {
        return new ScreenOutcome($this->invoker->call('screenTransaction', [], $request, null, self::screeningKey($idempotencyKey)));
    }

    /**
     * Adverse-media screening for a person/company. Runs only when your
     * adverse-media policy is enabled.
     *
     * @param array<string,mixed> $request entityName, entityType, tckn, vkn, countryCode,
     *   limit, onlyActive, customerReference, productChannel
     */
    public function screenAdverseMedia(array $request): ScreenOutcome
    {
        return new ScreenOutcome($this->invoker->call('screenAdverseMedia', [], $request));
    }

    /**
     * Public-procurement-ban (debarment) screening by name and TCKN/VKN. At
     * least one of entityName, tckn, vkn.
     *
     * @param array<string,mixed> $request entityName, tckn, vkn, entityType, onlyActive,
     *   limit, customerReference, productChannel
     */
    public function screenPublicProcurementBan(array $request, ?string $idempotencyKey = null): ProcurementBanScreenResult
    {
        return new ProcurementBanScreenResult($this->invoker->call('screenPublicProcurementBan', [], $request, null, self::screeningKey($idempotencyKey)));
    }

    /**
     * The optional `Idempotency-Key` of a screening (name, wallet, website,
     * account, public procurement ban), checked by the invoker (8–120).
     *
     * @return array<string,string>
     */
    private static function screeningKey(?string $idempotencyKey): array
    {
        return $idempotencyKey === null ? [] : ['screeningKey' => $idempotencyKey];
    }

    /**
     * Behavioural-risk alert evaluation.
     *
     * @param array<string,mixed> $request subjectReference, customerReference, productChannel,
     *   velocityScore, unusualPattern, countryRiskLevel, metadataJson
     * @return array<string,mixed> The response envelope.
     */
    public function evaluateBehavioralAlert(array $request): array
    {
        return $this->invoker->call('evaluateBehavioralAlert', [], $request);
    }

    /**
     * Earlier screenings (audit trail). {@see SanctionPage::raw()} also
     * carries the counters runsToday, reviewDecisions, blockedCount and
     * avgLatencyMs.
     *
     * @param array{limit?:int, cursor?:string} $filters
     */
    public function listScreeningHistory(array $filters = []): SanctionPage
    {
        return new SanctionPage($this->invoker->call('listScreeningHistory', [], null, $filters));
    }

    /**
     * @param array{limit?:int} $filters
     * @return \Generator<int,array<string,mixed>>
     */
    public function iterateScreeningHistory(array $filters = []): \Generator
    {
        return SanctionPage::paginate(fn (array $page): SanctionPage => $this->listScreeningHistory($page), $filters);
    }

    /**
     * First page of the screening history, as rows. Use
     * {@see listScreeningHistory()} to page further.
     *
     * @param array{limit?:int, cursor?:string} $filters
     * @return array<int,array<string,mixed>>
     */
    public function screeningHistory(array $filters = []): array
    {
        return $this->listScreeningHistory($filters)->items();
    }

    // ── Ongoing monitoring ───────────────────────────────────────────────────

    /**
     * Registers an entity for ongoing monitoring; returns the monitored-entity id.
     *
     * @param array<string,mixed> $profile name/dateOfBirth/country/identifiers…
     * @param array{frequency?:string, riskDomainScope?:string[]} $options
     */
    public function registerMonitoring(
        string $externalCustomerId,
        array $profile,
        string $subjectType = SubjectType::PERSON,
        array $options = []
    ): string {
        $body = array_merge([
            'externalCustomerId' => $externalCustomerId,
            'subjectType' => $subjectType,
            'profileJson' => (string) json_encode($profile, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ], $options);
        $response = $this->invoker->call('registerMonitoring', [], $body);

        return SanctionValues::string(Envelope::data($response), 'monitoredEntityId');
    }

    /**
     * @param array{status?:string, limit?:int, cursor?:string, includeTotal?:bool} $filters
     */
    public function listMonitoringAlerts(array $filters = []): SanctionPage
    {
        return new SanctionPage($this->invoker->call('listMonitoringAlerts', [], null, $filters));
    }

    /**
     * @param array{status?:string, limit?:int} $filters
     * @return \Generator<int,array<string,mixed>>
     */
    public function iterateMonitoringAlerts(array $filters = []): \Generator
    {
        return SanctionPage::paginate(fn (array $page): SanctionPage => $this->listMonitoringAlerts($page), $filters);
    }

    /**
     * First page of monitoring alerts, as rows.
     *
     * @param array{status?:string, limit?:int, cursor?:string} $filters
     * @return array<int,array<string,mixed>> Raw alert items.
     */
    public function monitoringAlerts(array $filters = []): array
    {
        return $this->listMonitoringAlerts($filters)->items();
    }

    /**
     * Monitored subjects; the gateway lists active ones unless `activeOnly` is false.
     *
     * @param array{activeOnly?:bool, limit?:int, cursor?:string, includeTotal?:bool} $filters
     */
    public function listMonitoredEntities(array $filters = []): SanctionPage
    {
        return new SanctionPage($this->invoker->call('listMonitoredEntities', [], null, $filters));
    }

    /**
     * @param array{activeOnly?:bool, limit?:int} $filters
     * @return \Generator<int,array<string,mixed>>
     */
    public function iterateMonitoredEntities(array $filters = []): \Generator
    {
        return SanctionPage::paginate(fn (array $page): SanctionPage => $this->listMonitoredEntities($page), $filters);
    }

    /**
     * First page of monitored entities, as rows.
     *
     * @param array{activeOnly?:bool, limit?:int, cursor?:string} $filters
     * @return array<int,array<string,mixed>> Raw monitored-entity items.
     */
    public function monitoredEntities(array $filters = []): array
    {
        return $this->listMonitoredEntities($filters)->items();
    }

    /**
     * Matches raised by monitoring.
     *
     * @param array{status?:string, limit?:int, cursor?:string} $filters
     */
    public function listMonitoringMatches(array $filters = []): SanctionPage
    {
        return new SanctionPage($this->invoker->call('listMonitoringMatches', [], null, $filters));
    }

    /**
     * @param array{status?:string, limit?:int} $filters
     * @return \Generator<int,array<string,mixed>>
     */
    public function iterateMonitoringMatches(array $filters = []): \Generator
    {
        return SanctionPage::paginate(fn (array $page): SanctionPage => $this->listMonitoringMatches($page), $filters);
    }

    /**
     * Freshness of the source lists: `['manifest' => …]`. A manifest that
     * could not be produced is answered as a failure and throws.
     *
     * @return array<string,mixed>
     */
    public function getDatasetFreshness(): array
    {
        return Envelope::data($this->invoker->call('getDatasetFreshness'));
    }

    // ── Entity intelligence ──────────────────────────────────────────────────

    /**
     * Entity search by name.
     *
     * @return array<string,mixed> `items` and the search metadata.
     */
    public function searchEntities(string $query, ?int $limit = null): array
    {
        return Envelope::data($this->invoker->call('searchEntities', [], null, ['q' => $query, 'limit' => $limit]));
    }

    /**
     * Resolved entity risk profile (names, identifiers, ownership
     * relationships). With `$screeningRequestId` the entity is read on that
     * screening's pinned publication.
     *
     * @return array<string,mixed>
     */
    public function getEntityProfile(string $entityId, ?string $screeningRequestId = null): array
    {
        return Envelope::data($this->entityProfileResponse($entityId, $screeningRequestId));
    }

    /**
     * Same as {@see getEntityProfile()}, returning the whole envelope.
     *
     * @return array<string,mixed>
     */
    public function entityProfile(string $entityId, ?string $screeningRequestId = null): array
    {
        return $this->entityProfileResponse($entityId, $screeningRequestId);
    }

    /**
     * Relationship graph of an entity (`depth` 1–3).
     *
     * @return array<string,mixed> nodes, edges…
     */
    public function getEntityGraph(string $entityId, ?int $depth = null): array
    {
        return Envelope::data($this->invoker->call('getEntityGraph', ['entityId' => $entityId], null, ['depth' => $depth]));
    }

    /**
     * Indirect-exposure paths from an entity to sanctioned parties.
     * `$entityIds`: the member records of a merged match.
     *
     * @param string[] $entityIds
     * @return array<string,mixed>
     */
    public function getIndirectExposure(string $entityId, ?int $maxDepth = null, array $entityIds = []): array
    {
        return Envelope::data($this->indirectExposureResponse($entityId, $maxDepth, $entityIds));
    }

    /**
     * Same as {@see getIndirectExposure()}, returning the whole envelope.
     *
     * @param string[] $entityIds
     * @return array<string,mixed>
     */
    public function indirectExposure(string $entityId, ?int $maxDepth = null, array $entityIds = []): array
    {
        return $this->indirectExposureResponse($entityId, $maxDepth, $entityIds);
    }

    /**
     * Ownership aggregation (50% rule). `$entityIds`: the member records of a
     * merged match.
     *
     * @param string[] $entityIds
     * @return array<string,mixed> paths…
     */
    public function getOwnershipAggregation(string $entityId, ?int $depth = null, array $entityIds = []): array
    {
        return Envelope::data($this->invoker->call(
            'getOwnershipAggregation',
            ['entityId' => $entityId],
            null,
            ['depth' => $depth, 'entityIds' => $entityIds]
        ));
    }

    // ── Deny list ────────────────────────────────────────────────────────────

    /**
     * Your own deny-list entries.
     *
     * @param array{limit?:int, cursor?:string} $filters
     */
    public function listBlacklistEntries(array $filters = []): SanctionPage
    {
        return new SanctionPage($this->invoker->call('listBlacklistEntries', [], null, $filters));
    }

    /**
     * @param array{limit?:int} $filters
     * @return \Generator<int,array<string,mixed>>
     */
    public function iterateBlacklistEntries(array $filters = []): \Generator
    {
        return SanctionPage::paginate(fn (array $page): SanctionPage => $this->listBlacklistEntries($page), $filters);
    }

    /**
     * First page of deny-list entries, as rows.
     *
     * @param array{limit?:int, cursor?:string} $filters
     * @return array<int,array<string,mixed>> Raw blacklist items.
     */
    public function listBlacklist(array $filters = []): array
    {
        return $this->listBlacklistEntries($filters)->items();
    }

    /**
     * Adds an entry to the merchant's internal deny list
     * (`POST /blacklist`). Needs `sanction:add_list_entry`, which an API key
     * does not carry: with an API key the gateway answers 403.
     *
     * @param array<string,mixed> $extra accountValue, accountScheme, walletAddress, chain, reason, addedBy…
     * @return string The created entity id.
     */
    public function addBlacklist(string $type, string $name, array $extra = []): string
    {
        $body = array_merge(['type' => $type, 'name' => $name], $extra);
        $response = $this->api->request('POST', self::BASE . '/blacklist', $body);

        return SanctionValues::string(Envelope::data($response), 'entityId');
    }

    // ── Bulk screening ───────────────────────────────────────────────────────

    /**
     * The lists a bulk screening job can cover: `['lists' => [[listId,
     * listName, authority, country, riskDomain, defaultGroup, inDefaultScope], …]]`.
     *
     * @return array<string,mixed>
     */
    public function listCatalog(?string $riskDomain = null): array
    {
        return Envelope::data($this->invoker->call('listCatalog', [], null, ['riskDomain' => $riskDomain]));
    }

    /**
     * Creates a job (`DRAFT`). `retentionDays` is 1–90 (default 30);
     * `listScope` is `['riskDomain' => 'sanctions']` or `['listIds' => […]]`,
     * with `excludeListIds`; `headlineGroups` are `[[id, labelTr, labelEn, listIds], …]`.
     *
     * `$idempotencyKey` (8–160 printable characters) makes a retry return the
     * same job; reuse it when you retry the same creation. When null the SDK
     * sends a random key, so its own retries cannot open a second job. One
     * merchant has at most one active job (409 `sanction.batch.active_exists`).
     *
     * @param array{name:string, retentionDays?:int, defaultSubjectType?:string, listScope?:array<string,mixed>, headlineGroups?:array<int,array<string,mixed>>} $request
     * @return array<string,mixed> `['batch' => […]]`
     */
    public function createBatch(array $request, string $actorId, ?string $idempotencyKey = null): array
    {
        $key = $idempotencyKey ?? 'sanction-batch-' . bin2hex(random_bytes(16));

        return Envelope::data($this->invoker->call('createBatch', [], $request, null, ['actorId' => $actorId, 'idempotencyKey' => $key]));
    }

    /**
     * Adds API rows to a `DRAFT` job: `$chunkNo` 0–99 and at most 5000 rows
     * per chunk, each `[name, subjectType?, dateOfBirth?, country?,
     * identifiers?: [[type, value]], customerReference?]` (a row without
     * `subjectType` takes the job's `defaultSubjectType`). Sending the same
     * chunk again with the same rows changes nothing; different rows under a
     * sent `$chunkNo` are 409 `sanction.batch.chunk_conflict`.
     *
     * @param array<int,array<string,mixed>> $rows
     * @return array<string,mixed> `['accepted' => int, 'rowCount' => int]`
     */
    public function appendBatchRows(string $batchId, int $chunkNo, array $rows, string $actorId): array
    {
        return Envelope::data($this->invoker->call(
            'appendBatchRows',
            ['batchId' => $batchId],
            ['chunkNo' => $chunkNo, 'rows' => $rows],
            null,
            ['actorId' => $actorId]
        ));
    }

    /**
     * File upload, step 1, for a `.csv` or `.xlsx` file of at most 200 MB
     * (`$sha256` in hex). Returns `uploadId, partSize, expiresAt, parts[[partNo,
     * url, bytes, expiresAt]]`; PUT each part's `bytes` to its `url` (the
     * storage host, not the gateway: no access token) and keep each answer's
     * `ETag`. {@see uploadBatchFile()} runs the whole upload.
     *
     * @return array<string,mixed>
     */
    public function createBatchUploadSession(string $batchId, string $fileName, string $contentType, int $bytes, string $sha256, string $actorId): array
    {
        return Envelope::data($this->invoker->call(
            'createBatchUploadSession',
            ['batchId' => $batchId],
            ['fileName' => $fileName, 'contentType' => $contentType, 'bytes' => $bytes, 'sha256' => $sha256],
            null,
            ['actorId' => $actorId]
        ));
    }

    /**
     * File upload, last step. The stored file must have the declared size and
     * sha256. Returns `batch, columns, suggestedMapping, unmappedColumns,
     * warnings`; confirm the mapping with {@see setBatchColumnMapping()}.
     *
     * @param array<int,array{partNo:int, etag:string}> $parts
     * @return array<string,mixed>
     */
    public function completeBatchUpload(string $batchId, string $uploadId, array $parts, string $actorId): array
    {
        return Envelope::data($this->invoker->call(
            'completeBatchUpload',
            ['batchId' => $batchId],
            ['uploadId' => $uploadId, 'parts' => $parts],
            null,
            ['actorId' => $actorId]
        ));
    }

    /**
     * Uploads a `.csv` or `.xlsx` file in one call: computes its sha256, opens
     * the upload session, PUTs every part to its signed URL and completes the
     * upload. `$fileName` defaults to the path's base name and its extension
     * decides how the file is read; `$contentType` defaults from the
     * extension. Returns what {@see completeBatchUpload()} returns.
     *
     * The PUTs go straight to the storage host with only the body and its
     * Content-Length; the access token never goes there. A failed PUT is not
     * retried: it throws an ApiException carrying the storage host's HTTP
     * status (and its error code, e.g. `AccessDenied` once the URLs expired).
     * Call uploadBatchFile() again: a new session replaces the open one.
     *
     * @return array<string,mixed>
     * @throws ConfigurationException when the file cannot be read or is not .csv/.xlsx.
     * @throws ApiException
     */
    public function uploadBatchFile(string $batchId, string $path, string $actorId, ?string $fileName = null, ?string $contentType = null): array
    {
        $actor = SanctionInvoker::actorId($actorId);
        $file = SanctionBatchUpload::declaration($path, $fileName, $contentType);
        $session = $this->createBatchUploadSession($batchId, $file['fileName'], $file['contentType'], $file['bytes'], $file['sha256'], $actor);
        $parts = SanctionBatchUpload::parts($session, $file['bytes']);

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new ConfigurationException(sprintf('The batch file %s cannot be read.', json_encode($path)));
        }
        try {
            $uploaded = [];
            $offset = 0;
            foreach ($parts as $part) {
                $body = SanctionBatchUpload::read($handle, $offset, $part['bytes']);
                $uploaded[] = ['partNo' => $part['partNo'], 'etag' => SanctionBatchUpload::put($this->storage, $this->storageTimeout, $part, $body)];
                $offset += $part['bytes'];
            }
        } finally {
            fclose($handle);
        }

        return $this->completeBatchUpload($batchId, (string) $session['uploadId'], $uploaded, $actor);
    }

    /**
     * Confirms which file column is which field: `['<column header>' =>
     * '<field>']`. Fields ({@see BatchMappingField}): `name` (required),
     * `subjectType`, `dateOfBirth`, `country`, `tckn`, `vkn`, `passport`,
     * `customerReference` and at most four `identifier:<type>`. Returns
     * `['batch' => …]` (`VALIDATING`); the file is then validated in the background.
     *
     * @param array<string,string> $mapping
     * @return array<string,mixed>
     */
    public function setBatchColumnMapping(string $batchId, array $mapping, string $actorId, ?string $defaultSubjectType = null): array
    {
        if ($mapping === []) {
            throw new ConfigurationException('setBatchColumnMapping requires mapping (at least the name column).');
        }
        foreach ($mapping as $field) {
            if (!is_string($field) || $field === '') {
                throw new ConfigurationException('setBatchColumnMapping mapping values must be field names.');
            }
        }

        // Always a JSON object: PHP turns a numeric column header ("0", "12") into an integer
        // key, and an array keyed 0..n would otherwise be encoded as a JSON list.
        return Envelope::data($this->invoker->call(
            'setBatchColumnMapping',
            ['batchId' => $batchId],
            ['mapping' => (object) $mapping, 'defaultSubjectType' => $defaultSubjectType],
            null,
            ['actorId' => $actorId]
        ));
    }

    /**
     * Validation summary: `status, counts, invalidByReason, samples` (at most
     * 100, `rowNo` and `reason`, never a value).
     *
     * @return array<string,mixed>
     */
    public function getBatchValidation(string $batchId): array
    {
        return Envelope::data($this->invoker->call('getBatchValidation', ['batchId' => $batchId]));
    }

    /**
     * What the job will cost: `estimateRows, estimateAmountMinor` (integer
     * string in minor units), `unitFeeMinor, currency, pricingSource`
     * ({@see BatchPricingSource}). Invalid rows are not billed.
     *
     * @return array<string,mixed>
     */
    public function getBatchEstimate(string $batchId): array
    {
        return Envelope::data($this->invoker->call('getBatchEstimate', ['batchId' => $batchId]));
    }

    /**
     * Queues the job, confirming the estimate you showed: pass the
     * `estimateAmountMinor` of {@see getBatchEstimate()}. A price or row count
     * that changed since is 409 `sanction.batch.estimate_mismatch`: read the
     * estimate again. Returns `['batch' => …]` (`QUEUED`).
     *
     * @return array<string,mixed>
     */
    public function submitBatch(string $batchId, string $estimateAmountMinor, string $actorId): array
    {
        if (preg_match('/^(0|[1-9][0-9]*)$/', $estimateAmountMinor) !== 1) {
            throw new ConfigurationException('estimateAmountMinor must be the estimate\'s integer string in minor units (e.g. "15000").');
        }

        return Envelope::data($this->invoker->call(
            'submitBatch',
            ['batchId' => $batchId],
            ['confirmEstimate' => true, 'estimateAmountMinor' => $estimateAmountMinor],
            null,
            ['actorId' => $actorId]
        ));
    }

    /**
     * Cancels the job. Rows screened before the cancellation stay billed.
     *
     * @return array<string,mixed> `['batch' => …, 'note' => …]`
     */
    public function cancelBatch(string $batchId, string $actorId, ?string $reason = null): array
    {
        return Envelope::data($this->invoker->call('cancelBatch', ['batchId' => $batchId], ['reason' => $reason], null, ['actorId' => $actorId]));
    }

    /**
     * Your jobs, newest first. `status` ({@see BatchStatus}) is one value or a list.
     *
     * @param array{limit?:int, cursor?:string, status?:string|string[]} $filters
     */
    public function listBatches(array $filters = []): SanctionPage
    {
        return new SanctionPage($this->invoker->call('listBatches', [], null, $filters));
    }

    /**
     * @param array{limit?:int, status?:string|string[]} $filters
     * @return Generator<int,array<string,mixed>>
     */
    public function iterateBatches(array $filters = []): Generator
    {
        return SanctionPage::paginate(fn (array $page): SanctionPage => $this->listBatches($page), $filters);
    }

    /** @return array<string,mixed> `['batch' => …]` */
    public function getBatch(string $batchId): array
    {
        return Envelope::data($this->invoker->call('getBatch', ['batchId' => $batchId]));
    }

    /**
     * Result rows (without their hits). Filters: `decision` (`block`,
     * `review`, `allow`; one or a list), `tier` (`HEADLINE`, `OTHER`), `group`
     * (a headline group id), `listId`, `basis` (`LINKED`), `customerReference`,
     * `status` (`SCREENED`, `INVALID`, `ERROR`; one or a list), `limit`, `cursor`.
     *
     * @param array<string,mixed> $filters
     */
    public function listBatchResults(string $batchId, array $filters = []): SanctionPage
    {
        return new SanctionPage($this->invoker->call('listBatchResults', ['batchId' => $batchId], null, $filters));
    }

    /**
     * @param array<string,mixed> $filters
     * @return Generator<int,array<string,mixed>>
     */
    public function iterateBatchResults(string $batchId, array $filters = []): Generator
    {
        return SanctionPage::paginate(fn (array $page): SanctionPage => $this->listBatchResults($batchId, $page), $filters);
    }

    /**
     * One result row with its hits. `$rowNo` starts at 1. A row may carry
     * `jurisdictionRisk`: its countries on the country risk lists, each
     * `['field', 'country', 'listCode', 'listName', 'effect', 'listDate']`
     * (absent on rows screened before the rule; `field` may be empty on older rows).
     *
     * @return array<string,mixed> `['row' => …]`
     */
    public function getBatchResultRow(string $batchId, int $rowNo): array
    {
        if ($rowNo < 1) {
            throw new ConfigurationException("rowNo must be a positive integer; got {$rowNo}.");
        }

        return Envelope::data($this->invoker->call('getBatchResultRow', ['batchId' => $batchId, 'rowNo' => (string) $rowNo]));
    }

    /**
     * A signed download URL for a report: `url, expiresAt, sha256, bytes,
     * fileName`, valid for 300 seconds. `$format` is one of
     * {@see BatchReportFormat}; `$lang` (`tr`, `en`) picks the language of
     * `pdf`. Not ready yet: 409 `sanction.batch.report_not_ready`.
     *
     * @return array<string,mixed>
     */
    public function getBatchReportUrl(string $batchId, string $format, ?string $lang = null): array
    {
        if (!in_array($format, BatchReportFormat::ALL, true)) {
            throw new ConfigurationException(sprintf('format must be one of %s; got %s.', implode(', ', BatchReportFormat::ALL), json_encode($format)));
        }
        if ($lang !== null && !in_array($lang, ['tr', 'en'], true)) {
            throw new ConfigurationException(sprintf('lang must be one of tr, en; got %s.', json_encode($lang)));
        }

        return Envelope::data($this->invoker->call('getBatchReportUrl', ['batchId' => $batchId, 'format' => $format], null, ['lang' => $lang]));
    }

    /**
     * Erases the job's rows, results and reports now (otherwise they are
     * erased when `retentionDays` runs out).
     *
     * @return array<string,mixed> `['certificate' => …]`, the erasure certificate.
     */
    public function eraseBatch(string $batchId, string $actorId, ?string $reason = null): array
    {
        return Envelope::data($this->invoker->call('eraseBatch', ['batchId' => $batchId], ['reason' => $reason], null, ['actorId' => $actorId]));
    }

    /**
     * The erasure certificate of an erased job (with `pdfUrl`).
     *
     * @return array<string,mixed> `['certificate' => …]`
     */
    public function getBatchErasureCertificate(string $batchId): array
    {
        return Envelope::data($this->invoker->call('getBatchErasureCertificate', ['batchId' => $batchId]));
    }

    // ── Analyst workbench (operator routes) ──────────────────────────────────
    // The queues need `sanction:view_results`; the decisions need
    // `sanction:adjudicate` and the assignment `sanction:assign_case`, which an
    // API key does not carry (403 with an API key).

    /**
     * The hit queue (potential matches awaiting analyst disposition).
     *
     * @param array{limit?:int} $filters
     * @return array<int,array<string,mixed>>
     */
    public function analystHitQueue(array $filters = []): array
    {
        return $this->itemsOf($this->api->request('GET', self::BASE . '/analyst/hit-queue', null, ['query' => $this->limitQuery($filters)]));
    }

    /**
     * The case queue (escalated cases awaiting analyst decision).
     *
     * @param array{limit?:int} $filters
     * @return array<int,array<string,mixed>>
     */
    public function analystCaseQueue(array $filters = []): array
    {
        return $this->itemsOf($this->api->request('GET', self::BASE . '/analyst/case-queue', null, ['query' => $this->limitQuery($filters)]));
    }

    /**
     * Records an analyst disposition for a hit.
     *
     * @param array<string,mixed> $request hitId, analystId, analystDisposition,
     *   overrideReason?, analystNotes?
     * @return array<string,mixed>
     */
    public function submitHitDecision(array $request): array
    {
        return $this->api->request('POST', self::BASE . '/analyst/hit-decisions', $request);
    }

    /**
     * Records an analyst decision for a case.
     *
     * @param array<string,mixed> $request caseId, analystId, decision, decisionReason?, analystNotes?
     * @return array<string,mixed>
     */
    public function submitCaseDecision(array $request): array
    {
        return $this->api->request('POST', self::BASE . '/analyst/case-decisions', $request);
    }

    /**
     * Assigns a case to an analyst.
     *
     * @return array<string,mixed>
     */
    public function assignCase(string $caseId, string $analystId): array
    {
        return $this->api->request('POST', self::BASE . '/analyst/cases/' . rawurlencode($caseId) . '/assign', ['analystId' => $analystId]);
    }

    // ── Operational data-source sync (compliance operator) ───────────────────
    // `sanction:source_sync` or `sanction:override`. The public-procurement-ban
    // sync route was retired by the gateway; see the 0.23.0 changelog.

    /**
     * Triggers an OFAC source refresh. Operational/platform surface.
     *
     * @param array<string,mixed> $request
     * @return array<string,mixed>
     */
    public function syncOfac(array $request = []): array
    {
        return $this->api->request('POST', self::BASE . '/intelligence/ofac/sync', $request);
    }

    /**
     * Triggers an identity-graph sync.
     *
     * @param array<string,mixed> $request entityId?, relationshipId?, syncMode?
     * @return array<string,mixed>
     */
    public function syncIdentityGraph(array $request = []): array
    {
        return $this->api->request('POST', self::BASE . '/intelligence/identity-graph/sync', $request);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** @return array<string,mixed> */
    private function entityProfileResponse(string $entityId, ?string $screeningRequestId): array
    {
        return $this->invoker->call('getEntityProfile', ['entityId' => $entityId], null, ['screeningRequestId' => $screeningRequestId]);
    }

    /**
     * @param string[] $entityIds
     * @return array<string,mixed>
     */
    private function indirectExposureResponse(string $entityId, ?int $maxDepth, array $entityIds): array
    {
        return $this->invoker->call(
            'getIndirectExposure',
            ['entityId' => $entityId],
            null,
            ['maxDepth' => $maxDepth, 'entityIds' => $entityIds]
        );
    }

    /**
     * @param array{limit?:int} $filters
     * @return array<string,mixed>
     */
    private function limitQuery(array $filters): array
    {
        return (isset($filters['limit']) && $filters['limit'] !== '') ? ['limit' => $filters['limit']] : [];
    }

    /**
     * @param array<string,mixed> $response
     * @return array<int,array<string,mixed>>
     */
    private function itemsOf(array $response): array
    {
        // Zarf okuma tek kaynakta ({@see Envelope}): gateway yükü `data`
        // altına sarıyor; koleksiyon anahtarı uca göre değişebiliyor.
        return Envelope::items($response);
    }
}
