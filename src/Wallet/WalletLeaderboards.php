<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Http\Envelope;

/**
 * Leaderboards: standings, periods and period standings of a campaign. Reached as
 * `$lunixi->wallet()->leaderboards`.
 */
final class WalletLeaderboards
{
    private WalletInvoker $invoker;

    public function __construct(WalletInvoker $invoker)
    {
        $this->invoker = $invoker;
    }

    /**
     * The leaderboard of a campaign (current period unless periodId) (`GET /wallet/leaderboards/:campaignId`).
     *
     * @param array<string,mixed> $filters periodId, endUserId
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function get(string $campaignId, array $filters = []): array
    {
        return Envelope::data($this->invoker->call('getLeaderboard', ['campaignId' => $campaignId], null, null, $filters));
    }

    /**
     * The leaderboard periods of a campaign (`GET /wallet/campaigns/:campaignId/leaderboard-periods`).
     *
     * @param array<string,mixed> $filters limit
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function listPeriods(string $campaignId, array $filters = []): WalletPage
    {
        return new WalletPage($this->invoker->call('listLeaderboardPeriods', ['campaignId' => $campaignId], null, null, $filters));
    }

    /**
     * The standings of a leaderboard period (afterRank pages)
     * (`GET /wallet/leaderboard-periods/:periodId/standings`).
     *
     * @param array<string,mixed> $filters afterRank, limit
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function listStandings(string $periodId, array $filters = []): WalletPage
    {
        return new WalletPage($this->invoker->call('listLeaderboardStandings', ['periodId' => $periodId], null, null, $filters));
    }
}
