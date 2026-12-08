<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Identity;

use Lunixi\Sdk\Http\Envelope;

/**
 * One page of an agent list, newest first: `agentMandates->list()`,
 * `agentMandates->listReservations()`, `agentConfirmationKeys->list()` and
 * `agents->listVerifications()`.
 *
 * The gateway answers `data` as the row list with the envelope's `pageInfo`
 * (`hasMore`, `nextCursor`, `totalCount`) beside it. Pass {@see nextCursor()}
 * back verbatim as the `cursor` filter; the cursor is opaque.
 */
final class IdentityAgentMandatePage
{
    /** @var array<int,array<string,mixed>> */
    private array $items;

    private ?string $nextCursor;

    private bool $hasMore;

    private ?int $totalCount;

    /** @var array<string,mixed> */
    private array $raw;

    /** @param array<string,mixed> $response The full list envelope. */
    public function __construct(array $response)
    {
        $this->raw = $response;
        $this->items = Envelope::items($response);
        $data = Envelope::data($response);
        $pageInfo = null;
        foreach ([$response['pageInfo'] ?? null, $data['pageInfo'] ?? null] as $candidate) {
            if (is_array($candidate)) {
                $pageInfo = $candidate;
                break;
            }
        }
        $cursor = is_array($pageInfo) ? ($pageInfo['nextCursor'] ?? null) : null;
        $this->nextCursor = is_string($cursor) && $cursor !== '' ? $cursor : null;
        $hasMore = is_array($pageInfo) ? ($pageInfo['hasMore'] ?? null) : null;
        $this->hasMore = is_bool($hasMore) ? $hasMore : $this->nextCursor !== null;
        $total = is_array($pageInfo) ? ($pageInfo['totalCount'] ?? null) : null;
        $this->totalCount = is_int($total) ? $total : null;
    }

    /** @return array<int,array<string,mixed>> The rows of this page. */
    public function items(): array
    {
        return $this->items;
    }

    public function count(): int
    {
        return count($this->items);
    }

    /** Opaque cursor of the next page, or null on the last page. */
    public function nextCursor(): ?string
    {
        return $this->nextCursor;
    }

    public function hasMore(): bool
    {
        return $this->hasMore;
    }

    /** Null unless the gateway counted the rows. */
    public function totalCount(): ?int
    {
        return $this->totalCount;
    }

    /** @return array<string,mixed> The whole list envelope. */
    public function raw(): array
    {
        return $this->raw;
    }
}
