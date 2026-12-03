<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Tests\Payment;

use Lunixi\Sdk\ApiClient;
use Lunixi\Sdk\Auth\Ed25519Signer;
use Lunixi\Sdk\Auth\InMemoryTokenStore;
use Lunixi\Sdk\Auth\TokenManager;
use Lunixi\Sdk\Configuration;
use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Payment\CreateIntentRequest;
use Lunixi\Sdk\Payment\PaymentClient;
use Lunixi\Sdk\Payment\RefundToWalletEligibility;
use Lunixi\Sdk\Tests\Support\FakeHttpClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** refundToWallet() / refundToWalletEligibility(): field allow-list, money strings, idempotency. */
final class RefundToWalletTest extends TestCase
{
    /** @return array{0:PaymentClient,1:FakeHttpClient} */
    private function make(): array
    {
        $keys = Ed25519Signer::generateKeyPair();
        $config = new Configuration([
            'baseUrl' => 'https://gw.example.com',
            'keyId' => 'kid_1',
            'privateKey' => $keys['privateKey'],
            'maxRetries' => 0,
        ]);
        $signer = new Ed25519Signer($keys['privateKey']);
        $http = new FakeHttpClient();
        $store = new InMemoryTokenStore();
        $store->set($config->tokenCacheKey(), 'bearer_x', 3600);

        return [new PaymentClient(new ApiClient($config, $signer, new TokenManager($config, $signer, $http, $store), $http)), $http];
    }

    public function testSendsOnlyAllowedFieldsWithIdempotencyKey(): void
    {
        [$payments, $http] = $this->make();
        $http->pushJson(200, ['success' => true, 'data' => ['id' => 'pi_1', 'status' => 'REFUNDED']]);

        $result = $payments->refundToWallet('pi_1', [
            'amount' => '2500',
            'reason' => 'store credit',
            'programId' => 'prog-1',
            'customerId' => 'wp:site:42',
        ], 'wc-refund-wallet-10-77');

        self::assertSame('REFUNDED', $result->status());
        $call = $http->lastCall();
        self::assertSame('POST', $call['method']);
        self::assertStringEndsWith('/api/v1/payments/pi_1/refund-to-wallet', $call['url']);
        self::assertSame('wc-refund-wallet-10-77', $call['headers']['Idempotency-Key']);
        self::assertSame(
            ['amount' => '2500', 'reason' => 'store credit', 'programId' => 'prog-1', 'customerId' => 'wp:site:42'],
            json_decode((string) $call['body'], true)
        );
    }

    public function testOmittedAmountRefundsTheRemainder(): void
    {
        [$payments, $http] = $this->make();
        $http->pushJson(200, ['success' => true, 'data' => ['id' => 'pi_1', 'status' => 'REFUNDED']]);

        $payments->refundToWallet('pi_1', ['customerId' => 'wp:site:42'], 'key-1');

        self::assertSame(['customerId' => 'wp:site:42'], json_decode((string) $http->lastCall()['body'], true));
    }

    /** @return iterable<string,array{0:array<string,mixed>}> */
    public static function refusedBodies(): iterable
    {
        yield 'unknown field' => [['customerId' => 'c', 'phone' => '+905321112233']];
        yield 'tenant smuggled' => [['tenantId' => 't']];
        yield 'end user smuggled' => [['endUserId' => 'eu-1']];
        yield 'numeric amount' => [['amount' => 2500]];
        yield 'float amount' => [['amount' => 25.0]];
        yield 'zero amount' => [['amount' => '0']];
        yield 'decimal amount' => [['amount' => '25.00']];
        yield 'null amount' => [['amount' => null]];
        yield 'empty customer id' => [['customerId' => '']];
        yield 'array customer id' => [['customerId' => ['x']]];
        yield 'null program' => [['programId' => null]];
    }

    /** @param array<string,mixed> $request */
    #[DataProvider('refusedBodies')]
    public function testRefusedBeforeSending(array $request): void
    {
        [$payments, $http] = $this->make();

        try {
            $payments->refundToWallet('pi_1', $request, 'key-1');
            self::fail('Accepted an invalid refund-to-wallet body.');
        } catch (ConfigurationException $expected) {
            self::assertSame(0, $http->callCount());
        }
    }

    public function testIdempotencyKeyAndIntentAreRequired(): void
    {
        [$payments, $http] = $this->make();
        foreach ([['pi_1', ' '], ['', 'key-1']] as [$intent, $key]) {
            try {
                $payments->refundToWallet($intent, ['customerId' => 'c'], $key);
                self::fail('Sent without an intent id or Idempotency-Key.');
            } catch (ConfigurationException $expected) {
                self::assertSame(0, $http->callCount());
            }
        }
    }

    public function testEligibilityPostsCustomerIdAndReadsTheView(): void
    {
        [$payments, $http] = $this->make();
        $http->pushJson(200, [
            'success' => true, 'code' => 'OK', 'eligible' => true, 'matchedBy' => 'CUSTOMER_ID',
            'matchStrength' => 'STRONG', 'maskedTarget' => 'A*** Y***', 'defaultDestination' => 'CARD', 'reason' => '',
        ]);

        $view = $payments->refundToWalletEligibility('pi_1', ['customerId' => 'wp:site:42', 'programId' => 'prog-1']);

        self::assertTrue($view->eligible());
        self::assertSame(RefundToWalletEligibility::MATCH_STRONG, $view->matchStrength());
        self::assertSame('A*** Y***', $view->maskedTarget());
        self::assertSame('CARD', $view->defaultDestination());
        $call = $http->lastCall();
        self::assertStringEndsWith('/api/v1/payments/pi_1/refund-to-wallet/eligibility', $call['url']);
        self::assertStringNotContainsString('wp:site:42', $call['url']);
        self::assertArrayNotHasKey('Idempotency-Key', $call['headers']);
        self::assertSame(['customerId' => 'wp:site:42', 'programId' => 'prog-1'], json_decode((string) $call['body'], true));
    }

    public function testEligibilityWithoutFieldsSendsAnEmptyObject(): void
    {
        [$payments, $http] = $this->make();
        $http->pushJson(200, ['data' => ['eligible' => false, 'reason' => 'WALLET_REQUIRES_LIVE_PAYMENT']]);

        $view = $payments->refundToWalletEligibility('pi_1');

        self::assertFalse($view->eligible());
        self::assertSame(RefundToWalletEligibility::REASON_REQUIRES_LIVE_PAYMENT, $view->reason());
        self::assertSame('{}', $http->lastCall()['body']);
    }

    public function testEligibilityRefusesRefundFields(): void
    {
        [$payments, $http] = $this->make();
        foreach ([['amount' => '100'], ['reason' => 'x'], ['customerId' => 7]] as $request) {
            try {
                $payments->refundToWalletEligibility('pi_1', $request);
                self::fail('Accepted a field outside the eligibility allow-list.');
            } catch (ConfigurationException $expected) {
                self::assertSame(0, $http->callCount());
            }
        }
    }

    public function testIntentRequestCarriesTheCardUserKey(): void
    {
        $body = (new CreateIntentRequest('1000', 'TRY', 'WC-1'))->withCardUserKey('wp:site:42')->toArray();

        self::assertSame('wp:site:42', $body['cardUserKey']);
        self::assertArrayNotHasKey('customerId', $body);
    }
}
