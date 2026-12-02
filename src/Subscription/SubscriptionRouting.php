<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Subscription;

/**
 * `routing` of a subscription with a pin (Subscription::routing()): the pin of
 * its charges (`requested`) and, while charges are stopped by the pin, the
 * block (`blocked`: `code`, `reason`, `at`). A subscription without a pin has
 * no `routing` field.
 */
final class SubscriptionRouting
{
    /** Fields of the `routing` object. */
    public const FIELDS = ['requested', 'blocked'];

    /** Fields of `routing.blocked`. */
    public const BLOCK_FIELDS = ['code', 'reason', 'at'];

    /** @var array<string,mixed> */
    private array $data;

    /** @param array<string,mixed> $data The `routing` object. */
    public function __construct(array $data)
    {
        $this->data = $data;
    }

    /**
     * The `routing` of a subscription `data`, or null without a pin.
     *
     * @param array<string,mixed> $subscription
     */
    public static function fromData(array $subscription): ?self
    {
        $routing = $subscription['routing'] ?? null;

        return is_array($routing) ? new self($routing) : null;
    }

    /** @return array<string,string> The pin: `providerCode`, `credentialId`, `mode` (given fields only). */
    public function requested(): array
    {
        $requested = is_array($this->data['requested'] ?? null) ? $this->data['requested'] : [];
        $pin = [];
        foreach (['providerCode', 'credentialId', 'mode'] as $field) {
            if (isset($requested[$field]) && is_string($requested[$field]) && $requested[$field] !== '') {
                $pin[$field] = $requested[$field];
            }
        }

        return $pin;
    }

    /** True while charges are stopped by the pin. */
    public function isBlocked(): bool
    {
        return is_array($this->data['blocked'] ?? null);
    }

    /** The `payment.routing.*` error code of the block; null when not blocked. */
    public function blockCode(): ?string
    {
        return self::blockField('code');
    }

    /** A RoutingPinReason value, or null. */
    public function blockReason(): ?string
    {
        return self::blockField('reason');
    }

    /** ISO-8601 time the block was first seen, or null. */
    public function blockedAt(): ?string
    {
        return self::blockField('at');
    }

    /** @return array<string,mixed> */
    public function raw(): array
    {
        return $this->data;
    }

    private function blockField(string $field): ?string
    {
        $blocked = is_array($this->data['blocked'] ?? null) ? $this->data['blocked'] : [];
        $value = $blocked[$field] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
