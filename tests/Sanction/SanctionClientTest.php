<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Tests\Sanction;

use Lunixi\Sdk\ApiClient;
use Lunixi\Sdk\Auth\Ed25519Signer;
use Lunixi\Sdk\Auth\InMemoryTokenStore;
use Lunixi\Sdk\Auth\TokenManager;
use Lunixi\Sdk\Configuration;
use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Http\HttpResponse;
use Lunixi\Sdk\Sanction\BatchReportFormat;
use Lunixi\Sdk\Sanction\BatchStatus;
use Lunixi\Sdk\Sanction\CoverageStatus;
use Lunixi\Sdk\Sanction\RiskDomain;
use Lunixi\Sdk\Sanction\SanctionClient;
use Lunixi\Sdk\Sanction\SanctionEvents;
use Lunixi\Sdk\Sanction\SanctionRoutes;
use Lunixi\Sdk\Sanction\ScreenMode;
use Lunixi\Sdk\Sanction\ScreenNameRequest;
use Lunixi\Sdk\Sanction\SubjectType;
use Lunixi\Sdk\Sanction\WalletScreenMode;
use Lunixi\Sdk\Tests\Support\FakeHttpClient;
use PHPUnit\Framework\TestCase;

/**
 * Contract source: nest-payment-gateway apps/api-gateway/src/sanction/sanction.controller.ts,
 * sanction.service.ts, libs/proto/sanction/sanction.proto and the gateway envelope
 * (libs/common/src/interceptors/gateway-format.interceptor.ts): the screening fields are
 * under `data`; the top-level `requestId` is the HTTP request's. Names are fictional.
 */
final class SanctionClientTest extends TestCase
{
    /** @return array{0:SanctionClient,1:FakeHttpClient} */
    private function make(): array
    {
        $keys = Ed25519Signer::generateKeyPair();
        $config = new Configuration([
            'baseUrl' => 'https://gw.example.com',
            'keyId' => 'kid_1',
            'privateKey' => $keys['privateKey'],
        ]);
        $signer = new Ed25519Signer($keys['privateKey']);
        $http = new FakeHttpClient();
        $store = new InMemoryTokenStore();
        $store->set($config->tokenCacheKey(), 'bearer_x', 3600);
        $tokens = new TokenManager($config, $signer, $http, $store);

        // One transport for the gateway and the storage PUTs, so the calls stay in order.
        return [new SanctionClient(new ApiClient($config, $signer, $tokens, $http), $http), $http];
    }

    /**
     * @param array<string,mixed> $data
     * @param array<string,mixed> $extra
     * @return array<string,mixed>
     */
    private static function envelope(array $data, array $extra = []): array
    {
        return array_merge(['status' => 'success', 'code' => 'sanction.screen_name.completed', 'data' => $data, 'statusCode' => 200, 'requestId' => 'req_http_1'], $extra);
    }

    /**
     * @param array<string,mixed> $overrides
     * @return array<string,mixed>
     */
    private static function nameData(array $overrides = []): array
    {
        return array_merge([
            'latencyMs' => 42,
            'screeningRequestId' => 'scr_1',
            'publicationId' => 'pub_1',
            'publicationRevision' => 34,
            'coverageStatus' => 'COMPLETE',
            'evidenceRef' => 'ev_1',
            'screenedRiskDomains' => ['sanctions', 'pep'],
            'uncoveredRiskDomains' => [],
            'matches' => [],
            'datasetFreshnessJson' => '{"OFAC":"2026-10-18"}',
        ], $overrides);
    }

    public function testScreenNameReadsMatchesFromDataWithLists(): void
    {
        [$sanction, $http] = $this->make();
        $http->pushJson(200, self::envelope(self::nameData([
            'matches' => [[
                'hitId' => 'h1', 'entityId' => 'e1', 'matchedName' => 'Ayla Kurgu', 'listCode' => 'OFAC SDN',
                'sourceListName' => 'OFAC SDN', 'score' => 0.92, 'hitType' => 'probable', 'riskDomains' => ['sanctions'],
                'lists' => [
                    ['datasetCode' => 'OFAC', 'displayName' => 'OFAC SDN', 'datasetVersionId' => 'v9', 'programs' => ['SDGT'], 'entityIds' => ['e1'], 'listings' => []],
                    ['datasetCode' => 'UN', 'displayName' => 'UN SC', 'datasetVersionId' => 'v3', 'entityIds' => ['e7']],
                ],
            ]],
        ])));

        $req = (new ScreenNameRequest('Ayla Kurgu'))
            ->withCountry('TR')
            ->withSubjectType(SubjectType::PERSON)
            ->withMode(ScreenMode::SANCTIONS_PEP)
            ->withRiskDomains([RiskDomain::SANCTIONS, RiskDomain::PEP])
            ->withThreshold(0.85)
            ->withCustomerReference('42');
        $result = $sanction->screenName($req);

        $this->assertTrue($result->hasMatches());
        $this->assertFalse($result->isClear());
        $this->assertSame('scr_1', $result->screeningRequestId());
        $this->assertSame('req_http_1', $result->requestId(), 'the envelope requestId is the HTTP request id');
        $this->assertSame('pub_1', $result->publicationId());
        $this->assertSame(34, $result->publicationRevision());
        $this->assertSame(CoverageStatus::COMPLETE, $result->coverageStatus());
        $this->assertSame('ev_1', $result->evidenceRef());
        $this->assertSame(['OFAC' => '2026-10-18'], $result->datasetFreshness());
        $match = $result->matches()[0];
        $this->assertSame('e1', $match->entityId());
        $this->assertSame('OFAC SDN', $match->sourceListName());
        $this->assertSame(['sanctions'], $match->riskDomains());
        $this->assertCount(2, $match->lists());
        $this->assertSame('UN', $match->lists()[1]->datasetCode());
        $this->assertSame(['e7'], $match->lists()[1]->entityIds());
        $this->assertSame(0.92, $result->topScore());

        $call = $http->lastCall();
        $this->assertSame('POST', $call['method']);
        $this->assertStringEndsWith('/api/v1/sanction/screening/name', $call['url']);
        $this->assertArrayNotHasKey('X-Signature', $call['headers'], 'sanction is bearer-only');
        $body = json_decode((string) $call['body'], true);
        $this->assertSame('Ayla Kurgu', $body['name']);
        $this->assertSame(['sanctions', 'pep'], $body['riskDomains']);
        $this->assertSame('sanctions_pep', $body['mode']);
        $this->assertSame('42', $body['customerReference']);
    }

