<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Tests\Identity;

/*
 * Contract source: api-gateway `identity-agent.controller.ts` / `dtos/verify-agent.dto.ts`
 * (POST /api/v1/identity/agents/verify) and `identity-agent-mandate.controller.ts` /
 * `dtos/create-agent-mandate.dto.ts` (/api/v1/identity/agent-mandates). Same scenarios as the
 * Node SDK `test/identity-agent.test.js`. Every key, id, header and reference here is made up.
 */

use Lunixi\Sdk\ApiClient;
use Lunixi\Sdk\Auth\Ed25519Signer;
use Lunixi\Sdk\Auth\InMemoryTokenStore;
use Lunixi\Sdk\Auth\TokenManager;
use Lunixi\Sdk\Configuration;
use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Identity\IdentityAgentErrorCode;
use Lunixi\Sdk\Identity\IdentityAgentMandatePage;
use Lunixi\Sdk\Identity\IdentityAgentMandatesClient;
use Lunixi\Sdk\Identity\IdentityAgentsClient;
use Lunixi\Sdk\Identity\IdentityAgentValues;
use Lunixi\Sdk\Identity\IdentityClient;
use Lunixi\Sdk\Tests\Support\FakeHttpClient;
use PHPUnit\Framework\TestCase;

final class IdentityAgentClientTest extends TestCase
{
    private const BASE = 'https://gw.example.com';
    private const MANDATE_ID = '3b2e8f4a-1c5d-4e7f-9a0b-c1d2e3f4a5b6';

    private const SIGNATURE = [
        'signature' => 'sig1=:ZmFrZS1zaWduYXR1cmUtZm9yLXRlc3Rz:',
        'signatureInput' => 'sig1=("@method" "@authority" "@path" "signature-agent");created=1765180800;expires=1765181100;nonce="n-test-1";keyid="kid-test";tag="web-bot-auth"',
        'signatureAgent' => '"https://agent.example"',
        'method' => 'post',
        'authority' => 'shop.example.com',
        'path' => '/mcp?session=abc',
    ];

    /** @return array{0:IdentityClient,1:FakeHttpClient} */
    private function make(): array
    {
        $keys = Ed25519Signer::generateKeyPair();
        $config = new Configuration([
            'baseUrl' => self::BASE,
            'keyId' => 'kid_1',
            'privateKey' => $keys['privateKey'],
        ]);
        $signer = new Ed25519Signer($keys['privateKey']);
        $http = new FakeHttpClient();
        $store = new InMemoryTokenStore();
        $store->set($config->tokenCacheKey(), 'bearer_x', 3600);
        $tokens = new TokenManager($config, $signer, $http, $store);

        return [new IdentityClient(new ApiClient($config, $signer, $tokens, $http)), $http];
    }

    /** @return array<string,mixed> */
    private static function verification(array $extra = []): array
    {
        return array_merge([
            'verificationId' => 'agv_0123456789abcdef0123456789abcdef',
            'snapshotId' => 'idsnp_agv_0123456789abcdef0123456789abcdef',
            'surface' => 'mcp',
            'agent' => [
                'classification' => 'verified_agent',
                'declaredBy' => 'signature',
                'mandate' => ['status' => 'valid', 'userConfirmed' => false],
                'reasonCodes' => [],
            ],
            'mandateConsumption' => ['requested' => true, 'performed' => true, 'outcome' => 'allowed', 'replayed' => false, 'status' => 'active', 'remainingTotal' => '187500'],
            'proof' => ['verifiable' => true, 'token' => 'eyJhbGciOiJFUzI1NiJ9.e30.c2ln', 'alg' => 'ES256', 'kid' => 'kid-es-1'],
            'computedAt' => '2026-12-08T10:00:00.000Z',
            'expiresAt' => '2026-12-08T10:05:00.000Z',
            'replayed' => false,
        ], $extra);
    }

    /** @return array<string,mixed> */
    private static function mandate(array $extra = []): array
    {
        return array_merge([
            'id' => self::MANDATE_ID,
            'status' => 'active',
            'subject' => ['type' => 'account', 'hash' => 'h_0f0f0f'],
            'agent' => ['issuerId' => 'agent.example', 'actorId' => 'assistant-01'],
            'limits' => ['perTransactionMax' => '50000', 'totalMax' => '200000', 'currency' => 'TRY', 'maxCount' => 10],
            'validFrom' => '2026-12-08T00:00:00.000Z',
            'validUntil' => '2027-01-08T00:00:00.000Z',
            'signingAlg' => 'HS256',
            'documentVerifiable' => false,
            'revokedAt' => null,
        ], $extra);
    }

    /** @return array<string,mixed> */
    private static function bodyOf(array $call): array
    {
        return (array) json_decode((string) $call['body'], true);
    }

    /** @param callable():mixed $call */
    private static function refuses(callable $call, string $fragment): void
    {
        try {
            $call();
        } catch (ConfigurationException $error) {
            self::assertStringContainsString($fragment, $error->getMessage());

            return;
        }
        self::fail('Expected a ConfigurationException containing "' . $fragment . '".');
    }

