<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Tests\Fraud;

use Lunixi\Sdk\ApiClient;
use Lunixi\Sdk\Auth\Ed25519Signer;
use Lunixi\Sdk\Auth\InMemoryTokenStore;
use Lunixi\Sdk\Auth\TokenManager;
use Lunixi\Sdk\Configuration;
use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Fraud\CardPresentValues;
use Lunixi\Sdk\Fraud\EvaluateRequest;
use Lunixi\Sdk\Fraud\FraudClient;
use Lunixi\Sdk\Fraud\FraudDecisionValue;
use Lunixi\Sdk\Fraud\FraudEvents;
use Lunixi\Sdk\Fraud\DecisionWarningValues;
use Lunixi\Sdk\Fraud\HistoryImportValues;
use Lunixi\Sdk\Fraud\NamedListValues;
use Lunixi\Sdk\Tests\Support\FakeHttpClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FraudClientTest extends TestCase
{
    /** @return array{0:FraudClient,1:FakeHttpClient} */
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

        return [new FraudClient(new ApiClient($config, $signer, $tokens, $http)), $http];
    }

    public function testEvaluateIsBearerOnlyAndMapsDecision(): void
    {
        [$fraud, $http] = $this->make();
        $http->pushJson(200, ['success' => true, 'data' => [
            'decision' => 'force_3d', 'score' => 72.5, 'traceId' => 'tr_1',
            'reasonCodes' => ['high_amount_non_3d', 'new_customer'],
            'matchedRules' => ['rule_7'], 'tags' => ['watch'],
            'explainability' => ['summary' => 'Elevated risk; step-up advised.'],
        ]]);

        $req = (new EvaluateRequest())
            ->withSubjectType('card_payment')
            ->withProductContext('payment_form')
            ->withPayment(['amount' => '25000', 'currency' => 'TRY', 'is3D' => false])
            ->withCustomer(['email' => 'a@b.com', 'isNew' => true]);
        $decision = $fraud->evaluate($req);

        $this->assertSame(FraudDecisionValue::FORCE_3D, $decision->decision());
        $this->assertTrue($decision->isForce3D());
        $this->assertSame(72.5, $decision->score());
        $this->assertSame(['high_amount_non_3d', 'new_customer'], $decision->reasonCodes());
        $this->assertSame('Elevated risk; step-up advised.', $decision->explainabilitySummary());

        $call = $http->lastCall();
        $this->assertSame('POST', $call['method']);
        // 🔴 TAM YOL olculur. Eskiden `assertStringEndsWith('/fraud/decisions/evaluate')`
        //    yaziliydi ve `/api/v1` oneki EKSIKKEN de geciyordu — SDK'nin tamami
        //    404 donerken bu test yesildi. Onek testin kapsamina girmedigi icin
        //    hatayi kimse gormedi; artik tam yol kilitli.
        $this->assertStringEndsWith('/api/v1/fraud/decisions/evaluate', $call['url']);
        $this->assertArrayNotHasKey('X-Signature', $call['headers'], 'fraud is bearer-only, not step-up');
        $body = json_decode((string) $call['body'], true);
        $this->assertSame('card_payment', $body['subjectType']);
        $this->assertSame('25000', $body['payment']['amount']);
        $this->assertFalse($body['payment']['is3D']);
    }

    public function testLatestForPaymentQueriesByPaymentId(): void
    {
        [$fraud, $http] = $this->make();
        $http->pushJson(200, ['success' => true, 'data' => [
            ['decision' => 'block', 'score' => 95, 'traceId' => 'tr_9', 'paymentId' => 'pi_1'],
        ]]);

        $decision = $fraud->latestForPayment('pi_1');

        $this->assertNotNull($decision);
        $this->assertTrue($decision->isBlock());
        $this->assertSame('pi_1', $decision->paymentId());

        $url = $http->lastCall()['url'];
        $this->assertStringContainsString('/api/v1/fraud/decision-logs', $url);
        $this->assertStringContainsString('paymentId=pi_1', $url);
        $this->assertStringContainsString('limit=1', $url);
    }

    public function testDecisionLogByTraceId(): void
    {
        [$fraud, $http] = $this->make();
        $http->pushJson(200, ['success' => true, 'data' => ['decision' => 'allow', 'score' => 5, 'traceId' => 'tr_x']]);

        $decision = $fraud->decisionLog('tr_x');

        $this->assertTrue($decision->isAllow());
        $this->assertStringEndsWith('/api/v1/fraud/decision-logs/tr_x', $http->lastCall()['url']);
    }

    public function testDecisionLogsSendsCursorAndReadsSiblingPageInfo(): void
    {
        [$fraud, $http] = $this->make();
        // `pageInfo` is a SIBLING of `data` in the gateway envelope, not nested in it.
        $http->pushJson(200, [
            'success' => true,
            'data' => [['traceId' => 'tr_1', 'decision' => 'allow']],
            'pageInfo' => ['hasMore' => true, 'nextCursor' => 'cur_abc', 'totalCount' => null],
        ]);

        $list = $fraud->decisionLogs(['limit' => 1, 'cursor' => 'cur_prev']);

        $call = $http->lastCall();
        $this->assertStringContainsString('cursor=cur_prev', $call['url']);
        $this->assertSame(1, $list->count());
        $this->assertTrue($list->hasMore());
        $this->assertSame('cur_abc', $list->nextCursor());
        $this->assertNull($list->totalCount());
    }

    public function testDecisionLogsLastPageHasNoCursor(): void
    {
        [$fraud, $http] = $this->make();
        $http->pushJson(200, [
            'success' => true,
            'data' => [['traceId' => 'tr_9', 'decision' => 'allow']],
            'pageInfo' => ['hasMore' => false, 'nextCursor' => null, 'totalCount' => 12],
        ]);

        $list = $fraud->decisionLogs();

        $this->assertFalse($list->hasMore());
        $this->assertNull($list->nextCursor());
        $this->assertSame(12, $list->totalCount());
    }

    public function testFraudEventsAreThePlatformCatalogueKeys(): void
    {
        // Locked against organization-service `webhook-event-catalog.ts` (FRAUD_SERVICE)
        // and fraud-service `FRAUD_PLATFORM_EVENT_TYPES`. Internal Kafka topics
        // (`*.v1`) are NOT webhook event types.
        $this->assertSame([
            'fraud.flow.async_completed',
            'fraud.flow.action_triggered',
            'fraud.quota.threshold_reached',
            'fraud.alert.triggered',
            'fraud.service.degraded',
            'fraud.service.recovered',
            'fraud.report.ready',
            'fraud.uk_claim.deadline',
        ], FraudEvents::all());

        foreach (FraudEvents::all() as $key) {
            $this->assertStringStartsWith('fraud.', $key);
            $this->assertStringEndsNotWith('.v1', $key);
        }
    }

    /** @return array<string,mixed> */
    private static function ukClaim(): array
    {
        return [
            'role' => 'sending',
            'reportedAt' => '2026-11-24T09:15:00Z',
            'externalClaimRef' => 'RCMS-2026-000123',
            'payerType' => 'individual',
            'payments' => [[
                'executedAt' => '2026-11-23T16:02:00Z',
                'amountMinor' => '250000',
                'scheme' => 'faster_payments',
                'receivingPspCode' => '040004',
            ]],
        ];
    }

    public function testUkClaimOpenSendsActorHeaderAndUnwraps(): void
    {
        [$fraud, $http] = $this->make();
        $http->pushJson(201, ['success' => true, 'data' => ['id' => 'claim_1', 'channel' => 'api']]);

        $claim = $fraud->ukClaims->open(self::ukClaim(), 'analyst.7');

        $this->assertSame('claim_1', $claim['id']);
        $call = $http->lastCall();
        $this->assertSame('POST', $call['method']);
        $this->assertStringEndsWith('/api/v1/fraud/uk-claims', $call['url']);
        $this->assertSame('analyst.7', $call['headers']['X-Actor-Id']);
        $body = json_decode((string) $call['body'], true);
        $this->assertSame('250000', $body['payments'][0]['amountMinor']);
    }

    /** @return list<array{0:string}> */
    public static function invalidActors(): array
    {
        return [[''], ['a:b'], ['a b'], [str_repeat('x', 65)]];
    }

    #[DataProvider('invalidActors')]
    public function testUkClaimOpenRejectsInvalidActorBeforeSending(string $actor): void
    {
        [$fraud, $http] = $this->make();
        $this->expectException(ConfigurationException::class);
        try {
            $fraud->ukClaims->open(self::ukClaim(), $actor);
        } finally {
            $this->assertSame(0, $http->callCount());
        }
    }

    public function testUkClaimOpenRejectsUnknownFieldsNumericAmountsAndNonGbp(): void
    {
        [$fraud] = $this->make();
        $cases = [
            array_merge(self::ukClaim(), ['merchantId' => 'other']),
            array_merge(self::ukClaim(), ['currency' => 'EUR']),
            array_merge(self::ukClaim(), ['payments' => []]),
        ];
        $numeric = self::ukClaim();
        $numeric['payments'][0]['amountMinor'] = 250000;
        $cases[] = $numeric;
        foreach ($cases as $claim) {
            try {
                $fraud->ukClaims->open($claim, 'analyst.7');
                $this->fail('expected ConfigurationException');
            } catch (ConfigurationException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }
    private const LIST_ID = '6c1f0e2a-8b4d-4f3e-9a7c-1d2e3f4a5b6c';

    /** @return array<string,mixed> */
    private static function namedListView(array $extra = []): array
    {
        return array_merge([
            'id' => self::LIST_ID,
            'slug' => 'vip_customers',
            'reference' => '@list:vip_customers',
            'label' => 'VIP customers',
            'valueKind' => 'customer_id',
            'scope' => 'merchant',
            'readOnly' => false,
            'status' => 'ACTIVE',
            'version' => 1,
            'itemCount' => 0,
        ], $extra);
    }

    public function testNamedListsListReadsListsAndSendsIncludeArchivedOnlyWhenTrue(): void
    {
        [$fraud, $http] = $this->make();
        $http->pushJson(200, ['success' => true, 'data' => ['lists' => [self::namedListView()]]]);
        $http->pushJson(200, ['lists' => []]);

        $lists = $fraud->namedLists->list();
        $this->assertSame('@list:vip_customers', $lists[0]['reference']);
        $this->assertSame('https://gw.example.com/api/v1/fraud/named-lists', $http->lastCall()['url']);
        $this->assertArrayNotHasKey('X-Actor-Id', $http->lastCall()['headers']);

        $this->assertSame([], $fraud->namedLists->list(true));
        $this->assertSame('https://gw.example.com/api/v1/fraud/named-lists?includeArchived=true', $http->lastCall()['url']);
    }

    public function testNamedListsWritesUseDocumentedMethodPathAndActor(): void
    {
        [$fraud, $http] = $this->make();
        $base = 'https://gw.example.com/api/v1/fraud/named-lists';
        $lists = $fraud->namedLists;

        $http->pushJson(201, ['success' => true, 'data' => self::namedListView()]);
        $created = $lists->create(['slug' => 'vip_customers', 'label' => 'VIP customers', 'valueKind' => 'customer_id'], 'ops.jane');
        $this->assertSame(self::LIST_ID, $created['id']);
        $this->assertSame(['POST', $base], [$http->lastCall()['method'], $http->lastCall()['url']]);
        $this->assertSame('ops.jane', $http->lastCall()['headers']['X-Actor-Id']);

        $http->pushJson(200, self::namedListView(['label' => 'VIP']));
        $lists->update(self::LIST_ID, ['label' => 'VIP'], 'ops.jane');
        $this->assertSame(['PATCH', $base . '/' . self::LIST_ID], [$http->lastCall()['method'], $http->lastCall()['url']]);
        $this->assertSame(['label' => 'VIP'], json_decode((string) $http->lastCall()['body'], true));

        $http->pushJson(200, self::namedListView(['status' => 'ARCHIVED']));
        $this->assertSame('ARCHIVED', $lists->archive(self::LIST_ID, 'ops.jane')['status']);
        $this->assertSame(['DELETE', $base . '/' . self::LIST_ID], [$http->lastCall()['method'], $http->lastCall()['url']]);
        $this->assertNull($http->lastCall()['body']);

        $http->pushJson(201, [
            'dryRun' => false, 'listVersion' => 2, 'itemCount' => 2, 'added' => 2, 'duplicates' => 0, 'invalid' => 1,
            'rows' => [
                ['index' => 0, 'verdict' => 'new', 'value' => 'C-10045'],
                ['index' => 1, 'verdict' => 'invalid', 'reason' => 'invalid_value'],
            ],
        ]);
        $added = $lists->addItems(self::LIST_ID, [['value' => 'C-10045', 'note' => 'Corporate account'], ['value' => '??']], 'ops.jane');
        $this->assertSame('invalid_value', $added['rows'][1]['reason']);
        $this->assertSame(['POST', $base . '/' . self::LIST_ID . '/items'], [$http->lastCall()['method'], $http->lastCall()['url']]);
        $this->assertArrayNotHasKey('dryRun', json_decode((string) $http->lastCall()['body'], true));

        $http->pushJson(201, ['dryRun' => true, 'rows' => []]);
        $lists->addItems(self::LIST_ID, [['value' => 'TR']], 'ops.jane', true);
        $this->assertTrue(json_decode((string) $http->lastCall()['body'], true)['dryRun']);

        $http->pushJson(200, ['removed' => 1, 'notFound' => 0, 'invalid' => 0, 'listVersion' => 3, 'itemCount' => 1]);
        $this->assertSame(1, $lists->removeItems(self::LIST_ID, ['values' => ['C-10046']], 'ops.jane')['removed']);
        $this->assertSame(['POST', $base . '/' . self::LIST_ID . '/items/remove'], [$http->lastCall()['method'], $http->lastCall()['url']]);
        $this->assertSame(['values' => ['C-10046']], json_decode((string) $http->lastCall()['body'], true));
        $this->assertSame('ops.jane', $http->lastCall()['headers']['X-Actor-Id']);
    }

    public function testNamedListItemsSendsPageQueryWithoutActor(): void
    {
        [$fraud, $http] = $this->make();
        $http->pushJson(200, ['list' => self::namedListView(), 'items' => [], 'total' => 0, 'limit' => 100, 'offset' => 200]);

        $page = $fraud->namedLists->listItems(self::LIST_ID, ['limit' => 100, 'offset' => 200, 'search' => 'a@b.co']);

        $this->assertSame(200, $page['offset']);
        $call = $http->lastCall();
        $this->assertSame('GET', $call['method']);
        $this->assertSame(
            'https://gw.example.com/api/v1/fraud/named-lists/' . self::LIST_ID . '/items?limit=100&offset=200&search=a%40b.co',
            $call['url']
        );
        $this->assertArrayNotHasKey('X-Actor-Id', $call['headers']);
    }

    #[DataProvider('invalidActors')]
    public function testNamedListWritesRejectInvalidActorBeforeSending(string $actor): void
    {
        [$fraud, $http] = $this->make();
        $this->expectException(ConfigurationException::class);
        try {
            $fraud->namedLists->addItems(self::LIST_ID, [['value' => 'x']], $actor);
        } finally {
            $this->assertSame(0, $http->callCount());
        }
    }

    public function testNamedListsValidateTheContractLocally(): void
    {
        [$fraud, $http] = $this->make();
        $lists = $fraud->namedLists;
        $list = ['slug' => 'vip_customers', 'label' => 'VIP', 'valueKind' => 'customer_id'];
        $tooMany = array_map(static fn (int $i): array => ['value' => (string) $i], range(1, 5001));
        $cases = [
            static fn () => $lists->create(array_merge($list, ['slug' => 'VIP']), 'ops.jane'),
            static fn () => $lists->create(array_merge($list, ['slug' => '1ab']), 'ops.jane'),
            static fn () => $lists->create(array_merge($list, ['valueKind' => 'iban']), 'ops.jane'),
            static fn () => $lists->create(array_merge($list, ['label' => str_repeat('x', 121)]), 'ops.jane'),
            static fn () => $lists->create(array_merge($list, ['merchantId' => 'm']), 'ops.jane'),
            static fn () => $lists->update(self::LIST_ID, [], 'ops.jane'),
            static fn () => $lists->update(self::LIST_ID, ['valueKind' => 'ip'], 'ops.jane'),
            static fn () => $lists->update('not-a-uuid', ['label' => 'A'], 'ops.jane'),
            static fn () => $lists->addItems(self::LIST_ID, [], 'ops.jane'),
            static fn () => $lists->addItems(self::LIST_ID, $tooMany, 'ops.jane'),
            static fn () => $lists->addItems(self::LIST_ID, [['value' => 'x', 'note' => str_repeat('n', 201)]], 'ops.jane'),
            static fn () => $lists->addItems(self::LIST_ID, [['value' => 'x', 'expiresAt' => 'soon']], 'ops.jane'),
            static fn () => $lists->addItems(self::LIST_ID, [['value' => 'x', 'merchantId' => 'm']], 'ops.jane'),
            static fn () => $lists->removeItems(self::LIST_ID, [], 'ops.jane'),
            static fn () => $lists->removeItems(self::LIST_ID, ['itemIds' => ['x']], 'ops.jane'),
            static fn () => $lists->listItems(self::LIST_ID, ['limit' => 501]),
            static fn () => $lists->listItems(self::LIST_ID, ['offset' => -1]),
        ];
        foreach ($cases as $index => $case) {
            try {
                $case();
                $this->fail("case {$index}: expected ConfigurationException");
            } catch (ConfigurationException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
        $this->assertSame(0, $http->callCount());
    }

    public function testNamedListValuesMatchTheGatewayContract(): void
    {
        $this->assertCount(13, NamedListValues::NAMED_LIST_VALUE_KINDS);
        $this->assertSame(['email', 'phone', 'tc_number', 'card_fingerprint'], NamedListValues::NAMED_LIST_PERSONAL_DATA_KINDS);
        $this->assertSame(['new', 'duplicate_in_request', 'already_listed', 'invalid'], NamedListValues::NAMED_LIST_ITEM_VERDICTS);
        $this->assertSame(['invalid_value', 'note_too_long', 'invalid_expires_at'], NamedListValues::NAMED_LIST_ITEM_REASONS);
        $this->assertSame(200, NamedListValues::NAMED_LIST_LIMITS['listsPerMerchant']);
        $this->assertSame(100000, NamedListValues::NAMED_LIST_LIMITS['itemsPerList']);
        $this->assertSame(5000, NamedListValues::NAMED_LIST_LIMITS['itemsPerCall']);
    }

    private const JOB_ID = '0b9e3c1d-2a4f-4e6b-8c7d-5f1a2b3c4d5e';

    /** @return array<string,mixed> */
    private static function historyJob(array $extra = []): array
    {
        return array_merge([
            'id' => self::JOB_ID,
            'status' => 'OPEN',
            'kinds' => ['events', 'customer_profiles'],
            'label' => '2025 backfill',
            'rangeFrom' => '2025-11-01T00:00:00Z',
            'cutoverAt' => '2026-12-01T00:00:00+03:00',
            'counters' => [],
            'lastBatchSeq' => 0,
        ], $extra);
    }

    /** @return array<string,mixed> */
    private static function batchResult(int $batchSeq, int $received, array $rejections = []): array
    {
        return ['success' => true, 'data' => [
            'jobId' => self::JOB_ID, 'kind' => 'events', 'batchSeq' => $batchSeq, 'received' => $received,
            'inserted' => $received - count($rejections), 'deduplicated' => 0, 'rejected' => count($rejections),
            'rejections' => $rejections, 'lastBatchSeq' => $batchSeq, 'replayed' => false,
        ]];
    }

    public function testEvaluateExposesDecisionWarnings(): void
    {
        [$fraud, $http] = $this->make();
        $http->pushJson(200, ['success' => true, 'data' => [
            'decision' => 'allow', 'score' => 3, 'traceId' => 'tr_2',
            'warnings' => [
                ['code' => 'field_missing', 'field' => 'device.ipAddress', 'affects' => 'network_signals'],
                'not-an-object',
            ],
        ]]);
        $req = (new EvaluateRequest())->withSubjectType('card_payment');

        $warnings = $fraud->evaluate($req)->warnings();

        $this->assertCount(1, $warnings);
        $this->assertSame('field_missing', $warnings[0]->code());
        $this->assertSame('device.ipAddress', $warnings[0]->field());
        $this->assertSame('network_signals', $warnings[0]->affects());

        $http->pushJson(200, ['success' => true, 'data' => ['decision' => 'allow', 'traceId' => 'tr_3']]);
        $this->assertSame([], $fraud->evaluate($req)->warnings());
    }

    public function testHistoryImportsCreateGetAndActionsUseDocumentedPathsAndActor(): void
    {
        [$fraud, $http] = $this->make();
        $base = 'https://gw.example.com/api/v1/fraud/history-imports';
        $imports = $fraud->historyImports;

        $http->pushJson(201, ['success' => true, 'data' => self::historyJob()]);
        $job = $imports->create(
            ['rangeFrom' => '2025-11-01T00:00:00Z', 'kinds' => ['events', 'customer_profiles'], 'label' => '2025 backfill'],
            'ops.jane',
            'hist-import-2025-backfill'
        );
        $this->assertSame(self::JOB_ID, $job['id']);
        $call = $http->lastCall();
        $this->assertSame(['POST', $base], [$call['method'], $call['url']]);
        $this->assertSame('ops.jane', $call['headers']['X-Actor-Id']);
        $this->assertSame('hist-import-2025-backfill', $call['headers']['Idempotency-Key']);
        $this->assertSame(['events', 'customer_profiles'], json_decode((string) $call['body'], true)['kinds']);

        $http->pushJson(200, ['success' => true, 'data' => self::historyJob()]);
        $imports->get(self::JOB_ID);
        $this->assertSame(['GET', $base . '/' . self::JOB_ID], [$http->lastCall()['method'], $http->lastCall()['url']]);
        $this->assertArrayNotHasKey('X-Actor-Id', $http->lastCall()['headers']);

        $actions = ['seal' => 'seal', 'cancel' => 'cancel', 'rollback' => 'rollback', 'retryRebuild' => 'retry-rebuild'];
        foreach ($actions as $method => $segment) {
            $http->pushJson(200, ['success' => true, 'data' => self::historyJob(['status' => 'SEALED'])]);
            $imports->{$method}(self::JOB_ID, 'ops.jane');
            $call = $http->lastCall();
            $this->assertSame(['POST', $base . '/' . self::JOB_ID . '/' . $segment], [$call['method'], $call['url']]);
            $this->assertSame('ops.jane', $call['headers']['X-Actor-Id']);
            $this->assertNull($call['body']);
        }
    }

    public function testHistoryImportsListAndRejectionsReadThePageEnvelope(): void
    {
        [$fraud, $http] = $this->make();
        $base = 'https://gw.example.com/api/v1/fraud/history-imports';

        $http->pushJson(200, [
            'success' => true,
            'data' => [self::historyJob()],
            'pageInfo' => ['hasMore' => true, 'nextCursor' => 'c_2', 'totalCount' => 3],
        ]);
        $page = $fraud->historyImports->list(['limit' => 20, 'status' => 'OPEN']);
        $this->assertSame(self::JOB_ID, $page['items'][0]['id']);
        $this->assertTrue($page['hasMore']);
        $this->assertSame('c_2', $page['nextCursor']);
        $this->assertSame(3, $page['totalCount']);
        $this->assertSame($base . '?limit=20&status=OPEN', $http->lastCall()['url']);

        $http->pushJson(200, [
            'success' => true,
            'data' => [['id' => 'r1', 'kind' => 'labels', 'batchSeq' => 1, 'ref' => 'L-1', 'code' => 'event_not_found']],
            'pageInfo' => ['hasMore' => false, 'nextCursor' => null],
        ]);
        $rejections = $fraud->historyImports->listRejections(self::JOB_ID, ['limit' => 500, 'cursor' => '120']);
        $this->assertSame('event_not_found', $rejections['items'][0]['code']);
        $this->assertFalse($rejections['hasMore']);
        $this->assertNull($rejections['nextCursor']);
        $this->assertNull($rejections['totalCount']);
        $this->assertSame($base . '/' . self::JOB_ID . '/rejections?limit=500&cursor=120', $http->lastCall()['url']);
    }

    public function testHistoryImportBatchesSendBatchSeqAndKindBodyKey(): void
    {
        [$fraud, $http] = $this->make();
        $base = 'https://gw.example.com/api/v1/fraud/history-imports/' . self::JOB_ID;
        $imports = $fraud->historyImports;
        $cases = [
            ['recordEvents', 'events', 'events', ['eventId' => 'e1', 'eventType' => 'payment.authorized']],
            ['recordLabels', 'labels', 'labels', ['eventId' => 'e1', 'label' => 'fraud', 'labeledAt' => '2026-01-02T10:00:00Z']],
            ['recordListEntries', 'list-entries', 'entries', ['listType' => 'block', 'dataType' => 'email', 'value' => 'x@example.com']],
            ['recordCustomerProfiles', 'customer-profiles', 'profiles', [
                'customerId' => 'C-1',
                'declaredMonthlyIncome' => ['amount' => '2500000', 'currency' => 'TRY'],
                'declaredAt' => '2026-01-01T00:00:00+03:00',
            ]],
        ];
        foreach ($cases as [$method, $segment, $key, $row]) {
            $http->pushJson(200, self::batchResult(4, 1));
            $result = $imports->{$method}(self::JOB_ID, 4, [$row], 'ops.jane');
            $this->assertSame(1, $result['received']);
            $call = $http->lastCall();
            $this->assertSame(['POST', $base . '/' . $segment], [$call['method'], $call['url']]);
            $this->assertSame('ops.jane', $call['headers']['X-Actor-Id']);
            $this->assertSame(['batchSeq' => 4, $key => [$row]], json_decode((string) $call['body'], true));
        }
    }

    public function testHistoryImportUploadSplitsRowsIntoNumberedBatches(): void
    {
        [$fraud, $http] = $this->make();
        $rows = array_map(static fn (int $i): array => ['eventId' => "e{$i}"], range(1, 1201));
        $http->pushJson(200, self::batchResult(3, 500));
        $http->pushJson(200, self::batchResult(4, 500, [['index' => 7, 'ref' => 'e508', 'code' => 'out_of_range']]));
        $http->pushJson(200, self::batchResult(5, 201));

        $summary = $fraud->historyImports->upload(self::JOB_ID, 'events', $rows, 'ops.jane', 3);

        $this->assertSame(3, $http->callCount());
        $this->assertSame(3, $summary['batches']);
        $this->assertSame(5, $summary['lastBatchSeq']);
        $this->assertSame(1201, $summary['received']);
        $this->assertSame(1200, $summary['inserted']);
        $this->assertSame(1, $summary['rejected']);
        $this->assertSame([['index' => 7, 'ref' => 'e508', 'code' => 'out_of_range', 'batchSeq' => 4]], $summary['rejections']);
        $last = json_decode((string) $http->lastCall()['body'], true);
        $this->assertSame(5, $last['batchSeq']);
        $this->assertCount(201, $last['events']);
    }

    #[DataProvider('invalidActors')]
    public function testHistoryImportWritesRejectInvalidActorBeforeSending(string $actor): void
    {
        [$fraud, $http] = $this->make();
        $this->expectException(ConfigurationException::class);
        try {
            $fraud->historyImports->seal(self::JOB_ID, $actor);
        } finally {
            $this->assertSame(0, $http->callCount());
        }
    }

    public function testHistoryImportsValidateTheContractLocally(): void
    {
        [$fraud, $http] = $this->make();
        $imports = $fraud->historyImports;
        $job = ['rangeFrom' => '2025-11-01T00:00:00Z'];
        $profile = ['customerId' => 'C-1', 'declaredAt' => '2026-01-01T00:00:00Z'];
        $cases = [
            static fn () => $imports->create([], 'ops.jane'),
            static fn () => $imports->create(['rangeFrom' => '2025-11-01T00:00:00'], 'ops.jane'),
            static fn () => $imports->create(array_merge($job, ['cutoverAt' => '2026-12-01']), 'ops.jane'),
            static fn () => $imports->create(array_merge($job, ['kinds' => []]), 'ops.jane'),
            static fn () => $imports->create(array_merge($job, ['kinds' => ['payments']]), 'ops.jane'),
            static fn () => $imports->create(array_merge($job, ['label' => str_repeat('x', 121)]), 'ops.jane'),
            static fn () => $imports->create(array_merge($job, ['merchantId' => 'm']), 'ops.jane'),
            static fn () => $imports->get('not-a-uuid'),
            static fn () => $imports->list(['limit' => 101]),
            static fn () => $imports->list(['status' => 'open']),
            static fn () => $imports->list(['page' => 2]),
            static fn () => $imports->listRejections(self::JOB_ID, ['limit' => 501]),
            static fn () => $imports->listRejections(self::JOB_ID, ['cursor' => 'abc']),
            static fn () => $imports->recordEvents(self::JOB_ID, 0, [['eventId' => 'e1']], 'ops.jane'),
            static fn () => $imports->recordEvents(self::JOB_ID, 2147483648, [['eventId' => 'e1']], 'ops.jane'),
            static fn () => $imports->recordEvents(self::JOB_ID, 1, [], 'ops.jane'),
            static fn () => $imports->recordEvents(self::JOB_ID, 1, ['not-an-object'], 'ops.jane'),
            static fn () => $imports->recordEvents(self::JOB_ID, 1, array_fill(0, 501, ['eventId' => 'e']), 'ops.jane'),
            static fn () => $imports->recordLabels(self::JOB_ID, 1, [['eventId' => 'e1', 'amount' => '1']], 'ops.jane'),
            static fn () => $imports->recordListEntries(self::JOB_ID, 1, [['value' => 'x', 'merchantId' => 'm']], 'ops.jane'),
            static fn () => $imports->recordCustomerProfiles(
                self::JOB_ID, 1, [array_merge($profile, ['declaredMonthlyIncome' => ['amount' => 2500000, 'currency' => 'TRY']])], 'ops.jane'
            ),
            static fn () => $imports->recordCustomerProfiles(
                self::JOB_ID, 1, [array_merge($profile, ['expectedMonthlyVolume' => ['amount' => '01', 'currency' => 'TRY']])], 'ops.jane'
            ),
            static fn () => $imports->recordCustomerProfiles(
                self::JOB_ID, 1, [array_merge($profile, ['expectedMonthlyVolume' => ['amount' => '100', 'currency' => '']])], 'ops.jane'
            ),
            static fn () => $imports->upload(self::JOB_ID, 'payments', [['eventId' => 'e1']], 'ops.jane'),
            static fn () => $imports->upload(self::JOB_ID, 'events', [], 'ops.jane'),
            static fn () => $imports->upload(self::JOB_ID, 'events', [['eventId' => 'e1']], 'ops.jane', 0),
        ];
        foreach ($cases as $index => $case) {
            try {
                $case();
                $this->fail("case {$index}: expected ConfigurationException");
            } catch (ConfigurationException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
        $this->assertSame(0, $http->callCount());
    }

    public function testHistoryImportAndWarningValuesMatchTheGatewayContract(): void
    {
        $this->assertSame(['events', 'labels', 'list_entries', 'customer_profiles'], HistoryImportValues::HISTORY_IMPORT_KINDS);
        $this->assertSame(
            ['OPEN', 'SEALED', 'REBUILDING', 'DONE', 'FAILED', 'CANCELLED', 'ROLLED_BACK'],
            HistoryImportValues::HISTORY_IMPORT_STATUSES
        );
        $this->assertSame(['fraud', 'legit', 'loss_non_fraud'], HistoryImportValues::HISTORY_IMPORT_LABEL_OUTCOMES);
        $this->assertSame(['block', 'trusted'], HistoryImportValues::HISTORY_IMPORT_LIST_TYPES);
        $this->assertSame(500, HistoryImportValues::HISTORY_IMPORT_LIMITS['eventsPerBatch']);
        $this->assertSame(1000, HistoryImportValues::HISTORY_IMPORT_LIMITS['customerProfilesPerBatch']);
        $this->assertSame(2147483647, HistoryImportValues::HISTORY_IMPORT_LIMITS['batchSeqMax']);
        $this->assertSame(1, preg_match(HistoryImportValues::HISTORY_IMPORT_TIMESTAMP_PATTERN, '2026-01-01T00:00:00.123+0300'));
        $this->assertSame(0, preg_match(HistoryImportValues::HISTORY_IMPORT_TIMESTAMP_PATTERN, '2026-01-01T00:00:00'));
        $this->assertSame(['field_missing'], DecisionWarningValues::FRAUD_DECISION_WARNING_CODES);
        $this->assertCount(7, DecisionWarningValues::FRAUD_DECISION_WARNING_AFFECTS);
    }

    public function testCardPresentEvaluateSendsPointOfSale(): void
    {
        [$fraud, $http] = $this->make();
        $http->pushJson(200, ['success' => true, 'data' => ['decision' => 'allow', 'traceId' => 'tr_pos']]);
        $pointOfSale = [
            'terminalId' => 'T-0042',
            'terminalLocation' => ['country' => 'TR', 'city' => 'Istanbul'],
            'entryMode' => 'contactless',
            'cardholderVerification' => 'none',
            'original' => ['paymentId' => 'pay_1', 'amount' => '125000', 'currency' => 'TRY'],
        ];
        $req = (new EvaluateRequest())
            ->withChannel(CardPresentValues::CARD_PRESENT_CHANNEL)
            ->withOperationKind('pos_refund')
            ->withPayment(['amount' => '125000', 'currency' => 'TRY', 'cardFingerprint' => 'fp_abc'])
            ->withPointOfSale($pointOfSale);
        $fraud->evaluate($req);

        $body = json_decode((string) $http->lastCall()['body'], true);
        $this->assertSame('card_present', $body['channel']);
        $this->assertSame('pos_refund', $body['operationKind']);
        $this->assertSame($pointOfSale, $body['pointOfSale']);
    }

    /** @return array<string, array{0: array<string,mixed>}> */
    public static function unknownPointOfSaleKeys(): array
    {
        return [
            'top level' => [['cardNumber' => '4111']],
            'location' => [['terminalLocation' => ['street' => 'x']]],
            'original' => [['original' => ['pan' => 'x']]],
            'location as list' => [['terminalLocation' => ['TR']]],
        ];
    }

    /** @param array<string,mixed> $pointOfSale */
    #[DataProvider('unknownPointOfSaleKeys')]
    public function testPointOfSaleRejectsUnknownKeysLocally(array $pointOfSale): void
    {
        $this->expectException(ConfigurationException::class);
        (new EvaluateRequest())->withPointOfSale($pointOfSale);
    }

    public function testCardPresentValuesMatchTheGateway(): void
    {
        $this->assertSame('card_present', CardPresentValues::CARD_PRESENT_CHANNEL);
        $this->assertCount(6, CardPresentValues::POS_OPERATION_KINDS);
        $this->assertCount(11, CardPresentValues::POS_CONTEXT_EVENT_TYPES);
        $this->assertSame(
            array_merge(CardPresentValues::POS_TERMINAL_EVENT_TYPES, CardPresentValues::POS_CASHIER_EVENT_TYPES, [CardPresentValues::POS_SETTLEMENT_EVENT_TYPE]),
            CardPresentValues::POS_CONTEXT_EVENT_TYPES
        );
        $this->assertSame(['chip', 'contactless', 'swipe', 'manual', 'qr', 'other'], CardPresentValues::POS_ENTRY_MODES);
    }
}
