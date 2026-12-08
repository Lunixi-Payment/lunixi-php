<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Fraud;

use Lunixi\Sdk\ApiClient;
use Lunixi\Sdk\Exception\ConfigurationException;

/**
 * Named lists, referenced in rule values as `@list:<slug>`.
 *
 *   list         GET    /api/v1/fraud/named-lists
 *   create       POST   /api/v1/fraud/named-lists
 *   update       PATCH  /api/v1/fraud/named-lists/{id}
 *   archive      DELETE /api/v1/fraud/named-lists/{id}
 *   listItems    GET    /api/v1/fraud/named-lists/{id}/items
 *   addItems     POST   /api/v1/fraud/named-lists/{id}/items
 *   removeItems  POST   /api/v1/fraud/named-lists/{id}/items/remove
 *
 * Needs the `fraud:manage_lists` permission. Writes need `$actorId` (sent as
 * `X-Actor-Id`, written to the audit log). Changes reach decisions within
 * seconds; flows do not need to be republished. Ready-made lists
 * (`scope: "platform"`, `readOnly: true`) can be read but not changed.
 */
final class FraudNamedListsClient
{
    private const PATH = '/api/v1/fraud/named-lists';
    private const ACTOR_ID_PATTERN = '/^[A-Za-z0-9._@+-]{1,64}$/';
    private const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    private ApiClient $api;

    public function __construct(ApiClient $api)
    {
        $this->api = $api;
    }

    /**
     * Your lists and the platform's ready-made lists.
     *
     * @return list<array<string,mixed>>
     */
    public function list(bool $includeArchived = false): array
    {
        $options = $includeArchived ? ['query' => ['includeArchived' => 'true']] : [];
        $result = self::dataOf($this->api->request('GET', self::PATH, null, $options));

        return isset($result['lists']) && is_array($result['lists']) ? array_values($result['lists']) : [];
    }

    /**
     * Creates a list. The slug and value kind cannot be changed later.
     *
     * @param array{slug:string, label:string, valueKind:string, description?:string} $list
     * @return array<string,mixed>
     */
    public function create(array $list, string $actorId): array
    {
        $actor = self::actor($actorId);
        self::rejectUnknown($list, NamedListValues::NAMED_LIST_CREATE_FIELDS, 'named list');
        if (!is_string($list['slug'] ?? null) || preg_match(NamedListValues::NAMED_LIST_SLUG_PATTERN, $list['slug']) !== 1) {
            throw new ConfigurationException(
                'slug must start with a lowercase letter and hold 2-64 lowercase letters, digits or underscores.'
            );
        }
        if (!is_string($list['label'] ?? null) || trim($list['label']) === '') {
            throw new ConfigurationException('label is required.');
        }
        self::text($list['label'], NamedListValues::NAMED_LIST_LIMITS['labelLength'], 'label');
        if (!in_array($list['valueKind'] ?? null, NamedListValues::NAMED_LIST_VALUE_KINDS, true)) {
            throw new ConfigurationException(
                'valueKind must be one of: ' . implode(', ', NamedListValues::NAMED_LIST_VALUE_KINDS) . '.'
            );
        }
        if (array_key_exists('description', $list)) {
            self::text($list['description'], NamedListValues::NAMED_LIST_LIMITS['descriptionLength'], 'description');
        }

        return self::dataOf($this->api->request('POST', self::PATH, $list, ['actorId' => $actor]));
    }

    /**
     * Changes the label and/or description.
     *
     * @param array{label?:string, description?:string} $changes
     * @return array<string,mixed>
     */
    public function update(string $listId, array $changes, string $actorId): array
    {
        $path = self::listPath($listId);
        $actor = self::actor($actorId);
        self::rejectUnknown($changes, NamedListValues::NAMED_LIST_UPDATE_FIELDS, 'named list update');
        if ($changes === []) {
            throw new ConfigurationException('Pass label and/or description to change.');
        }
        if (array_key_exists('label', $changes)) {
            self::text($changes['label'], NamedListValues::NAMED_LIST_LIMITS['labelLength'], 'label');
        }
        if (array_key_exists('description', $changes)) {
            self::text($changes['description'], NamedListValues::NAMED_LIST_LIMITS['descriptionLength'], 'description');
        }

        return self::dataOf($this->api->request('PATCH', $path, $changes, ['actorId' => $actor]));
    }

    /**
     * Archives a list. A list used by a flow or rule group that is not archived
     * is refused with 409 `fraud.named_list.in_use` (`details.usage`).
     *
     * @return array<string,mixed>
     */
    public function archive(string $listId, string $actorId): array
    {
        $path = self::listPath($listId);
        $actor = self::actor($actorId);

        return self::dataOf($this->api->request('DELETE', $path, null, ['actorId' => $actor]));
    }

    /**
     * One page of a list's values: `list`, `items`, `total`, `limit`, `offset`.
     * Personal data kinds are returned masked; `search` matches an exact value.
     *
     * @param array{limit?:int, offset?:int, search?:string} $filters
     * @return array<string,mixed>
     */
    public function listItems(string $listId, array $filters = []): array
    {
        $path = self::listPath($listId) . '/items';
        self::rejectUnknown($filters, ['limit', 'offset', 'search'], 'item filter');
        $query = [];
        if (array_key_exists('limit', $filters)) {
            $max = NamedListValues::NAMED_LIST_LIMITS['pageSizeMax'];
            if (!is_int($filters['limit']) || $filters['limit'] < 1 || $filters['limit'] > $max) {
                throw new ConfigurationException("limit must be an integer from 1 to {$max}.");
            }
            $query['limit'] = $filters['limit'];
        }
        if (array_key_exists('offset', $filters)) {
            if (!is_int($filters['offset']) || $filters['offset'] < 0) {
                throw new ConfigurationException('offset must be a non-negative integer.');
            }
            $query['offset'] = $filters['offset'];
        }
        if (isset($filters['search']) && $filters['search'] !== '') {
            self::text($filters['search'], NamedListValues::NAMED_LIST_LIMITS['valueLength'], 'search');
            $query['search'] = $filters['search'];
        }

        return self::dataOf($this->api->request('GET', $path, null, $query === [] ? [] : ['query' => $query]));
    }

