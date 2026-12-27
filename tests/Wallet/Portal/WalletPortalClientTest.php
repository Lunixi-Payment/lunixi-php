<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Tests\Wallet\Portal;

use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Exception\WalletCustomerCredentialException;
use Lunixi\Sdk\Exception\WalletCustomerSessionBindingException;
use Lunixi\Sdk\Exception\WalletCustomerSessionEndedException;
use Lunixi\Sdk\Exception\WalletCustomerSessionUnavailableException;
use Lunixi\Sdk\Tests\Support\SignatureGuardStandIn;
use Lunixi\Sdk\Wallet\Portal\CustomerSessionKeeper;
use Lunixi\Sdk\Wallet\Portal\InMemoryCustomerSessionLock;
use Lunixi\Sdk\Wallet\Portal\InMemoryCustomerTokenStore;
use Lunixi\Sdk\Wallet\Portal\WalletPortalClient;
use Lunixi\Sdk\Wallet\Portal\WalletPortalRoutes;
use PHPUnit\Framework\TestCase;

/** The customer's own portal API through a session bound to the merchant key. */
final class WalletPortalClientTest extends TestCase
{
    private const KEY = '42';
    private const OPERATION = '10000000-0000-4000-8000-000000000005';
    private const CHALLENGE = '10000000-0000-4000-8000-00000000000a';

    private PortalTestKit $kit;
    private InMemoryCustomerTokenStore $store;
    private WalletPortalClient $portal;

    protected function setUp(): void
    {
        $this->kit = new PortalTestKit();
        $this->store = new InMemoryCustomerTokenStore();
        $this->store->save(self::KEY, PortalTestKit::tokens('a', PortalTestKit::NOW + 600));
        $keeper = new CustomerSessionKeeper(
            $this->kit->wallet->customerSessions,
            $this->store,
            new InMemoryCustomerSessionLock(static fn (): int => PortalTestKit::NOW),
            static fn (): int => PortalTestKit::NOW,
            static function (int $microseconds): void {
            }
        );
        $this->portal = new WalletPortalClient($this->kit->api, $keeper, self::KEY);
    }

    public function testEveryCallCarriesTheCustomerBearerAndTheMerchantSignature(): void
    {
        $this->kit->http->pushJson(200, PortalTestKit::ok(['items' => [['currency' => 'TRY', 'available' => '12550']]]));

        $balances = $this->portal->balances();

        $call = $this->kit->http->lastCall();
        $this->assertSame('GET', $call['method']);
        $this->assertSame(PortalTestKit::BASE_URL . '/api/portal/v1/wallet/me/balances', $call['url']);
        $this->assertSame('Bearer at_cust_a', $call['headers']['Authorization']);
        $this->assertSame('mk_test_sk_kid_1', $call['headers']['X-Key-Id']);
        $this->assertSame('OK', SignatureGuardStandIn::verdict($call, $this->kit->publicKey, PortalTestKit::BASE_URL));
        $this->assertSame('12550', $balances['items'][0]['available']);
    }

    public function testTheEndUserIpIsSentOnEveryCallOfTheClient(): void
    {
        $portal = new WalletPortalClient($this->kit->api, $this->portal->keeper(), self::KEY, '203.0.113.9');
        $this->kit->http->pushJson(200, PortalTestKit::ok(['items' => []]));
        $this->kit->http->pushJson(200, PortalTestKit::ok(['id' => 'me']));

        $portal->balances();
        $portal->me();

        foreach ($this->kit->http->calls as $call) {
            $this->assertSame('203.0.113.9', $call['headers']['X-Lunixi-End-User-Ip']);
            $this->assertSame('OK', SignatureGuardStandIn::verdict($call, $this->kit->publicKey, PortalTestKit::BASE_URL));
        }
    }

    public function testWithoutAnEndUserIpNoHeaderIsSent(): void
    {
        $this->kit->http->pushJson(200, PortalTestKit::ok(['items' => []]));

        $this->portal->balances();

        $this->assertArrayNotHasKey('X-Lunixi-End-User-Ip', $this->kit->http->lastCall()['headers']);
    }

    public function testAnInvalidEndUserIpIsRefused(): void
    {
        $this->expectException(ConfigurationException::class);

        new WalletPortalClient($this->kit->api, $this->portal->keeper(), self::KEY, 'not-an-ip');
    }