    public function testIdentityExposesAgentsAndAgentMandates(): void
    {
        [$identity] = $this->make();
        $this->assertInstanceOf(IdentityAgentsClient::class, $identity->agents);
        $this->assertInstanceOf(IdentityAgentMandatesClient::class, $identity->agentMandates);
        $this->assertSame(['api', 'mcp'], IdentityAgentValues::IDENTITY_AGENT_SURFACES);
        $this->assertSame('identity.agent_mandate.not_found', IdentityAgentErrorCode::MANDATE_NOT_FOUND);
    }

    public function testVerifySendsTheForwardedSignatureMandateAndContextWithoutIdempotencyHeader(): void
    {
        [$identity, $http] = $this->make();
        $http->pushJson(200, ['success' => true, 'code' => 'identity.agent_verify.verified', 'data' => self::verification()]);

        $result = $identity->agents->verify([
            'agentProof' => ['httpSignature' => self::SIGNATURE],
            'surface' => 'mcp',
            'idempotencyKey' => 'agk_test-0001',
            'mandateId' => self::MANDATE_ID,
            'amount' => '12500',
            'currency' => 'TRY',
            'subjectRef' => 'customer-test-42',
            'context' => ['toolName' => 'start_payment', 'productContext' => 'direct_api', 'recipientRef' => 'merchant-order-1'],
            'consume' => true,
        ]);

        $this->assertSame(self::verification(), $result);
        $call = $http->lastCall();
        $this->assertSame(['POST', self::BASE . '/api/v1/identity/agents/verify'], [$call['method'], $call['url']]);
        $this->assertArrayNotHasKey('Idempotency-Key', $call['headers']);
        $this->assertArrayNotHasKey('X-Signature', $call['headers']);
        $body = self::bodyOf($call);
        $this->assertSame('agk_test-0001', $body['idempotencyKey']);
        $this->assertSame('12500', $body['amount']);
        $this->assertSame('POST', $body['agentProof']['httpSignature']['method']);
        $this->assertSame('/mcp?session=abc', $body['agentProof']['httpSignature']['path']);
        $this->assertTrue($body['consume']);
        $this->assertStringContainsString('"amount":"12500"', (string) $call['body']);
    }

    public function testVerifyWithoutProofSendsAnEmptyObjectAndVerificationFailedIsAnAnswer(): void
    {
        [$identity, $http] = $this->make();
        $failed = self::verification([
            'agent' => ['classification' => 'verification_failed', 'mandate' => ['status' => 'none']],
            'proof' => ['verifiable' => false, 'alg' => 'HS256'],
        ]);
        $http->pushJson(200, ['success' => true, 'data' => $failed]);

        $result = $identity->agents->verify(['surface' => 'api', 'idempotencyKey' => 'order-7f3a-0001']);

        $this->assertSame('verification_failed', $result['agent']['classification']);
        $this->assertFalse($result['proof']['verifiable']);
        $this->assertArrayNotHasKey('token', $result['proof']);
        $this->assertStringContainsString('"agentProof":{}', (string) $http->lastCall()['body']);
    }

    public function testVerifyRefusesWhatTheGatewayRefusesBeforeSending(): void
    {
        [$identity, $http] = $this->make();
        $agents = $identity->agents;
        $base = ['surface' => 'mcp', 'idempotencyKey' => 'agk_test-0002'];

        self::refuses(fn () => $agents->verify($base + ['agentProof' => ['botTrust' => ['token' => 'x']]]), 'proof_type_unsupported');
        self::refuses(fn () => $agents->verify(['surface' => 'browser'] + $base), 'surface must be one of api, mcp');
        self::refuses(fn () => $agents->verify(['idempotencyKey' => 'short'] + $base), 'idempotencyKey has an invalid format');
        self::refuses(fn () => $agents->verify($base + ['mandateId' => self::MANDATE_ID]), 'amount is required with mandateId');
        self::refuses(fn () => $agents->verify($base + ['amount' => '100']), 'amount and currency go together');
        self::refuses(fn () => $agents->verify($base + ['amount' => 125, 'currency' => 'TRY']), 'canonical minor-unit');
        self::refuses(fn () => $agents->verify($base + ['amount' => '12.50', 'currency' => 'TRY']), 'canonical minor-unit');
        self::refuses(fn () => $agents->verify($base + ['amount' => 12.5, 'currency' => 'TRY']), 'canonical minor-unit');
        self::refuses(fn () => $agents->verify($base + ['mandateId' => 'not-a-uuid', 'amount' => '1', 'currency' => 'TRY']), 'mandateId must be a UUID');
        self::refuses(fn () => $agents->verify($base + ['merchantId' => 'm_1']), 'does not accept merchantId');
        self::refuses(fn () => $agents->verify($base + ['context' => ['toolName' => 'bad name']]), 'context.toolName');
        $badPath = array_merge(self::SIGNATURE, ['path' => 'mcp']);
        self::refuses(fn () => $agents->verify($base + ['agentProof' => ['httpSignature' => $badPath]]), 'must start with');
        self::refuses(fn () => $agents->verify($base + ['consume' => 'yes']), 'consume must be a boolean');
        $this->assertSame(0, $http->callCount());
    }

