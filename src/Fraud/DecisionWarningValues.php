<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Fraud;

/**
 * `warnings` of a fraud decision ({@see FraudDecision::warnings()}).
 *
 * Each warning names a request field that was missing and the check family
 * that is weaker without it. Warnings are informational: they never change the
 * decision. New codes and families may be added; ignore unknown ones. Same
 * lists as the Node SDK `fraud/decision-warning-values.js`.
 */
final class DecisionWarningValues
{
    public const FRAUD_DECISION_WARNING_CODES = ['field_missing'];

    public const FRAUD_DECISION_WARNING_AFFECTS = [
        'customer_history',
        'amount_rules',
        'outcome_labels',
        'device_signals',
        'network_signals',
        'card_signals',
        'payee_history',
    ];

    private function __construct()
    {
    }
}
