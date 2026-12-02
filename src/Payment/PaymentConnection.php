<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Payment;

/**
 * One of your provider connections (`connections[]` of
 * PaymentConnectionClient::list()). Secrets and provider-side account numbers
 * are never returned.
 */
final class PaymentConnection
{
    /** Fields of one row of GET /payments/connections. */
    public const FIELDS = [
        'credentialId', 'providerCode', 'providerName', 'displayName', 'paymentMethods',
        'environment', 'status', 'supports2D', 'supports3DS', 'installment', 'currencies',
    ];

    /** @var array<string,mixed> */
    private array $data;

    /** @param array<string,mixed> $data */
    public function __construct(array $data)
    {
        $this->data = $data;
    }

    /** The id to send as `routing.credentialId`; it does not change for the connection's lifetime. */
    public function credentialId(): string
    {
        return (string) ($this->data['credentialId'] ?? '');
    }

    /** The code to send as `routing.providerCode`. */
    public function providerCode(): string
    {
        return (string) ($this->data['providerCode'] ?? '');
    }

    public function providerName(): string
    {
        return (string) ($this->data['providerName'] ?? '');
    }

    /** The name you gave the connection. */
    public function displayName(): string
    {
        return (string) ($this->data['displayName'] ?? '');
    }

    /** @return string[] PaymentMethod::* codes. */
    public function paymentMethods(): array
    {
        return self::strings($this->data['paymentMethods'] ?? null);
    }

    /** PaymentConnectionEnvironment::LIVE or TEST. */
    public function environment(): string
    {
        return (string) ($this->data['environment'] ?? '');
    }

    /** A PaymentConnectionStatus value. */
    public function status(): string
    {
        return (string) ($this->data['status'] ?? '');
    }

    public function isActive(): bool
    {
        return $this->status() === PaymentConnectionStatus::ACTIVE;
    }

    public function supports2D(): bool
    {
        return ($this->data['supports2D'] ?? false) === true;
    }

    public function supports3DS(): bool
    {
        return ($this->data['supports3DS'] ?? false) === true;
    }

    public function installment(): bool
    {
        return ($this->data['installment'] ?? false) === true;
    }

    /** @return string[] ISO 4217 codes. */
    public function currencies(): array
    {
        return self::strings($this->data['currencies'] ?? null);
    }

    /** A pin to this connection. */
    public function pin(?string $mode = null): RoutingPin
    {
        return RoutingPin::credential($this->credentialId(), $mode);
    }

    /** @return array<string,mixed> */
    public function raw(): array
    {
        return $this->data;
    }

    /**
     * @param mixed $values
     * @return string[]
     */
    private static function strings($values): array
    {
        if (!is_array($values)) {
            return [];
        }

        return array_values(array_filter($values, 'is_string'));
    }
}
