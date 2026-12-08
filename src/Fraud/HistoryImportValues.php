<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Fraud;

/**
 * History import — wire values of `/api/v1/fraud/history-imports`.
 *
 * A job imports up to 13 months of past events, outcome labels, block /
 * trusted list entries and declared customer profiles, in batches. Imported
 * rows are not billed and raise no alerts; counters are built once the job is
 * sealed. Same lists as the Node SDK `fraud/history-import-values.js`.
 */
final class HistoryImportValues
{
    public const HISTORY_IMPORT_KINDS = ['events', 'labels', 'list_entries', 'customer_profiles'];

    public const HISTORY_IMPORT_STATUSES = [
        'OPEN',
        'SEALED',
        'REBUILDING',
        'DONE',
        'FAILED',
        'CANCELLED',
        'ROLLED_BACK',
    ];

    /** `label` of an outcome label row. */
    public const HISTORY_IMPORT_LABEL_OUTCOMES = ['fraud', 'legit', 'loss_non_fraud'];

    /** `listType` of a list entry row. */
    public const HISTORY_IMPORT_LIST_TYPES = ['block', 'trusted'];

    public const HISTORY_IMPORT_CREATE_FIELDS = ['rangeFrom', 'cutoverAt', 'kinds', 'label'];
    public const HISTORY_IMPORT_LABEL_FIELDS = ['eventId', 'paymentId', 'label', 'labeledAt', 'reasonCode'];
    public const HISTORY_IMPORT_LIST_ENTRY_FIELDS = ['ref', 'listType', 'dataType', 'value', 'description', 'expiresAt'];
    public const HISTORY_IMPORT_CUSTOMER_PROFILE_FIELDS = [
        'ref',
        'customerId',
        'declaredMonthlyIncome',
        'expectedMonthlyVolume',
        'declaredAt',
    ];

    /** ISO-8601 with an explicit offset (`Z` or `±hh:mm`); a timestamp without one is rejected. */
    public const HISTORY_IMPORT_TIMESTAMP_PATTERN =
        '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2}(?:\.\d{1,9})?)?(?:Z|[+-]\d{2}:?\d{2})$/iD';

    public const HISTORY_IMPORT_LIMITS = [
        'eventsPerBatch' => 500,
        'labelsPerBatch' => 1000,
        'listEntriesPerBatch' => 1000,
        'customerProfilesPerBatch' => 1000,
        'maxDepthMonths' => 13,
        'labelLength' => 120,
        'batchSeqMax' => 2147483647,
        'listPageSizeMax' => 100,
        'rejectionsPageSizeMax' => 500,
    ];

    private function __construct()
    {
    }
}
