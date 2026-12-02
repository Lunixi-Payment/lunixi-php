<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Payment;

/**
 * Response of GET /api/v1/payments/connections: your provider connections,
 * ordered by `providerCode`, then `displayName`. Connections in maintenance
 * and inactive ones are listed; deleted ones are not.
 */
final class PaymentConnectionList
{
    /** @var PaymentConnection[] */
    private array $connections;

    /** @param array<string,mixed> $response The full response envelope. */
    public function __construct(array $response)
    {
        $data = isset($response['data']) && is_array($response['data']) ? $response['data'] : [];
        $this->connections = array_map(
            static fn ($connection): PaymentConnection => new PaymentConnection(is_array($connection) ? $connection : []),
            array_values(is_array($data['connections'] ?? null) ? $data['connections'] : [])
        );
    }

    /** @return PaymentConnection[] */
    public function connections(): array
    {
        return $this->connections;
    }

    /** The connection with this id, or null. */
    public function find(string $credentialId): ?PaymentConnection
    {
        foreach ($this->connections as $connection) {
            if (strcasecmp($connection->credentialId(), $credentialId) === 0) {
                return $connection;
            }
        }

        return null;
    }
}
