<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Tests\Identity;

/*
 * Contract source: api-gateway `identity-agent-confirmation-key.controller.ts`,
 * `identity-agent.controller.ts`, `identity-agent-mandate.controller.ts` and the DTOs
 * `agent-confirmation.dto.ts`, `agent-confirmation-assertion.dto.ts`,
 * `agent-mandate-reservation.dto.ts`, `create-agent-mandate.dto.ts`, `verify-agent.dto.ts`,
 * `query-agent-verification.dto.ts`; identity-service `agent-confirmation.interface.ts`,
 * `agent-policy.interface.ts`, `utils/content-digest.ts`. Same scenarios as the Node SDK
 * `test/identity-agent-confirmation.test.js`. Every key, id, header and reference here is
 * made up; key material is random bytes generated here.
 */

use Lunixi\Sdk\ApiClient;
use Lunixi\Sdk\Auth\Ed25519Signer;
use Lunixi\Sdk\Auth\InMemoryTokenStore;
use Lunixi\Sdk\Auth\TokenManager;
use Lunixi\Sdk\Configuration;
use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Identity\ContentDigest;
use Lunixi\Sdk\Identity\IdentityAgentConfirmationKeysClient;
use Lunixi\Sdk\Identity\IdentityAgentErrorCode;
use Lunixi\Sdk\Identity\IdentityAgentMandatePage;
use Lunixi\Sdk\Identity\IdentityAgentValues;
use Lunixi\Sdk\Identity\IdentityClient;
use Lunixi\Sdk\Tests\Support\FakeHttpClient;
use PHPUnit\Framework\TestCase;

final class IdentityAgentConfirmationTest extends TestCase
{
    private const BASE = 'https://gw.example.com';
    private const MANDATE_ID = '3b2e8f4a-1c5d-4e7f-9a0b-c1d2e3f4a5b6';
    private const RESERVATION_ID = '7c9e6679-7425-40de-944b-e07fc1f90ae7';
    private const KEY_ID = '5f0c2d1e-8a7b-4c3d-9e2f-1a0b9c8d7e6f';
    private const CHALLENGE_ID = '9a8b7c6d-5e4f-4a3b-8c2d-1e0f9a8b7c6d';
    private const VERIFICATION_ID = 'agv_0123456789abcdef0123456789abcdef';
    private const SUBJECT = ['type' => 'account', 'id' => 'customer-001'];
    private const HELLO_DIGEST = 'sha-256=:k6I5cakU5erL8KjSUVTNownDwccvu5kU1Hxg88toFYg=:';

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

    private static function b64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /** @return array<string,string> */
    private static function assertion(array $extra = []): array
    {
        return array_merge([
            'type' => 'webauthn',
            'challengeId' => self::CHALLENGE_ID,
            'credentialId' => self::b64url(random_bytes(32)),
            'clientDataJSON' => self::b64url((string) json_encode(['type' => 'webauthn.get', 'challenge' => 'test', 'origin' => 'https://shop.example.com'])),
            'authenticatorData' => self::b64url(random_bytes(37)),
            'signature' => self::b64url(random_bytes(70)),
        ], $extra);
    }

    /** @return array<string,string> A made-up P-256 public JWK (random coordinates; the SDK checks shape only). */
    private static function jwk(): array
    {
        return ['kty' => 'EC', 'crv' => 'P-256', 'x' => self::b64url(random_bytes(32)), 'y' => self::b64url(random_bytes(32))];
    }