    public function testNoMatchIsClearOnlyWithCompleteCoverage(): void
    {
        [$sanction, $http] = $this->make();
        $http->pushJson(200, self::envelope(self::nameData()));
        $http->pushJson(200, self::envelope(self::nameData(['coverageStatus' => 'PARTIAL', 'uncoveredRiskDomains' => ['vessel']])));
        $http->pushJson(200, self::envelope(self::nameData(['coverageStatus' => 'DEGRADED'])));
        $http->pushJson(200, self::envelope(self::nameData(['coverageStatus' => null, 'publicationId' => null])));

        $this->assertTrue($sanction->screenName(new ScreenNameRequest('Can Örnek'))->isClear());
        $partial = $sanction->screenName(new ScreenNameRequest('Can Örnek'));
        $this->assertFalse($partial->isClear());
        $this->assertSame(['vessel'], $partial->uncoveredRiskDomains());
        $this->assertFalse($sanction->screenName(new ScreenNameRequest('Can Örnek'))->isClear());
        $replay = $sanction->screenName(new ScreenNameRequest('Can Örnek'));
        $this->assertFalse($replay->isClear(), 'a replay without coverage is not clear');
        $this->assertNull($replay->publicationId());
    }

    public function testAScreeningThatCannotRunThrows(): void
    {
        [$sanction, $http] = $this->make();
        $http->pushJson(503, ['status' => 'failure', 'code' => 'sanction.screen_name.failed', 'message' => 'No list publication.', 'statusCode' => 503]);

        try {
            $sanction->screenName(new ScreenNameRequest('Can Örnek'));
            $this->fail('a failed screening must throw');
        } catch (ApiException $e) {
            $this->assertSame(503, $e->getStatusCode());
            $this->assertSame('sanction.screen_name.failed', $e->getErrorCode());
        }
    }

    public function testA2xxFailureEnvelopeIsRefused(): void
    {
        [$sanction, $http] = $this->make();
        $http->pushJson(200, ['status' => 'failure', 'code' => 'sanction.wallet.failed', 'data' => ['hits' => [], 'publicationHits' => []]]);

        $this->expectException(ApiException::class);
        $sanction->screenWallet('0x0000000000000000000000000000000000000001');
    }

    public function testRequestChecksBeforeSending(): void
    {
        [$sanction, $http] = $this->make();
        foreach ([
            static fn () => (new ScreenNameRequest('Can Örnek'))->withRiskDomains(['pep', 'crypto']),
            static fn () => (new ScreenNameRequest('Can Örnek'))->withRiskDomains([]),
            static fn () => $sanction->screenWallet('0x01', 'ethereum', ['mode' => 'full']),
            static fn () => $sanction->screenPublicProcurementBan(['onlyActive' => true]),
            static fn () => $sanction->screenTransaction(['amount' => '100', 'parties' => []]),
            static fn () => $sanction->screenTransaction(['parties' => [['name' => 'Can Örnek', 'iban' => 'x']]]),
            static fn () => $sanction->screenAccount('TR000000000000000000000000', 'iban', ['merchantId' => 'm_1']),
            static fn () => $sanction->listMonitoringAlerts(['severity' => 'high']),
            static fn () => $sanction->getEntityGraph(' '),
        ] as $index => $call) {
            try {
                $call();
                $this->fail("case {$index} must be refused before sending");
            } catch (ConfigurationException $e) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, $http->callCount(), 'nothing reached the gateway');
    }

    public function testWalletKeepsPublicationHitsApartFromYourListHits(): void
    {
        [$sanction, $http] = $this->make();
        $http->pushJson(200, self::envelope([
            'address' => '0xabc', 'chain' => 'ethereum', 'isSanctioned' => true, 'riskScore' => 100, 'riskLevel' => 'critical',
            'publicationId' => 'pub_1', 'publicationRevision' => 34, 'coverageStatus' => 'COMPLETE', 'evidenceRef' => 'ev_w',
            'publicationHits' => [[
                'hitId' => 'wp1', 'entityName' => 'Örnek Holding', 'riskCategory' => 'sanctions', 'score' => 100,
                'listedAddress' => '0xABC', 'listedChains' => ['ETH'], 'caseRule' => 'EVM_HEX',
                'lists' => [['datasetCode' => 'OFAC']],
            ]],
            'hits' => [['hitId' => 'wh1', 'riskCategory' => 'mixer', 'score' => 0.4]],
        ], ['code' => 'sanction.wallet.completed']));

        $result = $sanction->screenWallet('0xabc', 'ethereum', ['mode' => WalletScreenMode::WALLET_RISK]);

        $this->assertTrue($result->isSanctioned());
        $this->assertTrue($result->isHit());
        $this->assertFalse($result->isClear());
        $this->assertCount(1, $result->publicationHits());
        $this->assertSame('EVM_HEX', $result->publicationHits()[0]->caseRule());
        $this->assertSame(['ETH'], $result->publicationHits()[0]->listedChains());
        $this->assertSame('OFAC', $result->publicationHits()[0]->lists()[0]->datasetCode());
        $this->assertSame('wh1', $result->hits()[0]['hitId']);
        $this->assertSame(100.0, $result->riskScore());

        $body = json_decode((string) $http->lastCall()['body'], true);
        $this->assertSame(['walletAddress' => '0xabc', 'chain' => 'ethereum', 'mode' => 'wallet_risk'], $body);
    }

