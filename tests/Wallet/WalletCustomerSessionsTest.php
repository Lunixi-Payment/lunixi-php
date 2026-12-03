<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Tests\Wallet;

use Lunixi\Sdk\ApiClient;
use Lunixi\Sdk\Auth\Ed25519Signer;
use Lunixi\Sdk\Auth\InMemoryTokenStore;
use Lunixi\Sdk\Auth\TokenManager;
use Lunixi\Sdk\Configuration;
use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Exception\WalletCustomerAttachUnconfirmedException;
use Lunixi\Sdk\Exception\WalletCustomerContactException;
use Lunixi\Sdk\Exception\WalletCustomerCredentialException;
use Lunixi\Sdk\Exception\WalletCustomerSessionBindingException;
use Lunixi\Sdk\Exception\WalletCustomerSessionEndedException;
use Lunixi\Sdk\Exception\WalletCustomerRevokeIncompleteException;
use Lunixi\Sdk\Exception\WalletCustomerServiceException;
use Lunixi\Sdk\Exception\WalletCustomerSessionNotIssuedException;
use Lunixi\Sdk\Tests\Support\FakeHttpClient;
use Lunixi\Sdk\Tests\Support\SignatureGuardStandIn;
use Lunixi\Sdk\Wallet\Portal\CustomerSessionTokens;
use Lunixi\Sdk\Wallet\Portal\WalletPortalClient;
use Lunixi\Sdk\Wallet\WalletClient;
use Lunixi\Sdk\Wallet\WalletCustomerSessions;
use Lunixi\Sdk\Wallet\WalletEndUsers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Merchant-vouched customer sessions (`/api/v1/wallet/customer-sessions`) and
 * the `customerContact` of end-user creation, against the HTTP contract of
 * 03.12.2026 (B-S3/S4).
 */
final class WalletCustomerSessionsTest extends TestCase
{
    private const BASE_URL = 'https://gw.example.com';
    private const PROGRAM = '10000000-0000-4000-8000-000000000001';
    private const CHALLENGE = '10000000-0000-4000-8000-00000000000a';

    private string $publicKey = '';

    /** @return array{0:WalletClient,1:FakeHttpClient} */
    private function make(): array
    {
        $keys = Ed25519Signer::generateKeyPair();
        $this->publicKey = SignatureGuardStandIn::rawPublicKey($keys['publicKey']);
        $config = new Configuration([
            'baseUrl' => self::BASE_URL,
            'keyId' => 'mk_test_sk_kid_1',
            'privateKey' => $keys['privateKey'],
            'maxRetries' => 2,
        ]);
        $signer = new Ed25519Signer($keys['privateKey']);
        $http = new FakeHttpClient();
        $store = new InMemoryTokenStore();
        $store->set($config->tokenCacheKey(), 'at_test_seeded', 3600);

        return [new WalletClient(new ApiClient($config, $signer, new TokenManager($config, $signer, $http, $store), $http)), $http];
    }

    /** @param array<string,mixed> $extra @return array<string,mixed> */
    private static function target(array $extra = []): array
    {
        return array_merge([
            'programId' => self::PROGRAM,
            'externalCustomerId' => 'wp:0123456789abcdef0123456789abcdef:42',
            'clientInstanceId' => '0123456789abcdef0123456789abcdef',
        ], $extra);
    }

    /** @return array<string,mixed> */
    private static function body(array $call): array
    {
        return $call['body'] === null ? [] : (array) json_decode((string) $call['body'], true);
    }

    /** @param array<string,mixed> $data */
    private static function ok(array $data): array
    {
        return ['status' => 'success', 'code' => 'SUCCESS', 'data' => $data, 'requestId' => 'req_1'];
    }

    private static function error(string $code): array
    {
        return ['status' => 'error', 'code' => $code, 'message' => 'raw backend text'];
    }

