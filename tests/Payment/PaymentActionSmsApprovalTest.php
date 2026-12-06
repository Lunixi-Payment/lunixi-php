<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Tests\Payment;

use Lunixi\Sdk\Payment\PaymentAction;
use PHPUnit\Framework\TestCase;

/**
 * Mobile billing approved by SMS reply: an APP_APPROVAL action carries
 * `smsApproval` with the masked line and the deadline.
 */
final class PaymentActionSmsApprovalTest extends TestCase
{
    public function testSmsApprovalIsReadFromAnAppApprovalAction(): void
    {
        $action = new PaymentAction([
            'id' => 'act_1',
            'type' => 'APP_APPROVAL',
            'smsApproval' => ['maskedTarget' => '55****67', 'expiresAt' => '2030-01-01T10:05:00Z'],
        ]);

        self::assertSame(['maskedTarget' => '55****67', 'expiresAt' => '2030-01-01T10:05:00Z'], $action->smsApproval());
    }

    public function testNoSmsApprovalWhenAbsentOrMalformed(): void
    {
        self::assertNull((new PaymentAction(['type' => 'APP_APPROVAL']))->smsApproval());
        self::assertNull((new PaymentAction(['type' => 'APP_APPROVAL', 'smsApproval' => 'x']))->smsApproval());
    }
}