    public function testProcurementBanIsNotClearWhileKikIsUncovered(): void
    {
        [$sanction, $http] = $this->make();
        $http->pushJson(200, self::envelope([
            'matched' => false, 'riskScore' => 0, 'decision' => 'allow', 'hits' => [],
            'publicationId' => 'pub_1', 'publicationRevision' => 34, 'coverageStatus' => 'PARTIAL', 'evidenceRef' => 'ev_p',
            'screenedRiskDomains' => ['debarment'],
            'searchedLists' => [['datasetCode' => 'WB_DEBARRED', 'displayName' => 'World Bank', 'datasetVersionId' => 'v1']],
            'uncoveredSources' => [['datasetCode' => 'TR_PUBLIC_PROCUREMENT_BAN', 'displayName' => 'KİK', 'reason' => 'NOT_PUBLISHED']],
        ], ['code' => 'sanction.public_procurement.completed']));

        $result = $sanction->screenPublicProcurementBan(['vkn' => '0000000000', 'onlyActive' => true]);

        $this->assertFalse($result->isHit());
        $this->assertFalse($result->isClear());
        $this->assertSame(CoverageStatus::PARTIAL, $result->coverageStatus());
        $this->assertSame('WB_DEBARRED', $result->searchedLists()[0]['datasetCode']);
        $this->assertSame('TR_PUBLIC_PROCUREMENT_BAN', $result->uncoveredSources()[0]['datasetCode']);
        $this->assertStringEndsWith('/api/v1/sanction/intelligence/public-procurement-ban', $http->lastCall()['url']);
    }

    public function testTransactionNeedsCompleteCoverageAndAccountDoesNot(): void
    {
        [$sanction, $http] = $this->make();
        $http->pushJson(200, self::envelope(['decision' => 'allow', 'riskScore' => 0, 'caseRequired' => false, 'coverageStatus' => 'PARTIAL', 'resultsJson' => '{"parties":[]}']));
        $http->pushJson(200, self::envelope(['decision' => 'allow', 'riskScore' => 0, 'caseRequired' => false, 'coverageStatus' => 'COMPLETE']));
        $http->pushJson(200, self::envelope(['isSanctioned' => false, 'isBlacklisted' => false, 'riskScore' => 0, 'hits' => []]));

        $partial = $sanction->screenTransaction(['transactionType' => 'transfer', 'amount' => '100', 'currency' => 'TRY', 'parties' => [['role' => 'payee', 'name' => 'Can Örnek']]]);
        $this->assertFalse($partial->isClear());
        $this->assertSame(['parties' => []], $partial->results());
        $this->assertTrue($sanction->screenTransaction(['accounts' => [['accountType' => 'iban', 'value' => 'TR000000000000000000000000']]])->isClear());
        $this->assertTrue($sanction->screenAccount('TR000000000000000000000000', 'iban')->isClear());
        $this->assertStringEndsWith('/api/v1/sanction/screening/account', $http->lastCall()['url']);
    }

    public function testListsReadCursorAndPageInfo(): void
    {
        [$sanction, $http] = $this->make();
        $http->pushJson(200, self::envelope(['items' => [['runId' => 'r1']], 'nextCursor' => 'c2', 'runsToday' => 2]));
        $http->pushJson(200, self::envelope(['items' => [['runId' => 'r2']], 'nextCursor' => '']));

        $runs = [];
        foreach ($sanction->iterateScreeningHistory(['limit' => 1]) as $row) {
            $runs[] = $row['runId'];
        }
        $this->assertSame(['r1', 'r2'], $runs);
        $this->assertStringEndsWith('/api/v1/sanction/screening/history?limit=1&cursor=c2', $http->lastCall()['url']);

        $http->pushJson(200, self::envelope(['items' => [['type' => 'person', 'label' => 'Can Örnek']], 'totalEntries' => 7], [
            'pageInfo' => ['hasMore' => true, 'nextCursor' => 'b2', 'totalCount' => 7],
        ]));
        $page = $sanction->listBlacklistEntries(['limit' => 1]);
        $this->assertSame('b2', $page->nextCursor());
        $this->assertTrue($page->hasMore());
        $this->assertSame(7, $page->totalCount());

        $http->pushJson(200, self::envelope(['items' => [['alertId' => 'a1']], 'nextCursor' => '']));
        $this->assertSame([['alertId' => 'a1']], $sanction->monitoringAlerts(['status' => 'open', 'limit' => 25]));
        $this->assertStringEndsWith('/api/v1/sanction/monitoring/alerts?status=open&limit=25', $http->lastCall()['url']);
    }

