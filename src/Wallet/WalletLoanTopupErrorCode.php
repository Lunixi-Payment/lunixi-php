<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

/**
 * Error codes of the shopping-loan top-up steps (`loan/verification`, `loan/verification/resend`,
 * `loan/offers`, `loan/start`; `ApiException::getErrorCode()`).
 */
final class WalletLoanTopupErrorCode
{
    /** 422 — wrong one-time code; `details.attemptsRemaining`. */
    public const CODE_INVALID = 'WALLET_LOAN_CODE_INVALID';
    /** 429 — too many wrong codes; start a new verification. */
    public const OTP_MAX_ATTEMPTS = 'WALLET_OTP_MAX_ATTEMPTS';
    /** 410 — the code expired. */
    public const OTP_EXPIRED = 'WALLET_OTP_EXPIRED';
    /** 404 — no verification for this top-up. */
    public const OTP_NOT_FOUND = 'WALLET_OTP_NOT_FOUND';
    /** 429 — a new code is not available yet; `details.retryAfterSeconds`. */
    public const OTP_COOLDOWN = 'WALLET_OTP_COOLDOWN';
    /** 429 — the most codes for this top-up were sent. */
    public const OTP_RESEND_LIMIT = 'WALLET_OTP_RESEND_LIMIT';
    /** 422 — the applicant's details were refused; `details.field`. */
    public const APPLICANT_INVALID = 'WALLET_LOAN_APPLICANT_INVALID';
    /** 422 — no loan offer for this customer. */
    public const NOT_ELIGIBLE = 'WALLET_LOAN_NOT_ELIGIBLE';
    /** 409 — the top-up is not at this step. */
    public const OPERATION_STATE_INVALID = 'WALLET_OPERATION_STATE_INVALID';
    /** 503 — the payment side is unavailable; retry later. */
    public const PAYMENT_UNAVAILABLE = 'WALLET_PAYMENT_UNAVAILABLE';

    private function __construct()
    {
    }
}
