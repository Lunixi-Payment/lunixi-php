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
            'agent' => ['issuerId' => 'agent.example', 'actorId' => 'assistant-01'],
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
        $this->assertArrayNotHasKey('Idempotency-Key', $call['headers']);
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
}
