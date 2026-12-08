<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Tests\Identity;

/*
 * Contract source: api-gateway `identity-agent.controller.ts` (POST /api/v1/identity/agents/sessions,
 * …/sessions/introspect, …/sessions/{sessionId}/refresh, …/sessions/{sessionId}/end),
 * `identity-agent-mandate.controller.ts` (GET /api/v1/identity/agent-mandates/{id}/sessions),
 * `dtos/agent-session.dto.ts`, `dtos/verify-agent.dto.ts` (`sessionToken`),
 * `dtos/query-agent-verification.dto.ts` (`sessionId`); identity-service
 * `interfaces/agent-session.interface.ts`, `services/agent-session.policy.ts`. Same scenarios
 * as the Node SDK `test/identity-agent-session.test.js`. Every key, id, token, header and
 * reference here is made up.
 */

use Lunixi\Sdk\ApiClient;
use Lunixi\Sdk\Auth\Ed25519Signer;
use Lunixi\Sdk\Auth\InMemoryTokenStore;
use Lunixi\Sdk\Auth\TokenManager;
use Lunixi\Sdk\Configuration;
use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Identity\IdentityAgentErrorCode;
use Lunixi\Sdk\Identity\IdentityAgentValues;
use Lunixi\Sdk\Identity\IdentityClient;
use Lunixi\Sdk\Tests\Support\FakeHttpClient;
use PHPUnit\Framework\TestCase;

final class IdentityAgentSessionTest extends TestCase
{
    private const BASE = 'https://gw.example.com';
    private const MANDATE_ID = '3b2e8f4a-1c5d-4e7f-9a0b-c1d2e3f4a5b6';
    private const SESSION_ID = '6d1f2a3b-4c5d-4e6f-8a7b-9c0d1e2f3a4b';
    private const SIGNATURE = [
        'signature' => 'sig1=:ZmFrZS1zaWduYXR1cmUtZm9yLXRlc3Rz:',
        'signatureInput' => 'sig1=("@method" "@authority" "@path" "signature-agent");created=1765180800;nonce="n-test-1";keyid="kid-test";tag="web-bot-auth"',
        'signatureAgent' => '"https://agent.example"',
        'method' => 'POST',
        'authority' => 'shop.example.com',
        'path' => '/login',
    ];

    private static function token(): string
    {
        return 'ags_' . str_repeat('Z', 20) . str_repeat('q', 23);
    }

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
    private static function openRequest(array $extra = []): array
    {
        return array_merge([
            'agentProof' => ['httpSignature' => self::SIGNATURE],
            'surface' => 'api',
            'mandateId' => self::MANDATE_ID,
            'subjectRef' => 'customer-001',
            'idempotencyKey' => 'login-test-0001',
            'ttlSeconds' => 900,
            'idleTimeoutSeconds' => 300,
            'context' => ['toolName' => 'login'],
        ], $extra);
    }

