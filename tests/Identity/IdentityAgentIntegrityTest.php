<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Tests\Identity;

/*
 * Integrity requirement (P16) and transaction binding, confirmation statement and receipt (P17).
 * Contract source: api-gateway `create-agent-mandate.dto.ts`, `agent-mandate-reservation.dto.ts`,
 * `identity-agent.controller.ts`; identity-service `agent-confirmation.policy.ts`,
 * `agent-mandate.interface.ts`, `agent-policy.interface.ts`. Same scenarios as the Node SDK
 * `test/identity-agent-integrity.test.js`. Shared vectors:
 * contracts/vectors/identity-confirmation-challenge.json at the repository root (skipped when the
 * package checkout has no contracts/ folder). Every id, key, digest and reference here is made up.
 */

use Lunixi\Sdk\ApiClient;
use Lunixi\Sdk\Auth\Ed25519Signer;
use Lunixi\Sdk\Auth\InMemoryTokenStore;
use Lunixi\Sdk\Auth\TokenManager;
use Lunixi\Sdk\Configuration;
use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Identity\ArgumentsDigest;
use Lunixi\Sdk\Identity\ConfirmationChallenge;
use Lunixi\Sdk\Identity\IdentityAgentErrorCode;
use Lunixi\Sdk\Identity\IdentityAgentValues;
use Lunixi\Sdk\Identity\IdentityClient;
use Lunixi\Sdk\Tests\Support\FakeHttpClient;
use PHPUnit\Framework\TestCase;