    public function testAnExpiredTokenIsRefreshedAndTheCallSentOnceMore(): void
    {
        $this->kit->http->pushJson(401, PortalTestKit::error('AUTH_TOKEN_EXPIRED'));
        $this->kit->http->pushJson(200, PortalTestKit::rotated('b'));
        $this->kit->http->pushJson(200, PortalTestKit::ok(['id' => 'me']));

        $this->assertSame(['id' => 'me'], $this->portal->me());

        $calls = $this->kit->http->calls;
        $this->assertCount(3, $calls);
        $this->assertSame('Bearer at_cust_a', $calls[0]['headers']['Authorization']);
        $this->assertStringEndsWith('/api/v1/wallet/customer-sessions/refresh', $calls[1]['url']);
        $this->assertSame('Bearer at_cust_b', $calls[2]['headers']['Authorization']);
    }

    public function testASecond401EndsTheSession(): void
    {
        $this->kit->http->pushJson(401, PortalTestKit::error('AUTH_TOKEN_EXPIRED'));
        $this->kit->http->pushJson(200, PortalTestKit::rotated('b'));
        $this->kit->http->pushJson(401, PortalTestKit::error('AUTH_TOKEN_REVOKED'));

        $this->expectException(WalletCustomerSessionEndedException::class);
        try {
            $this->portal->me();
        } finally {
            $this->assertNull($this->store->load(self::KEY));
            $this->assertSame(3, $this->kit->http->callCount());
        }
    }

    public function testAWrongWalletPasswordIsNeverRetried(): void
    {
        $this->kit->http->pushJson(401, PortalTestKit::error('AUTH_INVALID_CREDENTIALS'));

        $this->expectException(WalletCustomerCredentialException::class);
        try {
            $this->portal->startOperationStepUp(self::OPERATION, 'wrong-pass', 'w2w-step-up-0001');
        } finally {
            $this->assertSame(1, $this->kit->http->callCount());
            $this->assertNotNull($this->store->load(self::KEY), 'a wrong password does not end the session');
        }
    }

    public function testASessionOfAnotherKeyIsForgotten(): void
    {
        $this->kit->http->pushJson(401, PortalTestKit::error('AUTH_SESSION_BINDING_MISMATCH'));

        $this->expectException(WalletCustomerSessionBindingException::class);
        try {
            $this->portal->balances();
        } finally {
            $this->assertNull($this->store->load(self::KEY));
            $this->assertSame(1, $this->kit->http->callCount());
        }
    }

    public function testASignatureProblemIsNotTreatedAsAnExpiredToken(): void
    {
        $this->kit->http->pushJson(401, PortalTestKit::error('INVALID_SIGNATURE'));

        try {
            $this->portal->balances();
            $this->fail('expected the gateway error');
        } catch (\Lunixi\Sdk\Exception\ApiException $e) {
            $this->assertSame('INVALID_SIGNATURE', $e->getErrorCode());
        }
        $this->assertSame(1, $this->kit->http->callCount());
        $this->assertNotNull($this->store->load(self::KEY));
    }

    public function testStepUpSendsPasswordAndRequestKeyThenVerifies(): void
    {
        $this->kit->http->pushJson(200, PortalTestKit::ok(['challengeId' => self::CHALLENGE]));
        $this->kit->http->pushJson(200, PortalTestKit::ok(['operationId' => self::OPERATION, 'trustedActionToken' => 'tat_1']));

        $this->portal->startOperationStepUp(self::OPERATION, 'wallet-pass', 'w2w-step-up-0001', 'tr');
        $verified = $this->portal->verifyOperationStepUp(self::OPERATION, self::CHALLENGE, '123456');

        [$start, $verify] = $this->kit->http->calls;
        $this->assertStringEndsWith('/api/portal/v1/wallet/me/operations/' . self::OPERATION . '/step-up', $start['url']);
        $this->assertSame('w2w-step-up-0001', $start['headers']['Idempotency-Key']);
        $this->assertSame(['password' => 'wallet-pass', 'locale' => 'tr'], json_decode((string) $start['body'], true));
        $this->assertStringEndsWith('/step-up/verify', $verify['url']);
        $this->assertSame('tat_1', $verified['trustedActionToken']);
    }