    public function testMonitoringAndIntelligenceRoutes(): void
    {
        [$sanction, $http] = $this->make();
        $http->pushJson(200, self::envelope(['monitoredEntityId' => 'me_1']));
        $this->assertSame('me_1', $sanction->registerMonitoring('42', ['name' => 'Can Örnek', 'country' => 'TR'], SubjectType::PERSON, ['riskDomainScope' => ['sanctions']]));
        $body = json_decode((string) $http->lastCall()['body'], true);
        $this->assertSame('42', $body['externalCustomerId']);
        $this->assertStringContainsString('Can Örnek', (string) $body['profileJson']);
        $this->assertSame(['sanctions'], $body['riskDomainScope']);

        $http->pushJson(200, self::envelope(['items' => [], 'nextCursor' => '']));
        $sanction->listMonitoredEntities(['activeOnly' => false, 'includeTotal' => true]);
        $this->assertStringEndsWith('/api/v1/sanction/monitoring/entities?activeOnly=false&includeTotal=true', $http->lastCall()['url']);

        $http->pushJson(200, self::envelope(['entityId' => 'e/1', 'profile' => []]));
        $this->assertSame('e/1', $sanction->getEntityProfile('e/1', 'scr_1')['entityId']);
        $this->assertStringEndsWith('/api/v1/sanction/intelligence/entity-profiles/e%2F1?screeningRequestId=scr_1', $http->lastCall()['url']);

        $http->pushJson(200, self::envelope(['paths' => []]));
        $sanction->getIndirectExposure('e1', 3, ['e1', 'e2']);
        $this->assertStringEndsWith('/api/v1/sanction/intelligence/indirect-exposure/e1?maxDepth=3&entityIds=e1%2Ce2', $http->lastCall()['url']);

        $http->pushJson(200, self::envelope(['items' => []]));
        $sanction->searchEntities('Örnek', 5);
        $this->assertSame('GET', $http->lastCall()['method']);
        $this->assertNull($http->lastCall()['body']);
    }

    public function testScreenNameRequiresName(): void
    {
        $this->expectException(ConfigurationException::class);
        new ScreenNameRequest('   ');
    }

    public function testSubmitHitDecisionPostsDisposition(): void
    {
        [$sanction, $http] = $this->make();
        $http->pushJson(200, ['success' => true, 'decisionId' => 'd1', 'finalDisposition' => 'false_positive']);

        $res = $sanction->submitHitDecision(['hitId' => 'h1', 'analystId' => 'a1', 'analystDisposition' => 'false_positive']);

        $this->assertSame('d1', $res['decisionId']);
        $call = $http->lastCall();
        $this->assertSame('POST', $call['method']);
        $this->assertStringEndsWith('/api/v1/sanction/analyst/hit-decisions', $call['url']);
    }

    public function testAssignCaseEncodesPath(): void
    {
        [$sanction, $http] = $this->make();
        $http->pushJson(200, ['success' => true, 'caseId' => 'c1', 'ownerUserId' => 'a1', 'caseStatus' => 'assigned']);

        $sanction->assignCase('c1', 'a1');

        $call = $http->lastCall();
        $this->assertSame('POST', $call['method']);
        $this->assertStringEndsWith('/api/v1/sanction/analyst/cases/c1/assign', $call['url']);
        $body = json_decode((string) $call['body'], true);
        $this->assertSame('a1', $body['analystId']);
    }

    public function testTheRetiredProcurementSyncIsGone(): void
    {
        $this->assertFalse(method_exists(SanctionClient::class, 'syncProcurementBans'));
    }

    // ── Bulk screening ──────────────────────────────────────────────────────
    // Contract source: apps/api-gateway/src/sanction/batch/sanction-batch.controller.ts and
    // sanction-batch-gateway.service.ts. Rows and names are synthetic.

    private const BATCH_ID = '5b0f3a1c-2d4e-4f60-8a7b-9c0d1e2f3a4b';
    private const ACTOR = 'analyst.01@example.com';
    private const STORAGE = 'https://storage.example.com/batch-input';

    /**
     * @param array<string,mixed> $overrides
     * @return array<string,mixed>
     */
    private static function batch(array $overrides = []): array
    {
        return array_merge(['batchId' => self::BATCH_ID, 'name' => 'Q4 customers', 'status' => BatchStatus::DRAFT, 'counts' => ['rowCount' => 0]], $overrides);
    }

    public function testCreateBatchSendsTheActorAndAnIdempotencyKey(): void
    {
        [$sanction, $http] = $this->make();
        $http->pushJson(201, self::envelope(['batch' => self::batch()], ['code' => 'sanction.batch.created']));
        $http->pushJson(201, self::envelope(['batch' => self::batch()], ['code' => 'sanction.batch.created']));

        $created = $sanction->createBatch([
            'name' => 'Q4 customers',
            'retentionDays' => 30,
            'defaultSubjectType' => SubjectType::PERSON,
            'listScope' => ['listIds' => ['list-a'], 'excludeListIds' => ['list-c']],
            'headlineGroups' => [['id' => 'core', 'labelTr' => 'Temel', 'labelEn' => 'Core', 'listIds' => ['list-a']]],
        ], self::ACTOR, 'batch-create-0001');

        $this->assertSame(self::BATCH_ID, $created['batch']['batchId']);
        $call = $http->lastCall();
        $this->assertSame('POST', $call['method']);
        $this->assertSame('https://gw.example.com/api/v1/sanction/batches', $call['url']);
        $this->assertSame(self::ACTOR, $call['headers']['X-Actor-Id']);
        $this->assertSame('batch-create-0001', $call['headers']['Idempotency-Key']);
        $this->assertArrayNotHasKey('X-Signature', $call['headers'], 'sanction is bearer-only');
        $this->assertSame(['listIds' => ['list-a'], 'excludeListIds' => ['list-c']], json_decode((string) $call['body'], true)['listScope']);

        $sanction->createBatch(['name' => 'Q4 customers'], self::ACTOR);
        $this->assertMatchesRegularExpression('/^sanction-batch-[0-9a-f]{32}$/', $http->lastCall()['headers']['Idempotency-Key']);
    }