final class IdentityAgentIntegrityTest extends TestCase
{
    private const BASE = 'https://gw.example.com';
    private const MANDATE_ID = '3b2e8f4a-1c5d-4e7f-9a0b-c1d2e3f4a5b6';
    private const RESERVATION_ID = '7c9e6679-7425-40de-944b-e07fc1f90ae7';
    private const CHALLENGE_ID = '9a8b7c6d-5e4f-4a3b-8c2d-1e0f9a8b7c6d';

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
            'subject' => ['type' => 'account', 'id' => 'customer-001'],
            'agent' => ['issuerId' => 'agent.example.com'],
            'limits' => ['perTransactionMax' => '50000', 'totalMax' => '200000', 'currency' => 'TRY'],
            'validUntil' => '2027-01-08T00:00:00Z',
        ], $extra);
    }

    public function testValueListsAppendTheNewMembersInServerOrder(): void
    {
        // Agent controls (emergency stop, issuer state, delegation) appended after these.
        $this->assertSame(['body_not_bound'], array_slice(IdentityAgentValues::IDENTITY_AGENT_MANDATE_REASON_CODES, -5, 1));
        $this->assertSame(
            ['confirmed', 'currency_mismatch', 'action_mismatch', 'recipient_mismatch', 'agent_key_mismatch'],
            array_slice(IdentityAgentValues::IDENTITY_AGENT_RESERVATION_OUTCOMES, -8, 5)
        );
        $this->assertSame(['body_not_bound'], array_slice(IdentityAgentValues::IDENTITY_AGENT_RECOMMENDATION_REASON_CODES, -2, 1));
        $this->assertSame(
            ['amount', 'argumentsDigest', 'idempotencyKey', 'confirmation', 'currency', 'action', 'recipientRef', 'agentKeyId'],
            IdentityAgentValues::IDENTITY_AGENT_RESERVATION_COMMIT_FIELDS
        );
        $this->assertSame(['requireBodyBound'], IdentityAgentValues::IDENTITY_AGENT_MANDATE_INTEGRITY_FIELDS);
        $this->assertContains('requireBodyBound', IdentityAgentValues::IDENTITY_AGENT_MANDATE_ACTION_FIELDS);
        $this->assertContains('integrity', IdentityAgentValues::IDENTITY_AGENT_MANDATE_CREATE_FIELDS);
        $this->assertSame(['recipientDisplay'], IdentityAgentValues::IDENTITY_AGENT_RESERVATION_CHALLENGE_FIELDS);
        $this->assertSame(['action', 'amount', 'currency', 'recipient', 'agentPublisher'], IdentityAgentValues::IDENTITY_AGENT_CONFIRMATION_STATEMENT_FIELDS);
        $this->assertCount(12, IdentityAgentValues::IDENTITY_AGENT_CONFIRMATION_CONTEXT_FIELDS);
        $this->assertSame('identity.agent_mandate.receipt_not_found', IdentityAgentErrorCode::RECEIPT_NOT_FOUND);
    }

    public function testCreateSendsIntegrityAndActionRequireBodyBound(): void
    {
        [$identity, $http] = $this->make();
        $http->pushJson(200, ['success' => true, 'data' => ['id' => self::MANDATE_ID, 'integrity' => ['requireBodyBound' => true]]]);
        $mandate = $identity->agentMandates->create(self::mandate([
            'integrity' => ['requireBodyBound' => true],
            'actions' => [['code' => 'transfer.fast', 'requireBodyBound' => false], ['code' => 'account.balance_read']],
        ]));
        $this->assertSame(['requireBodyBound' => true], $mandate['integrity']);
        $body = self::bodyOf($http->lastCall());
        $this->assertSame(['requireBodyBound' => true], $body['integrity']);
        $this->assertSame([['code' => 'transfer.fast', 'requireBodyBound' => false], ['code' => 'account.balance_read']], $body['actions']);

        $http->pushJson(200, ['success' => true, 'data' => ['id' => self::MANDATE_ID]]);
        $identity->agentMandates->create(self::mandate());
        $this->assertArrayNotHasKey('integrity', self::bodyOf($http->lastCall()));
    }

    public function testMalformedIntegrityIsRefusedBeforeSending(): void
    {
        [$identity, $http] = $this->make();
        self::refuses(fn () => $identity->agentMandates->create(self::mandate(['integrity' => []])), 'integrity.requireBodyBound must be a boolean');
        self::refuses(fn () => $identity->agentMandates->create(self::mandate(['integrity' => ['requireBodyBound' => 'yes']])), 'must be a boolean');
        self::refuses(fn () => $identity->agentMandates->create(self::mandate(['integrity' => ['requireBodyBound' => true, 'strict' => true]])), 'integrity does not accept strict');
        self::refuses(fn () => $identity->agentMandates->create(self::mandate(['integrity' => true])), 'integrity must be an object');
        self::refuses(
            fn () => $identity->agentMandates->create(self::mandate(['actions' => [['code' => 'transfer.fast', 'requireBodyBound' => 1]]])),
            'actions[0].requireBodyBound must be a boolean'
        );
        $this->assertSame(0, $http->callCount());
    }

    public function testCommitSendsTheBindingFieldsOnlyWhenGiven(): void
    {
        [$identity, $http] = $this->make();
        $step = ['reservationId' => self::RESERVATION_ID, 'outcome' => 'agent_key_mismatch', 'applied' => false, 'reservationStatus' => 'reserved'];
        $http->pushJson(200, ['success' => true, 'data' => $step]);
        $this->assertSame($step, $identity->agents->commitReservation(self::RESERVATION_ID, [
            'idempotencyKey' => 'commit-test-0201', 'amount' => '12500',
            'currency' => 'TRY', 'action' => 'transfer.fast', 'recipientRef' => 'beneficiary-42', 'agentKeyId' => 'agent-key-2026-01',
        ]));
        $this->assertSame([
            'amount' => '12500', 'idempotencyKey' => 'commit-test-0201',
            'currency' => 'TRY', 'action' => 'transfer.fast', 'recipientRef' => 'beneficiary-42', 'agentKeyId' => 'agent-key-2026-01',
        ], self::bodyOf($http->lastCall()));

        $http->pushJson(200, ['success' => true, 'data' => $step]);
        $identity->agents->commitReservation(self::RESERVATION_ID, ['idempotencyKey' => 'commit-test-0202']);
        $this->assertSame(['idempotencyKey' => 'commit-test-0202'], self::bodyOf($http->lastCall()));

        $base = ['idempotencyKey' => 'commit-test-0203'];
        self::refuses(fn () => $identity->agents->commitReservation(self::RESERVATION_ID, $base + ['currency' => 'try']), 'currency has an invalid format');
        self::refuses(fn () => $identity->agents->commitReservation(self::RESERVATION_ID, $base + ['action' => 'Transfer']), 'action has an invalid format');
        self::refuses(fn () => $identity->agents->commitReservation(self::RESERVATION_ID, $base + ['recipientRef' => ' TR001 ']), 'recipientRef', 'TR001');
        self::refuses(fn () => $identity->agents->commitReservation(self::RESERVATION_ID, $base + ['agentKeyId' => 'key with space']), 'agentKeyId has an invalid format');
        $this->assertSame(2, $http->callCount());
    }

    public function testChallengeRecipientDisplayAndStatement(): void
    {
        [$identity, $http] = $this->make();
        $answer = ['challengeId' => self::CHALLENGE_ID, 'statement' => ['action' => 'transfer.fast', 'amount' => '12500', 'currency' => 'TRY', 'recipient' => 'TR** **** **26', 'agentPublisher' => 'agent.example.com']];
        $http->pushJson(200, ['success' => true, 'data' => $answer]);
        $identity->agents->createReservationConfirmationChallenge(self::RESERVATION_ID);
        $this->assertNull(self::bodyOf($http->lastCall()));
        $http->pushJson(200, ['success' => true, 'data' => $answer]);
        $got = $identity->agents->createReservationConfirmationChallenge(self::RESERVATION_ID, ['recipientDisplay' => 'TR** **** **26']);
        $this->assertSame(['recipientDisplay' => 'TR** **** **26'], self::bodyOf($http->lastCall()));
        $this->assertSame($answer['statement'], $got['statement']);

        $challenge = fn ($value) => fn () => $identity->agents->createReservationConfirmationChallenge(self::RESERVATION_ID, ['recipientDisplay' => $value]);
        self::refuses($challenge('TR12 3456 7890 1234 5678 9012 34'), 'must be masked: at most 6 digits', 'TR12 3456');
        self::refuses($challenge('٠١٢٣٤٥٦'), 'must be masked');
        self::refuses($challenge('   '), '1 to 128 characters');
        self::refuses($challenge(str_repeat('x', 129)), '1 to 128 characters');
        self::refuses($challenge("A*** Y\x07***"), 'invalid format');
        self::refuses($challenge(42), 'must be a string');
        self::refuses(fn () => $identity->agents->createReservationConfirmationChallenge(self::RESERVATION_ID, ['recipient' => 'x']), 'does not accept recipient');
        $this->assertSame(2, $http->callCount());
    }

    public function testGetReservationReceipt(): void
    {
        [$identity, $http] = $this->make();
        $receipt = [
            'reservationId' => self::RESERVATION_ID, 'mandateId' => self::MANDATE_ID, 'receipt' => null, 'receiptDigest' => str_repeat('b', 64),
            'signingAlg' => 'ES256', 'verifiable' => false, 'createdAt' => '2026-12-11T10:01:00.000Z', 'subjectErasedAt' => '2026-12-12T00:00:00.000Z',
        ];
        $http->pushJson(200, ['success' => true, 'data' => $receipt]);
        $this->assertSame($receipt, $identity->agents->getReservationReceipt(self::RESERVATION_ID));
        $call = $http->lastCall();
        $this->assertSame(['GET', self::BASE . '/api/v1/identity/agents/reservations/' . self::RESERVATION_ID . '/receipt'], [$call['method'], $call['url']]);

        $http->pushJson(404, ['success' => false, 'code' => 'identity.agent_mandate.receipt_not_found', 'message' => 'Receipt not found.', 'meta' => ['statusCode' => 404]]);
        try {
            $identity->agents->getReservationReceipt(self::RESERVATION_ID);
            $this->fail('Expected an ApiException.');
        } catch (ApiException $error) {
            $this->assertSame(404, $error->getStatusCode());
            $this->assertSame(IdentityAgentErrorCode::RECEIPT_NOT_FOUND, $error->getErrorCode());
        }
        self::refuses(fn () => $identity->agents->getReservationReceipt('res-1'), 'reservationId must be a UUID');
    }

    public function testConfirmationChallengeSharedVectors(): void
    {
        $file = dirname(__DIR__, 3) . '/contracts/vectors/identity-confirmation-challenge.json';
        if (!is_file($file)) {
            $this->markTestSkipped('contracts/ is not in this checkout.');
        }
        $suite = json_decode((string) file_get_contents($file), true);
        $this->assertGreaterThanOrEqual(3, count($suite['vectors']));
        $this->assertGreaterThanOrEqual(3, count($suite['rejected']));
        foreach ($suite['vectors'] as $vector) {
            $this->assertSame($vector['canonical'], ArgumentsDigest::canonicalJson($vector['context']), $vector['name']);
            $this->assertSame($vector['contextDigest'], ConfirmationChallenge::contextDigest($vector['context']), $vector['name']);
            $this->assertSame($vector['challenge'], ConfirmationChallenge::derive($vector['serverNonce'], $vector['contextDigest']), $vector['name']);
            $this->assertTrue(ConfirmationChallenge::verify($vector), $vector['name']);
            $withoutDigest = $vector;
            unset($withoutDigest['contextDigest']);
            $this->assertTrue(ConfirmationChallenge::verify($withoutDigest), $vector['name']);
        }
        foreach ($suite['rejected'] as $rejected) {
            $this->assertFalse(ConfirmationChallenge::verify($rejected), $rejected['name']);
        }
    }

    public function testVerifyAnswersFalseForAChallengeThatIsNotDerived(): void
    {
        $this->assertFalse(ConfirmationChallenge::verify(['challengeId' => self::CHALLENGE_ID, 'challenge' => 'Y2hhbGxlbmdl', 'purpose' => 'mandate_create']));
        $this->assertFalse(ConfirmationChallenge::verify(['serverNonce' => '!', 'context' => [], 'challenge' => 'x']));
        self::refuses(fn () => ConfirmationChallenge::derive('short', str_repeat('a', 64)), 'serverNonce must be the base64url of 32 bytes');
        self::refuses(fn () => ConfirmationChallenge::derive(str_repeat('A', 43), str_repeat('A', 64)), 'contextDigest must be 64 lowercase hex');
    }
}
