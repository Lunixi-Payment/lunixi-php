<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Fraud;

/**
 * A request field that was missing from an evaluate call and weakens
 * detection. Informational only: a warning never changes the decision. New
 * codes and families may be added; ignore unknown ones.
 */
final class FraudDecisionWarning
{
    private string $code;

    private string $field;

    private string $affects;

    public function __construct(string $code, string $field, string $affects)
    {
        $this->code = $code;
        $this->field = $field;
        $this->affects = $affects;
    }

    /** One of DecisionWarningValues::FRAUD_DECISION_WARNING_CODES (today `field_missing`). */
    public function code(): string
    {
        return $this->code;
    }

    /** Request field path, e.g. `device.ipAddress`. */
    public function field(): string
    {
        return $this->field;
    }

    /** Check family that is weaker without the field (DecisionWarningValues::FRAUD_DECISION_WARNING_AFFECTS). */
    public function affects(): string
    {
        return $this->affects;
    }

    /** @return array{code:string, field:string, affects:string} */
    public function toArray(): array
    {
        return ['code' => $this->code, 'field' => $this->field, 'affects' => $this->affects];
    }
}