    public function testVerifyErrorsNameTheFieldNeverTheSignatureOrReferenceValue(): void
    {
        [$identity, $http] = $this->make();
        $secret = 'sig1=:c2VjcmV0LXNpZ25hdHVyZQ==:';
        $long = array_merge(self::SIGNATURE, ['signature' => str_repeat($secret, 400)]);
        try {
            $identity->agents->verify(['surface' => 'mcp', 'idempotencyKey' => 'agk_test-0003', 'agentProof' => ['httpSignature' => $long]]);
            $this->fail('An over-long signature header must be refused.');
        } catch (ConfigurationException $error) {
            $this->assertStringNotContainsString($secret, $error->getMessage());
            $this->assertStringContainsString('agentProof.httpSignature.signature', $error->getMessage());
        }
        try {
            $identity->agents->verify(['surface' => 'mcp', 'idempotencyKey' => 'agk_test-0004', 'subjectRef' => ' customer-with-space ']);
            $this->fail('A reference with surrounding spaces must be refused.');
        } catch (ConfigurationException $error) {
            $this->assertStringNotContainsString('customer-with-space', $error->getMessage());
            $this->assertStringContainsString('subjectRef', $error->getMessage());
        }
        $this->assertSame(0, $http->callCount());
    }

    public function testVerifyPassesGatewayErrorsThrough(): void
    {
        [$identity, $http] = $this->make();
        $http->pushJson(409, ['code' => IdentityAgentErrorCode::VERIFY_IDEMPOTENCY_CONFLICT, 'message' => 'Idempotency key was already used with a different request.']);
        try {
            $identity->agents->verify(['surface' => 'mcp', 'idempotencyKey' => 'agk_test-0005']);
            $this->fail('A 409 must be raised.');
        } catch (ApiException $error) {
            $this->assertSame(409, $error->getStatusCode());
            $this->assertSame('identity.agent_verify.idempotency_conflict', $error->getErrorCode());
        }

        $http->pushJson(503, ['code' => IdentityAgentErrorCode::VERIFY_VERIFICATION_UNAVAILABLE, 'message' => 'Agent verification is temporarily unavailable.']);
        try {
            $identity->agents->verify(['surface' => 'mcp', 'idempotencyKey' => 'agk_test-0006']);
            $this->fail('A 503 must be raised.');
        } catch (ApiException $error) {
            $this->assertSame(503, $error->getStatusCode());
            $this->assertSame('identity.agent_verify.verification_unavailable', $error->getErrorCode());
        }
        // A POST without an Idempotency-Key header is sent once: no retry of the 503.
        $this->assertSame(2, $http->callCount());
    }

    public function testCreateMandateSendsStringLimits(): void
    {
        [$identity, $http] = $this->make();
        $http->pushJson(200, ['success' => true, 'code' => 'identity.agent_mandate.created', 'data' => self::mandate()]);

        $mandate = $identity->agentMandates->create([
            'subject' => ['type' => 'account', 'id' => 'customer-test-42'],
            'agent' => ['issuerId' => 'agent.example'],
            'limits' => ['perTransactionMax' => '50000', 'totalMax' => '200000', 'currency' => 'TRY', 'maxCount' => 10],
            'scope' => ['productContexts' => ['direct_api']],
            'validUntil' => new \DateTimeImmutable('2027-01-08T03:00:00+03:00'),
        ]);

        $this->assertFalse($mandate['documentVerifiable']);
        $this->assertArrayNotHasKey('documentJws', $mandate);
        $call = $http->lastCall();
        $this->assertSame(['POST', self::BASE . '/api/v1/identity/agent-mandates'], [$call['method'], $call['url']]);
        $body = self::bodyOf($call);
        $this->assertSame(['perTransactionMax' => '50000', 'totalMax' => '200000', 'currency' => 'TRY', 'maxCount' => 10], $body['limits']);
        $this->assertSame('2027-01-08T00:00:00.000Z', $body['validUntil']);
        $this->assertSame(['type' => 'account', 'id' => 'customer-test-42'], $body['subject']);
        $this->assertSame(['issuerId' => 'agent.example'], $body['agent']);
        $this->assertArrayNotHasKey('Idempotency-Key', $call['headers']);
        $this->assertSame('assistant-01', $mandate['agent']['actorId'], 'a mandate created earlier with an actor still reads it');
    }

    public function testCreateAndChallengeRefuseAgentActorIdNamingTheField(): void
    {
        [$identity, $http] = $this->make();
        $request = [
            'subject' => ['type' => 'account', 'id' => 'customer-test-42'],
            'agent' => ['issuerId' => 'agent.example', 'actorId' => 'assistant-secret-01'],
            'limits' => ['perTransactionMax' => '50000', 'totalMax' => '200000', 'currency' => 'TRY'],
            'validUntil' => '2027-01-08T00:00:00Z',
        ];
        $expected = "agent.actorId is not supported: a mandate is granted to the publisher's agent (agent.issuerId).";
        $withNull = $request;
        $withNull['agent']['actorId'] = null;
        foreach ([
            fn () => $identity->agentMandates->create($request),
            fn () => $identity->agentMandates->createConfirmationChallenge($request),
            fn () => $identity->agentMandates->create($withNull),
        ] as $call) {
            try {
                $call();
                $this->fail('agent.actorId must be refused.');
            } catch (ConfigurationException $error) {
                $this->assertSame($expected, $error->getMessage());
            }
        }
        $this->assertSame(0, $http->callCount());
    }