    public function testStartSendsTheSignedTargetWithoutAChannel(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(200, self::ok([
            'challengeId' => self::CHALLENGE, 'destinationMasked' => 'a***@e***.com', 'deliveryChannel' => 'EMAIL',
            'expiresAt' => '2026-12-03T10:10:00Z', 'codeLength' => 6, 'resendAvailableAt' => null,
            'passwordSetupRequired' => true, 'otpPurpose' => 'MERCHANT_LOGIN',
        ]));

        $answer = $wallet->customerSessions->start(self::target(['clientLabel' => 'Mağaza: shop.example', 'locale' => 'tr']), 'cs-start-42', '203.0.113.9');

        $call = $http->lastCall();
        $this->assertSame('POST', $call['method']);
        $this->assertSame(self::BASE_URL . '/api/v1/wallet/customer-sessions', $call['url']);
        $this->assertSame('cs-start-42', $call['headers']['Idempotency-Key']);
        $this->assertSame('203.0.113.9', $call['headers']['X-Lunixi-End-User-Ip']);
        $this->assertSame('OK', SignatureGuardStandIn::verdict($call, $this->publicKey, self::BASE_URL));
        $body = self::body($call);
        $this->assertSame(['programId', 'externalCustomerId', 'clientInstanceId', 'clientLabel', 'locale'], array_keys($body));
        foreach (['otpChannel', 'channel', 'endUserId', 'customerIdentityId', 'tenantId', 'storeDisplayName'] as $absent) {
            $this->assertArrayNotHasKey($absent, $body);
        }
        $this->assertTrue($answer['passwordSetupRequired']);
    }

    public function testAnInvalidEndUserIpIsRefusedBeforeSending(): void
    {
        [$wallet, $http] = $this->make();
        $this->expectException(ConfigurationException::class);
        try {
            $wallet->customerSessions->start(self::target(['clientLabel' => 'Store', 'locale' => 'tr']), 'cs-1', 'not-an-ip');
        } finally {
            $this->assertSame(0, $http->callCount());
        }
    }

