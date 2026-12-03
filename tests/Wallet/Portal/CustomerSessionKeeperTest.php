<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Tests\Wallet\Portal;

use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\WalletCustomerSessionBindingException;
use Lunixi\Sdk\Exception\WalletCustomerSessionEndedException;
use Lunixi\Sdk\Exception\WalletCustomerSessionUnavailableException;
use Lunixi\Sdk\Wallet\Portal\CustomerSessionKeeper;
use Lunixi\Sdk\Wallet\Portal\CustomerSessionLockInterface;
use Lunixi\Sdk\Wallet\Portal\InMemoryCustomerSessionLock;
use Lunixi\Sdk\Wallet\Portal\InMemoryCustomerTokenStore;
use PHPUnit\Framework\TestCase;

/**
 * Single-flight refresh of a customer session: one refresh per customer at a
 * time, the stored pair re-read under the lock, a reused or refused refresh
 * token clears the session.
 */
final class CustomerSessionKeeperTest extends TestCase
{
    private const KEY = '42';

    private PortalTestKit $kit;
    private InMemoryCustomerTokenStore $store;

    protected function setUp(): void
    {
        $this->kit = new PortalTestKit();
        $this->store = new InMemoryCustomerTokenStore();
    }

    /** @param (callable(int):void)|null $sleep */
    private function keeper(?CustomerSessionLockInterface $lock = null, ?callable $sleep = null): CustomerSessionKeeper
    {
        return new CustomerSessionKeeper(
            $this->kit->wallet->customerSessions,
            $this->store,
            $lock ?? new InMemoryCustomerSessionLock(static fn (): int => PortalTestKit::NOW),
            static fn (): int => PortalTestKit::NOW,
            $sleep ?? static function (int $microseconds): void {
            }
        );
    }

    public function testAValidAccessTokenIsUsedWithoutARequest(): void
    {
        $this->store->save(self::KEY, PortalTestKit::tokens('a', PortalTestKit::NOW + 600));

        $this->assertSame('at_cust_a', $this->keeper()->accessToken(self::KEY));
        $this->assertSame(0, $this->kit->http->callCount());
    }

    public function testAnExpiredAccessTokenIsRefreshedOnceAndTheNewPairStored(): void
    {
        $this->store->save(self::KEY, PortalTestKit::tokens('a', PortalTestKit::NOW + 10));
        $this->kit->http->pushJson(200, PortalTestKit::rotated('b'));

        $this->assertSame('at_cust_b', $this->keeper()->accessToken(self::KEY));

        $this->assertSame(1, $this->kit->http->callCount());
        $this->assertSame('{"refreshToken":"at_custr_a"}', $this->kit->http->lastCall()['body']);
        $stored = $this->store->load(self::KEY);
        $this->assertNotNull($stored);
        $this->assertSame('at_custr_b', $stored->refreshToken());
        $this->assertSame(PortalTestKit::NOW + 900, $stored->accessExpiresAt());
    }

    public function testWhileAnotherRequestRefreshesItsPairIsUsedAndNothingIsSent(): void
    {
        $this->store->save(self::KEY, PortalTestKit::tokens('a', PortalTestKit::NOW - 1));
        $lock = new InMemoryCustomerSessionLock(static fn (): int => PortalTestKit::NOW);
        $this->assertTrue($lock->acquire(self::KEY, 20), 'the other request holds the lock');
        $store = $this->store;
        $sleep = static function (int $microseconds) use ($store): void {
            // The other request finishes its refresh while this one waits.
            $store->save(self::KEY, PortalTestKit::tokens('other', PortalTestKit::NOW + 900));
        };

        $this->assertSame('at_cust_other', $this->keeper($lock, $sleep)->accessToken(self::KEY));
        $this->assertSame(0, $this->kit->http->callCount(), 'the old refresh token is never sent in parallel');
    }

    public function testALockThatIsNeverFreedIsBusyNotAParallelRefresh(): void
    {
        $this->store->save(self::KEY, PortalTestKit::tokens('a', PortalTestKit::NOW - 1));
        $lock = new InMemoryCustomerSessionLock(static fn (): int => PortalTestKit::NOW);
        $lock->acquire(self::KEY, 600);

        try {
            $this->keeper($lock)->accessToken(self::KEY);
            $this->fail('expected busy');
        } catch (WalletCustomerSessionUnavailableException $e) {
            $this->assertTrue($e->isBusy());
        }
        $this->assertSame(0, $this->kit->http->callCount());
        $this->assertNotNull($this->store->load(self::KEY), 'the pair is kept');
    }