    public function testADynamicQrIsPricedWithoutAKeyAndPaidWithTheQuote(): void
    {
        $account = '10000000-0000-4000-8000-000000000004';
        $this->kit->http->pushJson(200, PortalTestKit::ok(['quoteId' => 'q-1', 'payableAmount' => '4490']));
        $this->kit->http->pushJson(200, PortalTestKit::ok(['operationId' => self::OPERATION]));

        $quote = $this->portal->priceQrPay(['payload' => 'LNX1|MERCHANT_DYNAMIC|TRY|sig', 'sourceWalletAccountId' => $account]);
        $this->portal->payQr(['payload' => 'LNX1|MERCHANT_DYNAMIC|TRY|sig', 'sourceWalletAccountId' => $account, 'priceQuoteId' => $quote['quoteId']], 'qr-pay-2');

        [$price, $pay] = $this->kit->http->calls;
        $this->assertSame('POST', $price['method']);
        $this->assertStringEndsWith('/api/portal/v1/wallet/me/qr/pay/price', $price['url']);
        $this->assertArrayNotHasKey('Idempotency-Key', $price['headers']);
        $this->assertSame(['payload' => 'LNX1|MERCHANT_DYNAMIC|TRY|sig', 'sourceWalletAccountId' => $account], json_decode((string) $price['body'], true));
        $this->assertSame('q-1', json_decode((string) $pay['body'], true)['priceQuoteId']);
        $this->assertSame('qr-pay-2', $pay['headers']['Idempotency-Key']);
    }

    public function testPhoneVerificationStartsAndCompletes(): void
    {
        $this->kit->http->pushJson(200, PortalTestKit::ok(['phoneVerified' => false, 'challengeId' => self::CHALLENGE, 'deliveryChannel' => 'SMS']));
        $this->kit->http->pushJson(200, PortalTestKit::ok(['phoneVerified' => true, 'phoneVerifiedAt' => '2026-12-03T10:00:00Z']));

        $this->portal->startPhoneVerification('tr', 'phone-verify-0000000042');
        $done = $this->portal->completePhoneVerification(self::CHALLENGE, '654321');

        [$start, $complete] = $this->kit->http->calls;
        $this->assertStringEndsWith('/api/portal/v1/wallet/me/phone-verification/start', $start['url']);
        $this->assertSame('phone-verify-0000000042', $start['headers']['Idempotency-Key']);
        $this->assertSame(['locale' => 'tr'], json_decode((string) $start['body'], true));
        $this->assertStringEndsWith('/api/portal/v1/wallet/me/phone-verification/complete', $complete['url']);
        $this->assertArrayNotHasKey('Idempotency-Key', $complete['headers']);
        $this->assertTrue($done['phoneVerified']);
    }

    public function testPhoneVerificationWorksWithoutARequestKeyOrBody(): void
    {
        $this->kit->http->pushJson(200, PortalTestKit::ok(['phoneVerified' => true]));

        $this->portal->startPhoneVerification();

        $call = $this->kit->http->lastCall();
        $this->assertNull($call['body']);
        $this->assertArrayNotHasKey('Idempotency-Key', $call['headers']);
    }

    public function testEmailChangeVerifiesBothAddressesThenForgetsTheSession(): void
    {
        $change = '10000000-0000-4000-8000-00000000000c';
        $this->kit->http->pushJson(200, PortalTestKit::ok(['changeId' => $change, 'phase' => 'CURRENT', 'destinationMasked' => 'o***@e***.com']));
        $this->kit->http->pushJson(200, PortalTestKit::ok(['changeId' => $change, 'phase' => 'NEW', 'destinationMasked' => 'n***@e***.com']));
        $this->kit->http->pushJson(200, PortalTestKit::ok(['changeId' => $change, 'phase' => 'COMPLETED', 'reauthRequired' => true]));

        $this->portal->startEmailChange('new@example.com', 'wallet-pass', 'email-change-000000042', 'tr');
        $this->portal->verifyCurrentEmailChange($change, '111111');
        $done = $this->portal->completeEmailChange($change, '222222');

        [$start, $current, $complete] = $this->kit->http->calls;
        $this->assertStringEndsWith('/api/portal/v1/wallet/auth/email-change', $start['url']);
        $this->assertSame('email-change-000000042', $start['headers']['Idempotency-Key']);
        $this->assertSame(['newEmail' => 'new@example.com', 'password' => 'wallet-pass', 'locale' => 'tr'], json_decode((string) $start['body'], true));
        $this->assertSame('Bearer at_cust_a', $start['headers']['Authorization']);
        $this->assertStringEndsWith('/auth/email-change/' . $change . '/current', $current['url']);
        $this->assertStringEndsWith('/auth/email-change/' . $change . '/complete', $complete['url']);
        $this->assertSame(['code' => '222222'], json_decode((string) $complete['body'], true));
        $this->assertSame('COMPLETED', $done['phase']);
        $this->assertNull($this->store->load(self::KEY), 'the platform ended the session: sign in again');
    }

