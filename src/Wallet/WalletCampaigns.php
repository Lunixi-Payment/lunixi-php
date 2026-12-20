<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Http\Envelope;

/**
 * Campaigns (`wallet:campaign:api`): templates, versions, status, display, business-funded budget and reports.
 * Reached as `$lunixi->wallet()->campaigns`.
 */
final class WalletCampaigns
{
    private WalletInvoker $invoker;

    public function __construct(WalletInvoker $invoker)
    {
        $this->invoker = $invoker;
    }

    /**
     * Ready campaign templates (`GET /wallet/campaign-templates`).
     *
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function listTemplates(): WalletPage
    {
        return new WalletPage($this->invoker->call('listCampaignTemplates'));
    }

    /**
     * Creates a campaign (and its first DRAFT version) from a template
     * (`POST /wallet/campaign-templates/campaigns`).
     *
     * @param array<string,mixed> $request templateKey, programId, name, asset, rewardQuantity; optional
     *   eventTypeCode, minAmountMinor, rewardType, rewardOptions, payerType, payerAccountRef, totalBudgetMinor,
     *   startsAt, endsAt, displayMetadata, refereeRewardQuantity, bonusQuantity, tierEveryN
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function createFromTemplate(array $request): array
    {
        return Envelope::data($this->invoker->call('createCampaignFromTemplate', [], $request));
    }

    /**
     * Campaigns (`GET /wallet/campaigns`).
     *
     * @param array<string,mixed> $filters programId, kind
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function list(array $filters = []): WalletPage
    {
        return new WalletPage($this->invoker->call('listCampaigns', [], null, null, $filters));
    }

    /**
     * Creates a campaign with its first DRAFT version (`POST /wallet/campaigns`).
     *
     * @param array<string,mixed> $request programId, name, asset; optional payerType, payerAccountRef,
     *   accrualTiming, accrualDelayDays, startsAt, endsAt, stackable, priority, exclusiveGroup, perOperationCapMinor,
     *   minTransactionAmountMinor, totalBudgetMinor, perUserCapMinor, displayMetadata, ruleSet, calculatorType,
     *   calculatorParams, kind, rewardForm, rewardTransferable, rewardExpiryDays, rewardConfig, rewardLimits,
     *   reviewTimeoutHours, reviewTimeoutAction, budgetAlertPercent, paidRewardOnReversal, rewardType, rewardOptions,
     *   variants
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function create(array $request): array
    {
        return Envelope::data($this->invoker->call('createCampaign', [], $request));
    }

    /**
     * One campaign with its versions (`GET /wallet/campaigns/:campaignId`).
     *
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function get(string $campaignId): array
    {
        return Envelope::data($this->invoker->call('getCampaign', ['campaignId' => $campaignId]));
    }

    /**
     * Copies a campaign as a new DRAFT (`POST /wallet/campaigns/:campaignId/copy`).
     *
     * @param array<string,mixed> $request optional name, startsAt, endsAt
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function copy(string $campaignId, array $request = []): array
    {
        return Envelope::data($this->invoker->call('copyCampaign', ['campaignId' => $campaignId], $request));
    }

    /**
     * Adds a DRAFT version to a campaign (`POST /wallet/campaigns/:campaignId/versions`).
     *
     * @param array<string,mixed> $request optional ruleSet, calculatorType, calculatorParams, rewardConfig
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function createVersion(string $campaignId, array $request = []): array
    {
        return Envelope::data($this->invoker->call('createCampaignVersion', ['campaignId' => $campaignId], $request));
    }

    /**
     * Changes a DRAFT version (`PATCH /wallet/campaign-versions/:versionId`).
     *
     * @param array<string,mixed> $request optional ruleSet, calculatorType, calculatorParams, rewardConfig
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function updateVersion(string $versionId, array $request = []): array
    {
        return Envelope::data($this->invoker->call('updateCampaignVersion', ['versionId' => $versionId], $request));
    }

    /**
     * Submits a DRAFT version for approval (a different person approves it in the panel)
     * (`POST /wallet/campaign-versions/:versionId/submit`).
     *
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function submitVersion(string $versionId): array
    {
        return Envelope::data($this->invoker->call('submitCampaignVersion', ['versionId' => $versionId]));
    }

    /**
     * Pauses or ends a campaign (targetStatus PAUSED or ENDED) (`POST /wallet/campaigns/:campaignId/status`).
     *
     * @param array<string,mixed> $request targetStatus
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function setStatus(string $campaignId, array $request): array
    {
        return Envelope::data($this->invoker->call('setCampaignStatus', ['campaignId' => $campaignId], $request));
    }

    /**
     * Replaces what the customer sees (displayMetadata) (`PUT /wallet/campaigns/:campaignId/display`).
     *
     * @param array<string,mixed> $request displayMetadata
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function updateDisplay(string $campaignId, array $request): array
    {
        return Envelope::data($this->invoker->call('updateCampaignDisplay', ['campaignId' => $campaignId], $request));
    }

    /**
     * Changes the reward type, reward options and variants
     * (`PUT /wallet/campaigns/:campaignId/engagement-settings`).
     *
     * @param array<string,mixed> $request optional rewardType, rewardOptions, variants
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function updateEngagementSettings(string $campaignId, array $request = []): array
    {
        return Envelope::data($this->invoker->call('updateCampaignEngagementSettings', ['campaignId' => $campaignId], $request));
    }

    /**
     * Asks the funding business to approve a business-funded campaign with a one-time code (answer: masked target)
     * (`POST /wallet/campaign-versions/:versionId/sponsor-activation`).
     *
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function requestSponsorActivation(string $versionId): array
    {
        return Envelope::data($this->invoker->call('requestSponsorActivation', ['versionId' => $versionId]));
    }

    /**
     * Resends the business approval code (`POST /wallet/sponsor-requests/:requestId/resend`).
     *
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function resendSponsorCode(string $requestId): array
    {
        return Envelope::data($this->invoker->call('resendSponsorCode', ['requestId' => $requestId]));
    }

    /**
     * Confirms with the code the business received; the budget is held and the campaign goes live
     * (`POST /wallet/sponsor-requests/:requestId/confirm`).
     *
     * @param array<string,mixed> $request code
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function confirmSponsorCode(string $requestId, array $request): array
    {
        return Envelope::data($this->invoker->call('confirmSponsorCode', ['requestId' => $requestId], $request));
    }

    /**
     * Cancels a pending business approval (`POST /wallet/sponsor-requests/:requestId/cancel`).
     *
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function cancelSponsorRequest(string $requestId): array
    {
        return Envelope::data($this->invoker->call('cancelSponsorRequest', ['requestId' => $requestId]));
    }

    /**
     * The budget held from the business wallet and its usage (`GET /wallet/campaigns/:campaignId/sponsor-budget`).
     *
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function getSponsorBudget(string $campaignId): array
    {
        return Envelope::data($this->invoker->call('getSponsorBudget', ['campaignId' => $campaignId]));
    }

    /**
     * Raises the business-funded budget to newTotalBudgetMinor
     * (`POST /wallet/campaigns/:campaignId/sponsor-budget/increase`).
     *
     * @param array<string,mixed> $request newTotalBudgetMinor
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function increaseSponsorBudget(string $campaignId, array $request): array
    {
        return Envelope::data($this->invoker->call('increaseSponsorBudget', ['campaignId' => $campaignId], $request));
    }

    /**
     * Lowers the business-funded budget to newTotalBudgetMinor
     * (`POST /wallet/campaigns/:campaignId/sponsor-budget/decrease`).
     *
     * @param array<string,mixed> $request newTotalBudgetMinor
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function decreaseSponsorBudget(string $campaignId, array $request): array
    {
        return Envelope::data($this->invoker->call('decreaseSponsorBudget', ['campaignId' => $campaignId], $request));
    }

    /**
     * Engagement report of a campaign (`GET /wallet/campaigns/:campaignId/engagement-report`).
     *
     * @param array<string,mixed> $filters from, to
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function getEngagementReport(string $campaignId, array $filters = []): array
    {
        return Envelope::data($this->invoker->call('getCampaignEngagementReport', ['campaignId' => $campaignId], null, null, $filters));
    }
}
