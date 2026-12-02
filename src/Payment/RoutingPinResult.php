<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Payment;

/**
 * `routing` of a pinned payment's response, payment detail and webhook data,
 * and of an installment quote (the answer's `data`): the pin you sent
 * (`requested`), whether it was applied (`outcome`) and, if not, why
 * (`reason`). A request without a pin has no `routing` field; fromData() then
 * returns null.
 */
final class RoutingPinResult
{
    /** Fields of the result object. */
    public const FIELDS = ['requested', 'outcome', 'reason'];

    /** @var array<string,mixed> */
    private array $data;

    /** @param array<string,mixed> $data The `routing` object. */
    public function __construct(array $data)
    {
        $this->data = $data;
    }

    /**
     * The `routing` of a response `data` / webhook `data`, or null when the
     * payment was not pinned.
     *
     * @param array<string,mixed> $data
     */
    public static function fromData(array $data): ?self
    {
        $routing = $data['routing'] ?? null;

        return is_array($routing) ? new self($routing) : null;
    }

    /** @return array<string,string> The pin as sent: `providerCode`, `credentialId`, `mode` (given fields only). */
    public function requested(): array
    {
        $requested = is_array($this->data['requested'] ?? null) ? $this->data['requested'] : [];
        $pin = [];
        foreach (RoutingPin::FIELDS as $field) {
            if (isset($requested[$field]) && is_string($requested[$field]) && $requested[$field] !== '') {
                $pin[$field] = $requested[$field];
            }
        }

        return $pin;
    }

    /**
     * RoutingPinOutcome::APPLIED or FALLBACK. Null only in an installment
     * quote with a STRICT pin whose target does not offer the installment
     * (`offered: false`; reason() says why).
     */
    public function outcome(): ?string
    {
        $outcome = $this->data['outcome'] ?? null;

        return is_string($outcome) && $outcome !== '' ? $outcome : null;
    }

    /** A RoutingPinReason value when not APPLIED; null when APPLIED. */
    public function reason(): ?string
    {
        $reason = $this->data['reason'] ?? null;

        return is_string($reason) && $reason !== '' ? $reason : null;
    }

    public function isApplied(): bool
    {
        return $this->outcome() === RoutingPinOutcome::APPLIED;
    }

    public function isFallback(): bool
    {
        return $this->outcome() === RoutingPinOutcome::FALLBACK;
    }

    /** @return array<string,mixed> */
    public function raw(): array
    {
        return $this->data;
    }
}