    /**
     * Adds up to 5,000 values. Values already on the list are reported, not
     * rewritten. Every row comes back with a `verdict` (`new`, `already_listed`,
     * `duplicate_in_request`, `invalid`) and, when invalid, a `reason`. With
     * `$dryRun = true` nothing is written.
     *
     * @param list<array{value:string, note?:string, expiresAt?:string}> $items
     * @return array<string,mixed>
     */
    public function addItems(string $listId, array $items, string $actorId, ?bool $dryRun = null): array
    {
        $path = self::listPath($listId) . '/items';
        $actor = self::actor($actorId);
        if ($items !== [] && array_keys($items) !== range(0, count($items) - 1)) {
            throw new ConfigurationException('items must be a list.');
        }
        self::callSize(count($items), 'items');
        $limits = NamedListValues::NAMED_LIST_LIMITS;
        foreach ($items as $index => $item) {
            $where = "items[{$index}]";
            if (!is_array($item)) {
                throw new ConfigurationException("{$where} must be an object.");
            }
            self::rejectUnknown($item, NamedListValues::NAMED_LIST_ITEM_FIELDS, $where);
            $value = $item['value'] ?? null;
            if (!is_string($value) || $value === '' || strlen($value) > $limits['valueLength']) {
                throw new ConfigurationException(
                    "{$where}.value must be a non-empty string of at most {$limits['valueLength']} characters."
                );
            }
            if (array_key_exists('note', $item)) {
                self::text($item['note'], $limits['noteLength'], "{$where}.note");
            }
            if (array_key_exists('expiresAt', $item)
                && (!is_string($item['expiresAt']) || strtotime($item['expiresAt']) === false)) {
                throw new ConfigurationException("{$where}.expiresAt must be an ISO 8601 date-time string.");
            }
        }
        $body = ['items' => $items];
        if ($dryRun !== null) {
            $body['dryRun'] = $dryRun;
        }

        return self::dataOf($this->api->request('POST', $path, $body, ['actorId' => $actor]));
    }

    /**
     * Removes values by value and/or by item id (up to 5,000 together).
     * Returns `removed`, `notFound`, `invalid`, `listVersion`, `itemCount`.
     *
     * @param array{values?:list<string>, itemIds?:list<string>} $selection
     * @return array<string,mixed>
     */
    public function removeItems(string $listId, array $selection, string $actorId): array
    {
        $path = self::listPath($listId) . '/items/remove';
        $actor = self::actor($actorId);
        self::rejectUnknown($selection, NamedListValues::NAMED_LIST_REMOVE_FIELDS, 'remove');
        $body = [];
        $count = 0;
        foreach (NamedListValues::NAMED_LIST_REMOVE_FIELDS as $key) {
            if (!array_key_exists($key, $selection)) {
                continue;
            }
            $entries = $selection[$key];
            if (!is_array($entries)) {
                throw new ConfigurationException("{$key} must be a list of non-empty strings.");
            }
            foreach ($entries as $entry) {
                if (!is_string($entry) || $entry === '') {
                    throw new ConfigurationException("{$key} must be a list of non-empty strings.");
                }
                if ($key === 'itemIds' && preg_match(self::UUID_PATTERN, $entry) !== 1) {
                    throw new ConfigurationException('itemIds must hold item UUIDs.');
                }
            }
            $body[$key] = array_values($entries);
            $count += count($entries);
        }
        self::callSize($count, 'values and itemIds together');

        return self::dataOf($this->api->request('POST', $path, $body, ['actorId' => $actor]));
    }

    private static function listPath(string $listId): string
    {
        if (preg_match(self::UUID_PATTERN, $listId) !== 1) {
            throw new ConfigurationException("listId must be the list's UUID.");
        }

        return self::PATH . '/' . rawurlencode($listId);
    }

    private static function actor(string $actorId): string
    {
        $actor = trim($actorId);
        if (preg_match(self::ACTOR_ID_PATTERN, $actor) !== 1) {
            throw new ConfigurationException(
                'actorId (X-Actor-Id) is required: the person in your organization making the change, 1-64 characters of letters, digits and . _ @ + -'
            );
        }

        return $actor;
    }

    private static function callSize(int $count, string $what): void
    {
        $max = NamedListValues::NAMED_LIST_LIMITS['itemsPerCall'];
        if ($count < 1 || $count > $max) {
            throw new ConfigurationException("{$what} must hold 1 to {$max} entries per call.");
        }
    }

    /**
     * @param array<array-key,mixed> $object
     * @param list<string> $allowed
     */
    private static function rejectUnknown(array $object, array $allowed, string $where): void
    {
        foreach (array_keys($object) as $key) {
            if (!in_array($key, $allowed, true)) {
                throw new ConfigurationException("Unknown {$where} field \"{$key}\"; the gateway rejects it with 400.");
            }
        }
    }

    /** @param mixed $value */
    private static function text($value, int $max, string $field): void
    {
        if (!is_string($value) || (function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value)) > $max) {
            throw new ConfigurationException("{$field} must be a string of at most {$max} characters.");
        }
    }

    /**
     * @param array<string,mixed> $response
     * @return array<string,mixed>
     */
    private static function dataOf(array $response): array
    {
        return isset($response['data']) && is_array($response['data']) ? $response['data'] : $response;
    }
}