    /** @return array<string,mixed>|null */
    private static function bodyOf(array $call): ?array
    {
        return $call['body'] === null || $call['body'] === '' ? null : (array) json_decode((string) $call['body'], true);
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

    public function testOpenSessionPostsTheLoginBodyAndReturnsTheTokenOnce(): void
    {
        [$identity, $http] = $this->make();
        $session = [
            'opened' => true, 'id' => self::SESSION_ID, 'mandateId' => self::MANDATE_ID, 'token' => self::token(), 'tokenReturned' => true,
            'expiresAt' => '2026-12-08T10:15:00.000Z', 'idleExpiresAt' => '2026-12-08T10:05:00.000Z',
        ];
        $http->pushJson(200, ['success' => true, 'data' => ['verificationId' => 'agv_0123456789abcdef0123456789abcdef', 'replayed' => false, 'session' => $session]]);
        $opened = $identity->agents->openSession(self::openRequest());
        $call = $http->lastCall();
        $this->assertSame('POST', $call['method']);
        $this->assertSame(self::BASE . '/api/v1/identity/agents/sessions', $call['url']);
        $this->assertSame(self::openRequest(), self::bodyOf($call));
        $this->assertArrayNotHasKey('Idempotency-Key', $call['headers']);
        $this->assertTrue($opened['session']['opened']);
        $this->assertSame(self::token(), $opened['session']['token']);
        $this->assertStringNotContainsString('ags_', $call['url']);
    }

    public function testOpenSessionReplayHasNoTokenAndNotOpenedIsAnAnswer(): void
    {
        [$identity, $http] = $this->make();
        $http->pushJson(200, ['success' => true, 'data' => ['replayed' => true, 'session' => [
            'opened' => true, 'id' => self::SESSION_ID, 'mandateId' => self::MANDATE_ID, 'tokenReturned' => false,
            'expiresAt' => '2026-12-08T10:15:00.000Z', 'idleExpiresAt' => null,
        ]]]);
        $again = $identity->agents->openSession(self::openRequest());
        $this->assertTrue($again['replayed']);
        $this->assertFalse($again['session']['tokenReturned']);
        $this->assertArrayNotHasKey('token', $again['session']);

        $http->pushJson(200, ['success' => true, 'data' => ['replayed' => false, 'session' => ['opened' => false, 'reason' => 'session_limit']]]);
        $this->assertSame(['opened' => false, 'reason' => 'session_limit'], $identity->agents->openSession(self::openRequest())['session']);
    }

    public function testOpenSessionRefusesWhatTheGatewayRefusesBeforeSending(): void
    {
        [$identity, $http] = $this->make();
        $agents = $identity->agents;
        $without = static function (string $field): array {
            $request = self::openRequest();
            unset($request[$field]);

            return $request;
        };
        self::refuses(fn () => $agents->openSession($without('agentProof')), 'agentProof is required');
        self::refuses(fn () => $agents->openSession($without('subjectRef')), 'subjectRef is required');
        self::refuses(fn () => $agents->openSession($without('idempotencyKey')), 'idempotencyKey is required');
        self::refuses(fn () => $agents->openSession($without('mandateId')), 'mandateId must be a UUID');
        self::refuses(fn () => $agents->openSession(self::openRequest(['surface' => 'web'])), 'surface must be one of');
        self::refuses(fn () => $agents->openSession(self::openRequest(['ttlSeconds' => 59])), 'ttlSeconds must be an integer from 60 to 86400');
        self::refuses(fn () => $agents->openSession(self::openRequest(['idleTimeoutSeconds' => 3601])), 'idleTimeoutSeconds must be an integer from 60 to 3600');
        self::refuses(fn () => $agents->openSession(self::openRequest(['context' => ['productContext' => 'kyc']])), 'context does not accept productContext');
        self::refuses(fn () => $agents->openSession(self::openRequest(['consume' => true])), 'does not accept consume');
        $this->assertSame(0, $http->callCount());
    }

    public function testIntrospectSessionSendsTheTokenInTheBody(): void
    {
        [$identity, $http] = $this->make();
        $http->pushJson(200, ['success' => true, 'data' => [
            'session' => ['status' => 'active', 'id' => self::SESSION_ID, 'mandateId' => self::MANDATE_ID, 'binding' => 'matched'],
            'checkedAt' => '2026-12-08T10:05:00.000Z',
        ]]);
        $answer = $identity->agents->introspectSession(['sessionToken' => self::token(), 'agentProof' => ['httpSignature' => self::SIGNATURE]]);
        $call = $http->lastCall();
        $this->assertSame(self::BASE . '/api/v1/identity/agents/sessions/introspect', $call['url']);
        $this->assertSame(['sessionToken' => self::token(), 'agentProof' => ['httpSignature' => self::SIGNATURE]], self::bodyOf($call));
        $this->assertSame('matched', $answer['session']['binding']);

        $http->pushJson(200, ['success' => true, 'data' => ['session' => ['status' => 'not_found'], 'checkedAt' => '2026-12-08T10:05:00.000Z']]);
        $identity->agents->introspectSession(['sessionToken' => self::token()]);
        $this->assertSame(['sessionToken' => self::token()], self::bodyOf($http->lastCall()));
    }

    public function testAMalformedTokenIsRefusedNamingTheFieldNeverTheToken(): void
    {
        [$identity, $http] = $this->make();
        $secret = 'ags_not-a-real-token-but-secret';
        $runs = [
            fn () => $identity->agents->introspectSession(['sessionToken' => $secret]),
            fn () => $identity->agents->verify(['agentProof' => [], 'surface' => 'mcp', 'idempotencyKey' => 'verify-test-0001', 'sessionToken' => $secret]),
        ];
        foreach ($runs as $run) {
            try {
                $run();
                $this->fail('A malformed token must be refused.');
            } catch (ConfigurationException $error) {
                $this->assertStringContainsString('sessionToken has an invalid format', $error->getMessage());
                $this->assertStringNotContainsString($secret, $error->getMessage());
            }
        }
        self::refuses(fn () => $identity->agents->introspectSession([]), 'sessionToken is required');
        $this->assertSame(0, $http->callCount());
    }

    public function testVerifySendsSessionTokenAndTheAnswerCarriesSessionEvidence(): void
    {
        [$identity, $http] = $this->make();
        $http->pushJson(200, ['success' => true, 'data' => [
            'mandateReservation' => ['requested' => true, 'performed' => false, 'skippedReason' => 'session_not_active'],
            'session' => ['status' => 'expired', 'binding' => 'matched'],
        ]]);
        $answer = $identity->agents->verify([
            'agentProof' => ['httpSignature' => self::SIGNATURE], 'surface' => 'mcp', 'idempotencyKey' => 'verify-test-0001',
            'mandateId' => self::MANDATE_ID, 'action' => 'account.balance_read', 'subjectRef' => 'customer-001', 'reserve' => true,
            'sessionToken' => self::token(),
        ]);
        $this->assertSame(self::token(), self::bodyOf($http->lastCall())['sessionToken']);
        $this->assertSame('expired', $answer['session']['status']);
        $this->assertContains('sessionToken', IdentityAgentValues::IDENTITY_AGENT_VERIFY_FIELDS);
    }

    public function testRefreshAndEndPostToTheSessionRoutes(): void
    {
        [$identity, $http] = $this->make();
        $view = ['id' => self::SESSION_ID, 'mandateId' => self::MANDATE_ID, 'status' => 'active'];
        $http->pushJson(200, ['success' => true, 'data' => ['refreshed' => true, 'replayed' => false, 'session' => $view]]);
        $refreshed = $identity->agents->refreshSession(self::SESSION_ID, ['idempotencyKey' => 'refresh-test-0001', 'ttlSeconds' => 1800]);
        $this->assertSame(self::BASE . '/api/v1/identity/agents/sessions/' . self::SESSION_ID . '/refresh', $http->lastCall()['url']);
        $this->assertSame(['idempotencyKey' => 'refresh-test-0001', 'ttlSeconds' => 1800], self::bodyOf($http->lastCall()));
        $this->assertTrue($refreshed['refreshed']);

        $http->pushJson(200, ['success' => true, 'data' => ['ended' => true, 'session' => ['status' => 'ended', 'endReason' => 'logout'] + $view]]);
        $ended = $identity->agents->endSession(self::SESSION_ID);
        $this->assertSame(self::BASE . '/api/v1/identity/agents/sessions/' . self::SESSION_ID . '/end', $http->lastCall()['url']);
        $this->assertSame('{}', $http->lastCall()['body']);
        $this->assertTrue($ended['ended']);
        $http->pushJson(200, ['success' => true, 'data' => ['ended' => false, 'session' => $view]]);
        $identity->agents->endSession(self::SESSION_ID, ['endReason' => 'ended_by_merchant']);
        $this->assertSame(['endReason' => 'ended_by_merchant'], self::bodyOf($http->lastCall()));

        $calls = $http->callCount();
        self::refuses(fn () => $identity->agents->refreshSession('42', ['idempotencyKey' => 'refresh-test-0001']), 'sessionId must be a UUID');
        self::refuses(fn () => $identity->agents->refreshSession(self::SESSION_ID, []), 'idempotencyKey is required');
        self::refuses(fn () => $identity->agents->refreshSession(self::SESSION_ID, ['idempotencyKey' => 'refresh-test-0001', 'ttlSeconds' => 10]), 'ttlSeconds');
        self::refuses(fn () => $identity->agents->endSession(self::SESSION_ID, ['endReason' => 'expired']), 'endReason must be one of logout, ended_by_merchant');
        $this->assertSame($calls, $http->callCount());
    }

    public function testASessionThatIsNotFoundThrowsApiException(): void
    {
        [$identity, $http] = $this->make();
        $notFound = ['success' => false, 'code' => 'identity.agent_session.not_found', 'message' => 'Agent session not found.', 'meta' => ['statusCode' => 404]];
        foreach ([404, 200] as $status) {
            $http->pushJson($status, $notFound);
            try {
                $identity->agents->endSession(self::SESSION_ID);
                $this->fail('Expected an ApiException.');
            } catch (ApiException $error) {
                $this->assertSame(404, $error->getStatusCode());
                $this->assertSame(IdentityAgentErrorCode::SESSION_NOT_FOUND, $error->getErrorCode());
            }
        }
    }

    public function testListSessionsAndVerificationsBySessionId(): void
    {
        [$identity, $http] = $this->make();
        $item = ['id' => self::SESSION_ID, 'mandateId' => self::MANDATE_ID, 'status' => 'active'];
        $http->pushJson(200, ['success' => true, 'data' => [$item], 'pageInfo' => ['hasMore' => true, 'nextCursor' => 'cur_test_2', 'totalCount' => null]]);
        $page = $identity->agentMandates->listSessions(self::MANDATE_ID, ['limit' => 10, 'status' => 'active']);
        $this->assertSame(self::BASE . '/api/v1/identity/agent-mandates/' . self::MANDATE_ID . '/sessions?limit=10&status=active', $http->lastCall()['url']);
        $this->assertSame([$item], $page->items());
        $this->assertSame('cur_test_2', $page->nextCursor());
        $this->assertTrue($page->hasMore());

        $http->pushJson(200, ['success' => true, 'data' => [], 'pageInfo' => ['hasMore' => false, 'nextCursor' => null, 'totalCount' => null]]);
        $identity->agents->listVerifications(['sessionId' => self::SESSION_ID]);
        $this->assertSame(self::BASE . '/api/v1/identity/agents/verifications?sessionId=' . self::SESSION_ID, $http->lastCall()['url']);

        $calls = $http->callCount();
        self::refuses(fn () => $identity->agentMandates->listSessions(self::MANDATE_ID, ['status' => 'not_found']), 'status must be one of active, ended, expired');
        self::refuses(fn () => $identity->agentMandates->listSessions(self::MANDATE_ID, ['limit' => 0]), 'limit must be an integer from 1 to 100');
        self::refuses(fn () => $identity->agents->listVerifications(['sessionId' => 'x']), 'sessionId must be a UUID');
        $this->assertSame($calls, $http->callCount());
    }

    public function testSessionValueListsFollowTheServerLists(): void
    {
        $this->assertSame(['active', 'ended', 'expired'], IdentityAgentValues::IDENTITY_AGENT_SESSION_STATUSES);
        $this->assertSame(['active', 'ended', 'expired', 'not_found'], IdentityAgentValues::IDENTITY_AGENT_SESSION_LOOKUP_STATUSES);
        $this->assertSame(
            ['logout', 'mandate_revoked', 'subject_erased', 'expired', 'idle_timeout', 'ended_by_merchant'],
            IdentityAgentValues::IDENTITY_AGENT_SESSION_END_REASONS
        );
        $this->assertSame(['logout', 'ended_by_merchant'], IdentityAgentValues::IDENTITY_AGENT_SESSION_REQUESTED_END_REASONS);
        $this->assertSame(['matched', 'issuer_mismatch', 'key_mismatch', 'proof_failed', 'proof_missing'], IdentityAgentValues::IDENTITY_AGENT_SESSION_BINDINGS);
        $this->assertSame(
            ['session_not_active', 'session_binding_mismatch', 'session_limit', 'catalog_version_unsupported', 'agent_operations_suspended'],
            array_slice(IdentityAgentValues::IDENTITY_AGENT_CONSUMPTION_SKIP_REASONS, 5)
        );
        $this->assertSame(
            ['agentProof', 'surface', 'mandateId', 'subjectRef', 'idempotencyKey', 'ttlSeconds', 'idleTimeoutSeconds', 'context'],
            IdentityAgentValues::IDENTITY_AGENT_SESSION_OPEN_FIELDS
        );
        $this->assertSame('identity.agent_session.not_found', IdentityAgentErrorCode::SESSION_NOT_FOUND);
    }
}