    public function testBatchWritesAreCheckedBeforeSending(): void
    {
        [$sanction, $http] = $this->make();
        $row = ['name' => 'Deniz Örnekoğlu'];
        foreach ([
            static fn () => $sanction->createBatch(['name' => 'x'], ''),
            static fn () => $sanction->createBatch(['name' => 'x'], 'team:ops'),
            static fn () => $sanction->createBatch(['name' => 'x'], self::ACTOR, 'short'),
            static fn () => $sanction->createBatch(['name' => 'x', 'listScope' => [['listIds' => ['a']]]], self::ACTOR),
            static fn () => $sanction->createBatch(['name' => 'x', 'listScope' => ['lists' => ['a']]], self::ACTOR),
            static fn () => $sanction->createBatch(['name' => 'x', 'headlineGroups' => [['id' => 'core']]], self::ACTOR),
            static fn () => $sanction->createBatch(['name' => 'x', 'defaultSubjectType' => 'vessel'], self::ACTOR),
            static fn () => $sanction->createBatch(['name' => 'x', 'merchantId' => 'm_1'], self::ACTOR),
            static fn () => $sanction->appendBatchRows(self::BATCH_ID, 0, [$row], ''),
            static fn () => $sanction->appendBatchRows(self::BATCH_ID, 0, [['name' => 'A', 'identifiers' => [['type' => 'tckn']]]], self::ACTOR),
            static fn () => $sanction->appendBatchRows(self::BATCH_ID, 0, [['name' => 'A', 'subjectType' => 'ship']], self::ACTOR),
            static fn () => $sanction->appendBatchRows(self::BATCH_ID, 0, [['fullName' => 'A']], self::ACTOR),
            static fn () => $sanction->createBatchUploadSession(self::BATCH_ID, 'a.csv', 'text/csv', 1, str_repeat('a', 64), ''),
            static fn () => $sanction->completeBatchUpload(self::BATCH_ID, 'u', [['partNo' => 1, 'etag' => 'e']], ''),
            static fn () => $sanction->setBatchColumnMapping(self::BATCH_ID, ['Ad' => 'name'], ''),
            static fn () => $sanction->submitBatch(self::BATCH_ID, '0', ''),
            static fn () => $sanction->submitBatch(self::BATCH_ID, '15.00', self::ACTOR),
            static fn () => $sanction->cancelBatch(self::BATCH_ID, ''),
            static fn () => $sanction->eraseBatch(self::BATCH_ID, ''),
            static fn () => $sanction->getBatchResultRow(self::BATCH_ID, 0),
            static fn () => $sanction->getBatchReportUrl(self::BATCH_ID, 'docx'),
            static fn () => $sanction->getBatchReportUrl(self::BATCH_ID, 'pdf', 'de'),
            static fn () => $sanction->listBatchResults(self::BATCH_ID, ['severity' => 'high']),
            static fn () => $sanction->getBatch(' '),
        ] as $index => $call) {
            try {
                $call();
                $this->fail("case {$index} must be refused before sending");
            } catch (ConfigurationException $e) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, $http->callCount(), 'nothing reached the gateway');

        $actorRoutes = array_keys(array_filter(SanctionRoutes::ROUTES, static fn (array $route): bool => !empty($route['actorId'])));
        sort($actorRoutes);
        $this->assertSame(['appendBatchRows', 'cancelBatch', 'completeBatchUpload', 'createBatch', 'createBatchUploadSession', 'eraseBatch', 'setBatchColumnMapping', 'submitBatch'], $actorRoutes);
    }

    public function testRowsMappingEstimateAndSubmit(): void
    {
        [$sanction, $http] = $this->make();
        $http->pushJson(200, self::envelope(['accepted' => 2, 'rowCount' => 2], ['code' => 'sanction.batch.rows.accepted']));
        $http->pushJson(200, self::envelope(['batch' => self::batch(['status' => BatchStatus::VALIDATING])], ['code' => 'sanction.batch.mapping.saved']));
        $http->pushJson(200, self::envelope(['estimateRows' => 2, 'estimateAmountMinor' => '1500', 'unitFeeMinor' => '750', 'currency' => 'TRY', 'pricingSource' => 'PLAN_UNIT_FEE'], ['code' => 'sanction.batch.estimate.computed']));
        $http->pushJson(200, self::envelope(['batch' => self::batch(['status' => BatchStatus::QUEUED])], ['code' => 'sanction.batch.submitted']));

        $rows = [
            ['name' => 'Deniz Örnekoğlu', 'subjectType' => 'person', 'dateOfBirth' => '1985-02-03', 'identifiers' => [['type' => 'passport', 'value' => 'P0000001']], 'customerReference' => 'cust-0001'],
            ['name' => 'Örnek Lojistik A.Ş.', 'subjectType' => 'organization'],
        ];
        $this->assertSame(['accepted' => 2, 'rowCount' => 2], $sanction->appendBatchRows(self::BATCH_ID, 0, $rows, self::ACTOR));
        $call = $http->lastCall();
        $this->assertStringEndsWith('/api/v1/sanction/batches/' . self::BATCH_ID . '/rows', $call['url']);
        $this->assertSame(['chunkNo' => 0, 'rows' => $rows], json_decode((string) $call['body'], true));
        $this->assertSame(self::ACTOR, $call['headers']['X-Actor-Id']);
        $this->assertArrayNotHasKey('Idempotency-Key', $call['headers']);

        $sanction->setBatchColumnMapping(self::BATCH_ID, ['Ad Soyad' => 'name', 'Vergi No' => 'identifier:lei'], self::ACTOR, SubjectType::PERSON);
        $this->assertSame(['mapping' => ['Ad Soyad' => 'name', 'Vergi No' => 'identifier:lei'], 'defaultSubjectType' => 'person'], json_decode((string) $http->lastCall()['body'], true));

        $estimate = $sanction->getBatchEstimate(self::BATCH_ID);
        $this->assertSame('GET', $http->lastCall()['method']);
        $this->assertArrayNotHasKey('X-Actor-Id', $http->lastCall()['headers']);
        $this->assertSame(BatchStatus::QUEUED, $sanction->submitBatch(self::BATCH_ID, $estimate['estimateAmountMinor'], self::ACTOR)['batch']['status']);
        $this->assertSame(['confirmEstimate' => true, 'estimateAmountMinor' => '1500'], json_decode((string) $http->lastCall()['body'], true));
    }

