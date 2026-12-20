<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Http\Envelope;

/**
 * Event rewards: report customer events, read the rewards they earned, export grants. Reached as
 * `$lunixi->wallet()->rewards`.
 */
final class WalletRewards
{
    private WalletInvoker $invoker;

    public function __construct(WalletInvoker $invoker)
    {
        $this->invoker = $invoker;
    }

    /**
     * Reward event types defined for your program (`GET /wallet/reward-event-types`).
     *
     * @param array<string,mixed> $filters programId
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function listEventTypes(array $filters = []): WalletPage
    {
        return new WalletPage($this->invoker->call('listRewardEventTypes', [], null, null, $filters));
    }

    /**
     * Reports a customer event that may earn a reward. The same eventId again earns nothing new (replayed: true)
     * (`POST /wallet/reward-events`).
     *
     * @param array<string,mixed> $request programId, eventTypeCode, eventId, endUserId, occurredAt; optional
     *   attributes, triggeringOperationId, deviceRef, attestation
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function submitEvent(array $request): array
    {
        return Envelope::data($this->invoker->call('submitRewardEvent', [], $request));
    }

    /**
     * Previews which rewards an event would earn; nothing is written (`POST /wallet/reward-events/dry-run`).
     *
     * @param array<string,mixed> $request programId, eventTypeCode, eventId, endUserId, occurredAt; optional
     *   attributes, triggeringOperationId, deviceRef, attestation
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function dryRunEvent(array $request): array
    {
        return Envelope::data($this->invoker->call('dryRunRewardEvent', [], $request));
    }

    /**
     * Sends the verifier attestation of an event whose type is verified by a signed attestation (written once)
     * (`POST /wallet/reward-events/:rewardEventId/attestation`).
     *
     * @param array<string,mixed> $request attestation
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function attestEvent(string $rewardEventId, array $request): array
    {
        return Envelope::data($this->invoker->call('attestRewardEvent', ['rewardEventId' => $rewardEventId], $request));
    }

    /**
     * Reported reward events (`GET /wallet/reward-events`).
     *
     * @param array<string,mixed> $filters programId, endUserId, status, eventTypeCode, limit
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function listEvents(array $filters = []): WalletPage
    {
        return new WalletPage($this->invoker->call('listRewardEvents', [], null, null, $filters));
    }

    /**
     * One reward event (`GET /wallet/reward-events/:rewardEventId`).
     *
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function getEvent(string $rewardEventId): array
    {
        return Envelope::data($this->invoker->call('getRewardEvent', ['rewardEventId' => $rewardEventId]));
    }

    /**
     * Cancels a reward event (its pending rewards are not paid)
     * (`POST /wallet/reward-events/:rewardEventId/cancel`).
     *
     * @param array<string,mixed> $request optional reason
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function cancelEvent(string $rewardEventId, array $request = []): array
    {
        return Envelope::data($this->invoker->call('cancelRewardEvent', ['rewardEventId' => $rewardEventId], $request));
    }

    /**
     * Rewards earned from events (`GET /wallet/reward-awards`).
     *
     * @param array<string,mixed> $filters campaignId, status, endUserId, beneficiaryRole, limit
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function listAwards(array $filters = []): WalletPage
    {
        return new WalletPage($this->invoker->call('listRewardAwards', [], null, null, $filters));
    }

    /**
     * Rewards granted to end users (every source) (`GET /wallet/reward-grants`).
     *
     * @param array<string,mixed> $filters campaignId, endUserId, status, sourceKind, limit
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function listGrants(array $filters = []): WalletPage
    {
        return new WalletPage($this->invoker->call('listRewardGrants', [], null, null, $filters));
    }

    /**
     * Granted rewards as export rows (rows, nextCursor) (`GET /wallet/reward-grants/export`).
     *
     * @param array<string,mixed> $filters from, to, campaignId, limit, cursor
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function exportGrants(array $filters = []): array
    {
        return Envelope::data($this->invoker->call('exportRewardGrants', [], null, null, $filters));
    }

    /**
     * What the end user can earn now (campaigns open to them)
     * (`GET /wallet/end-users/:endUserId/earn-opportunities`).
     *
     * @param array<string,mixed> $filters programId, language (programId required)
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function getEarnOpportunities(string $endUserId, array $filters): array
    {
        return Envelope::data($this->invoker->call('getEarnOpportunities', ['endUserId' => $endUserId], null, null, $filters));
    }
}
