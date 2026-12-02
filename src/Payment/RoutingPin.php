<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Payment;

use Lunixi\Sdk\Exception\ConfigurationException;

/**
 * `routing` of a payment request: pins the payment to a provider and/or one of
 * your connections.
 *
 *     // one of two connections of the same provider (ids from PaymentClient::connections()->list() or the panel)
 *     $pin = RoutingPin::credential($config['nextDayConnectionId'], RoutingPinMode::STRICT);
 *     $request->withRouting($pin);
 *
 * At least one of `providerCode` and `credentialId` is given. Without a mode
 * the gateway uses PREFER. Whether the connection is yours and belongs to the
 * provider is checked by the gateway (400 `payment.routing.*`).
 */
final class RoutingPin
{
    /** Fields of the `routing` request object. */
    public const FIELDS = ['providerCode', 'credentialId', 'mode'];

    private const PROVIDER_CODE_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/';
    private const CREDENTIAL_ID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    private ?string $providerCode;
    private ?string $credentialId;
    private ?string $mode;

    /**
     * @throws ConfigurationException When neither target is given or a value is malformed.
     */
    public function __construct(?string $providerCode = null, ?string $credentialId = null, ?string $mode = null)
    {
        if ($providerCode === null && $credentialId === null) {
            throw new ConfigurationException('routing needs providerCode, credentialId or both.');
        }
        if ($providerCode !== null && preg_match(self::PROVIDER_CODE_PATTERN, $providerCode) !== 1) {
            throw new ConfigurationException(sprintf(
                'routing.providerCode must be a provider code (letters, digits, _ and -); got "%s".',
                $providerCode
            ));
        }
        if ($credentialId !== null && preg_match(self::CREDENTIAL_ID_PATTERN, $credentialId) !== 1) {
            throw new ConfigurationException(sprintf(
                'routing.credentialId must be a connection id (uuid) from connections()->list(); got "%s".',
                $credentialId
            ));
        }
        if ($mode !== null && !in_array($mode, RoutingPinMode::ALL, true)) {
            throw new ConfigurationException(sprintf(
                'routing.mode must be %s; got "%s".',
                implode(' or ', RoutingPinMode::ALL),
                $mode
            ));
        }
        $this->providerCode = $providerCode;
        $this->credentialId = $credentialId;
        $this->mode = $mode;
    }

    /** Pins to a provider: the platform picks among its connections. */
    public static function provider(string $providerCode, ?string $mode = null): self
    {
        return new self($providerCode, null, $mode);
    }

    /** Pins to one of your connections (and so to its provider). */
    public static function credential(string $credentialId, ?string $mode = null): self
    {
        return new self(null, $credentialId, $mode);
    }

    /**
     * A `routing` array (`['providerCode' => …, 'credentialId' => …, 'mode' => …]`).
     *
     * @param array<string,mixed> $routing
     * @throws ConfigurationException On an unknown key or a non-string value.
     */
    public static function fromArray(array $routing): self
    {
        foreach ($routing as $key => $value) {
            if (!in_array($key, self::FIELDS, true)) {
                throw new ConfigurationException(sprintf(
                    'Unknown routing field "%s"; routing takes %s.',
                    (string) $key,
                    implode(', ', self::FIELDS)
                ));
            }
            if ($value !== null && !is_string($value)) {
                throw new ConfigurationException(sprintf('routing.%s must be a string.', (string) $key));
            }
        }

        return new self($routing['providerCode'] ?? null, $routing['credentialId'] ?? null, $routing['mode'] ?? null);
    }

    public function providerCode(): ?string
    {
        return $this->providerCode;
    }

    public function credentialId(): ?string
    {
        return $this->credentialId;
    }

    /** RoutingPinMode::*, or null when the gateway default (PREFER) applies. */
    public function mode(): ?string
    {
        return $this->mode;
    }

    /** @return array<string,string> The `routing` object (only the given fields). */
    public function toArray(): array
    {
        $body = [];
        if ($this->providerCode !== null) {
            $body['providerCode'] = $this->providerCode;
        }
        if ($this->credentialId !== null) {
            $body['credentialId'] = $this->credentialId;
        }
        if ($this->mode !== null) {
            $body['mode'] = $this->mode;
        }

        return $body;
    }

    /**
     * Checks the `routing` field of a raw body, if present. With a method block
     * that names a `providerCode` both codes must be equal (400
     * `payment.routing.pin_mismatch` otherwise); BANK_TRANSFER takes no routing.
     *
     * @param array<string,mixed> $body
     * @throws ConfigurationException
     */
    public static function assertBodyField(array $body, string $path = 'routing', ?string $paymentMethod = null, ?string $blockProviderCode = null): void
    {
        if (!array_key_exists('routing', $body)) {
            return;
        }
        if (!is_array($body['routing'])) {
            throw new ConfigurationException(sprintf('%s must be an object; leave it out for no pin.', $path));
        }
        $pin = self::fromArray($body['routing']);
        if ($paymentMethod !== null && PaymentMethod::normalize($paymentMethod) === PaymentMethod::BANK_TRANSFER) {
            throw new ConfigurationException(sprintf('paymentMethod BANK_TRANSFER takes no %s: the platform picks its single provider.', $path));
        }
        if ($blockProviderCode !== null && $pin->providerCode() !== null && $pin->providerCode() !== $blockProviderCode) {
            throw new ConfigurationException(sprintf(
                "%s.providerCode (%s) must equal the method block's providerCode (%s).",
                $path,
                $pin->providerCode(),
                $blockProviderCode
            ));
        }
    }
}
