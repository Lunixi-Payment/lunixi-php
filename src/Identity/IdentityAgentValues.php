<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Identity;

/**
 * Agent verification, agent mandates and user confirmation keys — wire values of
 * `/api/v1/identity/agents/*`, `/api/v1/identity/agent-mandates` and
 * `/api/v1/identity/agent-confirmation-keys`.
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
        'reserve',
        'reserveTtlSeconds',
        'action',
        'argumentsDigest',
    ];

    /** `context` of `agents->verify()`. */
    public const IDENTITY_AGENT_VERIFY_CONTEXT_FIELDS = [
        'toolName',
        'productContext',
        'recipientRef',
        'accountRef',
        'lookbackDays',
        'instrumentRef',
        'institutionRef',
    ];

    /**
     * `agentProof.httpSignature` of `agents->verify()`: the agent's signature
     * headers and the request components they cover, forwarded exactly as they
     * reached your server. `contentDigest` is the request's `Content-Digest`
     * header; `bodyDigest` is the digest you computed over the body you
     * received ({@see ContentDigest::of()}).
     */
    public const IDENTITY_AGENT_HTTP_SIGNATURE_FIELDS = [
        'signature',
        'signatureInput',
        'signatureAgent',
        'method',
        'authority',
        'path',
        'query',
        'contentDigest',
        'bodyDigest',
    ];

    /**
     * Body of `agentMandates->create()`. `agentMandates->createConfirmationChallenge()`
     * takes the same body without `confirmation`.
     */
    public const IDENTITY_AGENT_MANDATE_CREATE_FIELDS = [
        'subject',
        'agent',
        'limits',
        'scope',
        'validFrom',
        'validUntil',
        'actions',
        'tools',
        'audience',
        'velocity',
        'confirmationAbove',
        'confirmation',
    ];

    /** Body of `agents->commitReservation()` (the reservation id is in the path). */
    public const IDENTITY_AGENT_RESERVATION_COMMIT_FIELDS = ['amount', 'argumentsDigest', 'idempotencyKey', 'confirmation'];

    /**
     * Body of `agents->confirmReservation()` (the reservation id is in the path):
     * the user's passkey assertion and the idempotency key.
     */
    public const IDENTITY_AGENT_RESERVATION_CONFIRM_FIELDS = ['confirmation', 'idempotencyKey'];

    /** Body of `agents->releaseReservation()` (the reservation id is in the path). */
    public const IDENTITY_AGENT_RESERVATION_RELEASE_FIELDS = ['idempotencyKey'];

    /**
     * `confirmation` of `agentMandates->create()` and `agents->commitReservation()`:
     * the passkey assertion your page obtained from the user
     * (`navigator.credentials.get`). Every member except `type` and
     * `challengeId` is base64url.
     */
    public const IDENTITY_AGENT_CONFIRMATION_FIELDS = [
        'type',
        'challengeId',
        'credentialId',
        'clientDataJSON',
        'authenticatorData',
        'signature',
    ];

    /** Body of `agentConfirmationKeys->register()`. */
    public const IDENTITY_AGENT_CONFIRMATION_KEY_REGISTER_FIELDS = ['subject', 'credentialId', 'publicKey', 'algorithm', 'rpId'];

    /** `publicKey` (JWK) of `agentConfirmationKeys->register()`: public members only. */
    public const IDENTITY_AGENT_CONFIRMATION_KEY_PUBLIC_KEY_FIELDS = ['kty', 'crv', 'x', 'y', 'n', 'e', 'alg', 'use', 'kid'];

    /**
     * Version of the action catalog the constants below describe. A mandate
     * keeps the version it was created with (`actionCatalogVersion`); the
     * evidence of `agents->verify()` carries the version it was evaluated with.
     */
    public const IDENTITY_AGENT_ACTION_CATALOG_VERSION = 1;

    /** Product families of the action catalog (the part of an action code before the dot). */
    public const IDENTITY_AGENT_ACTION_FAMILIES = [
        'account',
        'transfer',
        'payee',
        'card',
        'payment',
        'wallet',
        'loan',
        'investment',
        'insurance',
        'open_banking',
        'commercial',
        'profile',
        'support',
    ];

    /**
     * Action codes of catalog version 1, `<family>.<type>`. The list is not
     * closed: `custom:<name>` (your own action type) and a well-formed code
     * that is not in the catalog are accepted too; the server then uses the
     * attributes you give in the mandate, or the most cautious ones.
     */
    public const IDENTITY_AGENT_ACTIONS = [
        'account.balance_read',
        'account.transactions_read',
        'account.statement_read',
        'account.details_read',
        'account.open',
        'account.close',
        'transfer.internal',
        'transfer.havale',
        'transfer.eft',
        'transfer.fast',
        'transfer.swift',
        'transfer.easy_address',
        'transfer.bulk',
        'payee.add',
        'payee.remove',
        'payee.standing_order_create',
        'payee.auto_payment_create',
        'payee.scheduled_transfer_create',
        'card.virtual_create',
        'card.status_change',
        'card.limit_change',
        'card.usage_settings_change',
        'card.installment',
        'card.cash_advance',
        'card.debt_payment',
        'payment.card',
        'payment.wallet',
        'payment.qr',
        'payment.bill',
        'payment.tax',
        'payment.institution',
        'payment.lottery',
        'payment.donation',
        'wallet.transfer',
        'wallet.withdraw_iban',
        'wallet.top_up',
        'wallet.points_spend',
        'loan.application',
        'loan.offer_read',
        'loan.drawdown',
        'loan.early_repayment',
        'loan.restructure',
        'loan.overdraft_limit_change',
        'investment.time_deposit_open',
        'investment.time_deposit_break',
        'investment.fund_trade',
        'investment.equity_trade',
        'investment.bond_trade',
        'investment.fx_trade',
        'investment.gold_trade',
        'investment.order_cancel',
        'insurance.quote_read',
        'insurance.policy_purchase',
        'insurance.policy_cancel',
        'insurance.pension_contribution_change',
        'open_banking.account_consent_grant',
        'open_banking.payment_consent_grant',
        'open_banking.consent_revoke',
        'commercial.cheque_book_request',
        'commercial.letter_of_guarantee',
        'commercial.collection',
        'commercial.supplier_payment',
        'commercial.payroll_payment',
        'profile.contact_change',
        'profile.credential_change',
        'profile.limit_setting_change',
        'profile.notification_change',
        'support.ticket_create',
        'support.dispute_create',
        'support.document_request',
    ];

    /** `attributes.nature` of a mandate action that is not in the catalog. */
    public const IDENTITY_AGENT_ACTION_NATURES = ['money_movement', 'commitment', 'setting_change', 'data_read'];

    /** `attributes.limitForms` of a mandate action that is not in the catalog. */
    public const IDENTITY_AGENT_ACTION_LIMIT_FORMS = ['amount', 'count', 'data_scope', 'allow_list'];

    /** `attributes.risk` of a mandate action that is not in the catalog. */
    public const IDENTITY_AGENT_ACTION_RISKS = ['low', 'medium', 'high'];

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
        'action_not_allowed',
        'tool_not_allowed',
        'audience_mismatch',
        'amount_missing',
        'data_scope_not_allowed',
        'instrument_not_allowed',
        'institution_not_allowed',
        'action_per_transaction_limit',
        'action_count_limit',
        'action_total_limit',
        'velocity_amount_limit',
        'velocity_count_limit',
        'confirmation_required',
    ];

    /** `mandateConsumption.skippedReason`: why the mandate was not debited. */
    public const IDENTITY_AGENT_CONSUMPTION_SKIP_REASONS = [
        'consume_not_requested',
        'mandate_not_provided',
        'agent_not_verified',
        'subject_ref_missing',
        'replay_unprotected',
    ];

    /**
     * `outcome` of `agents->commitReservation()` / `agents->releaseReservation()`.
     * `confirmation_required` (the hold asks for the user's confirmation and
     * the commit had none) and `confirmation_invalid` (not accepted; why in
     * `confirmationReason`) leave the hold open until it expires. `confirmed`
     * answers `agents->confirmReservation()`: the confirmation was verified and
     * recorded on the hold, which stays open.
     */
    public const IDENTITY_AGENT_RESERVATION_OUTCOMES = [
        'committed',
        'released',
        'reservation_expired',
        'reservation_committed',
        'reservation_released',
        'amount_mismatch',
        'arguments_mismatch',
        'confirmation_required',
        'confirmation_invalid',
        'confirmed',
    ];

    /**
     * `reservationStatus` of a reservation (an open reservation past its expiry
     * reads `expired`). The `status` filter of `agentMandates->listReservations()`
     * takes the first four.
     */
    public const IDENTITY_AGENT_RESERVATION_STATUSES = ['reserved', 'committed', 'released', 'expired', 'rejected'];

    /** Signature algorithms of a confirmation key (WebAuthn COSE ES256, RS256, EdDSA). */
    public const IDENTITY_AGENT_CONFIRMATION_ALGORITHMS = ['ES256', 'RS256', 'EdDSA'];

    /** `status` of a confirmation key (and the `status` filter of `agentConfirmationKeys->list()`). */
    public const IDENTITY_AGENT_CONFIRMATION_KEY_STATUSES = ['active', 'revoked'];

    /**
     * Why a confirmation was not accepted: `confirmationReason` of a commit with
     * `outcome: confirmation_invalid`, and `details.reason` of the HTTP 400
     * `identity.agent_mandate.confirmation_invalid` of `agentMandates->create()`.
     */
    public const IDENTITY_AGENT_CONFIRMATION_REASON_CODES = [
        'challenge_not_found',
        'challenge_used',
        'challenge_expired',
        'challenge_purpose_mismatch',
        'challenge_binding_mismatch',
        'key_not_found',
        'key_revoked',
        'client_data_malformed',
        'client_data_type_mismatch',
        'client_data_challenge_mismatch',
        'origin_not_allowed',
        'authenticator_data_malformed',
        'rp_id_hash_mismatch',
        'user_not_present',
        'user_not_verified',
        'signature_invalid',
        'sign_count_regressed',
    ];

    /** `recommendation.decision` of `agents->verify()` (only when you chose an agent policy in the panel). */
    public const IDENTITY_AGENT_RECOMMENDATION_DECISIONS = ['allow', 'deny', 'require_confirmation'];

    /**
     * `recommendation.reasonCodes`. With `mandate_refused` the mandate's own
     * reason ({@see self::IDENTITY_AGENT_MANDATE_REASON_CODES}) follows.
     */
    public const IDENTITY_AGENT_RECOMMENDATION_REASON_CODES = [
        'agent_proof_failed',
        'agent_proof_missing',
        'mandate_not_provided',
        'mandate_refused',
        'confirmation_required',
    ];

    /** The agent policies you choose from in the panel (`agents->getPolicy()`). */
    public const IDENTITY_AGENT_POLICY_PRESETS = ['strict', 'balanced', 'observe'];

    /** Digest algorithms of `Content-Digest` / `bodyDigest` ({@see ContentDigest::of()} uses `sha-256`). */
    public const IDENTITY_AGENT_CONTENT_DIGEST_ALGORITHMS = ['sha-256', 'sha-512'];

    /**
     * `agent.reasonCodes` of a signature that covers the request body
     * (`content-digest`) when the body could not be bound to it.
     */
    public const IDENTITY_AGENT_CONTENT_DIGEST_REASON_CODES = [
        'signature_content_digest_missing',
        'signature_content_digest_malformed',
        'signature_content_digest_algorithm_unsupported',
        'signature_body_digest_missing',
        'signature_body_digest_malformed',
        'signature_content_digest_algorithm_mismatch',
        'signature_content_digest_mismatch',
    ];

    private function __construct()
    {
    }
}