    public function testCreateMandateRefusesBadLimitsAndFieldsBeforeSending(): void
    {
        [$identity, $http] = $this->make();
        $mandates = $identity->agentMandates;
        $valid = [
            'subject' => ['type' => 'account', 'id' => 'customer-test-42'],
            'agent' => ['issuerId' => 'agent.example'],
            'limits' => ['perTransactionMax' => '50000', 'totalMax' => '200000', 'currency' => 'TRY'],
            'validUntil' => '2027-01-08T00:00:00Z',
        ];
        $limits = static fn (array $change): array => array_merge($valid, ['limits' => array_merge($valid['limits'], $change)]);

        self::refuses(fn () => $mandates->create($limits(['perTransactionMax' => '300000'])), 'cannot exceed');
        self::refuses(fn () => $mandates->create($limits(['totalMax' => 200000])), 'canonical minor-unit');
        self::refuses(fn () => $mandates->create($limits(['maxCount' => 0])), 'maxCount');
        self::refuses(fn () => $mandates->create(array_merge($valid, ['subject' => ['type' => 'email', 'id' => 'x']])), 'subject.type must be account');
        self::refuses(fn () => $mandates->create(array_merge($valid, ['scope' => ['productContexts' => ['checkout']]])), 'scope.productContexts[0]');
        self::refuses(fn () => $mandates->create(array_merge($valid, ['validUntil' => null])), 'validUntil is required');
        self::refuses(fn () => $mandates->create(array_merge($valid, ['merchantId' => 'm_1'])), 'does not accept merchantId');
        $this->assertSame(0, $http->callCount());
    }

    public function testGetListIterateAndRevoke(): void
    {
        [$identity, $http] = $this->make();
        $mandates = $identity->agentMandates;

        $http->pushJson(200, ['success' => true, 'data' => self::mandate()]);
        $this->assertSame(self::MANDATE_ID, $mandates->get(self::MANDATE_ID)['id']);
        $this->assertSame(self::BASE . '/api/v1/identity/agent-mandates/' . self::MANDATE_ID, $http->lastCall()['url']);

        $http->pushJson(200, ['success' => true, 'data' => [self::mandate()], 'pageInfo' => ['hasMore' => true, 'nextCursor' => 'cur_test_2', 'totalCount' => null]]);
        $first = $mandates->list(['limit' => 1, 'status' => 'active']);
        $this->assertInstanceOf(IdentityAgentMandatePage::class, $first);
        $this->assertSame(self::BASE . '/api/v1/identity/agent-mandates?limit=1&status=active', $http->lastCall()['url']);
        $this->assertSame(1, $first->count());
        $this->assertSame('cur_test_2', $first->nextCursor());
        $this->assertTrue($first->hasMore());
        $this->assertNull($first->totalCount());

        $http->pushJson(200, ['success' => true, 'data' => [self::mandate()], 'pageInfo' => ['hasMore' => true, 'nextCursor' => 'cur_test_2']]);
        $http->pushJson(200, ['success' => true, 'data' => [self::mandate(['status' => 'revoked'])], 'pageInfo' => ['hasMore' => false, 'nextCursor' => null]]);
        $statuses = [];
        foreach ($mandates->iterate(['limit' => 1]) as $mandate) {
            $statuses[] = $mandate['status'];
        }
        $this->assertSame(['active', 'revoked'], $statuses);
        $this->assertStringContainsString('cursor=cur_test_2', $http->lastCall()['url']);

        $http->pushJson(200, ['success' => true, 'data' => self::mandate(['status' => 'revoked', 'revokedAt' => '2026-12-08T11:00:00.000Z'])]);
        $this->assertSame('revoked', $mandates->revoke(self::MANDATE_ID, ['reason' => 'user_request'])['status']);
        $this->assertSame(self::BASE . '/api/v1/identity/agent-mandates/' . self::MANDATE_ID . '/revoke', $http->lastCall()['url']);
        $this->assertSame(['reason' => 'user_request'], self::bodyOf($http->lastCall()));

        $http->pushJson(200, ['success' => true, 'data' => self::mandate(['status' => 'revoked'])]);
        $mandates->revoke(self::MANDATE_ID);
        $this->assertSame('{}', $http->lastCall()['body']);

        $calls = $http->callCount();
        self::refuses(fn () => $mandates->get('42'), 'mandateId must be a UUID');
        self::refuses(fn () => $mandates->list(['limit' => 101]), 'limit must be an integer');
        self::refuses(fn () => $mandates->list(['status' => 'deleted']), 'status must be one of');
        self::refuses(fn () => $mandates->list(['subjectId' => 'x']), 'does not accept subjectId');
        $this->assertSame($calls, $http->callCount());
    }