    public function testAPairRotatedBeforeTheLockWasTakenIsNotRefreshedAgain(): void
    {
        $stale = PortalTestKit::tokens('a', PortalTestKit::NOW - 1);
        $this->store->save(self::KEY, $stale);
        $store = $this->store;
        // The lock is free, but by the time it is taken another request has rotated the pair.
        $lock = new class ($store) implements CustomerSessionLockInterface {
            private InMemoryCustomerTokenStore $store;
            public function __construct(InMemoryCustomerTokenStore $store) { $this->store = $store; }
            public function acquire(string $customerKey, int $ttlSeconds): bool
            {
                $this->store->save($customerKey, PortalTestKit::tokens('rotated', PortalTestKit::NOW + 900));
                return true;
            }
            public function release(string $customerKey): void {}
        };

        $this->assertSame('at_cust_rotated', $this->keeper($lock)->accessToken(self::KEY));
        $this->assertSame(0, $this->kit->http->callCount());
    }

    public function testAReusedRefreshTokenClearsTheSession(): void
    {
        $this->store->save(self::KEY, PortalTestKit::tokens('a', PortalTestKit::NOW - 1));
        $this->kit->http->pushJson(401, PortalTestKit::error('AUTH_REFRESH_REUSED'));

        $this->expectException(WalletCustomerSessionEndedException::class);
        try {
            $this->keeper()->accessToken(self::KEY);
        } finally {
            $this->assertNull($this->store->load(self::KEY));
            $this->assertSame(1, $this->kit->http->callCount());
        }
    }

    public function testABindingMismatchClearsTheSession(): void
    {
        $this->store->save(self::KEY, PortalTestKit::tokens('a', PortalTestKit::NOW - 1));
        $this->kit->http->pushJson(401, PortalTestKit::error('AUTH_SESSION_BINDING_MISMATCH'));

        $this->expectException(WalletCustomerSessionBindingException::class);
        try {
            $this->keeper()->accessToken(self::KEY);
        } finally {
            $this->assertNull($this->store->load(self::KEY));
        }
    }

    public function testAServerErrorKeepsThePairAndReleasesTheLock(): void
    {
        $this->store->save(self::KEY, PortalTestKit::tokens('a', PortalTestKit::NOW - 1));
        $lock = new InMemoryCustomerSessionLock(static fn (): int => PortalTestKit::NOW);
        $this->kit->http->pushJson(502, PortalTestKit::error('UPSTREAM'));

        try {
            $this->keeper($lock)->accessToken(self::KEY);
            $this->fail('expected the gateway error');
        } catch (ApiException $e) {
            $this->assertSame(502, $e->getStatusCode());
        }
        $this->assertNotNull($this->store->load(self::KEY));
        $this->assertTrue($lock->acquire(self::KEY, 1), 'released');
        $this->assertSame(1, $this->kit->http->callCount(), 'a refresh is never re-sent');
    }

    public function testARefreshAlreadyRunningElsewhereIsBusyAndKeepsThePair(): void
    {
        $this->store->save(self::KEY, PortalTestKit::tokens('a', PortalTestKit::NOW - 1));
        $this->kit->http->pushJson(409, PortalTestKit::error('AUTH_REFRESH_IN_PROGRESS'));

        try {
            $this->keeper()->accessToken(self::KEY);
            $this->fail('expected busy');
        } catch (WalletCustomerSessionUnavailableException $e) {
            $this->assertTrue($e->isBusy());
        }
        $this->assertNotNull($this->store->load(self::KEY));
    }

    public function testAnExpiredRefreshTokenEndsTheSessionWithoutARequest(): void
    {
        $this->store->save(self::KEY, PortalTestKit::tokens('a', PortalTestKit::NOW - 100, PortalTestKit::NOW - 1));

        $this->expectException(WalletCustomerSessionEndedException::class);
        try {
            $this->keeper()->accessToken(self::KEY);
        } finally {
            $this->assertSame(0, $this->kit->http->callCount());
            $this->assertNull($this->store->load(self::KEY));
        }
    }

    public function testNoStoredSessionIsMissing(): void
    {
        try {
            $this->keeper()->accessToken(self::KEY);
            $this->fail('expected missing');
        } catch (WalletCustomerSessionUnavailableException $e) {
            $this->assertFalse($e->isBusy());
        }
        $this->assertFalse($this->keeper()->hasSession(self::KEY));
    }

    public function testARejectedTokenIsRefreshedEvenBeforeItsClockExpiry(): void
    {
        $this->store->save(self::KEY, PortalTestKit::tokens('a', PortalTestKit::NOW + 600));
        $this->kit->http->pushJson(200, PortalTestKit::rotated('b'));

        $this->assertSame('at_cust_b', $this->keeper()->refreshAfterRejection(self::KEY, 'at_cust_a'));
        $this->assertSame(1, $this->kit->http->callCount());
    }
}
