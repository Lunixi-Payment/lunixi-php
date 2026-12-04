<?php

declare(strict_types=1);

namespace Lunixi\Sdk\BankConnect;

use DateTimeInterface;
use Generator;
use Lunixi\Sdk\ApiClient;
use Lunixi\Sdk\Commerce\Money;
use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;

/**
 * POS accounts — your merchant records at a connected bank —
 * `$lunixi->bankConnect()->posAccounts()`.
 *
 *   listAccounts / iterateAccounts            GET  /api/v1/bank-connect/pos-accounts
 *   getAccount                                GET  /api/v1/bank-connect/pos-accounts/{posAccountId}
 *   listTerminals / iterateTerminals          GET  …/{posAccountId}/terminals
 *   listTransactions / iterateTransactions    GET  …/{posAccountId}/transactions
 *   listStatement / iterateStatement          GET  …/{posAccountId}/statement
 *   getDaySummary                             GET  …/{posAccountId}/days/{businessDate}
 *   requestSync                               POST …/{posAccountId}/sync
 *
 * These are the bank's records: every terminal of yours at the bank is
 * included (other devices, virtual POS, e-commerce). Read only on a connection
 * whose capabilities include POS_ACQUIRING. Card numbers are masked.
 * Scopes: `bank-connect:view` for accounts, terminals and requestSync;
 * `bank-connect:transactions:view` for transactions, the statement and the
 * day summary. A field without a value is null. 404
 * `bank_connect.acquiring_account.not_found` for an unknown POS account; 400
 * `bank_connect.acquiring.range_invalid` for a range the service rejects.
 * The `bank_pos.day_closed` webhook (BankPosEvents) reports a closed day.
 */
final class BankPosClient
{
    private const BASE = '/api/v1/bank-connect/pos-accounts';

    private const MAX_LIMIT = 100;

    private const RANGE_MAX_DAYS = 92;

    private const FILTERS = [
        'listAccounts' => ['limit', 'cursor', 'connectionId'],
        'listTerminals' => ['limit', 'cursor'],
        'listTransactions' => [
            'limit', 'cursor', 'terminalId', 'from', 'to', 'type', 'cardBrand',
            'minAmountMinor', 'maxAmountMinor', 'provisional',
        ],
        'listStatement' => ['limit', 'cursor', 'terminalId', 'from', 'to'],
    ];

    private ApiClient $api;

    public function __construct(ApiClient $api)
    {
        $this->api = $api;
    }

    /**
     * @param array<string,mixed> $filters limit, cursor, connectionId.
     * @return BankConnectPage<BankPosAccount>
     * @throws ApiException
     */
    public function listAccounts(array $filters = []): BankConnectPage
    {
        return new BankConnectPage(
            $this->read('', self::query($filters, 'listAccounts')),
            static fn (array $row) => new BankPosAccount($row)
        );
    }

    /**
     * @param array<string,mixed> $filters
     * @return Generator<int,BankPosAccount>
     */
    public function iterateAccounts(array $filters = []): Generator
    {
        return self::paginate(fn (array $page) => $this->listAccounts($page), $filters);
    }

    /** @throws ApiException */
    public function getAccount(string $posAccountId): BankPosAccount
    {
        return new BankPosAccount(self::dataOf($this->read(self::accountPath($posAccountId))));
    }

    /**
     * @param array<string,mixed> $filters limit, cursor.
     * @return BankConnectPage<BankPosTerminal>
     * @throws ApiException
     */
    public function listTerminals(string $posAccountId, array $filters = []): BankConnectPage
    {
        return new BankConnectPage(
            $this->read(self::accountPath($posAccountId) . '/terminals', self::query($filters, 'listTerminals')),
            static fn (array $row) => new BankPosTerminal($row)
        );
    }

    /**
     * @param array<string,mixed> $filters
     * @return Generator<int,BankPosTerminal>
     */
    public function iterateTerminals(string $posAccountId, array $filters = []): Generator
    {
        return self::paginate(fn (array $page) => $this->listTerminals($posAccountId, $page), $filters);
    }