    public function testColumnMappingIsAlwaysAJsonObject(): void
    {
        [$sanction, $http] = $this->make();
        $http->pushJson(200, self::envelope(['batch' => self::batch(['status' => BatchStatus::VALIDATING])]));

        // Numeric column headers become integer keys 0..n in PHP; the body must still be an object.
        $sanction->setBatchColumnMapping(self::BATCH_ID, ['0' => 'name', '1' => 'country'], self::ACTOR);

        $raw = (string) $http->lastCall()['body'];
        $this->assertStringContainsString('"mapping":{"0":"name","1":"country"}', $raw);
        $this->assertSame(['0' => 'name', '1' => 'country'], json_decode($raw, true)['mapping']);

        foreach ([[], ['Ad' => ''], ['Ad' => 3]] as $index => $mapping) {
            try {
                $sanction->setBatchColumnMapping(self::BATCH_ID, $mapping, self::ACTOR);
                $this->fail("mapping case {$index} must be refused before sending");
            } catch (ConfigurationException $e) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(1, $http->callCount());
    }

    public function testABusyGatewayCarriesRetryAfter(): void
    {
        [$sanction, $http] = $this->make();
        $http->pushJson(503, ['status' => 'failure', 'code' => 'sanction.batch.capacity_busy', 'message' => 'Bulk screening is busy; retry shortly.', 'statusCode' => 503], ['retry-after' => '5']);
        try {
            $sanction->appendBatchRows(self::BATCH_ID, 0, [['name' => 'Deniz Örnekoğlu']], self::ACTOR);
            $this->fail('a busy gateway must throw');
        } catch (ApiException $e) {
            $this->assertSame(503, $e->getStatusCode());
            $this->assertSame('sanction.batch.capacity_busy', $e->getErrorCode());
            $this->assertSame(5, $e->getRetryAfter());
        }
    }

    public function testBatchListsReportsAndErasure(): void
    {
        [$sanction, $http] = $this->make();
        $http->pushJson(200, self::envelope(['items' => [self::batch(['batchId' => 'b1'])], 'nextCursor' => 'c2', 'pageInfo' => ['hasMore' => true, 'nextCursor' => 'c2']]));
        $http->pushJson(200, self::envelope(['items' => [self::batch(['batchId' => 'b2'])], 'nextCursor' => null, 'pageInfo' => ['hasMore' => false, 'nextCursor' => null]]));
        $ids = [];
        foreach ($sanction->iterateBatches(['limit' => 1, 'status' => [BatchStatus::QUEUED, BatchStatus::RUNNING]]) as $batch) {
            $ids[] = $batch['batchId'];
        }
        $this->assertSame(['b1', 'b2'], $ids);
        $this->assertStringEndsWith('/api/v1/sanction/batches?limit=1&cursor=c2&status=QUEUED%2CRUNNING', $http->lastCall()['url']);

        $http->pushJson(200, self::envelope(['items' => [['rowNo' => 1, 'decision' => 'block', 'hits' => []]], 'nextCursor' => null]));
        $page = $sanction->listBatchResults(self::BATCH_ID, ['decision' => ['block', 'review'], 'tier' => 'HEADLINE', 'basis' => 'LINKED', 'limit' => 50]);
        $this->assertSame('block', $page->items()[0]['decision']);
        $this->assertStringEndsWith('/batches/' . self::BATCH_ID . '/results?limit=50&decision=block%2Creview&tier=HEADLINE&basis=LINKED', $http->lastCall()['url']);

        $http->pushJson(200, self::envelope(['row' => ['rowNo' => 7, 'hits' => []]]));
        $this->assertSame(7, $sanction->getBatchResultRow(self::BATCH_ID, 7)['row']['rowNo']);
        $this->assertStringEndsWith('/batches/' . self::BATCH_ID . '/results/7', $http->lastCall()['url']);

        $http->pushJson(200, self::envelope(['url' => 'https://storage.example.com/report.pdf?X-Amz-Signature=x', 'expiresAt' => '2026-11-25T10:05:00.000Z', 'sha256' => str_repeat('b', 64), 'bytes' => 1024, 'fileName' => 'report.pdf']));
        $this->assertSame(1024, $sanction->getBatchReportUrl(self::BATCH_ID, BatchReportFormat::PDF, 'en')['bytes']);
        $this->assertStringEndsWith('/batches/' . self::BATCH_ID . '/reports/pdf?lang=en', $http->lastCall()['url']);

        $http->pushJson(200, self::envelope(['batch' => self::batch(['status' => BatchStatus::CANCELLED]), 'note' => 'Rows screened before the cancellation stay billed.']));
        $sanction->cancelBatch(self::BATCH_ID, self::ACTOR);
        $this->assertSame('{}', $http->lastCall()['body'], 'an empty body is an object');

        $http->pushJson(200, self::envelope(['certificate' => ['batchId' => self::BATCH_ID]]));
        $this->assertSame(self::BATCH_ID, $sanction->eraseBatch(self::BATCH_ID, self::ACTOR, 'customer request')['certificate']['batchId']);
        $call = $http->lastCall();
        $this->assertSame('DELETE', $call['method']);
        $this->assertStringEndsWith('/api/v1/sanction/batches/' . self::BATCH_ID, $call['url']);
        $this->assertSame(['reason' => 'customer request'], json_decode((string) $call['body'], true));
        $this->assertSame(self::ACTOR, $call['headers']['X-Actor-Id']);

        $http->pushJson(200, self::envelope(['certificate' => ['batchId' => self::BATCH_ID, 'pdfUrl' => 'https://storage.example.com/c.pdf']]));
        $sanction->getBatchErasureCertificate(self::BATCH_ID);
        $this->assertStringEndsWith('/batches/' . self::BATCH_ID . '/erasure-certificate', $http->lastCall()['url']);

        $http->pushJson(200, self::envelope(['lists' => []]));
        $sanction->listCatalog('sanctions');
        $this->assertStringEndsWith('/api/v1/sanction/lists?riskDomain=sanctions', $http->lastCall()['url']);
    }

    public function testUploadBatchFilePutsEachPartWithoutCredentials(): void
    {
        [$sanction, $http] = $this->make();
        $csv = "Ad Soyad,Ülke\nDeniz Örnekoğlu,TR\nÖrnek Lojistik A.Ş.,TR\n";
        $path = tempnam(sys_get_temp_dir(), 'lunixi-batch-');
        file_put_contents($path, $csv);
        try {
            $parts = [];
            for ($offset = 0, $partNo = 1; $offset < strlen($csv); $offset += 20, $partNo++) {
                $parts[] = ['partNo' => $partNo, 'url' => self::STORAGE . "/input.csv?partNumber={$partNo}", 'bytes' => min(20, strlen($csv) - $offset), 'expiresAt' => '2026-11-25T10:00:00.000Z'];
            }
            $http->pushJson(201, self::envelope(['uploadId' => 'up-1', 'partSize' => 20, 'expiresAt' => '2026-11-25T10:00:00.000Z', 'parts' => $parts]));
            foreach ($parts as $part) {
                $http->push(new HttpResponse(200, ['etag' => '"etag-' . $part['partNo'] . '"'], ''));
            }
            $http->pushJson(200, self::envelope(['batch' => self::batch(['status' => BatchStatus::UPLOADED]), 'columns' => ['Ad Soyad'], 'suggestedMapping' => ['Ad Soyad' => 'name'], 'unmappedColumns' => [], 'warnings' => []]));

            $result = $sanction->uploadBatchFile(self::BATCH_ID, $path, self::ACTOR, 'customers.csv');

            $this->assertSame(['Ad Soyad' => 'name'], $result['suggestedMapping']);
            $session = $http->calls[0];
            $this->assertStringEndsWith('/batches/' . self::BATCH_ID . '/upload-session', $session['url']);
            $this->assertSame(self::ACTOR, $session['headers']['X-Actor-Id']);
            $this->assertSame(
                ['fileName' => 'customers.csv', 'contentType' => 'text/csv', 'bytes' => strlen($csv), 'sha256' => hash('sha256', $csv)],
                json_decode((string) $session['body'], true)
            );
            $puts = array_values(array_filter($http->calls, static fn (array $call): bool => $call['method'] === 'PUT'));
            $this->assertCount(count($parts), $puts);
            $this->assertSame($csv, implode('', array_map(static fn (array $put): string => (string) $put['body'], $puts)), 'the parts are the file, in order');
            foreach ($puts as $put) {
                $this->assertStringStartsWith(self::STORAGE, $put['url']);
                $this->assertSame(['Content-Length' => (string) strlen((string) $put['body'])], $put['headers'], 'only Content-Length, never the access token');
            }
            $complete = $http->lastCall();
            $this->assertStringEndsWith('/batches/' . self::BATCH_ID . '/upload-complete', $complete['url']);
            $this->assertSame(
                ['uploadId' => 'up-1', 'parts' => array_map(static fn (array $part): array => ['partNo' => $part['partNo'], 'etag' => '"etag-' . $part['partNo'] . '"'], $parts)],
                json_decode((string) $complete['body'], true)
            );
        } finally {
            unlink($path);
        }
    }

    public function testUploadBatchFileStopsOnAStorageErrorOrAnUnusableSession(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'lunixi-batch-');
        file_put_contents($path, "Ad Soyad\nDeniz Örnekoğlu\n");
        try {
            [$sanction, $http] = $this->make();
            $http->pushJson(201, self::envelope(['uploadId' => 'up-1', 'parts' => [['partNo' => 1, 'url' => self::STORAGE . '/x', 'bytes' => filesize($path)]]]));
            $http->push(new HttpResponse(403, [], '<Error><Code>AccessDenied</Code></Error>'));
            try {
                $sanction->uploadBatchFile(self::BATCH_ID, $path, self::ACTOR, 'customers.csv');
                $this->fail('a refused part must throw');
            } catch (ApiException $e) {
                $this->assertSame(403, $e->getStatusCode());
                $this->assertSame('AccessDenied', $e->getErrorCode());
            }
            $this->assertSame(2, $http->callCount(), 'no completion after a failed part');

            [$sanction, $http] = $this->make();
            $http->pushJson(201, self::envelope(['uploadId' => 'up-1', 'parts' => [['partNo' => 1, 'url' => self::STORAGE . '/x', 'bytes' => 3]]]));
            try {
                $sanction->uploadBatchFile(self::BATCH_ID, $path, self::ACTOR, 'customers.csv');
                $this->fail('a session that does not cover the file must throw');
            } catch (ApiException $e) {
                $this->assertStringContainsString('usable upload parts', $e->getMessage());
            }
            $this->assertSame(1, $http->callCount(), 'no PUT');

            [$sanction, $http] = $this->make();
            foreach ([
                static fn () => $sanction->uploadBatchFile(self::BATCH_ID, $path, self::ACTOR),
                static fn () => $sanction->uploadBatchFile(self::BATCH_ID, $path, self::ACTOR, 'customers.txt'),
                static fn () => $sanction->uploadBatchFile(self::BATCH_ID, $path . '.missing', self::ACTOR, 'customers.csv'),
                static fn () => $sanction->uploadBatchFile(self::BATCH_ID, $path, '', 'customers.csv'),
            ] as $index => $call) {
                try {
                    $call();
                    $this->fail("upload case {$index} must be refused before sending");
                } catch (ConfigurationException $e) {
                    $this->addToAssertionCount(1);
                }
            }
            $this->assertSame(0, $http->callCount());
        } finally {
            unlink($path);
        }
    }