    public function testAMandateThatIsNotFoundThrowsApiException(): void
    {
        [$identity, $http] = $this->make();
        $notFound = [
            'success' => false,
            'code' => 'identity.agent_mandate.not_found',
            'message' => 'Agent mandate not found.',
            'meta' => ['statusCode' => 404],
        ];
        $http->pushJson(404, $notFound);
        try {
            $identity->agentMandates->get(self::MANDATE_ID);
            $this->fail('get must raise a not-found mandate (HTTP 404).');
        } catch (ApiException $error) {
            $this->assertSame(404, $error->getStatusCode());
            $this->assertSame(IdentityAgentErrorCode::MANDATE_NOT_FOUND, $error->getErrorCode());
        }
        // An HTTP 200 envelope with success: false is raised the same way.
        foreach (['get', 'revoke', 'list'] as $operation) {
            $http->pushJson(200, $notFound);
            try {
                if ($operation === 'list') {
                    $identity->agentMandates->list();
                } else {
                    $identity->agentMandates->{$operation}(self::MANDATE_ID);
                }
                $this->fail($operation . ' must raise a not-found mandate.');
            } catch (ApiException $error) {
                $this->assertSame(404, $error->getStatusCode(), $operation);
                $this->assertSame(IdentityAgentErrorCode::MANDATE_NOT_FOUND, $error->getErrorCode(), $operation);
            }
        }
    }

    private const RESERVATION_ID = '7c9e6679-7425-40de-944b-e07fc1f90ae7';
    private const DIGEST = 'sha256:0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a';

    /** @return array<string,mixed> */
    private static function scopedMandateRequest(array $extra = []): array
    {
        return array_merge([
            'subject' => ['type' => 'account', 'id' => 'customer-001'],
            'agent' => ['issuerId' => 'agent.example'],
            'limits' => ['perTransactionMax' => '50000', 'totalMax' => '200000', 'currency' => 'TRY'],
            'validUntil' => '2027-01-08T00:00:00Z',
        ], $extra);
    }

    public function testVerifySendsReserveActionDigestAndScopeContext(): void
    {
        [$identity, $http] = $this->make();
        $reservation = [
            'requested' => true, 'performed' => true, 'outcome' => 'allowed', 'reservationId' => self::RESERVATION_ID,
            'expiresAt' => '2026-12-08T10:05:00.000Z', 'reservationStatus' => 'reserved', 'status' => 'active', 'availableTotal' => '187500',
        ];
        $http->pushJson(200, ['success' => true, 'data' => self::verification(['mandateReservation' => $reservation])]);

        $context = [
            'toolName' => 'create_transfer', 'recipientRef' => 'TR000000000000000000000001', 'accountRef' => 'account-001',
            'lookbackDays' => 0, 'instrumentRef' => 'card-001', 'institutionRef' => 'institution-001',
        ];
        $result = $identity->agents->verify([
            'agentProof' => ['httpSignature' => self::SIGNATURE],
            'surface' => 'mcp',
            'idempotencyKey' => 'agk_test-0101',
            'mandateId' => self::MANDATE_ID,
            'amount' => '12500',
            'currency' => 'TRY',
            'subjectRef' => 'customer-001',
            'context' => $context,
            'reserve' => true,
            'reserveTtlSeconds' => 120,
            'action' => 'transfer.fast',
            'argumentsDigest' => self::DIGEST,
        ]);

        $this->assertSame(self::RESERVATION_ID, $result['mandateReservation']['reservationId']);
        $body = self::bodyOf($http->lastCall());
        $this->assertTrue($body['reserve']);
        $this->assertSame(120, $body['reserveTtlSeconds']);
        $this->assertSame('transfer.fast', $body['action']);
        $this->assertSame(self::DIGEST, $body['argumentsDigest']);
        $this->assertArrayNotHasKey('consume', $body);
        $this->assertSame($context, $body['context']);
    }

    public function testVerifyAcceptsMandateIdWithoutAmountWhenActionIsGiven(): void
    {
        [$identity, $http] = $this->make();
        $http->pushJson(200, ['success' => true, 'data' => self::verification()]);
        $identity->agents->verify(['surface' => 'api', 'idempotencyKey' => 'agk_test-0102', 'mandateId' => self::MANDATE_ID, 'action' => 'account.balance_read']);
        $this->assertArrayNotHasKey('amount', self::bodyOf($http->lastCall()));

        $http->pushJson(200, ['success' => true, 'data' => self::verification()]);
        $identity->agents->verify(['surface' => 'api', 'idempotencyKey' => 'agk_test-0103', 'mandateId' => self::MANDATE_ID, 'action' => 'custom:loyalty.redeem']);
        $this->assertSame('custom:loyalty.redeem', self::bodyOf($http->lastCall())['action']);
    }