    /** @return array<string,mixed> */
    private static function mandateRequest(array $extra = []): array
    {
        return array_merge([
            'subject' => self::SUBJECT,
            'agent' => ['issuerId' => 'agent.example'],
            'limits' => ['perTransactionMax' => '50000', 'totalMax' => '200000', 'currency' => 'TRY'],
            'validUntil' => '2027-01-08T00:00:00Z',
            'confirmationAbove' => '0',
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

    /** @param callable():mixed $call */
    private function assertApiError(callable $call, int $status, string $code): void
    {
        try {
            $call();
            $this->fail('Expected an ApiException ' . $code . '.');
        } catch (ApiException $error) {
            $this->assertSame($status, $error->getStatusCode());
            $this->assertSame($code, $error->getErrorCode());
        }
    }

    public function testValueListsFollowTheServerLists(): void
    {
        $this->assertSame(['allow', 'deny', 'require_confirmation'], IdentityAgentValues::IDENTITY_AGENT_RECOMMENDATION_DECISIONS);
        $this->assertSame(['strict', 'balanced', 'observe'], IdentityAgentValues::IDENTITY_AGENT_POLICY_PRESETS);
        $this->assertSame(
            [
                'agent_proof_failed', 'agent_proof_missing', 'mandate_not_provided', 'mandate_refused', 'confirmation_required',
                'session_not_active', 'session_binding_mismatch', 'body_not_bound', 'agent_operations_suspended',
            ],
            IdentityAgentValues::IDENTITY_AGENT_RECOMMENDATION_REASON_CODES
        );
        $this->assertCount(17, IdentityAgentValues::IDENTITY_AGENT_CONFIRMATION_REASON_CODES);
        $this->assertSame('sign_count_regressed', IdentityAgentValues::IDENTITY_AGENT_CONFIRMATION_REASON_CODES[16]);
        $this->assertSame(['ES256', 'RS256', 'EdDSA'], IdentityAgentValues::IDENTITY_AGENT_CONFIRMATION_ALGORITHMS);
        $this->assertSame(['active', 'revoked'], IdentityAgentValues::IDENTITY_AGENT_CONFIRMATION_KEY_STATUSES);
        $this->assertSame(['sha-256', 'sha-512'], IdentityAgentValues::IDENTITY_AGENT_CONTENT_DIGEST_ALGORITHMS);
        $this->assertCount(7, IdentityAgentValues::IDENTITY_AGENT_CONTENT_DIGEST_REASON_CODES);
        $this->assertSame(['confirmation_required', 'confirmation_invalid', 'confirmed'], array_slice(IdentityAgentValues::IDENTITY_AGENT_RESERVATION_OUTCOMES, -10, 3));
        $this->assertSame(['confirmation', 'idempotencyKey'], IdentityAgentValues::IDENTITY_AGENT_RESERVATION_CONFIRM_FIELDS);
        $this->assertSame(['confirmation_required'], array_slice(IdentityAgentValues::IDENTITY_AGENT_MANDATE_REASON_CODES, -6, 1));
        $this->assertContains('confirmation', IdentityAgentValues::IDENTITY_AGENT_RESERVATION_COMMIT_FIELDS);
        $this->assertContains('confirmation', IdentityAgentValues::IDENTITY_AGENT_MANDATE_CREATE_FIELDS);
        $this->assertSame('identity.agent_mandate.confirmation_invalid', IdentityAgentErrorCode::MANDATE_CONFIRMATION_INVALID);
        $this->assertSame('identity.agent_verification.not_found', IdentityAgentErrorCode::VERIFICATION_NOT_FOUND);
    }

    public function testContentDigestFixedVectorsAndRefusals(): void
    {
        $this->assertSame('sha-256=:47DEQpj8HBSa+/TImW+5JCeuQeRkm5NMpJWZG3hSuFU=:', ContentDigest::of(''));
        $this->assertSame(self::HELLO_DIGEST, ContentDigest::of('{"hello":"world"}'));
        $this->assertMatchesRegularExpression('~^sha-512=:[A-Za-z0-9+/]{86}==:$~', ContentDigest::of('{"hello":"world"}', 'sha-512'));
        foreach ([null, 42, ['a'], new \stdClass()] as $bad) {
            self::refuses(fn () => ContentDigest::of($bad), 'contentDigest takes the request body');
        }
        self::refuses(fn () => ContentDigest::of('', 'md5'), 'algorithm must be one of sha-256, sha-512');
    }

    public function testVerifyForwardsContentDigestAndBodyDigest(): void
    {
        [$identity, $http] = $this->make();
        $answer = ['verificationId' => self::VERIFICATION_ID, 'bodyBound' => true, 'bodyDigestAlgorithm' => 'sha-256',
            'recommendation' => ['decision' => 'allow', 'reasonCodes' => [], 'policy' => 'strict', 'policyVersion' => 2]];
        $http->pushJson(200, ['success' => true, 'data' => $answer]);
        $result = $identity->agents->verify([
            'agentProof' => ['httpSignature' => [
                'signature' => 'sig1=:dGVzdA==:', 'method' => 'POST', 'authority' => 'shop.example.com', 'path' => '/mcp',
                'contentDigest' => self::HELLO_DIGEST, 'bodyDigest' => ContentDigest::of('{"hello":"world"}'),
            ]],
            'surface' => 'mcp',
            'idempotencyKey' => 'verify-test-0101',
        ]);
        $this->assertSame($answer, $result);
        $sent = self::bodyOf($http->lastCall())['agentProof']['httpSignature'];
        $this->assertSame(self::HELLO_DIGEST, $sent['contentDigest']);
        $this->assertSame(self::HELLO_DIGEST, $sent['bodyDigest']);

        $calls = $http->callCount();
        $send = fn (array $extra) => $identity->agents->verify([
            'agentProof' => ['httpSignature' => array_merge(['method' => 'POST', 'authority' => 'shop.example.com', 'path' => '/mcp'], $extra)],
            'surface' => 'api',
            'idempotencyKey' => 'verify-test-0102',
        ]);
        foreach (['md5=:AAAA:', 'sha-256=:AAAA', 'sha-256=:AA AA:', 'sha-512=:' . str_repeat('A', 200) . ':', 'sha-256=:AAAA:, sha-512=:BBBB:'] as $bad) {
            try {
                $send(['bodyDigest' => $bad]);
                $this->fail('bodyDigest must be refused.');
            } catch (ConfigurationException $error) {
                $this->assertStringContainsString('agentProof.httpSignature.bodyDigest', $error->getMessage());
                $this->assertStringNotContainsString($bad, $error->getMessage());
            }
        }
        self::refuses(fn () => $send(['contentDigest' => str_repeat('x', 8193)]), 'agentProof.httpSignature.contentDigest is longer than 8192');
        $this->assertSame($calls, $http->callCount());
    }

    public function testConfirmationKeysRegisterListAndRevoke(): void
    {
        [$identity, $http] = $this->make();
        $this->assertInstanceOf(IdentityAgentConfirmationKeysClient::class, $identity->agentConfirmationKeys);
        $key = ['id' => self::KEY_ID, 'status' => 'active', 'subject' => ['type' => 'account', 'hash' => 'h1'], 'algorithm' => 'ES256'];
        $jwk = self::jwk();
        $credentialId = self::b64url(random_bytes(32));

        $http->pushJson(200, ['success' => true, 'data' => $key]);
        $this->assertSame($key, $identity->agentConfirmationKeys->register([
            'subject' => self::SUBJECT, 'credentialId' => $credentialId, 'publicKey' => $jwk + ['use' => 'sig'], 'algorithm' => 'ES256', 'rpId' => 'shop.example.com',
        ]));
        $call = $http->lastCall();
        $this->assertSame(['POST', self::BASE . '/api/v1/identity/agent-confirmation-keys'], [$call['method'], $call['url']]);
        $this->assertSame([
            'subject' => self::SUBJECT, 'credentialId' => $credentialId, 'publicKey' => $jwk + ['use' => 'sig'], 'algorithm' => 'ES256', 'rpId' => 'shop.example.com',
        ], self::bodyOf($call));

        $http->pushJson(200, ['success' => true, 'data' => [$key], 'pageInfo' => ['hasMore' => true, 'nextCursor' => 'c1', 'totalCount' => null]]);
        $page = $identity->agentConfirmationKeys->list(['subject' => self::SUBJECT, 'status' => 'active', 'limit' => 10]);
        $this->assertInstanceOf(IdentityAgentMandatePage::class, $page);
        $this->assertSame([$key], $page->items());
        $this->assertSame('c1', $page->nextCursor());
        $call = $http->lastCall();
        $this->assertSame(['POST', self::BASE . '/api/v1/identity/agent-confirmation-keys/query'], [$call['method'], $call['url']]);
        $this->assertSame(['subject' => self::SUBJECT, 'status' => 'active', 'limit' => 10], self::bodyOf($call));
        $this->assertStringNotContainsString('customer-001', $call['url']);

        $http->pushJson(200, ['success' => true, 'data' => array_merge($key, ['status' => 'revoked'])]);
        $this->assertSame('revoked', $identity->agentConfirmationKeys->revoke(self::KEY_ID)['status']);
        $call = $http->lastCall();
        $this->assertSame(['POST', self::BASE . '/api/v1/identity/agent-confirmation-keys/' . self::KEY_ID . '/revoke'], [$call['method'], $call['url']]);
        $this->assertNull(self::bodyOf($call));
    }

    public function testConfirmationKeysRefuseBadKeysBeforeSending(): void
    {
        [$identity, $http] = $this->make();
        $keys = $identity->agentConfirmationKeys;
        $jwk = self::jwk();
        $good = ['subject' => self::SUBJECT, 'credentialId' => self::b64url(random_bytes(16)), 'publicKey' => $jwk, 'algorithm' => 'ES256', 'rpId' => 'shop.example.com'];
        $register = fn (array $changes) => $keys->register(array_merge($good, $changes));

        self::refuses(fn () => $register(['publicKey' => $jwk + ['d' => self::b64url(random_bytes(32))]]), 'publicKey does not accept d');
        self::refuses(fn () => $register(['algorithm' => 'RS256']), 'publicKey does not match algorithm RS256');
        self::refuses(fn () => $register(['algorithm' => 'PS256']), 'algorithm must be one of ES256, RS256, EdDSA');
        self::refuses(fn () => $register(['publicKey' => ['kty' => 'EC', 'crv' => 'P-256', 'x' => $jwk['x']]]), 'publicKey.y is required for ES256');
        self::refuses(fn () => $register(['publicKey' => array_merge($jwk, ['x' => 'not base64url!'])]), 'publicKey.x has an invalid format');
        self::refuses(fn () => $register(['publicKey' => $jwk + ['use' => 'enc']]), 'publicKey.use must be one of sig');
        self::refuses(fn () => $register(['credentialId' => str_repeat('a', 1365)]), 'credentialId is longer than 1364');
        self::refuses(fn () => $register(['credentialId' => 'with+plus']), 'credentialId has an invalid format');
        self::refuses(fn () => $register(['rpId' => str_repeat('a', 254)]), 'rpId is longer than 253');
        self::refuses(fn () => $register(['rpId' => null]), 'rpId is required');
        self::refuses(fn () => $register(['subject' => ['type' => 'email', 'id' => 'x']]), 'subject.type must be account');
        self::refuses(fn () => $register(['attestation' => 'x']), 'does not accept attestation');
        self::refuses(fn () => $keys->list(['subject' => self::SUBJECT, 'status' => 'expired']), 'status must be one of active, revoked');
        self::refuses(fn () => $keys->list(['subject' => self::SUBJECT, 'limit' => 101]), 'limit must be an integer from 1 to 100');
        self::refuses(fn () => $keys->list(['status' => 'active']), 'subject must be an object');
        self::refuses(fn () => $keys->revoke('key-1'), 'keyId must be a UUID');
        $this->assertSame(0, $http->callCount());
    }

    public function testAConfirmationKeyThatIsNotFoundThrowsApiException(): void
    {
        [$identity, $http] = $this->make();
        $notFound = ['success' => false, 'code' => 'identity.agent_confirmation_key.not_found', 'message' => 'Confirmation key not found.', 'meta' => ['statusCode' => 404]];
        foreach ([404, 200] as $status) {
            $http->pushJson($status, $notFound);
            $this->assertApiError(fn () => $identity->agentConfirmationKeys->revoke(self::KEY_ID), 404, IdentityAgentErrorCode::CONFIRMATION_KEY_NOT_FOUND);
        }
        $http->pushJson(200, $notFound);
        $this->assertApiError(fn () => $identity->agentConfirmationKeys->list(['subject' => self::SUBJECT]), 404, IdentityAgentErrorCode::CONFIRMATION_KEY_NOT_FOUND);
    }

    public function testMandateChallengeIsBoundToTheCreateBodyWithoutConfirmation(): void
    {
        [$identity, $http] = $this->make();
        $challenge = ['challengeId' => self::CHALLENGE_ID, 'challenge' => self::b64url(random_bytes(32)), 'purpose' => 'mandate_create', 'expiresAt' => '2026-12-08T10:05:00.000Z'];
        $confirmation = self::assertion();

        $http->pushJson(200, ['success' => true, 'data' => $challenge]);
        $this->assertSame($challenge, $identity->agentMandates->createConfirmationChallenge(self::mandateRequest(['confirmation' => $confirmation])));
        $call = $http->lastCall();
        $this->assertSame(['POST', self::BASE . '/api/v1/identity/agent-mandates/confirmation-challenges'], [$call['method'], $call['url']]);
        $challengeBody = self::bodyOf($call);
        $this->assertArrayNotHasKey('confirmation', $challengeBody);

        $http->pushJson(200, ['success' => true, 'data' => ['id' => self::MANDATE_ID, 'userConfirmation' => ['method' => 'passkey', 'confirmed' => true]]]);
        $identity->agentMandates->create(self::mandateRequest(['confirmation' => $confirmation]));
        $createBody = self::bodyOf($http->lastCall());
        $this->assertSame($confirmation, $createBody['confirmation']);
        unset($createBody['confirmation']);
        $this->assertSame($challengeBody, $createBody, 'the challenge is bound to the same body');
    }

    public function testReservationChallengeAndCommitWithConfirmation(): void
    {
        [$identity, $http] = $this->make();
        $challenge = ['challengeId' => self::CHALLENGE_ID, 'challenge' => 'Y2hhbGxlbmdl', 'purpose' => 'reservation_commit', 'expiresAt' => '2026-12-08T10:05:00.000Z'];
        $http->pushJson(200, ['success' => true, 'data' => $challenge]);
        $this->assertSame($challenge, $identity->agents->createReservationConfirmationChallenge(self::RESERVATION_ID));
        $call = $http->lastCall();
        $this->assertSame(['POST', self::BASE . '/api/v1/identity/agents/reservations/' . self::RESERVATION_ID . '/confirmation-challenge'], [$call['method'], $call['url']]);
        $this->assertNull(self::bodyOf($call));

        $confirmation = self::assertion();
        $step = ['reservationId' => self::RESERVATION_ID, 'outcome' => 'committed', 'applied' => true, 'userConfirmed' => true, 'confirmationRequired' => true];
        $http->pushJson(200, ['success' => true, 'data' => $step]);
        $this->assertSame($step, $identity->agents->commitReservation(self::RESERVATION_ID, [
            'idempotencyKey' => 'commit-test-0101', 'amount' => '12500', 'confirmation' => $confirmation,
        ]));
        $this->assertSame($confirmation, self::bodyOf($http->lastCall())['confirmation']);

        $invalid = ['reservationId' => self::RESERVATION_ID, 'outcome' => 'confirmation_invalid', 'applied' => false, 'confirmationReason' => 'signature_invalid'];
        $http->pushJson(200, ['success' => true, 'data' => $invalid]);
        $answer = $identity->agents->commitReservation(self::RESERVATION_ID, ['idempotencyKey' => 'commit-test-0102', 'confirmation' => self::assertion()]);
        $this->assertSame('confirmation_invalid', $answer['outcome']);
        $this->assertSame('signature_invalid', $answer['confirmationReason']);

        self::refuses(fn () => $identity->agents->createReservationConfirmationChallenge('res-1'), 'reservationId must be a UUID');
    }

    public function testConfirmReservationPostsTheAssertionAndTheHoldStaysOpen(): void
    {
        [$identity, $http] = $this->make();
        $confirmed = ['reservationId' => self::RESERVATION_ID, 'outcome' => 'confirmed', 'applied' => true, 'reservationStatus' => 'reserved', 'userConfirmed' => true];
        $confirmation = self::assertion();
        $http->pushJson(200, ['success' => true, 'data' => $confirmed]);
        $this->assertSame($confirmed, $identity->agents->confirmReservation(self::RESERVATION_ID, [
            'confirmation' => $confirmation, 'idempotencyKey' => 'confirm-test-0001',
        ]));
        $call = $http->lastCall();
        $this->assertSame(['POST', self::BASE . '/api/v1/identity/agents/reservations/' . self::RESERVATION_ID . '/confirm'], [$call['method'], $call['url']]);
        $this->assertSame(['confirmation' => $confirmation, 'idempotencyKey' => 'confirm-test-0001'], self::bodyOf($call));

        $invalid = ['reservationId' => self::RESERVATION_ID, 'outcome' => 'confirmation_invalid', 'applied' => false, 'userConfirmed' => false, 'confirmationReason' => 'challenge_used'];
        $http->pushJson(200, ['success' => true, 'data' => $invalid]);
        $answer = $identity->agents->confirmReservation(self::RESERVATION_ID, ['confirmation' => self::assertion(), 'idempotencyKey' => 'confirm-test-0002']);
        $this->assertSame('confirmation_invalid', $answer['outcome']);
        $this->assertSame('challenge_used', $answer['confirmationReason']);

        $calls = $http->callCount();
        $agents = $identity->agents;
        self::refuses(fn () => $agents->confirmReservation(self::RESERVATION_ID, ['idempotencyKey' => 'confirm-test-0003']), 'confirmation is required');
        self::refuses(fn () => $agents->confirmReservation(self::RESERVATION_ID, ['confirmation' => self::assertion()]), 'idempotencyKey is required');
        self::refuses(fn () => $agents->confirmReservation(self::RESERVATION_ID, ['confirmation' => self::assertion(['type' => 'passkey']), 'idempotencyKey' => 'confirm-test-0004']), 'confirmation.type must be webauthn');
        self::refuses(fn () => $agents->confirmReservation(self::RESERVATION_ID, ['confirmation' => self::assertion(), 'idempotencyKey' => 'confirm-test-0005', 'amount' => '1']), 'does not accept amount');
        self::refuses(fn () => $agents->confirmReservation('res-1', ['confirmation' => self::assertion(), 'idempotencyKey' => 'confirm-test-0006']), 'reservationId must be a UUID');
        $this->assertSame($calls, $http->callCount());

        $notFound = ['success' => false, 'code' => 'identity.agent_mandate.reservation_not_found', 'message' => 'Reservation not found.', 'meta' => ['statusCode' => 404]];
        foreach ([404, 200] as $status) {
            $http->pushJson($status, $notFound);
            $this->assertApiError(
                fn () => $agents->confirmReservation(self::RESERVATION_ID, ['confirmation' => self::assertion(), 'idempotencyKey' => 'confirm-test-0007']),
                404,
                IdentityAgentErrorCode::RESERVATION_NOT_FOUND
            );
        }
    }

    public function testConfirmationShapeAndSizesAreCheckedBeforeSending(): void
    {
        [$identity, $http] = $this->make();
        $commit = fn ($confirmation) => $identity->agents->commitReservation(self::RESERVATION_ID, ['idempotencyKey' => 'commit-test-0103', 'confirmation' => $confirmation]);
        self::refuses(fn () => $commit('yes'), 'confirmation must be an object');
        self::refuses(fn () => $commit(self::assertion(['type' => 'passkey'])), 'confirmation.type must be webauthn');
        self::refuses(fn () => $commit(self::assertion(['challengeId' => 'challenge-1'])), 'confirmation.challengeId must be a UUID');
        self::refuses(fn () => $commit(self::assertion(['credentialId' => str_repeat('a', 1365)])), 'confirmation.credentialId is longer than 1364');
        self::refuses(fn () => $commit(self::assertion(['clientDataJSON' => str_repeat('a', 4097)])), 'confirmation.clientDataJSON is longer than 4096');
        self::refuses(fn () => $commit(self::assertion(['authenticatorData' => str_repeat('a', 2049)])), 'confirmation.authenticatorData is longer than 2048');
        self::refuses(fn () => $commit(self::assertion(['signature' => str_repeat('a', 1025)])), 'confirmation.signature is longer than 1024');
        self::refuses(fn () => $commit(self::assertion(['signature' => 'abc='])), 'confirmation.signature has an invalid format');
        self::refuses(fn () => $commit(self::assertion(['signature' => null])), 'confirmation.signature is required');
        self::refuses(fn () => $commit(self::assertion(['userHandle' => 'x'])), 'confirmation does not accept userHandle');
        self::refuses(fn () => $identity->agentMandates->create(self::mandateRequest(['confirmation' => self::assertion(['type' => 'other'])])), 'confirmation.type must be webauthn');
        $this->assertSame(0, $http->callCount());
    }

    public function testCreateWithAConfirmationThatIsNotAcceptedThrowsApiException(): void
    {
        [$identity, $http] = $this->make();
        $http->pushJson(400, [
            'success' => false, 'code' => 'identity.agent_mandate.confirmation_invalid',
            'message' => 'User confirmation could not be verified; request a new challenge.',
            'details' => ['reason' => 'challenge_expired'], 'meta' => ['statusCode' => 400],
        ]);
        $this->assertApiError(
            fn () => $identity->agentMandates->create(self::mandateRequest(['confirmation' => self::assertion()])),
            400,
            IdentityAgentErrorCode::MANDATE_CONFIRMATION_INVALID
        );
    }

    public function testReservationChallengeNotFoundOrNotOpenThrowsApiException(): void
    {
        [$identity, $http] = $this->make();
        $notFound = ['success' => false, 'code' => 'identity.agent_mandate.reservation_not_found', 'message' => 'Reservation not found.', 'meta' => ['statusCode' => 404]];
        foreach ([404, 200] as $status) {
            $http->pushJson($status, $notFound);
            $this->assertApiError(fn () => $identity->agents->createReservationConfirmationChallenge(self::RESERVATION_ID), 404, IdentityAgentErrorCode::RESERVATION_NOT_FOUND);
        }
        $http->pushJson(409, ['success' => false, 'code' => 'identity.agent_mandate.reservation_not_open', 'message' => 'Reservation is not open.', 'meta' => ['statusCode' => 409]]);
        $this->assertApiError(fn () => $identity->agents->createReservationConfirmationChallenge(self::RESERVATION_ID), 409, IdentityAgentErrorCode::RESERVATION_NOT_OPEN);
    }

    public function testListReservationsOfAMandate(): void
    {
        [$identity, $http] = $this->make();
        $item = ['id' => self::RESERVATION_ID, 'status' => 'reserved', 'amount' => '12500', 'currency' => 'TRY', 'confirmationRequired' => true, 'userConfirmed' => false];
        $http->pushJson(200, ['success' => true, 'data' => [$item], 'pageInfo' => ['hasMore' => false, 'nextCursor' => null, 'totalCount' => null]]);
        $page = $identity->agentMandates->listReservations(self::MANDATE_ID, ['status' => 'reserved', 'limit' => 20, 'cursor' => 'c0']);
        $this->assertSame([$item], $page->items());
        $this->assertFalse($page->hasMore());
        $call = $http->lastCall();
        $this->assertSame('GET', $call['method']);
        $this->assertSame(self::BASE . '/api/v1/identity/agent-mandates/' . self::MANDATE_ID . '/reservations?limit=20&cursor=c0&status=reserved', $call['url']);

        $calls = $http->callCount();
        self::refuses(fn () => $identity->agentMandates->listReservations(self::MANDATE_ID, ['status' => 'rejected']), 'status must be one of reserved, committed, released, expired');
        self::refuses(fn () => $identity->agentMandates->listReservations(self::MANDATE_ID, ['limit' => 0]), 'limit must be an integer from 1 to 100');
        self::refuses(fn () => $identity->agentMandates->listReservations('m-1'), 'mandateId must be a UUID');
        self::refuses(fn () => $identity->agentMandates->listReservations(self::MANDATE_ID, ['from' => 'x']), 'does not accept from');
        $this->assertSame($calls, $http->callCount());

        $notFound = ['success' => false, 'code' => 'identity.agent_mandate.not_found', 'message' => 'Agent mandate not found.', 'meta' => ['statusCode' => 404]];
        foreach ([404, 200] as $status) {
            $http->pushJson($status, $notFound);
            $this->assertApiError(fn () => $identity->agentMandates->listReservations(self::MANDATE_ID), 404, IdentityAgentErrorCode::MANDATE_NOT_FOUND);
        }
    }

    public function testListAndGetVerifications(): void
    {
        [$identity, $http] = $this->make();
        $record = ['verificationId' => self::VERIFICATION_ID, 'classification' => 'verified_agent', 'bodyBound' => false, 'recommendation' => null];
        $http->pushJson(200, ['success' => true, 'data' => [$record], 'pageInfo' => ['hasMore' => true, 'nextCursor' => 'n1', 'totalCount' => null]]);
        $page = $identity->agents->listVerifications([
            'limit' => 50, 'classification' => 'verified_agent', 'mandateId' => self::MANDATE_ID, 'action' => 'transfer.fast',
            'recommendation' => 'deny', 'createdFrom' => new \DateTimeImmutable('2026-12-01T00:00:00Z'), 'createdTo' => '2026-12-08T23:59:59Z',
        ]);
        $this->assertSame([$record], $page->items());
        $this->assertSame('n1', $page->nextCursor());
        $call = $http->lastCall();
        $this->assertSame('GET', $call['method']);
        $this->assertStringStartsWith(self::BASE . '/api/v1/identity/agents/verifications?', $call['url']);
        parse_str((string) parse_url($call['url'], PHP_URL_QUERY), $query);
        $this->assertSame('2026-12-01T00:00:00.000Z', $query['createdFrom']);
        $this->assertSame('deny', $query['recommendation']);
        $this->assertSame(self::MANDATE_ID, $query['mandateId']);

        $http->pushJson(200, ['success' => true, 'data' => $record]);
        $this->assertSame($record, $identity->agents->getVerification(self::VERIFICATION_ID));
        $this->assertSame(['GET', self::BASE . '/api/v1/identity/agents/verifications/' . self::VERIFICATION_ID], [$http->lastCall()['method'], $http->lastCall()['url']]);
    }

    public function testVerificationFiltersAreCheckedBeforeSending(): void
    {
        [$identity, $http] = $this->make();
        $agents = $identity->agents;
        self::refuses(fn () => $agents->listVerifications(['classification' => 'human']), 'classification must be one of');
        self::refuses(fn () => $agents->listVerifications(['recommendation' => 'review']), 'recommendation must be one of allow, deny, require_confirmation');
        self::refuses(fn () => $agents->listVerifications(['mandateId' => 'm-1']), 'mandateId must be a UUID');
        self::refuses(fn () => $agents->listVerifications(['action' => 'Transfer']), 'action has an invalid format');
        self::refuses(fn () => $agents->listVerifications(['createdFrom' => 'not a date at all']), 'createdFrom must be an ISO 8601 timestamp');
        self::refuses(fn () => $agents->listVerifications(['createdFrom' => '2026-12-08T00:00:00Z', 'createdTo' => '2026-12-01T00:00:00Z']), 'createdFrom cannot be after createdTo');
        self::refuses(fn () => $agents->listVerifications(['limit' => 101]), 'limit must be an integer from 1 to 100');
        try {
            $agents->listVerifications(['subjectRef' => 'customer-001']);
            $this->fail('subjectRef must be refused.');
        } catch (ConfigurationException $error) {
            $this->assertStringContainsString('does not accept subjectRef', $error->getMessage());
            $this->assertStringNotContainsString('customer-001', $error->getMessage());
        }
        self::refuses(fn () => $agents->getVerification('agv_XYZ'), 'verificationId has an invalid format');
        self::refuses(fn () => $agents->getVerification(self::MANDATE_ID), 'verificationId has an invalid format');
        $this->assertSame(0, $http->callCount());
    }

    public function testAVerificationRecordThatIsNotFoundThrowsApiException(): void
    {
        [$identity, $http] = $this->make();
        $notFound = ['success' => false, 'code' => 'identity.agent_verification.not_found', 'message' => 'Agent verification not found.', 'meta' => ['statusCode' => 404]];
        foreach ([404, 200] as $status) {
            $http->pushJson($status, $notFound);
            $this->assertApiError(fn () => $identity->agents->getVerification(self::VERIFICATION_ID), 404, IdentityAgentErrorCode::VERIFICATION_NOT_FOUND);
        }
    }

    public function testGetPolicy(): void
    {
        [$identity, $http] = $this->make();
        $http->pushJson(200, ['success' => true, 'data' => ['policy' => null, 'history' => []]]);
        $this->assertSame(['policy' => null, 'history' => []], $identity->agents->getPolicy());
        $call = $http->lastCall();
        $this->assertSame(['GET', self::BASE . '/api/v1/identity/agents/policy'], [$call['method'], $call['url']]);
        $this->assertNull(self::bodyOf($call));
    }
}
