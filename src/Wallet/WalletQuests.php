<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Http\Envelope;

/**
 * Quests: an end user's quests and quest progress. Reached as `$lunixi->wallet()->quests`.
 */
final class WalletQuests
{
    private WalletInvoker $invoker;

    public function __construct(WalletInvoker $invoker)
    {
        $this->invoker = $invoker;
    }

    /**
     * The end user's quests and their progress (`GET /wallet/end-users/:endUserId/quests`).
     *
     * @param array<string,mixed> $filters programId, language (programId required)
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function listForEndUser(string $endUserId, array $filters): WalletPage
    {
        return new WalletPage($this->invoker->call('listEndUserQuests', ['endUserId' => $endUserId], null, null, $filters));
    }

    /**
     * Quest progress across end users (`GET /wallet/quest-progress`).
     *
     * @param array<string,mixed> $filters campaignId, endUserId, status, limit
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function listProgress(array $filters = []): WalletPage
    {
        return new WalletPage($this->invoker->call('listQuestProgress', [], null, null, $filters));
    }
}
