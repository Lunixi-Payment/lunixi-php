<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Identity;

/**
 * Error codes of the agent routes (`ApiException::getErrorCode()`). Same
 * values as the Node SDK `IdentityAgentErrorCode`.
 *
 * `MANDATE_NOT_FOUND`, `RESERVATION_NOT_FOUND`, `CONFIRMATION_KEY_NOT_FOUND`,
 * `VERIFICATION_NOT_FOUND`, `SESSION_NOT_FOUND`, `HISTORY_ISSUER_NOT_FOUND`,
 * `ENDPOINT_DOMAIN_NOT_FOUND`, `PUBLISHER_DIRECTORY_NOT_FOUND` and
 * `PUBLISHER_DIRECTORY_NOT_ENABLED` answer HTTP 404; the SDK
 * raises them as an `ApiException` with status 404 and this code (an HTTP 200
 * envelope with `success: false` and `meta.statusCode: 404` is raised the
 * same way).
 */
final class IdentityAgentErrorCode
{
    public const VERIFY_INVALID_INPUT = 'identity.agent_verify.invalid_input';
    public const VERIFY_PROOF_TYPE_UNSUPPORTED = 'identity.agent_verify.proof_type_unsupported';
    public const VERIFY_IDEMPOTENCY_CONFLICT = 'identity.agent_verify.idempotency_conflict';
    public const VERIFY_IN_PROGRESS = 'identity.agent_verify.in_progress';
    public const VERIFY_VERIFICATION_UNAVAILABLE = 'identity.agent_verify.verification_unavailable';
    public const VERIFY_SIGNING_UNAVAILABLE = 'identity.agent_verify.signing_unavailable';
    public const VERIFY_IDEMPOTENCY_UNAVAILABLE = 'identity.agent_verify.idempotency_unavailable';
    public const VERIFY_CONSUMPTION_UNCERTAIN = 'identity.agent_verify.consumption_uncertain';
    public const VERIFY_MERCHANT_DOMAINS_UNAVAILABLE = 'identity.agent_verify.merchant_domains_unavailable';
    public const VERIFY_RESERVATION_UNCERTAIN = 'identity.agent_verify.reservation_uncertain';
    public const VERIFY_POLICY_UNAVAILABLE = 'identity.agent_verify.policy_unavailable';
    public const MANDATE_INVALID_INPUT = 'identity.agent_mandate.invalid_input';
    public const MANDATE_NOT_FOUND = 'identity.agent_mandate.not_found';
    public const MANDATE_IDEMPOTENCY_CONFLICT = 'identity.agent_mandate.idempotency_conflict';
    public const MANDATE_CONFIRMATION_INVALID = 'identity.agent_mandate.confirmation_invalid';
    public const MANDATE_INVALID_CURSOR = 'identity.agent_mandate.invalid_cursor';
    public const MANDATE_INVALID_STATUS_FILTER = 'identity.agent_mandate.invalid_status_filter';
    public const RESERVATION_NOT_FOUND = 'identity.agent_mandate.reservation_not_found';
    public const RESERVATION_NOT_OPEN = 'identity.agent_mandate.reservation_not_open';
    public const RECEIPT_NOT_FOUND = 'identity.agent_mandate.receipt_not_found';
    public const CONFIRMATION_KEY_INVALID_INPUT = 'identity.agent_confirmation_key.invalid_input';
    public const CONFIRMATION_KEY_ALREADY_REGISTERED = 'identity.agent_confirmation_key.already_registered';
    public const CONFIRMATION_KEY_RP_ID_NOT_REGISTERED = 'identity.agent_confirmation_key.rp_id_not_registered';
    public const CONFIRMATION_KEY_NOT_FOUND = 'identity.agent_confirmation_key.not_found';
    public const CONFIRMATION_KEY_INVALID_CURSOR = 'identity.agent_confirmation_key.invalid_cursor';
    public const CONFIRMATION_KEY_INVALID_STATUS_FILTER = 'identity.agent_confirmation_key.invalid_status_filter';
    public const VERIFICATION_INVALID_FILTER = 'identity.agent_verification.invalid_filter';
    public const VERIFICATION_INVALID_CURSOR = 'identity.agent_verification.invalid_cursor';
    public const VERIFICATION_NOT_FOUND = 'identity.agent_verification.not_found';
    public const SESSION_INVALID_INPUT = 'identity.agent_session.invalid_input';
    public const SESSION_INVALID_PAYLOAD = 'identity.agent_session.invalid_payload';
    public const SESSION_INVALID_TOKEN = 'identity.agent_session.invalid_token';
    public const SESSION_NOT_FOUND = 'identity.agent_session.not_found';
    public const SESSION_UNAVAILABLE = 'identity.agent_session.unavailable';
    public const SESSION_INVALID_CURSOR = 'identity.agent_session.invalid_cursor';
    public const SESSION_INVALID_STATUS_FILTER = 'identity.agent_session.invalid_status_filter';
    public const MANDATE_DELEGATION_REFUSED = 'identity.agent_mandate.delegation_refused';
    public const POLICY_INVALID_INPUT = 'identity.agent_policy.invalid_input';
    public const HISTORY_INVALID_INPUT = 'identity.agent_history.invalid_input';
    public const HISTORY_ISSUER_NOT_FOUND = 'identity.agent_history.issuer_not_found';
    public const REGISTRY_INVALID_INPUT = 'identity.agent_registry.invalid_input';
    public const ENDPOINT_DOMAIN_INVALID_INPUT = 'identity.agent_endpoint_domain.invalid_input';
    public const ENDPOINT_DOMAIN_LIMIT_REACHED = 'identity.agent_endpoint_domain.limit_reached';
    public const ENDPOINT_DOMAIN_NOT_FOUND = 'identity.agent_endpoint_domain.not_found';
    public const PUBLISHER_DIRECTORY_INVALID_INPUT = 'identity.agent_publisher_directory.invalid_input';
    public const PUBLISHER_DIRECTORY_NOT_FOUND = 'identity.agent_publisher_directory.not_found';
    public const PUBLISHER_DIRECTORY_NOT_ENABLED = 'identity.agent_publisher_directory.not_enabled';
    public const PUBLISHER_DIRECTORY_ENTRY_SUSPENDED = 'identity.agent_publisher_directory.entry_suspended';
    public const PUBLISHER_DIRECTORY_ISSUER_CONFLICT = 'identity.agent_publisher_directory.issuer_conflict';

    private function __construct()
    {
    }
}
