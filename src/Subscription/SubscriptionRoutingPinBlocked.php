<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Subscription;

use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Webhook\WebhookEvent;

/**
 * The `data` of a verified `subscription.routing_pin_blocked` webhook: a
 * charge of the subscription stopped because of its routing pin.
 *
 *     $event = $lunixi->webhooks()->verify($rawBody, $headers, $secret);
 *     if ($event->type() === SubscriptionEvents::ROUTING_PIN_BLOCKED) {
 *         $blocked = SubscriptionRoutingPinBlocked::fromEvent($event);
 *         // e.g. move $blocked->subscriptionId() to another connection
 *     }
 */
final class SubscriptionRoutingPinBlocked
{
    /** Fields of the event `data`. */
    public const FIELDS = ['subscriptionId', 'invoiceId', 'routing', 'code', 'reason', 'blockedAt'];

    /** @var array<string,mixed> */
    private array $data;

    /** @param array<string,mixed> $data The event `data`. */
    public function __construct(array $data)
    {
        $this->data = $data;
    }

    /** @throws ConfigurationException When the event is not `subscription.routing_pin_blocked`. */
    public static function fromEvent(WebhookEvent $event): self
    {
        if ($event->type() !== SubscriptionEvents::ROUTING_PIN_BLOCKED) {
            throw new ConfigurationException(sprintf("Expected a '%s' event, got '%s'.", SubscriptionEvents::ROUTING_PIN_BLOCKED, $event->type()));
        }

        return new self($event->data());
    }

    public function subscriptionId(): string
    {
        return (string) ($this->data['subscriptionId'] ?? '');
    }

    public function invoiceId(): string
    {
        return (string) ($this->data['invoiceId'] ?? '');
    }

    /** @return array<string,string> The pin: `providerCode`, `credentialId`, `mode` (given fields only). */
    public function routing(): array
    {
        $routing = is_array($this->data['routing'] ?? null) ? $this->data['routing'] : [];

        return array_filter($routing, static fn ($value): bool => is_string($value) && $value !== '');
    }

    /** The `payment.routing.*` error code. */
    public function code(): string
    {
        return (string) ($this->data['code'] ?? '');
    }

    /** A RoutingPinReason value, or null. */
    public function reason(): ?string
    {
        $reason = $this->data['reason'] ?? null;

        return is_string($reason) && $reason !== '' ? $reason : null;
    }

    public function blockedAt(): ?string
    {
        $at = $this->data['blockedAt'] ?? null;

        return is_string($at) && $at !== '' ? $at : null;
    }

    /** @return array<string,mixed> */
    public function raw(): array
    {
        return $this->data;
    }
}