    /**
     * POS transactions (scope `bank-connect:transactions:view`). `from`
     * (inclusive) / `to` (exclusive) filter on the transaction time — a
     * DateTimeInterface or an ISO-8601 string with a time zone, at most 92 days
     * apart; without them the last 30 days. `type` takes one value or a list of
     * BankPosTransactionType constants. `provisional` true: only intraday rows,
     * false: only final ones.
     *
     * @param array<string,mixed> $filters limit, cursor, terminalId, from, to, type, cardBrand,
     *   minAmountMinor, maxAmountMinor, provisional.
     * @return BankConnectPage<BankPosTransaction>
     * @throws ApiException
     */
    public function listTransactions(string $posAccountId, array $filters = []): BankConnectPage
    {
        $query = self::query($filters, 'listTransactions');
        self::assertTimeRange($filters);
        if (isset($query['minAmountMinor'], $query['maxAmountMinor'])
            && Money::compare((string) $query['minAmountMinor'], (string) $query['maxAmountMinor']) > 0) {
            throw new ConfigurationException("'minAmountMinor' must not be greater than 'maxAmountMinor'.");
        }

        return new BankConnectPage(
            $this->read(self::accountPath($posAccountId) . '/transactions', $query),
            static fn (array $row) => new BankPosTransaction($row)
        );
    }

    /**
     * @param array<string,mixed> $filters
     * @return Generator<int,BankPosTransaction>
     */
    public function iterateTransactions(string $posAccountId, array $filters = []): Generator
    {
        return self::paginate(fn (array $page) => $this->listTransactions($posAccountId, $page), $filters);
    }

    /**
     * The value date calendar (scope `bank-connect:transactions:view`), oldest
     * value date first. `from` / `to` are YYYY-MM-DD value dates, both
     * inclusive; without `from` today, without `to` 60 days after today.
     *
     * @param array<string,mixed> $filters limit, cursor, terminalId, from, to.
     * @return BankConnectPage<BankPosStatementLine>
     * @throws ApiException
     */
    public function listStatement(string $posAccountId, array $filters = []): BankConnectPage
    {
        return new BankConnectPage(
            $this->read(self::accountPath($posAccountId) . '/statement', self::query($filters, 'listStatement')),
            static fn (array $row) => new BankPosStatementLine($row)
        );
    }

    /**
     * @param array<string,mixed> $filters
     * @return Generator<int,BankPosStatementLine>
     */
    public function iterateStatement(string $posAccountId, array $filters = []): Generator
    {
        return self::paginate(fn (array $page) => $this->listStatement($posAccountId, $page), $filters);
    }

    /**
     * End-of-day status and totals of one day (YYYY-MM-DD, Turkey time).
     *
     * @throws ApiException
     */
    public function getDaySummary(string $posAccountId, string $businessDate): BankPosDaySummary
    {
        $day = self::requireDay($businessDate, 'businessDate');

        return new BankPosDaySummary(self::dataOf($this->read(self::accountPath($posAccountId) . '/days/' . $day)));
    }

    /**
     * Brings the intraday read forward. SCHEDULED with scheduledAt() when the
     * bank's read interval has not passed.
     *
     * @throws ApiException 409 `bank_connect.capability.disabled` when POS_ACQUIRING
     *   is turned off on the connection.
     */
    public function requestSync(string $posAccountId): BankPosSyncRequest
    {
        $response = $this->api->request('POST', self::BASE . self::accountPath($posAccountId) . '/sync', null, ['stepUp' => true]);

        return new BankPosSyncRequest(self::dataOf($response));
    }

    /**
     * @param array<string,string|int> $query
     * @return array<string,mixed>
     * @throws ApiException
     */
    private function read(string $path, array $query = []): array
    {
        $options = ['stepUp' => true];
        if ($query !== []) {
            $options['query'] = $query;
        }

        return $this->api->request('GET', self::BASE . $path, null, $options);
    }

