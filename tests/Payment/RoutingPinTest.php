<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Tests\Payment;

use Lunixi\Sdk\ApiClient;
use Lunixi\Sdk\Auth\Ed25519Signer;
use Lunixi\Sdk\Auth\InMemoryTokenStore;
use Lunixi\Sdk\Auth\TokenManager;
use Lunixi\Sdk\Configuration;
use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Payment\Address;
use Lunixi\Sdk\Payment\BasketItem;
use Lunixi\Sdk\Payment\Buyer;
use Lunixi\Sdk\Payment\CardDetails;
use Lunixi\Sdk\Payment\CreateIntentRequest;
use Lunixi\Sdk\Payment\CreatePaymentLinkRequest;
use Lunixi\Sdk\Payment\DirectMethodPaymentRequest;
use Lunixi\Sdk\Payment\InstallmentOptionsRequest;
use Lunixi\Sdk\Payment\MethodPaymentResult;
use Lunixi\Sdk\Payment\PaymentClient;
use Lunixi\Sdk\Payment\PaymentConnection;
use Lunixi\Sdk\Payment\PaymentConnectionEvents;
use Lunixi\Sdk\Payment\PaymentConnectionStatus;
use Lunixi\Sdk\Payment\PaymentConnectionStatusChanged;
use Lunixi\Sdk\Payment\PaymentLinkClient;
use Lunixi\Sdk\Payment\PaymentLinkUsage;
use Lunixi\Sdk\Payment\PaymentMethod;
use Lunixi\Sdk\Payment\RoutingPin;
use Lunixi\Sdk\Payment\RoutingPinErrorCode;
use Lunixi\Sdk\Payment\RoutingPinMismatch;
use Lunixi\Sdk\Payment\RoutingPinMode;
use Lunixi\Sdk\Payment\RoutingPinOutcome;
use Lunixi\Sdk\Payment\RoutingPinReason;
use Lunixi\Sdk\Payment\RoutingPinResult;
use Lunixi\Sdk\Payment\SplitPaymentRequest;
use Lunixi\Sdk\Subscription\CreateSubscriptionRequest;
use Lunixi\Sdk\Subscription\SubscriptionClient;
use Lunixi\Sdk\Subscription\SubscriptionEvents;
use Lunixi\Sdk\Subscription\SubscriptionRouting;
use Lunixi\Sdk\Subscription\SubscriptionRoutingPinBlocked;
use Lunixi\Sdk\Tests\Support\FakeHttpClient;
use PHPUnit\Framework\TestCase;

/**
 * Routing pin (`routing: { providerCode?, credentialId?, mode? }`) on the
 * payment bodies and GET /payments/connections.
 */
final class RoutingPinTest extends TestCase
{
    private const CREDENTIAL_ID = '8b1f0c3a-2d4e-4f6a-9b8c-1d2e3f4a5b6c';

    /** @return array{0:ApiClient,1:FakeHttpClient} */
    private function api(): array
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