    public function testBulkScreeningWebhookEvents(): void
    {
        $this->assertSame('sanction.batch_screening.completed', SanctionEvents::BATCH_SCREENING_COMPLETED);
        $this->assertSame('sanction.batch_screening.failed', SanctionEvents::BATCH_SCREENING_FAILED);
        $this->assertSame('sanction.batch_screening.erased', SanctionEvents::BATCH_SCREENING_ERASED);
    }

    /** The route table's single source is the Node SDK's SANCTION_ROUTES. */
    public function testTheRouteTableMatchesTheNodeSdk(): void
    {
        $source = dirname(__DIR__, 3) . '/node/src/sanction/sanction-values.js';
        if (!is_dir(dirname(__DIR__, 3) . '/node')) {
            $this->markTestSkipped('Parity with the Node SDK is checked in the Lunixi monorepo only.');
        }
        $this->assertFileExists($source);
        $node = trim((string) shell_exec('command -v node'));
        if ($node === '') {
            $this->markTestSkipped('node is not installed');
        }
        $json = shell_exec(escapeshellarg($node) . ' -e ' . escapeshellarg(
            'const v = require(process.argv[1]); process.stdout.write(JSON.stringify({ routes: v.SANCTION_ROUTES, nested: v.SANCTION_NESTED_FIELDS, values: v.SANCTION_VALUE_SETS, events: v.SanctionEvents, batch: { status: v.SanctionBatchStatus, decision: v.SanctionBatchDecision, rowStatus: v.SanctionBatchRowStatus, tier: v.SanctionBatchTier, reportFormat: v.SanctionBatchReportFormat, mappingField: v.SanctionBatchMappingField, reasonCode: v.SanctionBatchReasonCode, failureCode: v.SanctionBatchFailureCode, invalidReason: v.SanctionBatchInvalidReason, pricingSource: v.SanctionBatchPricingSource } }))'
        ) . ' ' . escapeshellarg($source));
        $node = json_decode((string) $json, true);
        $this->assertSame($node['routes'], SanctionRoutes::ROUTES);
        $this->assertSame($node['nested'], SanctionRoutes::NESTED_FIELDS);
        $this->assertSame($node['values'], SanctionRoutes::VALUE_SETS);
        $this->assertSame(RiskDomain::ALL, SanctionRoutes::VALUE_SETS['screenName.riskDomains']);
        $this->assertSame(WalletScreenMode::ALL, SanctionRoutes::VALUE_SETS['screenWallet.mode']);
        $this->assertSame($node['events'], (new \ReflectionClass(SanctionEvents::class))->getConstants());
        $classes = [
            'status' => 'BatchStatus', 'decision' => 'BatchDecision', 'rowStatus' => 'BatchRowStatus', 'tier' => 'BatchTier',
            'reportFormat' => 'BatchReportFormat', 'mappingField' => 'BatchMappingField', 'reasonCode' => 'BatchReasonCode',
            'failureCode' => 'BatchFailureCode', 'invalidReason' => 'BatchInvalidReason', 'pricingSource' => 'BatchPricingSource',
        ];
        foreach ($classes as $key => $class) {
            $constants = (new \ReflectionClass('Lunixi\\Sdk\\Sanction\\' . $class))->getConstants();
            unset($constants['ALL']);
            $this->assertSame($node['batch'][$key], $constants, $class);
            $this->assertSame(array_values($node['batch'][$key]), constant('Lunixi\\Sdk\\Sanction\\' . $class . '::ALL'), "{$class}::ALL");
        }
    }
}
