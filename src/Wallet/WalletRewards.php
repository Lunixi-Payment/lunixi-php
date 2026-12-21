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
     * @param array<string,mixed> $filters programId, status (ACTIVE, DISABLED, ARCHIVED; all when omitted)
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
     * The unified reward ledger: every reward type (cashback, event, referral, promo credit, coupon, quest,
     * leaderboard, badge) in one stream, oldest first, as rows and nextCursor; amounts are minor-unit strings.
     * Permission wallet:report:read (`GET /wallet/reward-ledger/export`).
     *
     * @param array<string,mixed> $filters from, to (window at most 366 days), campaignId, endUserId,
     *   types (comma-separated, e.g. CASHBACK,BADGE), limit (1-1000), cursor
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function exportLedger(array $filters = []): array
    {
        return Envelope::data($this->invoker->call('exportRewardLedger', [], null, null, $filters));
    }

    /**
     * What the end user can earn now (campaigns open to them)
     * (`GET /wallet/end-users/:endUserId/earn-opportunities`).
     *
     * @param array<string,mixed> $filters programId, language, merchantId (only campaigns at this business) (programId required)
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function getEarnOpportunities(string $endUserId, array $filters): array
    {
        return Envelope::data($this->invoker->call('getEarnOpportunities', ['endUserId' => $endUserId], null, null, $filters));
    }

    /**
     * The end user's reward movements (cashback, event reward, referral, promo credit, coupon, quest,
     * leaderboard), newest first (`GET /wallet/end-users/:endUserId/reward-history`). Items carry rewardKind,
     * amountMinor, asset, status, campaignId, campaignName, title, description. Permission wallet:enduser:read.
     *
     * @param array<string,mixed> $filters language, limit (1-100), cursor, kinds (comma-separated, e.g.
     *   CASHBACK,EVENT,REFERRAL; at most 10)
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function listHistory(string $endUserId, array $filters = []): WalletPage
    {
        return new WalletPage($this->invoker->call('listEndUserRewardHistory', ['endUserId' => $endUserId], null, null, $filters));
    }
}
