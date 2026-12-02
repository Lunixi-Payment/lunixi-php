<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Fraud;

/**
 * UK APP reimbursement claim — wire values of `POST /api/v1/fraud/uk-claims`.
 *
 * The gateway validates the body with `forbidNonWhitelisted`: an unknown key is
 * a 400. These lists let the SDK fail locally with the offending key name.
 * Same lists as the Node SDK `fraud/uk-claim-values.js`.
 */
final class UkClaimValues
{
    public const UK_CLAIM_FIELDS = [
        'role',
        'reportedAt',
        'externalClaimRef',
        'linkedClaimIds',
        'subMerchantRef',
        'victimRef',
        'payerType',
        'payerStaffCount',
        'payerTurnoverOrBalanceEurMinor',
        'payerAnnualIncomeGbpMinor',
        'reportedBy',
        'scamType',
        'currency',
        'counterpartyPspCode',
        'payments',
    ];

    public const UK_CLAIM_PAYMENT_FIELDS = [
        'paymentRef',
        'fraudDecisionLogId',
        'traceId',
        'scheme',
        'executedAt',
        'amountMinor',
        'receivingPspCode',
        'payeeIban',
        'payeeSortCode',
        'payeeAccountNumber',
        'warningRecord',
        'delayRecord',
    ];

    public const UK_CLAIM_ROLES = ['sending', 'receiving'];

    public const UK_CLAIM_PAYER_TYPES = ['individual', 'micro_enterprise', 'charity', 'business_other'];

    public const UK_CLAIM_REPORTED_BY = ['victim', 'agent'];

    public const UK_CLAIM_SCAM_TYPES = [
        'impersonation_bank_police',
        'impersonation_other',
        'investment',
        'romance',
        'purchase',
        'advance_fee',
        'invoice_mandate',
        'ceo_fraud',
        'other',
    ];

    public const UK_CLAIM_SCHEMES = ['faster_payments', 'chaps', 'bacs', 'sepa', 'swift', 'on_us', 'card', 'other'];

    /** Deadline kinds carried by the `fraud.uk_claim.deadline` webhook event. */
    public const UK_CLAIM_DEADLINE_KINDS = ['receiving_notify', 'reimburse', 'hard_close'];

    private function __construct()
    {
    }
}
