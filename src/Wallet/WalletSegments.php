<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Http\Envelope;

/**
 * Customer groups (segments): list groups and members, add or remove up to 1000 customers per request on a
 * manually managed group. Permissions wallet:segment:read / wallet:segment:write. Reached as
 * `$lunixi->wallet()->segments`.
 */
final class WalletSegments
{
    private WalletInvoker $invoker;

    public function __construct(WalletInvoker $invoker)
    {
        $this->invoker = $invoker;
    }

    /**
     * Customer groups (`GET /wallet/segments`).
     *
     * @param array<string,mixed> $filters programId
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function list(array $filters = []): WalletPage
    {
        return new WalletPage($this->invoker->call('listSegments', [], null, null, $filters));
    }

    /**
     * Members of a group, cursor paged (`GET /wallet/segments/:segmentId/members`).
     *
     * @param array<string,mixed> $filters limit (1-200), cursor
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function listMembers(string $segmentId, array $filters = []): WalletPage
    {
        return new WalletPage($this->invoker->call('listSegmentMembers', ['segmentId' => $segmentId], null, null, $filters));
    }

    /**
     * Adds customers to a manually managed group; row results ADDED, ALREADY_MEMBER, NOT_FOUND
     * (`POST /wallet/segments/:segmentId/members`).
     *
     * @param array<string,mixed> $request endUserIds (1-1000), reason (3-400 characters)
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function addMembers(string $segmentId, array $request, string $idempotencyKey): array
    {
        return Envelope::data($this->invoker->call('addSegmentMembers', ['segmentId' => $segmentId], $request, $idempotencyKey));
    }

    /**
     * Removes customers from a manually managed group; row results REMOVED, NOT_MEMBER
     * (`POST /wallet/segments/:segmentId/members/remove`).
     *
     * @param array<string,mixed> $request endUserIds (1-1000), reason (3-400 characters)
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function removeMembers(string $segmentId, array $request, string $idempotencyKey): array
    {
        return Envelope::data($this->invoker->call('removeSegmentMembers', ['segmentId' => $segmentId], $request, $idempotencyKey));
    }
}
