<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Tests\Payment;

use Lunixi\Sdk\Payment\PaymentAction;
use PHPUnit\Framework\TestCase;

/**
 * Continue on phone (QR): REDIRECT actions may carry `handoff`, a short link
 * for a QR code, next to `redirect.url`.
 */
final class PaymentActionHandoffTest extends TestCase
{
    public function testHandoffIsReadFromARedirectAction(): void
    {
        $action = new PaymentAction([
            'id' => 'act_1',
            'type' => 'REDIRECT',
            'expiresAt' => '2030-01-01T10:10:00Z',
            'redirect' => ['url' => 'https://bank.example/consent'],
            'handoff' => [
                'url' => 'https://api.lunixi.com/api/v1/t/AB2CD3EF45',
                'expiresAt' => '2030-01-01T10:10:00Z',
                'status' => 'HANDOFF_OPENED',
            ],
        ]);

        self::assertSame('https://bank.example/consent', $action->redirectUrl());
        self::assertSame([
            'url' => 'https://api.lunixi.com/api/v1/t/AB2CD3EF45',
            'expiresAt' => '2030-01-01T10:10:00Z',
            'status' => 'HANDOFF_OPENED',
        ], $action->handoff());
    }

    public function testMissingStatusDefaultsToWaiting(): void
    {
        $action = new PaymentAction([
            'type' => 'REDIRECT',
            'handoff' => ['url' => 'https://api.lunixi.com/api/v1/t/AB2CD3EF45', 'expiresAt' => '2030-01-01T10:10:00Z'],
        ]);

        self::assertSame('WAITING', $action->handoff()['status'] ?? null);
    }

    public function testNoHandoffWithoutAUrl(): void
    {
        self::assertNull((new PaymentAction(['type' => 'REDIRECT']))->handoff());
        self::assertNull((new PaymentAction(['type' => 'REDIRECT', 'handoff' => ['url' => '']]))->handoff());
        self::assertNull((new PaymentAction(['type' => 'REDIRECT', 'handoff' => 'x']))->handoff());
    }
}