    public function testVerifyRefusesBadReserveActionDigestAndContextBeforeSending(): void
    {
        [$identity, $http] = $this->make();
        $agents = $identity->agents;
        $base = ['surface' => 'mcp', 'idempotencyKey' => 'agk_test-0104'];

        self::refuses(fn () => $agents->verify($base + ['reserve' => true, 'consume' => true]), 'reserve and consume cannot both be true');
        self::refuses(fn () => $agents->verify($base + ['reserveTtlSeconds' => 60]), 'reserveTtlSeconds is only accepted with reserve');
        self::refuses(fn () => $agents->verify($base + ['reserve' => false, 'reserveTtlSeconds' => 60]), 'only accepted with reserve');
        self::refuses(fn () => $agents->verify($base + ['reserve' => true, 'reserveTtlSeconds' => 9]), 'reserveTtlSeconds must be an integer from 10 to 900');
        self::refuses(fn () => $agents->verify($base + ['reserve' => true, 'reserveTtlSeconds' => 901]), 'from 10 to 900');
        self::refuses(fn () => $agents->verify($base + ['reserve' => true, 'reserveTtlSeconds' => 30.0]), 'from 10 to 900');
        self::refuses(fn () => $agents->verify($base + ['reserve' => 'yes']), 'reserve must be a boolean');
        self::refuses(fn () => $agents->verify($base + ['action' => 'Transfer.Fast']), 'action has an invalid format');
        self::refuses(fn () => $agents->verify($base + ['action' => 'transfer']), 'action has an invalid format');
        self::refuses(fn () => $agents->verify($base + ['action' => 'custom:']), 'action has an invalid format');
        self::refuses(fn () => $agents->verify($base + ['argumentsDigest' => 'sha256:' . str_repeat('0A', 32)]), 'argumentsDigest has an invalid format');
        self::refuses(fn () => $agents->verify($base + ['argumentsDigest' => "sha256:" . str_repeat('0a', 32) . "\n"]), 'argumentsDigest has an invalid format');
        self::refuses(fn () => $agents->verify($base + ['mandateId' => self::MANDATE_ID]), 'amount is required with mandateId unless action is given');
        self::refuses(fn () => $agents->verify($base + ['action' => 'transfer.fast', 'amount' => '100']), 'amount and currency go together');
        self::refuses(fn () => $agents->verify($base + ['context' => ['lookbackDays' => 3661]]), 'context.lookbackDays must be an integer from 0 to 3660');
        self::refuses(fn () => $agents->verify($base + ['context' => ['lookbackDays' => '30']]), 'context.lookbackDays');
        self::refuses(fn () => $agents->verify($base + ['context' => ['accountRef' => ' account-001']]), 'context.accountRef has an invalid format');
        self::refuses(fn () => $agents->verify($base + ['context' => ['instrumentRef' => str_repeat('x', 257)]]), 'context.instrumentRef is longer than 256');
        self::refuses(fn () => $agents->verify($base + ['context' => ['institutionRef' => 42]]), 'context.institutionRef must be a string');
        self::refuses(fn () => $agents->verify($base + ['context' => ['merchantRef' => 'x']]), 'context does not accept merchantRef');
        $this->assertSame(0, $http->callCount());
    }

    public function testCommitAndReleaseReservationPostToTheReservationRoutes(): void
    {
        [$identity, $http] = $this->make();
        $step = [
            'mandateId' => self::MANDATE_ID, 'reservationId' => self::RESERVATION_ID, 'outcome' => 'committed', 'applied' => true,
            'replayed' => false, 'reservationStatus' => 'committed', 'status' => 'active', 'consumedTotal' => '12500',
            'consumedCount' => 1, 'availableTotal' => '187500',
        ];
        $http->pushJson(200, ['success' => true, 'code' => 'identity.agent_mandate.reservation_committed', 'data' => $step]);
        $committed = $identity->agents->commitReservation(self::RESERVATION_ID, [
            'amount' => '12500', 'argumentsDigest' => self::DIGEST, 'idempotencyKey' => 'commit-test-0001',
        ]);
        $this->assertTrue($committed['applied']);
        $call = $http->lastCall();
        $this->assertSame(['POST', self::BASE . '/api/v1/identity/agents/reservations/' . self::RESERVATION_ID . '/commit'], [$call['method'], $call['url']]);
        $this->assertSame(['amount' => '12500', 'argumentsDigest' => self::DIGEST, 'idempotencyKey' => 'commit-test-0001'], self::bodyOf($call));
        $this->assertArrayNotHasKey('Idempotency-Key', $call['headers']);

        $http->pushJson(200, ['success' => true, 'code' => 'identity.agent_mandate.release_rejected', 'data' => array_merge($step, [
            'outcome' => 'reservation_committed', 'applied' => false,
        ])]);
        $released = $identity->agents->releaseReservation(self::RESERVATION_ID, ['idempotencyKey' => 'release-test-0001']);
        $this->assertFalse($released['applied']);
        $this->assertSame('reservation_committed', $released['outcome']);
        $this->assertSame(self::BASE . '/api/v1/identity/agents/reservations/' . self::RESERVATION_ID . '/release', $http->lastCall()['url']);
        $this->assertSame(['idempotencyKey' => 'release-test-0001'], self::bodyOf($http->lastCall()));

        $http->pushJson(200, ['success' => true, 'data' => $step]);
        $identity->agents->commitReservation(self::RESERVATION_ID, ['idempotencyKey' => 'commit-test-0002']);
        $this->assertSame(['idempotencyKey' => 'commit-test-0002'], self::bodyOf($http->lastCall()));
    }

    public function testCommitAndReleaseRefuseBadInputBeforeSending(): void
    {
        [$identity, $http] = $this->make();
        $agents = $identity->agents;
        $id = self::RESERVATION_ID;

        self::refuses(fn () => $agents->commitReservation('not-a-uuid', ['idempotencyKey' => 'commit-test-0003']), 'reservationId must be a UUID');
        self::refuses(fn () => $agents->commitReservation($id, []), 'idempotencyKey is required');
        self::refuses(fn () => $agents->commitReservation($id, ['idempotencyKey' => 'commit-test-0004', 'amount' => 12500]), 'canonical minor-unit');
        self::refuses(fn () => $agents->commitReservation($id, ['idempotencyKey' => 'commit-test-0005', 'amount' => '0']), 'amount must be a positive');
        self::refuses(fn () => $agents->commitReservation($id, ['idempotencyKey' => 'commit-test-0006', 'argumentsDigest' => 'md5:00']), 'argumentsDigest has an invalid format');
        self::refuses(fn () => $agents->commitReservation($id, ['idempotencyKey' => 'commit-test-0007', 'merchantId' => 'm_1']), 'does not accept merchantId');
        self::refuses(fn () => $agents->releaseReservation($id, ['idempotencyKey' => 'short']), 'idempotencyKey has an invalid format');
        self::refuses(fn () => $agents->releaseReservation($id, ['idempotencyKey' => 'release-test-0002', 'amount' => '1']), 'does not accept amount');
        $this->assertSame(0, $http->callCount());
    }