    public function testNoCustomerSessionMethodTakesAChannel(): void
    {
        foreach ([WalletCustomerSessions::class, WalletEndUsers::class, WalletPortalClient::class] as $class) {
            foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                foreach ($method->getParameters() as $parameter) {
                    $this->assertStringNotContainsStringIgnoringCase('channel', $parameter->getName(), "{$class}::{$method->getName()}");
                }
            }
        }
    }

    public function testAWrongPasswordIsTypedAndSentOnce(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(401, self::error('AUTH_INVALID_CREDENTIALS'));
        $http->pushJson(200, self::ok([]));

        try {
            $wallet->customerSessions->start(self::target(['clientLabel' => 'Store', 'locale' => 'tr', 'password' => 'wrong-pass']), 'cs-1');
            $this->fail('expected WalletCustomerCredentialException');
        } catch (WalletCustomerCredentialException $e) {
            $this->assertSame('AUTH_INVALID_CREDENTIALS', $e->getErrorCode());
            $this->assertSame(401, $e->getStatusCode());
            $this->assertInstanceOf(ApiException::class, $e);
        }
        // A merchant re-auth + second send would count as a second wrong password.
        $this->assertSame(1, $http->callCount());
    }

    /** @return array<string,array{0:int,1:string,2:class-string}> */
    public static function completeErrors(): array
    {
        return [
            'session not issued' => [503, 'WALLET_CUSTOMER_SESSION_NOT_ISSUED', WalletCustomerSessionNotIssuedException::class],
            'wrong code' => [400, 'AUTH_OTP_INVALID', WalletCustomerCredentialException::class],
            'expired code' => [410, 'AUTH_OTP_EXPIRED', WalletCustomerCredentialException::class],
            'locked' => [423, 'AUTH_ACCOUNT_LOCKED', WalletCustomerCredentialException::class],
            'used code' => [409, 'AUTH_OTP_NOT_PENDING', WalletCustomerCredentialException::class],
            'fresh start' => [409, 'AUTH_OTP_FRESH_START_REQUIRED', WalletCustomerCredentialException::class],
            'code of another installation' => [403, 'AUTH_CREDENTIAL_BINDING_MISMATCH', WalletCustomerCredentialException::class],
            'short password' => [422, 'AUTH_CUSTOMER_PASSWORD_TOO_SHORT', WalletCustomerCredentialException::class],
            'common password' => [422, 'AUTH_CUSTOMER_PASSWORD_TOO_COMMON', WalletCustomerCredentialException::class],
            'password needed' => [400, 'AUTH_CUSTOMER_PASSWORD_REQUIRED', WalletCustomerCredentialException::class],
            'password not expected' => [400, 'AUTH_MERCHANT_SESSION_PASSWORD_NOT_EXPECTED', WalletCustomerCredentialException::class],
            'internal error' => [500, 'AUTH_INTERNAL_ERROR', WalletCustomerServiceException::class],
            'upstream error' => [502, 'AUTH_UPSTREAM_ERROR', WalletCustomerServiceException::class],
            'store name' => [503, 'WALLET_STORE_NAME_UNAVAILABLE', WalletCustomerServiceException::class],
        ];
    }

    /** @param class-string $type */
    #[DataProvider('completeErrors')]
    public function testCompleteErrorsAreTypedAndNeverResent(int $status, string $code, string $type): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson($status, self::error($code));
        $http->pushJson(200, self::ok([]));
        $http->pushJson(200, self::ok([]));

        try {
            $wallet->customerSessions->complete(self::target(['challengeId' => self::CHALLENGE, 'code' => '123456', 'newPassword' => 'a-good-wallet-pass']));
            $this->fail("expected {$type}");
        } catch (ApiException $e) {
            $this->assertInstanceOf($type, $e);
            $this->assertSame($code, $e->getErrorCode());
        }
        $this->assertSame(1, $http->callCount(), 'a used code is never replayed, not even on 503');
        $this->assertArrayNotHasKey('Idempotency-Key', $http->lastCall()['headers']);
    }

    public function testAPasswordPolicyRefusalKeepsTheCodeUsable(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(422, self::error('AUTH_CUSTOMER_PASSWORD_SEQUENTIAL'));

        try {
            $wallet->customerSessions->complete(self::target(['challengeId' => self::CHALLENGE, 'code' => '123456', 'newPassword' => '12345678']));
            $this->fail('expected WalletCustomerCredentialException');
        } catch (WalletCustomerCredentialException $e) {
            $this->assertTrue($e->isPasswordPolicy());
            $this->assertFalse($e->requiresNewChallenge());
        }
    }

    public function testAnExpiredCodeNeedsANewChallenge(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(410, self::error('AUTH_OTP_EXPIRED'));

        try {
            $wallet->customerSessions->complete(self::target(['challengeId' => self::CHALLENGE, 'code' => '123456']));
            $this->fail('expected WalletCustomerCredentialException');
        } catch (WalletCustomerCredentialException $e) {
            $this->assertTrue($e->requiresNewChallenge());
            $this->assertFalse($e->isPasswordPolicy());
        }
    }

    public function testTheInternalErrorIsNotRetryableButTheUpstreamErrorIs(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(500, self::error('AUTH_INTERNAL_ERROR'));
        $http->pushJson(502, self::error('AUTH_UPSTREAM_ERROR'));

        foreach ([false, true] as $retryable) {
            try {
                $wallet->customerSessions->resend(self::target(['challengeId' => self::CHALLENGE]));
                $this->fail('expected WalletCustomerServiceException');
            } catch (WalletCustomerServiceException $e) {
                $this->assertSame($retryable, $e->isRetryable());
            }
        }
        $this->assertSame(2, $http->callCount(), 'never re-sent by the SDK');
    }

    public function testAMissingPermissionIsTheGatewaysForbidden(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(403, ['status' => 'error', 'code' => 'auth.permission.forbidden', 'required' => ['wallet:customer-session:create', 'wallet:enduser:read'], 'missing' => ['wallet:enduser:read']]);

        try {
            $wallet->customerSessions->start(self::target(['clientLabel' => 'Store', 'locale' => 'tr']), 'cs-1');
            $this->fail('expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame(403, $e->getStatusCode());
            $this->assertSame('auth.permission.forbidden', $e->getErrorCode());
        }
    }

    public function testAnIncompleteRevokeIsTyped(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(503, self::error('WALLET_CUSTOMER_REVOKE_INCOMPLETE'));

        $this->expectException(WalletCustomerRevokeIncompleteException::class);
        $wallet->customerSessions->revoke(self::target(), 'USER_DELETED');
    }

    public function testCompleteReturnsAStorableSession(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(200, self::ok([
            'authenticated' => true, 'tokenType' => 'Bearer', 'accessToken' => 'at_cust_a1', 'refreshToken' => 'at_custr_r1',
            'sessionId' => 'sess-1', 'expiresIn' => 900, 'refreshExpiresAt' => 1_900_000_000, 'activated' => true,
            'customer' => ['status' => 'ACTIVE', 'phoneVerified' => false, 'emailVerified' => true],
        ]));

        $issued = $wallet->customerSessions->complete(self::target(['challengeId' => self::CHALLENGE, 'code' => '123456', 'newPassword' => 'a-good-wallet-pass']));
        $tokens = CustomerSessionTokens::fromIssued($issued, 1_800_000_000);

        $this->assertSame('at_cust_a1', $tokens->accessToken());
        $this->assertSame('at_custr_r1', $tokens->refreshToken());
        $this->assertSame(1_800_000_900, $tokens->accessExpiresAt());
        $this->assertSame(1_900_000_000, $tokens->refreshExpiresAt());
        $this->assertEquals($tokens, CustomerSessionTokens::fromArray($tokens->toArray()));
        $this->assertNull(CustomerSessionTokens::fromArray(['accessToken' => 'x']));
    }

    public function testAReusedRefreshTokenEndsTheSession(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(401, self::error('AUTH_REFRESH_REUSED'));
        $http->pushJson(200, self::ok([]));

        $this->expectException(WalletCustomerSessionEndedException::class);
        try {
            $wallet->customerSessions->refresh('at_custr_r1');
        } finally {
            $this->assertSame(1, $http->callCount());
        }
    }

    public function testARefreshSignedByAnotherKeyIsABindingError(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(401, self::error('AUTH_SESSION_BINDING_MISMATCH'));

        $this->expectException(WalletCustomerSessionBindingException::class);
        $wallet->customerSessions->refresh('at_custr_r1');
    }

    public function testAnUnknown401OnRefreshEndsTheSession(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(401, self::error('AUTH_REFRESH_INVALID'));

        $this->expectException(WalletCustomerSessionEndedException::class);
        $wallet->customerSessions->refresh('at_custr_r1');
    }

    public function testRevokeSendsTheTargetAndReasonAsQuery(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(200, self::ok(['revoked' => true]));

        $this->assertSame(['revoked' => true], $wallet->customerSessions->revoke(self::target(), 'CREDENTIALS_CHANGED'));

        $call = $http->lastCall();
        $this->assertSame('DELETE', $call['method']);
        $this->assertNull($call['body']);
        parse_str((string) parse_url($call['url'], PHP_URL_QUERY), $query);
        $this->assertSame(self::target() + ['reason' => 'CREDENTIALS_CHANGED'], $query);
        $this->assertSame('OK', SignatureGuardStandIn::verdict($call, $this->publicKey, self::BASE_URL));
    }

    public function testCustomerContactIsSentAsAnObject(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(201, self::ok([
            'endUser' => ['id' => 'eu-1'], 'defaultWallet' => ['id' => 'w-1'],
            'customerContact' => ['emailMasked' => 'a***@e***.com', 'phoneMasked' => '+90 5** *** ** 67', 'phoneVerified' => false],
            'enrollment' => ['status' => 'CREATED', 'identityStatus' => 'PENDING_ACTIVATION', 'attachStatus' => 'ATTACHED'],
        ]));

        $answer = $wallet->endUsers->create([
            'programId' => self::PROGRAM, 'accountType' => 'PERSONAL', 'phone' => '+905321234567',
            'externalCustomerId' => 'wp:site:42', 'displayName' => 'Ada', 'customerContact' => ['email' => 'ada@example.com'],
        ], 'wp-wallet-prepare-42');

        $this->assertStringContainsString('"customerContact":{"email":"ada@example.com"}', (string) $http->lastCall()['body']);
        $this->assertSame('PENDING_ACTIVATION', $answer['enrollment']['identityStatus']);
    }

    /** @return array<string,array{0:int,1:string,2:class-string}> */
    public static function createErrors(): array
    {
        return [
            'pinned' => [409, 'WALLET_CUSTOMER_CONTACT_PINNED', WalletCustomerContactException::class],
            'conflict' => [409, 'WALLET_CUSTOMER_CONTACT_CONFLICT', WalletCustomerContactException::class],
            'attach mismatch' => [409, 'WALLET_ENDUSER_ATTACH_MISMATCH', WalletCustomerContactException::class],
            'phone exists' => [409, 'WALLET_ENDUSER_EXISTS', WalletCustomerContactException::class],
            'attach unconfirmed' => [503, 'WALLET_CUSTOMER_ATTACH_UNCONFIRMED', WalletCustomerAttachUnconfirmedException::class],
        ];
    }

    /** @param class-string $type */
    #[DataProvider('createErrors')]
    public function testCreateErrorsAreTyped(int $status, string $code, string $type): void
    {
        [$wallet, $http] = $this->make();
        for ($i = 0; $i < 3; $i++) {
            $http->pushJson($status, self::error($code));
        }

        try {
            $wallet->endUsers->create([
                'programId' => self::PROGRAM, 'accountType' => 'PERSONAL', 'phone' => '+905321234567',
                'externalCustomerId' => 'wp:site:42', 'customerContact' => ['email' => 'ada@example.com'],
            ], 'wp-wallet-prepare-42');
            $this->fail("expected {$type}");
        } catch (ApiException $e) {
            $this->assertInstanceOf($type, $e);
        }
        foreach ($http->calls as $call) {
            $this->assertSame('wp-wallet-prepare-42', $call['headers']['Idempotency-Key'], 'retries reuse the same key');
        }
    }
}