    public function testAClosedSmsChannelIsAServiceAnswer(): void
    {
        $this->kit->http->pushJson(503, PortalTestKit::error('AUTH_OTP_CHANNEL_UNAVAILABLE'));

        $this->expectException(\Lunixi\Sdk\Exception\WalletCustomerServiceException::class);
        $this->portal->startPhoneVerification();
    }

    /** @return array<string,array{0:callable(WalletPortalClient):mixed}> */
    public static function refused(): array
    {
        $quote = ['sourceWalletAccountId' => 'acct-1', 'amount' => '1000', 'currency' => 'TRY'];
        return [
            'end user id in a body' => [static fn (WalletPortalClient $p) => $p->quoteW2W($quote + ['endUserId' => 'eu-other'])],
            'identity id in a body' => [static fn (WalletPortalClient $p) => $p->quoteW2W($quote + ['customerIdentityId' => 'ci-other'])],
            'program id in a body' => [static fn (WalletPortalClient $p) => $p->quoteFees(['operationType' => 'W2W_TRANSFER', 'currency' => 'TRY', 'amount' => '1000', 'programId' => 'p-other'])],
            'a channel' => [static fn (WalletPortalClient $p) => $p->initiateW2W($quote + ['otpChannel' => 'SMS'], 'w2w-1')],
            'a code destination' => [static fn (WalletPortalClient $p) => $p->initiateW2W($quote + ['otpDestination' => '+905000000000'], 'w2w-1')],
            'a float amount' => [static fn (WalletPortalClient $p) => $p->quoteW2W(['amount' => 10.5] + $quote)],
            'a decimal amount' => [static fn (WalletPortalClient $p) => $p->quoteW2W(['amount' => '10.50'] + $quote)],
            'a money move without a key' => [static fn (WalletPortalClient $p) => $p->initiateW2W($quote, '')],
            'a short step-up key' => [static fn (WalletPortalClient $p) => $p->startOperationStepUp(self::OPERATION, 'pass', 'short')],
            'a step-up key with spaces' => [static fn (WalletPortalClient $p) => $p->startOperationStepUp(self::OPERATION, 'pass', 'has spaces in it')],
            'a missing required field' => [static fn (WalletPortalClient $p) => $p->startCardTopup(['amount' => '1000', 'currency' => 'TRY'], 'topup-1')],
            'loyalty balance without a program' => [static fn (WalletPortalClient $p) => $p->loyaltyBalance('')],
            'an unknown filter' => [static fn (WalletPortalClient $p) => $p->listOperations(['endUserId' => 'eu-other'])],
            'a blank path id' => [static fn (WalletPortalClient $p) => $p->getOperation(' ')],
            'a short phone verification key' => [static fn (WalletPortalClient $p) => $p->startPhoneVerification('tr', 'short-key')],
            'a phone verification code with letters' => [static fn (WalletPortalClient $p) => $p->completePhoneVerification(self::CHALLENGE, '12ab')],
            'an e-mail change without a request key' => [static fn (WalletPortalClient $p) => $p->startEmailChange('new@example.com', 'pass', 'short-key')],
            'an e-mail change to a non-address' => [static fn (WalletPortalClient $p) => $p->startEmailChange('not-an-address', 'pass', 'email-change-000000042')],
            'an e-mail change code of four digits' => [static fn (WalletPortalClient $p) => $p->completeEmailChange(self::CHALLENGE, '1234')],
        ];
    }

    /** @param callable(WalletPortalClient):mixed $call */
    #[\PHPUnit\Framework\Attributes\DataProvider('refused')]
    public function testRefusedBeforeAnythingIsSent(callable $call): void
    {
        try {
            $call($this->portal);
            $this->fail('expected a ConfigurationException');
        } catch (ConfigurationException $expected) {
            $this->assertSame(0, $this->kit->http->callCount());
        }
    }

    public function testWithoutAStoredSessionNothingIsSent(): void
    {
        $this->store->clear(self::KEY);

        $this->expectException(WalletCustomerSessionUnavailableException::class);
        try {
            $this->portal->balances();
        } finally {
            $this->assertSame(0, $this->kit->http->callCount());
        }
    }

    public function testEveryRouteStaysUnderTheCustomersOwnSurface(): void
    {
        foreach (WalletPortalRoutes::ROUTES as $name => $route) {
            $this->assertMatchesRegularExpression('#^/(me|fees|auth/email-change)(/|$)#', $route['path'], $name);
            $this->assertStringNotContainsString(':endUserId', $route['path'], $name);
        }
    }
}
