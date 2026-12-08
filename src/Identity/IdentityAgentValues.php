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
        'sessionToken',
        'include',
    ];

    /**
     * `include` of `agents->verify()`: optional answer blocks. `trust` names the
     * trust layers separately; `agentHistory` gives facts about the agent
     * publisher at your account. Without `include` the answer is unchanged.
     */
    public const IDENTITY_AGENT_VERIFY_INCLUDE_VALUES = ['trust', 'agentHistory'];

    /**
     * `trust` of `agents->verify()` (with `include: ['trust']`). The layers are
     * never combined into a score or a verdict: "verified" means the
     * publisher's signature checked out, not that the agent is trustworthy.
     */
    public const IDENTITY_AGENT_TRUST_FIELDS = ['publisher', 'session', 'bodyBound', 'userConfirmed', 'history'];

    /** `trust.publisher`: the publisher signature verified, was not verified, or failed verification. */
    public const IDENTITY_AGENT_TRUST_PUBLISHER_STATES = ['verified', 'unverified', 'failed'];

    /**
     * `trust.session.status`: a session lookup status, `not_presented` (no
     * `sessionToken` sent) or, when opening a session, `active` / `not_opened`.
     */
    public const IDENTITY_AGENT_TRUST_SESSION_STATUSES = ['active', 'ended', 'expired', 'not_found', 'not_presented', 'not_opened'];

    /**
     * `agentHistory` of `agents->verify()` (with `include: ['agentHistory']`):
     * facts about the agent publisher at your account, this call excluded.
     * Numbers and timestamps only, no score; null when the publisher is not known.
     */
    public const IDENTITY_AGENT_HISTORY_FIELDS = ['issuerId', 'firstSeenAt', 'lastSeenAt', 'last24h', 'last30d', 'windowCapped'];

    /**
     * Answer of `agents->getIssuerHistory()`: the `agentHistory` members plus the
     * signing key filter, mandate refusals by reason, invalid confirmations and
     * ended sessions by end reason (each for the last 24 hours and 30 days).
     */
    public const IDENTITY_AGENT_ISSUER_HISTORY_FIELDS = [
        'issuerId',
        'firstSeenAt',
        'lastSeenAt',
        'last24h',
        'last30d',
        'windowCapped',
        'keyId',
        'mandateRefusals',
        'invalidConfirmations',
        'sessionsEnded',
        'computedAt',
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
        'integrity',
        'delegation',
        'confirmation',
    ];

    /**
     * `limits` of a mandate. `perTransactionMax`, `totalMax` and `currency` go
     * together; all three (or `limits` itself) may be left out only when the
     * mandate has an `actions` list made solely of catalog actions that carry
     * no amount: a no-money mandate, which refuses every use with an amount
     * (`amount_not_allowed`) and reads back the three as null.
     */
    public const IDENTITY_AGENT_MANDATE_LIMITS_FIELDS = ['perTransactionMax', 'totalMax', 'currency', 'maxCount'];

    /**
     * `delegation` of a mandate. With `allowed: true` the mandate's agent may let
     * another publisher's agent act under a narrower delegated mandate
     * (`agentMandates->createDelegation()`); `maxDepth` (1-3, required then) is
     * the deepest the chain may go (the root is depth 0).
     */
    public const IDENTITY_AGENT_MANDATE_DELEGATION_FIELDS = ['allowed', 'maxDepth'];

    /** `delegation.maxDepth`: smallest value. */
    public const IDENTITY_AGENT_DELEGATION_MIN_DEPTH = 1;

    /** `delegation.maxDepth`: largest value. */
    public const IDENTITY_AGENT_DELEGATION_MAX_DEPTH = 3;

    /**
     * Body of `agentMandates->createDelegation()`: the create fields without
     * `confirmation`, plus the delegating agent's `agentProof` and an
     * `idempotencyKey` (both required).
     */
    public const IDENTITY_AGENT_DELEGATION_CREATE_FIELDS = [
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
        'integrity',
        'delegation',
        'agentProof',
        'idempotencyKey',
    ];

    /**
     * `details.reason` of HTTP 400 `identity.agent_mandate.delegation_refused`
     * (`details.field` names the body field).
     */
    public const IDENTITY_AGENT_DELEGATION_REFUSAL_REASONS = [
        'not_subset',
        'exceeds_parent',
        'looser_than_parent',
        'currency_mismatch',
        'before_parent',
        'after_parent',
        'differs_from_parent',
        'not_allowed',
        'exceeds_max_depth',
        'same_issuer',
        'subject_mismatch',
        'parent_not_active',
        'agent_operations_suspended',
        'issuer_inactive',
        'issuer_not_registered',
        'issuer_mismatch',
        'not_supported',
    ];

    /** Members of one link of `agentMandates->getChain()` (`ancestors[]`, `children[]`). */
    public const IDENTITY_AGENT_MANDATE_CHAIN_LINK_FIELDS = ['id', 'depth', 'status', 'agentIssuerId', 'delegatedByIssuerId', 'validUntil'];

    /**
     * Body of `agentMandates->revokeAll()`: exactly one of `subjectRef` or
     * `issuerId`, plus an optional `reason`.
     */
    public const IDENTITY_AGENT_REVOKE_ALL_FIELDS = ['subjectRef', 'issuerId', 'reason'];

    /**
     * Body of `agentMandates->search()`: `subjectRef` (required; your customer
     * id, sent in the body and never in a URL), `status`, `issuerId`, `limit`,
     * `cursor`.
     */
    public const IDENTITY_AGENT_MANDATE_SEARCH_FIELDS = ['subjectRef', 'status', 'issuerId', 'limit', 'cursor'];

    /** `selector` of the `agentMandates->revokeAll()` answer. */
    public const IDENTITY_AGENT_REVOKE_ALL_SELECTORS = ['subject', 'issuer'];

    /** Answer of `agentMandates->revokeAll()`. */
    public const IDENTITY_AGENT_REVOKE_ALL_RESULT_FIELDS = [
        'selector',
        'mandatesRevoked',
        'alreadyRevoked',
        'reservationsReleased',
        'sessionsEnded',
        'processed',
        'hasMore',
        'batchLimit',
    ];

    /** Most mandates one `agentMandates->revokeAll()` call handles; repeat while `hasMore`. */
    public const IDENTITY_AGENT_REVOKE_ALL_BATCH_LIMIT = 500;

    /** Body of `agents->setEmergencyStop()`: `suspended`, `reason` (required when turning the stop on). */
    public const IDENTITY_AGENT_EMERGENCY_STOP_FIELDS = ['suspended', 'reason'];

    /** Body of `agents->addEndpointDomain()`. */
    public const IDENTITY_AGENT_ENDPOINT_DOMAIN_FIELDS = ['domain'];

    /** Most agent endpoint domains one account can register. */
    public const IDENTITY_AGENT_ENDPOINT_DOMAIN_MAX = 50;

    /** `details.reason` of HTTP 400 `identity.agent_endpoint_domain.invalid_input`. */
    public const IDENTITY_AGENT_ENDPOINT_DOMAIN_REJECTIONS = [
        'required',
        'too_long',
        'scheme_not_allowed',
        'path_not_allowed',
        'wildcard_not_allowed',
        'userinfo_not_allowed',
        'whitespace_not_allowed',
        'ip_literal_not_allowed',
        'invalid_port',
        'invalid_hostname',
    ];

    /** `status` of a publisher directory entry. */
    public const IDENTITY_AGENT_PUBLISHER_DIRECTORY_STATUSES = ['listed', 'suspended'];

    /** Members of one publisher directory entry. */
    public const IDENTITY_AGENT_PUBLISHER_DIRECTORY_ENTRY_FIELDS = [
        'directoryId',
        'displayName',
        'issuerId',
        'signatureAgent',
        'keyDirectoryUrl',
        'status',
        'enabled',
        'issuerStatus',
        'updatedAt',
    ];

    /**
     * One entry of a mandate's `actions`. `requireBodyBound` overrides the
     * mandate's `integrity.requireBodyBound` for this action.
     */
    public const IDENTITY_AGENT_MANDATE_ACTION_FIELDS = ['code', 'attributes', 'limits', 'requiresConfirmation', 'requireBodyBound'];

    /**
     * `integrity` of a mandate. With `requireBodyBound: true` the mandate is
     * neither debited nor held for an agent call whose signature does not
     * cover the request body (reason `body_not_bound`). Without `integrity`
     * the mandate asks for nothing (an action can still ask with
     * `actions[].requireBodyBound`).
     */
    public const IDENTITY_AGENT_MANDATE_INTEGRITY_FIELDS = ['requireBodyBound'];

    /**
     * Body of `agents->commitReservation()` (the reservation id is in the path).
     * `currency`, `action`, `recipientRef` and `agentKeyId` are optional; each
     * one you send must match the hold (the context the user confirmed),
     * otherwise the hold stays open and the outcome names the mismatch.
     */
    public const IDENTITY_AGENT_RESERVATION_COMMIT_FIELDS = [
        'amount',
        'argumentsDigest',
        'idempotencyKey',
        'confirmation',
        'currency',
        'action',
        'recipientRef',
        'agentKeyId',
    ];

    /**
     * Body of `agents->createReservationConfirmationChallenge()` (optional): the
     * recipient as you show it to the user, masked by you (1-128 characters, at
     * most 6 digits). It comes back in `statement.recipient` and is not stored.
     */
    public const IDENTITY_AGENT_RESERVATION_CHALLENGE_FIELDS = ['recipientDisplay'];

    /** `recipientDisplay`: at most this many characters (after trimming). */
    public const IDENTITY_AGENT_RECIPIENT_DISPLAY_MAX_LENGTH = 128;

    /** `recipientDisplay`: at most this many digits (an unmasked account, card or phone number is refused). */
    public const IDENTITY_AGENT_RECIPIENT_DISPLAY_MAX_DIGITS = 6;

    /**
     * `context` of a reservation confirmation challenge: what the challenge is
     * derived from. `recipientHash` is present only when the hold carries a
     * recipient; every other member is always present (`null` when the hold
     * has no value). See {@see ConfirmationChallenge::verify()}.
     */
    public const IDENTITY_AGENT_CONFIRMATION_CONTEXT_FIELDS = [
        'typ',
        'v',
        'mandateId',
        'reservationId',
        'action',
        'amount',
        'currency',
        'recipientHash',
        'argumentsDigest',
        'agentIssuerId',
        'agentKeyId',
        'expiresAt',
    ];

    /** `context.v` the SDK verifies. */
    public const IDENTITY_AGENT_CONFIRMATION_CONTEXT_VERSION = 1;

    /**
     * `statement` of a reservation confirmation challenge: show it to the user
     * exactly as returned BEFORE the passkey prompt. `recipient` is present only
     * when you sent `recipientDisplay`; `agentPublisher` is the verified agent
     * publisher.
     */
    public const IDENTITY_AGENT_CONFIRMATION_STATEMENT_FIELDS = ['action', 'amount', 'currency', 'recipient', 'agentPublisher'];

    /**
     * Body of `agents->confirmReservation()` (the reservation id is in the path):
     * the user's passkey assertion and the idempotency key.
     */
    public const IDENTITY_AGENT_RESERVATION_CONFIRM_FIELDS = ['confirmation', 'idempotencyKey'];

    /** Body of `agents->releaseReservation()` (the reservation id is in the path). */
    public const IDENTITY_AGENT_RESERVATION_RELEASE_FIELDS = ['idempotencyKey'];

    /**
     * Body of `agents->openSession()`. `agentProof`, `surface`, `mandateId`,
     * `subjectRef` and `idempotencyKey` are required.
     */
    public const IDENTITY_AGENT_SESSION_OPEN_FIELDS = [
        'agentProof',
        'surface',
        'mandateId',
        'subjectRef',
        'idempotencyKey',
        'ttlSeconds',
        'idleTimeoutSeconds',
        'context',
    ];

    /** `context` of `agents->openSession()`. */
    public const IDENTITY_AGENT_SESSION_OPEN_CONTEXT_FIELDS = ['toolName'];

    /** Body of `agents->introspectSession()`. */
    public const IDENTITY_AGENT_SESSION_INTROSPECT_FIELDS = ['sessionToken', 'agentProof'];

    /** Body of `agents->refreshSession()` (the session id is in the path). */
    public const IDENTITY_AGENT_SESSION_REFRESH_FIELDS = ['idempotencyKey', 'ttlSeconds'];

    /** Body of `agents->endSession()` (the session id is in the path). */
    public const IDENTITY_AGENT_SESSION_END_FIELDS = ['endReason'];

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
    public const IDENTITY_AGENT_ACTION_CATALOG_VERSION = 2;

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
        'auth',
    ];

    /**
     * Action codes of catalog version 2, `<family>.<type>`. Version 2 added the
     * `auth` family (agent sessions); a mandate created with version 1 treats
     * those codes as outside the catalog and cannot open sessions. The list is
     * not closed: `custom:<name>` (your own action type) and a well-formed code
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
        'auth.login',
        'auth.token_refresh',
        'auth.logout',
        'auth.signup',
        'auth.password_reset',
        'auth.session_list',
    ];

    /**
     * `attributes.nature` of a mandate action that is not in the catalog.
     * `access` (catalog version 2) is the nature of `auth.login`,
     * `auth.token_refresh` and `auth.logout`.
     */
    public const IDENTITY_AGENT_ACTION_NATURES = ['money_movement', 'commitment', 'setting_change', 'data_read', 'access'];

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

    /**
     * `agent.mandate.reason` and `mandateConsumption.outcome` (besides `allowed`).
     * `agent_operations_suspended`: your emergency stop is on; `issuer_inactive`:
     * the publisher of the mandate (or of an ancestor) is inactive at your
     * account; `parent_not_active`: an ancestor of a delegated mandate is not
     * active; `amount_not_allowed`: a no-money mandate refuses a use with an amount.
     */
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
        'body_not_bound',
        'agent_operations_suspended',
        'issuer_inactive',
        'parent_not_active',
        'amount_not_allowed',
    ];

    /**
     * `mandateConsumption.skippedReason` (and `mandateReservation.skippedReason`):
     * why the mandate was not debited or held. `session_not_active` and
     * `session_binding_mismatch` answer a verify call with `sessionToken`;
     * `session_limit` and `catalog_version_unsupported` answer
     * `agents->openSession()` (also as `session.reason`). `agent_operations_suspended`:
     * your emergency stop is on (the evidence is still produced).
     */
    public const IDENTITY_AGENT_CONSUMPTION_SKIP_REASONS = [
        'consume_not_requested',
        'mandate_not_provided',
        'agent_not_verified',
        'subject_ref_missing',
        'replay_unprotected',
        'session_not_active',
        'session_binding_mismatch',
        'session_limit',
        'catalog_version_unsupported',
        'agent_operations_suspended',
    ];

    /**
     * `outcome` of `agents->commitReservation()` / `agents->releaseReservation()`.
     * `confirmation_required` (the hold asks for the user's confirmation and
     * the commit had none) and `confirmation_invalid` (not accepted; why in
     * `confirmationReason`) leave the hold open until it expires. `confirmed`
     * answers `agents->confirmReservation()`: the confirmation was verified and
     * recorded on the hold, which stays open. `currency_mismatch`,
     * `action_mismatch`, `recipient_mismatch` and `agent_key_mismatch` answer
     * a commit that sent that field with a value other than the hold's; the
     * hold stays open. `agent_operations_suspended` (emergency stop on),
     * `issuer_inactive` and `parent_not_active` leave the hold open too.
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
        'currency_mismatch',
        'action_mismatch',
        'recipient_mismatch',
        'agent_key_mismatch',
        'agent_operations_suspended',
        'issuer_inactive',
        'parent_not_active',
    ];

    /**
     * `releaseReason` of a hold. `mandate_revoked`: the mandate (or an ancestor)
     * was revoked, which releases its open holds at once.
     */
    public const IDENTITY_AGENT_RESERVATION_RELEASE_REASONS = ['requested', 'expired', 'subject_erased', 'mandate_revoked'];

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
     * `body_not_bound` (policy `strict`): a money movement or commitment by a
     * verified agent whose signature does not cover the request body.
     * `agent_operations_suspended`: your emergency stop is on; every preset
     * then recommends `deny` with this code alone.
     */
    public const IDENTITY_AGENT_RECOMMENDATION_REASON_CODES = [
        'agent_proof_failed',
        'agent_proof_missing',
        'mandate_not_provided',
        'mandate_refused',
        'confirmation_required',
        'session_not_active',
        'session_binding_mismatch',
        'body_not_bound',
        'agent_operations_suspended',
    ];

    /**
     * Stored status of an agent session (`status` filter of
     * `agentMandates->listSessions()`). An active session past its expiry or
     * idle timeout reads `expired`.
     */
    public const IDENTITY_AGENT_SESSION_STATUSES = ['active', 'ended', 'expired'];

    /**
     * `session.status` of `agents->introspectSession()` and of
     * `agents->verify()` with `sessionToken`: the stored status, or `not_found`
     * (an unknown token and another merchant's token get the same answer).
     */
    public const IDENTITY_AGENT_SESSION_LOOKUP_STATUSES = ['active', 'ended', 'expired', 'not_found'];

    /** `endReason` of an agent session. */
    public const IDENTITY_AGENT_SESSION_END_REASONS = [
        'logout',
        'mandate_revoked',
        'subject_erased',
        'expired',
        'idle_timeout',
        'ended_by_merchant',
    ];

    /** `endReason` you can send to `agents->endSession()` (default `logout`). */
    public const IDENTITY_AGENT_SESSION_REQUESTED_END_REASONS = ['logout', 'ended_by_merchant'];

    /**
     * `session.binding`: whether the agent that signed this call opened the
     * session. `matched` only for a verified, replay-protected signature of the
     * same publisher and signing key.
     */
    public const IDENTITY_AGENT_SESSION_BINDINGS = ['matched', 'issuer_mismatch', 'key_mismatch', 'proof_failed', 'proof_missing'];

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
