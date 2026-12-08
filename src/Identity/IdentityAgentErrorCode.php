<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Identity;

/**
 * Error codes of the agent routes (`ApiException::getErrorCode()`). Same
 * values as the Node SDK `IdentityAgentErrorCode`.
 *
 * `MANDATE_NOT_FOUND` arrives as HTTP 200 with `success: false` and
 * `meta.statusCode: 404`; the SDK raises it as an `ApiException` with status
 * 404 and this code.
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
    public const MANDATE_INVALID_INPUT = 'identity.agent_mandate.invalid_input';
    public const MANDATE_NOT_FOUND = 'identity.agent_mandate.not_found';

    private function __construct()
    {
    }
}
