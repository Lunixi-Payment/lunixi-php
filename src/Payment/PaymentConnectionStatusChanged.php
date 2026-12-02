<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Payment;

use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Webhook\WebhookEvent;

/**
 * The connection of a verified `payment.connection.status_changed` webhook.
 *
 *     $event = $lunixi->webhooks()->verify($rawBody, $headers, $secret);
 *     if ($event->type() === PaymentConnectionEvents::STATUS_CHANGED) {
 *         $change = PaymentConnectionStatusChanged::fromEvent($event);
 *         // e.g. stop sending STRICT pins to $change->credentialId()
 *     }
 *
 * `data` carries FIELDS; read unknown fields with raw().
 */
final class PaymentConnectionStatusChanged
{
    /** Fields of the event `data`. */
    public const FIELDS = ['credentialId', 'merchantId', 'providerCode', 'displayName', 'environment', 'status', 'previousStatus'];

    /** @var array<string,mixed> */
    private array $data;

    /** @param array<string,mixed> $data The event `data`. */
    public function __construct(array $data)
    {
        $this->data = $data;
    }

    /** @throws ConfigurationException When the event is not `payment.connection.status_changed`. */
    public static function fromEvent(WebhookEvent $event): self
    {
        if ($event->type() !== PaymentConnectionEvents::STATUS_CHANGED) {
            throw new ConfigurationException(sprintf("Expected a '%s' event, got '%s'.", PaymentConnectionEvents::STATUS_CHANGED, $event->type()));
        }

        return new self($event->data());
    }

    public function credentialId(): string
    {
        return (string) ($this->data['credentialId'] ?? '');
    }

    public function merchantId(): string
    {
        return (string) ($this->data['merchantId'] ?? '');
    }

    public function providerCode(): string
    {
        return (string) ($this->data['providerCode'] ?? '');
    }

    public function displayName(): string
    {
        return (string) ($this->data['displayName'] ?? '');
    }

    /** The connection's environment (a PaymentConnectionEnvironment value). */
    public function environment(): string
    {
        return (string) ($this->data['environment'] ?? '');
    }

    /** The new status (a PaymentConnectionStatus value; DELETED when the connection was deleted). */
    public function status(): string
    {
        return (string) ($this->data['status'] ?? '');
    }

    /** The status before the change (a PaymentConnectionStatus value). */
    public function previousStatus(): string
    {
        return (string) ($this->data['previousStatus'] ?? '');
    }

    public function isDeleted(): bool
    {
        return $this->status() === PaymentConnectionStatus::DELETED;
    }

    /** @return array<string,mixed> */
    public function raw(): array
    {
        return $this->data;
    }
}