    /**
     * @param callable(array<string,mixed>):BankConnectPage<mixed> $fetchPage
     * @param array<string,mixed> $filters
     * @return Generator<int,mixed>
     */
    private static function paginate(callable $fetchPage, array $filters): Generator
    {
        do {
            $page = $fetchPage($filters);
            foreach ($page->items() as $item) {
                yield $item;
            }
            $filters['cursor'] = $page->nextCursor();
        } while ($page->hasMore());
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<string,string|int>
     */
    private static function query(array $filters, string $route): array
    {
        $allowed = self::FILTERS[$route];
        $unknown = array_diff(array_keys($filters), $allowed);
        if ($unknown !== []) {
            throw new ConfigurationException(sprintf(
                'Unknown POS account filter(s): %s. Allowed: %s. The gateway rejects unknown query fields with 400.',
                implode(', ', $unknown),
                implode(', ', $allowed)
            ));
        }
        $query = [];
        foreach ($allowed as $key) {
            $value = $filters[$key] ?? null;
            if ($value === null || $value === '' || $value === []) {
                continue;
            }
            $query[$key] = self::filterValue($key, $value, $route);
        }

        return $query;
    }

    /**
     * @param mixed $value
     * @return string|int
     */
    private static function filterValue(string $key, $value, string $route)
    {
        switch ($key) {
            case 'limit':
                if (!is_int($value) || $value < 1 || $value > self::MAX_LIMIT) {
                    throw new ConfigurationException("'limit' must be an integer from 1 to " . self::MAX_LIMIT . '.');
                }
                return $value;
            case 'cursor':
                if (!is_string($value) || $value === '') {
                    throw new ConfigurationException("'cursor' must be the nextCursor of the previous page, passed back unchanged.");
                }
                return $value;
            case 'cardBrand':
                if (!is_string($value) || preg_match('/^[A-Za-z]{1,16}$/', trim($value)) !== 1) {
                    throw new ConfigurationException("'cardBrand' must be a card brand such as VISA, MASTERCARD, TROY or AMEX.");
                }
                return trim($value);
            case 'connectionId':
            case 'terminalId':
                return self::requireId(is_string($value) ? $value : '', $key);
            case 'from':
            case 'to':
                return $route === 'listStatement' ? self::requireDay($value, $key) : self::isoTime($key, $value);
            case 'type':
                $values = is_array($value) ? $value : [$value];
                foreach ($values as $entry) {
                    if (!is_string($entry) || !in_array($entry, BankPosTransactionType::ALL, true)) {
                        throw new ConfigurationException("'type' must be one of " . implode(', ', BankPosTransactionType::ALL) . '.');
                    }
                }
                return implode(',', $values);
            case 'minAmountMinor':
            case 'maxAmountMinor':
                $amount = Money::canonical($value, true);
                if (strpos($amount, '-') === 0) {
                    throw new ConfigurationException("'{$key}' must not be negative.");
                }
                return $amount;
            case 'provisional':
                if (!is_bool($value)) {
                    throw new ConfigurationException("'provisional' must be true or false.");
                }
                return $value ? 'true' : 'false';
            default:
                throw new ConfigurationException("Unknown POS account filter '{$key}'.");
        }
    }

    /** @param mixed $value */
    private static function isoTime(string $key, $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format(DateTimeInterface::ATOM);
        }
        if (is_string($value) && trim($value) !== '') {
            return trim($value);
        }
        throw new ConfigurationException("'{$key}' must be a DateTimeInterface or an ISO-8601 string with a time zone.");
    }

    /** @param array<string,mixed> $filters */
    private static function assertTimeRange(array $filters): void
    {
        $from = self::epoch($filters['from'] ?? null);
        $to = self::epoch($filters['to'] ?? null);
        if ($from === null || $to === null) {
            return;
        }
        if ($from > $to) {
            throw new ConfigurationException("'from' must not be after 'to'.");
        }
        if ($to - $from > self::RANGE_MAX_DAYS * 86400) {
            throw new ConfigurationException("'from' and 'to' may be at most " . self::RANGE_MAX_DAYS . ' days apart.');
        }
    }

    /** @param mixed $value */
    private static function epoch($value): ?int
    {
        if ($value instanceof DateTimeInterface) {
            return $value->getTimestamp();
        }
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        $time = strtotime(trim($value));

        return $time === false ? null : $time;
    }

    /** @param mixed $value */
    private static function requireDay($value, string $field): string
    {
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($value)) !== 1) {
            throw new ConfigurationException("'{$field}' must be a date in YYYY-MM-DD form.");
        }

        return trim($value);
    }

    private static function accountPath(string $posAccountId): string
    {
        return '/' . rawurlencode(self::requireId($posAccountId, 'posAccountId'));
    }

    private static function requireId(string $value, string $field): string
    {
        if (trim($value) === '') {
            throw new ConfigurationException("{$field} is required.");
        }

        return trim($value);
    }

    /**
     * @param array<string,mixed> $response
     * @return array<string,mixed>
     */
    private static function dataOf(array $response): array
    {
        return isset($response['data']) && is_array($response['data']) ? $response['data'] : [];
    }
}