    public function testAReservationThatIsNotFoundThrowsApiException(): void
    {
        [$identity, $http] = $this->make();
        $notFound = [
            'success' => false,
            'code' => 'identity.agent_mandate.reservation_not_found',
            'message' => 'Agent mandate reservation not found.',
            'meta' => ['statusCode' => 404],
        ];
        foreach ([404, 200] as $status) {
            $http->pushJson($status, $notFound);
            try {
                $identity->agents->commitReservation(self::RESERVATION_ID, ['idempotencyKey' => 'commit-test-0008']);
                $this->fail('commitReservation must raise a not-found reservation.');
            } catch (ApiException $error) {
                $this->assertSame(404, $error->getStatusCode(), (string) $status);
                $this->assertSame(IdentityAgentErrorCode::RESERVATION_NOT_FOUND, $error->getErrorCode(), (string) $status);
            }
        }
    }

    public function testCreateMandateSendsActionsToolsAudienceVelocityAndConfirmationAbove(): void
    {
        [$identity, $http] = $this->make();
        $http->pushJson(200, ['success' => true, 'data' => self::mandate(['actionCatalogVersion' => 1])]);
        $actions = [
            [
                'code' => 'transfer.fast',
                'limits' => [
                    'perTransactionMax' => '25000', 'totalMax' => '100000', 'maxCount' => 20,
                    'allowList' => ['recipientRefs' => ['TR000000000000000000000001'], 'institutionRefs' => ['institution-001']],
                ],
                'requiresConfirmation' => true,
            ],
            ['code' => 'account.transactions_read', 'limits' => ['dataScope' => ['accountRefs' => ['account-001'], 'lookbackDays' => 90]]],
            ['code' => 'custom:loyalty.redeem', 'attributes' => ['nature' => 'commitment', 'limitForms' => ['count'], 'risk' => 'low', 'reversible' => true]],
        ];
        $velocity = [['windowSeconds' => 86400, 'maxAmount' => '100000', 'maxCount' => 10], ['windowSeconds' => 60, 'maxCount' => 2]];

        $identity->agentMandates->create(self::scopedMandateRequest([
            'actions' => $actions,
            'tools' => ['create_transfer', 'read_transactions'],
            'audience' => 'mcp.example.com',
            'velocity' => $velocity,
            'confirmationAbove' => '0',
        ]));

        $body = self::bodyOf($http->lastCall());
        $this->assertSame($actions, $body['actions']);
        $this->assertSame(['create_transfer', 'read_transactions'], $body['tools']);
        $this->assertSame('mcp.example.com', $body['audience']);
        $this->assertSame($velocity, $body['velocity']);
        $this->assertSame('0', $body['confirmationAbove']);
        $this->assertStringContainsString('"maxAmount":"100000"', (string) $http->lastCall()['body']);
    }

