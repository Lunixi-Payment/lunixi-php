<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Tests\Identity;

/*
 * Agent controls: bulk revoke and emergency stop (P18), delegation chain (P20), agent history and
 * trust layers (P19), endpoint domains (K11), the shared publisher directory (P21) and no-money
 * mandates. Contract source: api-gateway `identity-agent-mandate.controller.ts`,
 * `identity-agent.controller.ts`, `dtos/create-agent-mandate.dto.ts`, `dtos/agent-policy.dto.ts`,
 * `dtos/verify-agent.dto.ts`, `dtos/agent-registry.dto.ts`; identity-service
 * `agent-endpoint-domain.policy.ts`. Same scenarios as the Node SDK
 * `test/identity-agent-controls.test.js`. Every id, key, domain and reference here is made up.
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

final class IdentityAgentControlsTest extends TestCase
{
    private const BASE = 'https://gw.example.com';
    private const MANDATE_ID = '3b2e8f4a-1c5d-4e7f-9a0b-c1d2e3f4a5b6';
    private const DOMAIN_ID = '5d6e7f80-9a1b-4c2d-8e3f-4a5b6c7d8e9f';
    private const SUBJECT = 'customer-test-001';
    private const PROOF = [
        'httpSignature' => [
            'signature' => 'sig1=:dGVzdA==:',
            'signatureInput' => 'sig1=("@method" "@authority" "@path");created=1765180800;nonce="n1";keyid="k1";tag="web-bot-auth"',
            'signatureAgent' => '"https://agent.example"',
            'method' => 'POST',
            'authority' => 'mcp.shop.example',
            'path' => '/mcp',
        ],
    ];

    /** @return array{0:IdentityClient,1:FakeHttpClient} */
    private function make(): array
    {
        $keys = Ed25519Signer::generateKeyPair();
        $config = new Configuration(['baseUrl' => self::BASE, 'keyId' => 'kid_1', 'privateKey' => $keys['privateKey']]);
        $signer = new Ed25519Signer($keys['privateKey']);
        $http = new FakeHttpClient();
        $store = new InMemoryTokenStore();
        $store->set($config->tokenCacheKey(), 'bearer_x', 3600);

        return [new IdentityClient(new ApiClient($config, $signer, new TokenManager($config, $signer, $http, $store), $http)), $http];
    }

    private static function bodyOf(array $call): ?array
    {
        return $call['body'] === null || $call['body'] === '' ? null : (array) json_decode((string) $call['body'], true);
    }

    /** @param callable():mixed $call */
    private static function refuses(callable $call, string $fragment, ?string $secret = null): void
    {
        try {
            $call();
        } catch (ConfigurationException $error) {
            self::assertStringContainsString($fragment, $error->getMessage());
            if ($secret !== null) {
                self::assertStringNotContainsString($secret, $error->getMessage());
            }

            return;
        }
        self::fail('Expected a ConfigurationException containing "' . $fragment . '".');
    }

    /** @return array<string,mixed> */
    private static function mandate(array $extra = []): array
    {
        return array_merge([
            'subject' => ['type' => 'account', 'id' => self::SUBJECT],
            'agent' => ['issuerId' => 'agent.example.com'],
            'limits' => ['perTransactionMax' => '50000', 'totalMax' => '200000', 'currency' => 'TRY'],
            'validUntil' => '2027-01-08T00:00:00Z',
        ], $extra);
    }

    public function testValueListsAppendTheNewMembersInServerOrder(): void
    {
        $this->assertSame(
            ['agent_operations_suspended', 'issuer_inactive', 'parent_not_active', 'amount_not_allowed'],
            array_slice(IdentityAgentValues::IDENTITY_AGENT_MANDATE_REASON_CODES, -4)
        );
        $this->assertSame(['agent_operations_suspended', 'issuer_inactive', 'parent_not_active'], array_slice(IdentityAgentValues::IDENTITY_AGENT_RESERVATION_OUTCOMES, -3));
        $this->assertSame('agent_operations_suspended', array_slice(IdentityAgentValues::IDENTITY_AGENT_CONSUMPTION_SKIP_REASONS, -1)[0]);
        $this->assertSame('agent_operations_suspended', array_slice(IdentityAgentValues::IDENTITY_AGENT_RECOMMENDATION_REASON_CODES, -1)[0]);
        $this->assertSame(['requested', 'expired', 'subject_erased', 'mandate_revoked'], IdentityAgentValues::IDENTITY_AGENT_RESERVATION_RELEASE_REASONS);
        $this->assertSame(['trust', 'agentHistory'], IdentityAgentValues::IDENTITY_AGENT_VERIFY_INCLUDE_VALUES);
        $this->assertSame(['integrity', 'delegation', 'confirmation'], array_slice(IdentityAgentValues::IDENTITY_AGENT_MANDATE_CREATE_FIELDS, -3));
        $this->assertCount(17, IdentityAgentValues::IDENTITY_AGENT_DELEGATION_REFUSAL_REASONS);
        $this->assertSame(3, IdentityAgentValues::IDENTITY_AGENT_DELEGATION_MAX_DEPTH);
        $this->assertSame(500, IdentityAgentValues::IDENTITY_AGENT_REVOKE_ALL_BATCH_LIMIT);
        $this->assertSame('identity.agent_mandate.delegation_refused', IdentityAgentErrorCode::MANDATE_DELEGATION_REFUSED);
        $this->assertSame('identity.agent_publisher_directory.issuer_conflict', IdentityAgentErrorCode::PUBLISHER_DIRECTORY_ISSUER_CONFLICT);
    }

    public function testRevokeAllSendsExactlyOneSelector(): void
    {
        [$identity, $http] = $this->make();
        $result = ['selector' => 'issuer', 'mandatesRevoked' => 2, 'alreadyRevoked' => 0, 'reservationsReleased' => 1, 'sessionsEnded' => 0,
            'processed' => 2, 'hasMore' => false, 'batchLimit' => 500];
        $http->pushJson(200, ['success' => true, 'data' => $result]);
        $this->assertSame($result, $identity->agentMandates->revokeAll(['issuerId' => 'agent.example.com', 'reason' => 'publisher_incident']));
        $this->assertSame('POST', $http->lastCall()['method']);
        $this->assertSame(self::BASE . '/api/v1/identity/agent-mandates/revoke-all', $http->lastCall()['url']);
        $this->assertSame(['issuerId' => 'agent.example.com', 'reason' => 'publisher_incident'], self::bodyOf($http->lastCall()));

        self::refuses(fn () => $identity->agentMandates->revokeAll([]), 'Exactly one of subjectRef or issuerId');
        self::refuses(fn () => $identity->agentMandates->revokeAll(['subjectRef' => self::SUBJECT, 'issuerId' => 'agent.example.com']), 'Exactly one', self::SUBJECT);
        self::refuses(fn () => $identity->agentMandates->revokeAll(['issuerId' => 'bad issuer']), 'issuerId has an invalid format');
        $this->assertSame(1, $http->callCount());
    }

    public function testSearchPostsTheCustomerIdInTheBodyAndReturnsAPage(): void
    {
        [$identity, $http] = $this->make();
        $http->pushJson(200, ['success' => true, 'data' => [['id' => self::MANDATE_ID, 'status' => 'active']],
            'pageInfo' => ['hasMore' => true, 'nextCursor' => 'cur_test_2']]);
        $http->pushJson(200, ['success' => true, 'data' => [], 'pageInfo' => ['hasMore' => false, 'nextCursor' => null]]);
        $page = $identity->agentMandates->search([
            'subjectRef' => self::SUBJECT, 'status' => 'active', 'issuerId' => 'agent.example.com', 'limit' => 20, 'cursor' => 'cur_test_1',
        ]);
        $this->assertSame('POST', $http->lastCall()['method']);
        $this->assertSame(self::BASE . '/api/v1/identity/agent-mandates/search', $http->lastCall()['url']);
        $this->assertStringNotContainsString(self::SUBJECT, $http->lastCall()['url']);
        $this->assertSame(['subjectRef' => self::SUBJECT, 'status' => 'active', 'issuerId' => 'agent.example.com', 'limit' => 20, 'cursor' => 'cur_test_1'],
            self::bodyOf($http->lastCall()));
        $this->assertSame(self::MANDATE_ID, $page->items()[0]['id']);
        $this->assertTrue($page->hasMore());
        $this->assertSame('cur_test_2', $page->nextCursor());
        $identity->agentMandates->search(['subjectRef' => self::SUBJECT]);
        $this->assertSame(['subjectRef' => self::SUBJECT], self::bodyOf($http->lastCall()));
        $this->assertSame(['subjectRef', 'status', 'issuerId', 'limit', 'cursor'], IdentityAgentValues::IDENTITY_AGENT_MANDATE_SEARCH_FIELDS);

        self::refuses(fn () => $identity->agentMandates->search([]), 'subjectRef is required');
        self::refuses(fn () => $identity->agentMandates->search(['subjectRef' => ' ' . self::SUBJECT]), 'subjectRef', self::SUBJECT);
        self::refuses(fn () => $identity->agentMandates->search(['subjectRef' => self::SUBJECT, 'status' => 'paused']), 'status must be one of');
        self::refuses(fn () => $identity->agentMandates->search(['subjectRef' => self::SUBJECT, 'issuerId' => 'bad issuer']), 'issuerId has an invalid format');
        self::refuses(fn () => $identity->agentMandates->search(['subjectRef' => self::SUBJECT, 'limit' => 101]), 'limit must be an integer from 1 to 100');
        self::refuses(fn () => $identity->agentMandates->search(['subjectRef' => self::SUBJECT, 'parentMandateId' => self::MANDATE_ID]), 'does not accept parentMandateId');
        $this->assertSame(2, $http->callCount());
    }

    public function testEmergencyStopGetAndPutReasonRequiredWhenTurningOn(): void
    {
        [$identity, $http] = $this->make();
        $http->pushJson(200, ['success' => true, 'data' => ['suspended' => false, 'history' => []]]);
        $http->pushJson(200, ['success' => true, 'data' => ['changed' => true, 'suspended' => true]]);
        $identity->agents->getEmergencyStop();
        $this->assertSame('GET', $http->lastCall()['method']);
        $this->assertSame(self::BASE . '/api/v1/identity/agents/policy/emergency-stop', $http->lastCall()['url']);
        $identity->agents->setEmergencyStop(['suspended' => true, 'reason' => 'incident']);
        $this->assertSame('PUT', $http->lastCall()['method']);
        $this->assertSame(['suspended' => true, 'reason' => 'incident'], self::bodyOf($http->lastCall()));

        self::refuses(fn () => $identity->agents->setEmergencyStop(['suspended' => true]), 'reason is required');
        self::refuses(fn () => $identity->agents->setEmergencyStop(['suspended' => true, 'reason' => '  ']), 'reason is required');
        self::refuses(fn () => $identity->agents->setEmergencyStop(['suspended' => 'yes']), 'suspended must be a boolean');
        $this->assertSame(2, $http->callCount());
    }

    public function testDelegationSettingsAndCreateDelegation(): void
    {
        [$identity, $http] = $this->make();
        $http->pushJson(200, ['success' => true, 'data' => ['id' => self::MANDATE_ID]]);
        $http->pushJson(200, ['success' => true, 'data' => ['id' => self::MANDATE_ID, 'depth' => 1, 'replayed' => false]]);
        $identity->agentMandates->create(self::mandate(['delegation' => ['allowed' => true, 'maxDepth' => 2]]));
        $this->assertSame(['allowed' => true, 'maxDepth' => 2], self::bodyOf($http->lastCall())['delegation']);

        $identity->agentMandates->createDelegation(self::MANDATE_ID, self::mandate([
            'agent' => ['issuerId' => 'helper.agent.example'],
            'agentProof' => self::PROOF,
            'idempotencyKey' => 'delegate-test-0001',
        ]));
        $this->assertSame(self::BASE . '/api/v1/identity/agent-mandates/' . self::MANDATE_ID . '/delegations', $http->lastCall()['url']);
        $body = self::bodyOf($http->lastCall());
        $this->assertSame('delegate-test-0001', $body['idempotencyKey']);
        $this->assertSame('mcp.shop.example', $body['agentProof']['httpSignature']['authority']);

        self::refuses(fn () => $identity->agentMandates->create(self::mandate(['delegation' => ['allowed' => true]])), 'delegation.maxDepth is required');
        self::refuses(fn () => $identity->agentMandates->create(self::mandate(['delegation' => ['allowed' => true, 'maxDepth' => 4]])), 'from 1 to 3');
        self::refuses(fn () => $identity->agentMandates->create(self::mandate(['delegation' => ['allowed' => false, 'maxDepth' => 1]])), 'only accepted with allowed: true');
        $base = self::mandate(['agentProof' => self::PROOF, 'idempotencyKey' => 'delegate-test-0002']);
        self::refuses(fn () => $identity->agentMandates->createDelegation(self::MANDATE_ID, $base + ['confirmation' => []]), 'does not accept confirmation');
        self::refuses(fn () => $identity->agentMandates->createDelegation(self::MANDATE_ID, array_merge($base, ['agentProof' => []])), 'agentProof.httpSignature is required');
        $noKey = $base;
        unset($noKey['idempotencyKey']);
        self::refuses(fn () => $identity->agentMandates->createDelegation(self::MANDATE_ID, $noKey), 'idempotencyKey is required');
        $this->assertSame(2, $http->callCount());
    }

    public function testDelegationRefusalIsAnApiException(): void
    {
        [$identity, $http] = $this->make();
        $http->pushJson(400, ['success' => false, 'code' => 'identity.agent_mandate.delegation_refused', 'message' => 'Refused.',
            'details' => ['field' => 'limits.totalMax', 'reason' => 'exceeds_parent']]);
        try {
            $identity->agentMandates->createDelegation(self::MANDATE_ID, self::mandate(['agentProof' => self::PROOF, 'idempotencyKey' => 'delegate-test-0003']));
            $this->fail('Expected an ApiException.');
        } catch (ApiException $error) {
            $this->assertSame(400, $error->getStatusCode());
            $this->assertSame(IdentityAgentErrorCode::MANDATE_DELEGATION_REFUSED, $error->getErrorCode());
        }
    }

    public function testChainAndParentMandateFilter(): void
    {
        [$identity, $http] = $this->make();
        $http->pushJson(200, ['success' => true, 'data' => ['mandateId' => self::MANDATE_ID, 'depth' => 0, 'ancestors' => [], 'children' => [], 'childrenHasMore' => false]]);
        $http->pushJson(200, ['success' => true, 'data' => [], 'pageInfo' => ['hasMore' => false, 'nextCursor' => null]]);
        $identity->agentMandates->getChain(self::MANDATE_ID);
        $this->assertSame(self::BASE . '/api/v1/identity/agent-mandates/' . self::MANDATE_ID . '/chain', $http->lastCall()['url']);
        $identity->agentMandates->list(['parentMandateId' => self::MANDATE_ID]);
        $this->assertStringContainsString('parentMandateId=' . self::MANDATE_ID, $http->lastCall()['url']);
        self::refuses(fn () => $identity->agentMandates->list(['parentMandateId' => 'nope']), 'parentMandateId must be a UUID');
    }

    public function testNoMoneyMandate(): void
    {
        [$identity, $http] = $this->make();
        $http->pushJson(200, ['success' => true, 'data' => ['id' => self::MANDATE_ID]]);
        $http->pushJson(200, ['success' => true, 'data' => ['id' => self::MANDATE_ID]]);
        $request = self::mandate(['actions' => [['code' => 'account.balance_read'], ['code' => 'account.transactions_read']]]);
        unset($request['limits']);
        $identity->agentMandates->create($request);
        $this->assertArrayNotHasKey('limits', self::bodyOf($http->lastCall()));
        $identity->agentMandates->create($request + ['limits' => ['maxCount' => 20]]);
        $this->assertSame(['maxCount' => 20], self::bodyOf($http->lastCall())['limits']);

        $noActions = $request;
        unset($noActions['actions']);
        self::refuses(fn () => $identity->agentMandates->create($noActions), 'required unless actions lists only catalog actions');
        self::refuses(fn () => $identity->agentMandates->create(array_merge($request, ['actions' => [['code' => 'custom:report_export']]])), 'required unless');
        self::refuses(fn () => $identity->agentMandates->create($request + ['confirmationAbove' => '0']), 'confirmationAbove needs the money limits');
        self::refuses(
            fn () => $identity->agentMandates->create($request + ['velocity' => [['windowSeconds' => 3600, 'maxAmount' => '100']]]),
            'velocity[0].maxAmount needs the money limits'
        );
        $this->assertSame(2, $http->callCount());
    }

    public function testVerifyIncludeAndIssuerHistory(): void
    {
        [$identity, $http] = $this->make();
        $http->pushJson(200, ['success' => true, 'data' => ['verificationId' => 'agv_test']]);
        $http->pushJson(200, ['success' => true, 'data' => ['issuerId' => 'agent.example.com']]);
        $http->pushJson(404, ['success' => false, 'code' => 'identity.agent_history.issuer_not_found', 'message' => 'Agent issuer not found.']);
        $base = ['agentProof' => self::PROOF, 'surface' => 'mcp', 'idempotencyKey' => 'verify-test-0001'];
        $identity->agents->verify($base + ['include' => ['trust', 'agentHistory']]);
        $this->assertSame(['trust', 'agentHistory'], self::bodyOf($http->lastCall())['include']);
        self::refuses(fn () => $identity->agents->verify($base + ['include' => ['score']]), 'include[0] must be one of trust, agentHistory');
        self::refuses(fn () => $identity->agents->verify($base + ['include' => ['trust', 'trust']]), 'include[1] is listed twice');

        $identity->agents->getIssuerHistory('agent.example.com', ['keyId' => 'k1']);
        $this->assertSame(self::BASE . '/api/v1/identity/agents/issuers/agent.example.com/history?keyId=k1', $http->lastCall()['url']);
        try {
            $identity->agents->getIssuerHistory('agent.example.com');
            $this->fail('Expected an ApiException.');
        } catch (ApiException $error) {
            $this->assertSame(404, $error->getStatusCode());
            $this->assertSame(IdentityAgentErrorCode::HISTORY_ISSUER_NOT_FOUND, $error->getErrorCode());
        }
        self::refuses(fn () => $identity->agents->getIssuerHistory('bad issuer'), 'issuerId has an invalid format');
    }

    public function testEndpointDomains(): void
    {
        [$identity, $http] = $this->make();
        $domain = ['id' => self::DOMAIN_ID, 'domain' => 'mcp.shop.example', 'createdBy' => 'api-key:kid_1', 'createdAt' => '2026-12-08T10:00:00.000Z'];
        $http->pushJson(200, ['success' => true, 'data' => ['items' => [$domain], 'maxItems' => 50]]);
        $http->pushJson(200, ['success' => true, 'data' => ['added' => true, 'domain' => $domain]]);
        $http->pushJson(200, ['success' => true, 'data' => ['removed' => true, 'domain' => $domain]]);
        $this->assertSame(50, $identity->agents->listEndpointDomains()['maxItems']);
        $identity->agents->addEndpointDomain(['domain' => 'API.Shop.Example:8443']);
        $this->assertSame(['domain' => 'API.Shop.Example:8443'], self::bodyOf($http->lastCall()));
        $identity->agents->removeEndpointDomain(self::DOMAIN_ID);
        $this->assertSame('DELETE', $http->lastCall()['method']);
        $this->assertSame(self::BASE . '/api/v1/identity/agents/endpoint-domains/' . self::DOMAIN_ID, $http->lastCall()['url']);

        $cases = [
            'https://mcp.shop.example' => 'must not have a scheme',
            'mcp.shop.example/path' => 'must not have a path',
            '*.shop.example' => 'must not be a wildcard',
            'user@mcp.shop.example' => 'must not contain user info',
            'mcp shop.example' => 'must not contain whitespace',
            '192.0.2.10' => 'not an IP address',
            '[2001:db8::1]:443' => 'not an IP address',
            'localhost' => 'invalid host name',
            'mcp.shop.123' => 'invalid host name',
            '-mcp.shop.example' => 'invalid host name',
            'mcp.shop.example:0' => 'invalid port',
            'mcp.shop.example:08443' => 'invalid port',
            'mcp.shop.example:65536' => 'invalid port',
            '' => 'domain is required',
        ];
        foreach ($cases as $value => $fragment) {
            self::refuses(fn () => $identity->agents->addEndpointDomain(['domain' => (string) $value]), $fragment);
        }
        self::refuses(fn () => $identity->agents->removeEndpointDomain('d-1'), 'domainId must be a UUID');
        $this->assertSame(3, $http->callCount());
    }

    public function testPublisherDirectory(): void
    {
        [$identity, $http] = $this->make();
        $http->pushJson(200, ['success' => true, 'data' => ['items' => []]]);
        $http->pushJson(200, ['success' => true, 'data' => ['changed' => true, 'entry' => ['directoryId' => 'example-agent']]]);
        $http->pushJson(200, ['success' => true, 'data' => ['changed' => true, 'directoryId' => 'example-agent']]);
        $http->pushJson(409, ['success' => false, 'code' => 'identity.agent_publisher_directory.entry_suspended', 'message' => 'Suspended.']);
        $identity->agents->listPublisherDirectory();
        $this->assertSame(self::BASE . '/api/v1/identity/agents/publisher-directory', $http->lastCall()['url']);
        $identity->agents->enablePublisherDirectoryEntry('example-agent');
        $this->assertSame('POST', $http->lastCall()['method']);
        $this->assertSame(self::BASE . '/api/v1/identity/agents/publisher-directory/example-agent/enable', $http->lastCall()['url']);
        $identity->agents->disablePublisherDirectoryEntry('example-agent');
        $this->assertSame('DELETE', $http->lastCall()['method']);
        try {
            $identity->agents->enablePublisherDirectoryEntry('example-agent');
            $this->fail('Expected an ApiException.');
        } catch (ApiException $error) {
            $this->assertSame(409, $error->getStatusCode());
            $this->assertSame(IdentityAgentErrorCode::PUBLISHER_DIRECTORY_ENTRY_SUSPENDED, $error->getErrorCode());
        }
        self::refuses(fn () => $identity->agents->enablePublisherDirectoryEntry('Example Agent'), 'directoryId has an invalid format');
    }
}
