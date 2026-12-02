<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Payment;

use Lunixi\Sdk\Exception\ConfigurationException;

/** Body for POST /api/v1/bin/installments. */
final class InstallmentOptionsRequest
{
    /** @var array<string,mixed> */
    private array $data = [];

    /**
     * @param mixed $amount Canonical money string; other types are rejected before coercion.
     */
    public function __construct($amount = null, ?string $currency = null, ?string $intentId = null)
    {
        if ($amount !== null) {
            \Lunixi\Sdk\Commerce\Money::positive($amount);
            $this->data['amount'] = $amount;
        }
        if ($currency !== null && $currency !== '') {
            $this->data['currency'] = strtoupper($currency);
        }
        if ($intentId !== null && $intentId !== '') {
            $this->data['intentId'] = $intentId;
        }
        if (!isset($this->data['amount']) && !isset($this->data['intentId'])) {
            throw new ConfigurationException("InstallmentOptionsRequest requires amount or intentId.");
        }
    }

    public function withBinOrPan(string $binOrPan): self
    {
        $this->data['binOrPan'] = $binOrPan;
        return $this;
    }

    public function withPaymentMethod(string $method): self
    {
        $this->data['paymentMethod'] = $method;
        return $this;
    }

    public function withInstallment(int $installment): self
    {
        $this->data['installment'] = max(1, $installment);
        return $this;
    }

    /**
     * Limits the table to these installment counts, e.g.
     * `withEnabledInstallments(1, 2, 3)` for a product page that allows at
     * most 3. With an `intentId` the intent's own list applies first and this
     * one can only narrow it further. Integers 1–36, no duplicates, 1
     * included; sent in ascending order as `enabledInstallments`.
     *
     * @throws ConfigurationException When the list breaks a rule above.
     */
    public function withEnabledInstallments(int ...$counts): self
    {
        $this->data['enabledInstallments'] = EnabledInstallments::require($counts);
        return $this;
    }

    /**
     * The routing pin you will charge with: the table is computed for the
     * pinned target (STRICT: only the installments it is authorized for) and
     * the quote token is bound to the pin. A charge with another pin answers
     * 422 `installment.quote.pin_mismatch`.
     */
    public function withRouting(RoutingPin $routing): self
    {
        $this->data['routing'] = $routing->toArray();
        return $this;
    }

    public function withFormat(string $format): self
    {
        $this->data['format'] = $format;
        return $this;
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return $this->data;
    }
}
