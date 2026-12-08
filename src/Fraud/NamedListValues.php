<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Fraud;

/**
 * Named lists — wire values of `/api/v1/fraud/named-lists`.
 *
 * A named list is referenced in a rule value as `@list:<slug>` and resolved at
 * decision time. Same lists as the Node SDK `fraud/named-list-values.js`.
 */
final class NamedListValues
{
    public const NAMED_LIST_VALUE_KINDS = [
        'country',
        'currency',
        'mcc',
        'bin',
        'ip',
        'asn',
        'customer_id',
        'terminal_id',
        'text',
        'email',
        'phone',
        'tc_number',
        'card_fingerprint',
    ];

    /** Stored only as a keyed digest plus a mask; returned masked. */
    public const NAMED_LIST_PERSONAL_DATA_KINDS = ['email', 'phone', 'tc_number', 'card_fingerprint'];

    /** Per-row result of `addItems`. */
    public const NAMED_LIST_ITEM_VERDICTS = ['new', 'duplicate_in_request', 'already_listed', 'invalid'];

    /** `reason` of an `invalid` row. */
    public const NAMED_LIST_ITEM_REASONS = ['invalid_value', 'note_too_long', 'invalid_expires_at'];

    public const NAMED_LIST_SCOPES = ['platform', 'merchant'];
    public const NAMED_LIST_STATUSES = ['ACTIVE', 'ARCHIVED'];

    public const NAMED_LIST_CREATE_FIELDS = ['slug', 'label', 'valueKind', 'description'];
    public const NAMED_LIST_UPDATE_FIELDS = ['label', 'description'];
    public const NAMED_LIST_ITEM_FIELDS = ['value', 'note', 'expiresAt'];
    public const NAMED_LIST_REMOVE_FIELDS = ['values', 'itemIds'];

    public const NAMED_LIST_REFERENCE_PREFIX = '@list:';
    public const NAMED_LIST_SLUG_PATTERN = '/^[a-z][a-z0-9_]{1,63}$/';

    public const NAMED_LIST_LIMITS = [
        'listsPerMerchant' => 200,
        'itemsPerList' => 100000,
        'itemsPerCall' => 5000,
        'labelLength' => 120,
        'descriptionLength' => 500,
        'noteLength' => 200,
        'valueLength' => 256,
        'pageSizeMax' => 500,
    ];

    private function __construct()
    {
    }
}
