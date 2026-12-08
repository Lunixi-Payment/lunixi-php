<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Identity;

/**
 * Agent verification and agent mandates — wire values of
 * `POST /api/v1/identity/agents/verify` and `/api/v1/identity/agent-mandates`.
 *
 * Same lists as the Node SDK `identity/identity-values.js` (constant names
 * kept). The agent routes accept an API key only.
 */
final class IdentityAgentValues
{
    /**
     * Body of `agents->verify()`. The idempotency key travels in the body
     * (`idempotencyKey`), not as an `Idempotency-Key` header.
     */
    public const IDENTITY_AGENT_VERIFY_FIELDS = [
        'agentProof',
        'surface',
        'idempotencyKey',
        'mandateId',
        'amount',
        'currency',
        'subjectRef',
        'context',
        'consume',
    ];

    /** Body of `agentMandates->create()`. */
    public const IDENTITY_AGENT_MANDATE_CREATE_FIELDS = ['subject', 'agent', 'limits', 'scope', 'validFrom', 'validUntil'];

    /** Where the agent's request reached you. */
    public const IDENTITY_AGENT_SURFACES = ['api', 'mcp'];

    /** `context.productContext` of `agents->verify()` and `scope.productContexts` of a mandate. */
    public const IDENTITY_AGENT_PRODUCT_CONTEXTS = [
        'live_session',
        'payment_form',
        'hosted_payment_form',
        'kyc',
        'direct_api',
        'manual_review',
        'simulation',
    ];

    /**
     * `agent.classification`. `none` means no agent proof (not "a human");
     * `verification_failed` is an answer, not an error.
     */
    public const IDENTITY_AGENT_CLASSIFICATIONS = [
        'none',
        'suspected_agent',
        'declared_unverified',
        'verified_agent',
        'verification_failed',
    ];

    /** `agent.mandate.status` in the evidence. */
    public const IDENTITY_AGENT_MANDATE_EVIDENCE_STATUSES = [
        'none',
        'valid',
        'exceeded',
        'expired',
        'revoked',
        'mismatch',
        'not_yet_valid',
    ];

    /** Stored status of a mandate (`status` filter of `agentMandates->list()`). */
    public const IDENTITY_AGENT_MANDATE_STATUSES = ['active', 'revoked', 'exhausted', 'expired'];

    /** `agent.mandate.reason` and `mandateConsumption.outcome` (besides `allowed`). */
    public const IDENTITY_AGENT_MANDATE_REASON_CODES = [
        'subject_mismatch',
        'revoked',
        'expired',
        'not_yet_valid',
        'exhausted',
        'agent_mismatch',
        'context_not_allowed',
        'recipient_not_allowed',
        'currency_mismatch',
        'per_transaction_limit',
        'count_limit',
        'total_limit',
        'not_found',
    ];

    /** `mandateConsumption.skippedReason`: why the mandate was not debited. */
    public const IDENTITY_AGENT_CONSUMPTION_SKIP_REASONS = [
        'consume_not_requested',
        'mandate_not_provided',
        'agent_not_verified',
        'subject_ref_missing',
        'replay_unprotected',
    ];

    private function __construct()
    {
    }
}