        return [new ApiClient($config, $signer, $tokens, $http), $http];
    }

    private static function order(DirectMethodPaymentRequest $request): DirectMethodPaymentRequest
    {
        return $request
            ->withBuyer(new Buyer([
                'name' => 'Ada', 'surname' => 'Yilmaz', 'identityNumber' => '11111111111',
                'email' => 'ada@example.com', 'gsmNumber' => '+905350000000', 'city' => 'Istanbul',
                'country' => 'Turkey', 'zipCode' => '34000', 'ip' => '203.0.113.10',
            ]))
            ->withBillingAddress(new Address([
                'address' => 'Example Street 1', 'zipCode' => '34000', 'contactName' => 'Ada Yilmaz',
                'city' => 'Istanbul', 'country' => 'Turkey',
            ]))
            ->withBasketItems([new BasketItem(['id' => 'SKU-1', 'price' => '10000', 'name' => 'Demo', 'category1' => 'Demo', 'itemType' => BasketItem::TYPE_VIRTUAL])]);
    }

    private static function card(): CardDetails
    {
        return new CardDetails([
            'cardHolderName' => 'Ada Yilmaz', 'cardNumber' => '5400000000000004',
            'expireMonth' => '12', 'expireYear' => '30', 'cvcNumber' => '123',
        ]);
    }

    public function testValueSetsMatchTheContract(): void
    {
        $this->assertSame(['PREFER', 'STRICT'], RoutingPinMode::ALL);
        $this->assertSame('APPLIED', RoutingPinOutcome::APPLIED);
        $this->assertSame('FALLBACK', RoutingPinOutcome::FALLBACK);
        $this->assertSame('REWARD_BINDING', RoutingPinReason::REWARD_BINDING);
        $this->assertSame('payment.routing.pin_not_eligible', RoutingPinErrorCode::PIN_NOT_ELIGIBLE);
        $this->assertSame('installment.quote.pin_mismatch', RoutingPinErrorCode::INSTALLMENT_QUOTE_PIN_MISMATCH);
        $this->assertSame('payment.routing.pin_violation', RoutingPinErrorCode::PIN_VIOLATION);
        $this->assertSame('ENVIRONMENT', RoutingPinMismatch::ENVIRONMENT);
        $this->assertSame('payment.connection.status_changed', PaymentConnectionEvents::STATUS_CHANGED);
        $this->assertSame('MAINTENANCE', PaymentConnectionStatus::MAINTENANCE);
        $this->assertSame('DELETED', PaymentConnectionStatus::DELETED);
        $this->assertSame('subscription.routing_pin_blocked', SubscriptionEvents::ROUTING_PIN_BLOCKED);
        $this->assertContains('routing', PaymentMethod::DIRECT_METHOD_PAYMENT_FIELDS);
        $this->assertContains('routing', SplitPaymentRequest::LEG_FIELDS);
        $this->assertSame(['environment'], CreatePaymentLinkRequest::CREATE_ONLY_FIELDS);
    }

    /** The Node SDK is the reference: the same field and value lists. */
    public function testListsMatchTheNodeSdk(): void
    {
        if (!is_file(__DIR__ . '/../../../node/src/payment/routing-pin-values.js')) {
            $this->markTestSkipped('Parity with the Node SDK is checked in the Lunixi monorepo only.');
        }
        $node = (string) file_get_contents(__DIR__ . '/../../../node/src/payment/routing-pin-values.js');
        $this->assertStringContainsString("const ROUTING_PIN_FIELDS = freeze(['providerCode', 'credentialId', 'mode']);", $node);
        foreach (PaymentConnection::FIELDS as $field) {
            $this->assertStringContainsString("'{$field}',", $node);
        }
        foreach ((new \ReflectionClass(RoutingPinReason::class))->getConstants() as $name => $value) {
            $this->assertStringContainsString("{$name}: '{$value}'", $node);
        }
        foreach ((new \ReflectionClass(RoutingPinErrorCode::class))->getConstants() as $name => $value) {
            $this->assertStringContainsString("{$name}: '{$value}'", $node);
        }
        foreach ((new \ReflectionClass(RoutingPinMismatch::class))->getConstants() as $name => $value) {
            $this->assertStringContainsString("{$name}: '{$value}'", $node);
        }
        foreach (PaymentConnectionStatusChanged::FIELDS as $field) {
            $this->assertStringContainsString("'{$field}',", $node);
        }
        $subscriptions = (string) file_get_contents(__DIR__ . '/../../../node/src/subscriptions/subscriptions-values.js');
        $this->assertStringContainsString("const SUBSCRIPTION_ROUTING_FIELDS = freeze(['requested', 'blocked']);", $subscriptions);
        $this->assertStringContainsString("const SUBSCRIPTION_ROUTING_BLOCK_FIELDS = freeze(['code', 'reason', 'at']);", $subscriptions);
        $this->assertStringContainsString(
            "const SUBSCRIPTION_ROUTING_PIN_BLOCKED_FIELDS = freeze(['" . implode("', '", SubscriptionRoutingPinBlocked::FIELDS) . "']);",
            $subscriptions
        );
        $this->assertSame(['requested', 'blocked'], SubscriptionRouting::FIELDS);
        $this->assertSame(['code', 'reason', 'at'], SubscriptionRouting::BLOCK_FIELDS);
    }

    public function testPinIsValidatedBeforeSending(): void
    {
        foreach ([[null, null, null], ['has space', null, null], [null, 'not-a-uuid', null], ['PROVIDER_A', null, 'strict']] as [$provider, $credential, $mode]) {
            try {
                new RoutingPin($provider, $credential, $mode);
                $this->fail('expected ConfigurationException');
            } catch (ConfigurationException $expected) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectException(ConfigurationException::class);
        RoutingPin::fromArray(['providerCode' => 'PROVIDER_A', 'extra' => 'x']);
    }

    public function testCardPaymentCarriesThePinAndUnpinnedBodyHasNone(): void
    {
        $pinned = self::order(new DirectMethodPaymentRequest('10000', 'TRY', 'ORD-PIN-1'))
            ->withCard(self::card())
            ->withRouting(RoutingPin::credential(self::CREDENTIAL_ID, RoutingPinMode::STRICT))
            ->toArray();
        $this->assertSame(['credentialId' => self::CREDENTIAL_ID, 'mode' => 'STRICT'], $pinned['routing']);

        $plain = self::order(new DirectMethodPaymentRequest('10000', 'TRY', 'ORD-PIN-2'))->withCard(self::card())->toArray();
        $this->assertArrayNotHasKey('routing', $plain);
    }

    public function testBlockProviderMustEqualPinProvider(): void
    {
        $wallet = self::order(new DirectMethodPaymentRequest('10000', 'TRY', 'ORD-PIN-3'))
            ->withMethodFields(PaymentMethod::WALLET, 'PROVIDER_A')
            ->withRouting(RoutingPin::provider('PROVIDER_B'));
        $this->expectException(ConfigurationException::class);
        $wallet->toArray();
    }

    public function testBankTransferTakesNoPin(): void
    {
        $transfer = self::order(new DirectMethodPaymentRequest('10000', 'TRY', 'ORD-PIN-4'))
            ->withMethodFields(PaymentMethod::BANK_TRANSFER, null, ['bankCode' => '9999'])
            ->withRouting(RoutingPin::credential(self::CREDENTIAL_ID));
        $this->expectException(ConfigurationException::class);
        $transfer->toArray();
    }

    public function testIntentInstallmentLinkSubscriptionAndSplitCarryThePin(): void
    {
        $pin = RoutingPin::provider('PROVIDER_A', RoutingPinMode::PREFER);
        $expected = ['providerCode' => 'PROVIDER_A', 'mode' => 'PREFER'];

        $this->assertSame($expected, (new CreateIntentRequest('10000', 'TRY', 'ORD-PIN-5'))->withRouting($pin)->toArray()['routing']);
        $this->assertSame($expected, (new InstallmentOptionsRequest('10000', 'TRY'))->withRouting($pin)->toArray()['routing']);
        $link = CreatePaymentLinkRequest::fixed(PaymentLinkUsage::SINGLE_USE, '10000', 'TRY', 'Order')
            ->withRouting($pin)->withCheckout(true)->toArray();
        $this->assertArrayNotHasKey('routing', $link);
        $this->assertSame($expected, $link['checkout']['routing']);
        $this->assertTrue($link['checkout']['requireThreeDs']);
        $this->assertSame($expected, (new CreateSubscriptionRequest('cus_1', 'plan_1', 'sub-pin-key-0001'))->withRouting($pin)->toArray()['routing']);

        $split = (new SplitPaymentRequest('10000', 'TRY', 'owner-1'))
            ->addCardLeg('stored-card-1', '6000', false, null, null, RoutingPin::credential(self::CREDENTIAL_ID, RoutingPinMode::STRICT))
            ->addMethodLeg(PaymentMethod::MOBILE_BILLING, 'PROVIDER_A', '4000', [], RoutingPin::credential(self::CREDENTIAL_ID));
        $legs = (new \ReflectionProperty($split, 'legs'))->getValue($split);
        $this->assertSame(['credentialId' => self::CREDENTIAL_ID, 'mode' => 'STRICT'], $legs[0]['routing']);
        $this->assertSame(['credentialId' => self::CREDENTIAL_ID], $legs[1]['routing']);

        $this->expectException(ConfigurationException::class);
        (new SplitPaymentRequest('10000', 'TRY', 'owner-1'))
            ->addMethodLeg(PaymentMethod::MOBILE_BILLING, 'PROVIDER_A', '4000', [], RoutingPin::provider('PROVIDER_B'));
    }

    public function testResponseCarriesTheRoutingResult(): void
    {
        $result = new MethodPaymentResult(['data' => [
            'paymentId' => 'p1', 'status' => 'CAPTURED', 'paymentMethod' => 'CARD',
            'routing' => ['requested' => ['credentialId' => self::CREDENTIAL_ID, 'mode' => 'PREFER'], 'outcome' => 'FALLBACK', 'reason' => 'MAINTENANCE'],
        ]]);
        $routing = $result->routing();
        $this->assertNotNull($routing);
        $this->assertTrue($routing->isFallback());
        $this->assertSame('MAINTENANCE', $routing->reason());
        $this->assertSame(['credentialId' => self::CREDENTIAL_ID, 'mode' => 'PREFER'], $routing->requested());
        $this->assertNull((new MethodPaymentResult(['data' => ['paymentId' => 'p2']]))->routing());
    }

    public function testPaymentLinkUpdateTakesThePinInCheckout(): void
    {
        [$api, $http] = $this->api();
        $http->pushJson(200, ['status' => 'success', 'code' => 'SUCCESS', 'data' => ['id' => 'link-1']]);
        $links = new PaymentLinkClient($api);
        $links->update('link-1', 1, ['checkout' => ['requireThreeDs' => false, 'paymentMethods' => [], 'routing' => RoutingPin::credential(self::CREDENTIAL_ID)]]);
        $body = json_decode((string) $http->lastCall()['body'], true);
        $this->assertSame(['credentialId' => self::CREDENTIAL_ID], $body['checkout']['routing']);

        $this->expectException(ConfigurationException::class);
        $links->update('link-1', 1, ['routing' => ['credentialId' => self::CREDENTIAL_ID]]);
    }

    public function testInstallmentQuoteCarriesTheRoutingResult(): void
    {
        $routing = RoutingPinResult::fromData([
            'binding' => false,
            'routing' => ['requested' => ['providerCode' => null, 'credentialId' => self::CREDENTIAL_ID, 'mode' => 'STRICT'], 'outcome' => null, 'reason' => 'MAINTENANCE'],
        ]);
        $this->assertNotNull($routing);
        $this->assertNull($routing->outcome());
        $this->assertFalse($routing->isApplied());
        $this->assertSame('MAINTENANCE', $routing->reason());
        $this->assertSame(['credentialId' => self::CREDENTIAL_ID, 'mode' => 'STRICT'], $routing->requested());
    }

    public function testConnectionStatusChangedCarriesTheWholePayload(): void
    {
        $change = new PaymentConnectionStatusChanged([
            'credentialId' => self::CREDENTIAL_ID, 'merchantId' => 'm-1', 'providerCode' => 'PROVIDER_A',
            'displayName' => 'Next-day settlement', 'environment' => 'LIVE', 'status' => 'DELETED', 'previousStatus' => 'ACTIVE',
        ]);
        $this->assertSame(PaymentConnectionStatusChanged::FIELDS, array_keys($change->raw()));
        $this->assertTrue($change->isDeleted());
        $this->assertSame('ACTIVE', $change->previousStatus());
        $this->assertSame('LIVE', $change->environment());
        $this->assertSame('Next-day settlement', $change->displayName());
    }

    public function testSubscriptionUpdateRoutingSendsAPinOrNull(): void
    {
        [$api, $http] = $this->api();
        $answer = ['status' => 'success', 'code' => 'SUCCESS', 'data' => [
            'id' => 'sub_1', 'status' => 'PAST_DUE',
            'routing' => [
                'requested' => ['providerCode' => null, 'credentialId' => self::CREDENTIAL_ID, 'mode' => 'STRICT'],
                'blocked' => ['code' => 'payment.routing.pin_not_eligible', 'reason' => 'TWO_D_NOT_SUPPORTED', 'at' => '2026-11-25T10:00:00.000Z'],
            ],
        ]];
        $http->pushJson(200, $answer);
        $http->pushJson(200, $answer);
        $client = new SubscriptionClient($api);

        $subscription = $client->updateRouting('sub_1', RoutingPin::credential(self::CREDENTIAL_ID, RoutingPinMode::STRICT), 'new account');
        $first = $http->lastCall();
        $client->updateRouting('sub_1', null);

        $this->assertSame('POST', $first['method']);
        $this->assertSame('https://gw.example.com/api/v1/subscriptions/subscriptions/sub_1/routing', $first['url']);
        $this->assertSame(['routing' => ['credentialId' => self::CREDENTIAL_ID, 'mode' => 'STRICT'], 'reason' => 'new account'], json_decode((string) $first['body'], true));
        $this->assertSame(['routing' => null], json_decode((string) $http->lastCall()['body'], true));
        $routing = $subscription->routing();
        $this->assertNotNull($routing);
        $this->assertTrue($routing->isBlocked());
        $this->assertSame('payment.routing.pin_not_eligible', $routing->blockCode());
        $this->assertSame('TWO_D_NOT_SUPPORTED', $routing->blockReason());
        $this->assertSame(['credentialId' => self::CREDENTIAL_ID, 'mode' => 'STRICT'], $routing->requested());
    }

    public function testConnectionsListIsASignedGetWithTheMethodFilter(): void
    {
        [$api, $http] = $this->api();
        $row = [
            'credentialId' => self::CREDENTIAL_ID, 'providerCode' => 'PROVIDER_A', 'providerName' => 'Provider A',
            'displayName' => 'Blocked settlement', 'paymentMethods' => ['CARD'], 'environment' => 'LIVE', 'status' => 'ACTIVE',
            'supports2D' => true, 'supports3DS' => true, 'installment' => true, 'currencies' => ['TRY'],
        ];
        $http->pushJson(200, ['status' => 'success', 'code' => 'SUCCESS', 'data' => ['connections' => [$row]]]);

        $list = (new PaymentClient($api))->connections()->list('QR');

        $call = $http->lastCall();
        $this->assertSame('GET', $call['method']);
        $this->assertSame('https://gw.example.com/api/v1/payments/connections?paymentMethod=QR_CODE', $call['url']);
        $this->assertArrayHasKey('X-Signature', $call['headers']);
        $this->assertSame(array_keys($row), PaymentConnection::FIELDS);
        $connection = $list->find(self::CREDENTIAL_ID);
        $this->assertNotNull($connection);
        $this->assertTrue($connection->isActive());
        $this->assertSame(['credentialId' => self::CREDENTIAL_ID, 'mode' => 'STRICT'], $connection->pin(RoutingPinMode::STRICT)->toArray());
    }
}
