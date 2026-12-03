<?php

declare(strict_types=1);

namespace Lunixi\Sdk\BankConnect;

use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Webhook\WebhookEvent;

/**
 * The `data` of a verified `bank_pos.day_closed` webhook: a POS account's day closed.
 *
 *     $event = $lunixi->webhooks()->verify($rawBody, $headers, $secret);
 *     if ($event->type() === BankPosEvents::DAY_CLOSED) {
 *         $day = BankPosDayClosed::fromEvent($event);
 *     }
 *
 * Amounts are canonical integer strings in minor units.
 */
final class BankPosDayClosed extends BankConnectResource
{
    /** @throws ConfigurationException When the event is of another type. */
    public static function fromEvent(WebhookEvent $event): self
    {
        if ($event->type() !== BankPosEvents::DAY_CLOSED) {
            throw new ConfigurationException(sprintf(
                "Expected a '%s' event, got '%s'.",
                BankPosEvents::DAY_CLOSED,
                $event->type()
            ));
        }

        return new self($event->data());
    }

    public function posAccountId(): string
    {
        return $this->str('acquiringAccountId');
    }

    public function connectionId(): string
    {
        return $this->str('connectionId');
    }

    public function bankEftCode(): string
    {
        return $this->str('bankEftCode');
    }

    public function bankName(): string
    {
        return $this->str('bankName');
    }

    public function merchantNumber(): string
    {
        return $this->str('merchantNumber');
    }

    /** YYYY-MM-DD, Turkey time. */
    public function businessDate(): string
    {
        return $this->str('businessDate');
    }

    public function saleCount(): int
    {
        return $this->int('saleCount');
    }

    public function saleAmountMinor(): string
    {
        return $this->money('saleAmountMinor');
    }

    public function refundCount(): int
    {
        return $this->int('refundCount');
    }

    public function refundAmountMinor(): string
    {
        return $this->money('refundAmountMinor');
    }

    public function netAmountMinor(): string
    {
        return $this->money('netAmountMinor');
    }

    public function commissionAmountMinor(): string
    {
        return $this->money('commissionAmountMinor');
    }

    public function currency(): string
    {
        return $this->str('currency');
    }
}
