<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Fraud;

use Lunixi\Sdk\Exception\ConfigurationException;

/**
 * Builds the body for `POST /fraud/decisions/evaluate`. Every field is optional —
 * supply as much context as you have (the more signals, the better the decision).
 * Sub-objects (payment, customer, device, telemetry) are passed as arrays so the
 * SDK stays forward-compatible with the engine's evolving signal set.
 *
 *   $req = (new EvaluateRequest())
 *       ->withSubjectType('card_payment')
 *       ->withProductContext('payment_form')
 *       ->withPayment(['amount' => 25000, 'currency' => 'TRY', 'is3D' => false])
 *       ->withCustomer(['email' => 'a@b.com', 'country' => 'TR', 'isNew' => true])
 *       ->withDevice(['ipAddress' => $ip, 'vpnDetected' => false]);
 *
 * A physical POS (card-present) transaction declares channel `card_present`
 * and sends the terminal details in `pointOfSale`:
 *
 *   $req = (new EvaluateRequest())
 *       ->withChannel(CardPresentValues::CARD_PRESENT_CHANNEL)
 *       ->withOperationKind('pos_sale')
 *       ->withPayment(['amount' => '125000', 'currency' => 'TRY', 'cardFingerprint' => $token])
 *       ->withPointOfSale(['terminalId' => 'T-0042', 'entryMode' => 'contactless']);
 */
final class EvaluateRequest
{
    /** @var array<string,mixed> */
    private array $body = [];

    public function withSubjectType(string $subjectType): self
    {
        $this->body['subjectType'] = $subjectType;
        return $this;
    }

    public function withProductContext(string $productContext): self
    {
        $this->body['productContext'] = $productContext;
        return $this;
    }

    /** `merchant_form`, `standalone_api` or `card_present`. */
    public function withChannel(string $channel): self
    {
        $this->body['channel'] = $channel;
        return $this;
    }

    /** For example `card_sale`, or a card-present kind from CardPresentValues::POS_OPERATION_KINDS. */
    public function withOperationKind(string $operationKind): self
    {
        $this->body['operationKind'] = $operationKind;
        return $this;
    }

    public function withPaymentRail(string $rail): self
    {
        $this->body['paymentRail'] = $rail;
        return $this;
    }

    public function withTransferDirection(string $direction): self
    {
        $this->body['transferDirection'] = $direction;
        return $this;
    }

    public function withPaymentId(string $paymentId): self
    {
        $this->body['paymentId'] = $paymentId;
        return $this;
    }

    /** @param array<string,mixed> $payment */
    public function withPayment(array $payment): self
    {
        $this->body['payment'] = $payment;
        return $this;
    }

    /**
     * Card-present details (see CardPresentValues). Every key is optional. Only
     * the key set is checked here: a value outside a dictionary is dropped by
     * the service and the decision still runs. An unknown key throws, which
     * also keeps raw card data (number, track, PIN, CVV) out of the request.
     *
     * @param array<string,mixed> $pointOfSale
     */
    public function withPointOfSale(array $pointOfSale): self
    {
        self::assertKeys($pointOfSale, 'pointOfSale', CardPresentValues::POINT_OF_SALE_FIELDS);
        $nested = [
            'terminalLocation' => CardPresentValues::POINT_OF_SALE_LOCATION_FIELDS,
            'original' => CardPresentValues::POINT_OF_SALE_ORIGINAL_FIELDS,
        ];
        foreach ($nested as $key => $allowed) {
            if (!isset($pointOfSale[$key])) {
                continue;
            }
            if (!is_array($pointOfSale[$key]) || ($pointOfSale[$key] !== [] && array_keys($pointOfSale[$key]) === range(0, count($pointOfSale[$key]) - 1))) {
                throw new ConfigurationException("Fraud request field 'pointOfSale.{$key}' must be an object.");
            }
            self::assertKeys($pointOfSale[$key], "pointOfSale.{$key}", $allowed);
        }
        $this->body['pointOfSale'] = $pointOfSale;
        return $this;
    }

    /** @param array<string,mixed> $customer */
    public function withCustomer(array $customer): self
    {
        $this->body['customer'] = $customer;
        return $this;
    }

    /** @param array<string,mixed> $device */
    public function withDevice(array $device): self
    {
        $this->body['device'] = $device;
        return $this;
    }

    /** @param array<string,mixed> $telemetry */
    public function withTelemetry(array $telemetry): self
    {
        $this->body['telemetry'] = $telemetry;
        return $this;
    }

    /** @param array<string,mixed> $metadata */
    public function withMetadata(array $metadata): self
    {
        $this->body['metadata'] = $metadata;
        return $this;
    }

    public function withIdentityAssertion(string $jwt): self
    {
        $this->body['identityAssertion'] = $jwt;
        return $this;
    }

    /**
     * @param array<mixed> $value
     * @param list<string> $allowed
     */
    private static function assertKeys(array $value, string $path, array $allowed): void
    {
        $unknown = array_values(array_diff(array_map('strval', array_keys($value)), $allowed));
        if ($unknown !== []) {
            throw new ConfigurationException(
                "Unknown key(s) in '{$path}': " . implode(', ', $unknown) . '. Allowed: ' . implode(', ', $allowed)
                . '. Never send a card number, track data, PIN or CVV; identify the card with payment.cardFingerprint.'
            );
        }
    }

    /** @return array<string,mixed> The request body for the gateway. */
    public function toArray(): array
    {
        return $this->body;
    }
}