    public function testCreateMandateRefusesBadScopeFieldsBeforeSending(): void
    {
        [$identity, $http] = $this->make();
        $mandates = $identity->agentMandates;
        $create = fn (array $extra) => fn () => $mandates->create(self::scopedMandateRequest($extra));
        $many = [];
        for ($index = 0; $index < 51; $index++) {
            $many[] = ['code' => 'custom:a' . $index];
        }

        self::refuses($create(['actions' => []]), 'actions must be a list of 1 to 50 entries');
        self::refuses($create(['actions' => $many]), 'actions must be a list of 1 to 50');
        self::refuses($create(['actions' => [[]]]), 'actions[0].code is required');
        self::refuses($create(['actions' => [['code' => 'Transfer.fast']]]), 'actions[0].code has an invalid format');
        self::refuses($create(['actions' => [['code' => 'transfer.fast'], ['code' => 'transfer.fast']]]), 'actions[1].code is listed twice');
        self::refuses($create(['actions' => [['code' => 'transfer.fast', 'scope' => []]]]), 'actions[0] does not accept scope');
        self::refuses($create(['actions' => [['code' => 'custom:x', 'attributes' => ['nature' => 'gift']]]]), 'actions[0].attributes.nature must be one of');
        self::refuses($create(['actions' => [['code' => 'custom:x', 'attributes' => ['limitForms' => []]]]]), 'actions[0].attributes.limitForms must be a list of 1 to 4');
        self::refuses($create(['actions' => [['code' => 'custom:x', 'attributes' => ['limitForms' => ['time']]]]]), 'limitForms[0] must be one of');
        self::refuses($create(['actions' => [['code' => 'custom:x', 'attributes' => ['risk' => 'extreme']]]]), 'attributes.risk must be one of');
        self::refuses($create(['actions' => [['code' => 'custom:x', 'attributes' => ['reversible' => 'no']]]]), 'attributes.reversible must be a boolean');
        self::refuses($create(['actions' => [['code' => 'transfer.fast', 'limits' => ['perTransactionMax' => 100]]]]), 'canonical minor-unit');
        self::refuses($create(['actions' => [['code' => 'transfer.fast', 'limits' => ['perTransactionMax' => '300', 'totalMax' => '200']]]]), 'cannot exceed');
        self::refuses($create(['actions' => [['code' => 'transfer.fast', 'limits' => ['maxCount' => 0]]]]), 'limits.maxCount must be an integer from 1 to 1000000');
        self::refuses($create(['actions' => [['code' => 'account.balance_read', 'limits' => ['dataScope' => []]]]]), 'dataScope needs accountRefs or lookbackDays');
        self::refuses($create(['actions' => [['code' => 'account.balance_read', 'limits' => ['dataScope' => ['lookbackDays' => 0]]]]]), 'lookbackDays must be an integer from 1 to 3660');
        self::refuses($create(['actions' => [['code' => 'account.balance_read', 'limits' => ['dataScope' => ['accountRefs' => []]]]]]), 'accountRefs must be a list of 1 to 50');
        self::refuses($create(['actions' => [['code' => 'transfer.fast', 'limits' => ['allowList' => []]]]]), 'allowList needs recipientRefs');
        self::refuses($create(['actions' => [['code' => 'transfer.fast', 'limits' => ['allowList' => ['recipientRefs' => [' x']]]]]]), 'recipientRefs[0] has an invalid format');
        self::refuses($create(['actions' => [['code' => 'transfer.fast', 'requiresConfirmation' => 1]]]), 'requiresConfirmation must be a boolean');
        self::refuses($create(['tools' => []]), 'tools must be a list of 1 to 50 entries');
        self::refuses($create(['tools' => ['bad tool']]), 'tools[0] has an invalid format');
        self::refuses($create(['audience' => str_repeat('a', 261)]), 'audience is longer than 260');
        self::refuses($create(['velocity' => []]), 'velocity must be a list of 1 to 5 entries');
        self::refuses($create(['velocity' => [['windowSeconds' => 59, 'maxCount' => 1]]]), 'windowSeconds must be an integer from 60 to 2678400');
        self::refuses($create(['velocity' => [['windowSeconds' => 2678401, 'maxCount' => 1]]]), 'from 60 to 2678400');
        self::refuses($create(['velocity' => [['windowSeconds' => 3600]]]), 'velocity[0] needs maxAmount or maxCount');
        self::refuses($create(['velocity' => [['windowSeconds' => 3600, 'maxCount' => 1], ['windowSeconds' => 3600, 'maxCount' => 2]]]), 'velocity[1].windowSeconds is listed twice');
        self::refuses($create(['velocity' => [['windowSeconds' => 3600, 'maxAmount' => 100]]]), 'canonical minor-unit');
        self::refuses($create(['confirmationAbove' => 0]), 'confirmationAbove must be a canonical minor-unit');
        self::refuses($create(['confirmationAbove' => '-1']), 'confirmationAbove must be a canonical minor-unit');
        self::refuses($create(['confirmationAbove' => '01']), 'confirmationAbove must be a canonical minor-unit');
        $this->assertSame(0, $http->callCount());
    }

    public function testActionCatalogConstants(): void
    {
        $this->assertSame(2, IdentityAgentValues::IDENTITY_AGENT_ACTION_CATALOG_VERSION);
        $this->assertCount(14, IdentityAgentValues::IDENTITY_AGENT_ACTION_FAMILIES);
        $this->assertSame('auth', IdentityAgentValues::IDENTITY_AGENT_ACTION_FAMILIES[13]);
        $this->assertCount(76, IdentityAgentValues::IDENTITY_AGENT_ACTIONS);
        $this->assertCount(76, array_unique(IdentityAgentValues::IDENTITY_AGENT_ACTIONS));
        $this->assertSame('account.balance_read', IdentityAgentValues::IDENTITY_AGENT_ACTIONS[0]);
        $this->assertSame('support.document_request', IdentityAgentValues::IDENTITY_AGENT_ACTIONS[69]);
        $this->assertSame(
            ['auth.login', 'auth.token_refresh', 'auth.logout', 'auth.signup', 'auth.password_reset', 'auth.session_list'],
            array_slice(IdentityAgentValues::IDENTITY_AGENT_ACTIONS, 70)
        );
        foreach (IdentityAgentValues::IDENTITY_AGENT_ACTIONS as $code) {
            $this->assertContains(explode('.', $code)[0], IdentityAgentValues::IDENTITY_AGENT_ACTION_FAMILIES, $code);
        }
        $this->assertSame(['money_movement', 'commitment', 'setting_change', 'data_read', 'access'], IdentityAgentValues::IDENTITY_AGENT_ACTION_NATURES);
        $this->assertSame(['amount', 'count', 'data_scope', 'allow_list'], IdentityAgentValues::IDENTITY_AGENT_ACTION_LIMIT_FORMS);
        $this->assertSame(['low', 'medium', 'high'], IdentityAgentValues::IDENTITY_AGENT_ACTION_RISKS);
    }
}
