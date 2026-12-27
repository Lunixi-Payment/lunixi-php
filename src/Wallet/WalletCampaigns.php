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
     *   startsAt, endsAt, displayMetadata, refereeRewardQuantity, bonusQuantity, tierEveryN, basketMatch,
     *   rewardBasketMatch (basket templates NTH_ITEM_DISCOUNT / FIXED_PRICE / BUNDLE; rewardQuantity "0" = free
     *   BUNDLE reward product)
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
     *   variants, ownerMerchantId, rewardSpendScope (categories, merchants, storeCodes), applyMode
     *   ({@see WalletCampaignApplyMode}), redemptionChannel ({@see WalletCouponRedemptionChannel}, COUPON only),
     *   partnerName (required with PARTNER); calculatorType: {@see WalletCampaignCalculatorType}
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
     * @param array<string,mixed> $request optional ruleSet, calculatorType, calculatorParams, rewardConfig,
     *   rewardSpendScope, applyMode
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
     * @param array<string,mixed> $request optional ruleSet, calculatorType, calculatorParams, rewardConfig,
     *   rewardSpendScope, applyMode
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
     * Resumes a paused campaign on its approved version, PAUSED to ACTIVE (`POST /wallet/campaigns/:campaignId/resume`);
     * not a new go-live, which stays four-eyes. Refused when the end date has passed (409
     * WALLET_CAMPAIGN_ENDS_AT_PASSED) or the budget is used up (409 WALLET_CAMPAIGN_BUDGET_EXHAUSTED).
     *
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function resume(string $campaignId): array
    {
        return Envelope::data($this->invoker->call('resumeCampaign', ['campaignId' => $campaignId]));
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
     * Turns payment-time use of a coupon campaign's coupons on or off, also on a live campaign
     * (`PUT /wallet/campaigns/:campaignId/coupon-payment`). Turning it on needs a cash reward and a named payer
     * account. Returns campaign and couponPayment {usableAtPayment, minPaymentAmountMinor}.
     *
     * @param array<string,mixed> $request usableAtPayment (bool); optional minPaymentAmountMinor (positive integer
     *   string, only when on; omitted = no minimum)
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function updateCouponPaymentSettings(string $campaignId, array $request): array
    {
        return Envelope::data($this->invoker->call('updateCampaignCouponPaymentSettings', ['campaignId' => $campaignId], $request));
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

    /**
     * Requests a new total budget for a live campaign you fund yourself (not business-funded); another
     * authorised person approves it in the panel. Returns `change` (`POST /wallet/campaigns/:campaignId/budget-changes`).
     *
     * @param array<string,mixed> $request newBudgetMinor (positive integer string, not below spent + reserved),
     *   reason (3-400 characters)
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function requestBudgetChange(string $campaignId, array $request): array
    {
        return Envelope::data($this->invoker->call('requestCampaignBudgetChange', ['campaignId' => $campaignId], $request));
    }

    /**
     * Budget change requests of a campaign and their decisions, newest first, as `changes`
     * (`GET /wallet/campaigns/:campaignId/budget-changes`).
     *
     * @param array<string,mixed> $filters status (PENDING, APPLIED, REJECTED, CANCELLED), limit (1-100, default 20)
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function listBudgetChanges(string $campaignId, array $filters = []): array
    {
        return Envelope::data($this->invoker->call('listCampaignBudgetChanges', ['campaignId' => $campaignId], null, null, $filters));
    }

    /**
     * The campaign announcement as `announcement` (null without one) and `editable`
     * (`GET /wallet/campaigns/:campaignId/announcement`).
     *
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function getAnnouncement(string $campaignId): array
    {
        return Envelope::data($this->invoker->call('getCampaignAnnouncement', ['campaignId' => $campaignId]));
    }

    /**
     * Saves the announcement sent once when the campaign first goes live; only before that
     * (`PUT /wallet/campaigns/:campaignId/announcement`).
     *
     * @param array<string,mixed> $request channels (1-3 of IN_APP, EMAIL, SMS), audience (CAMPAIGN_ELIGIBLE or
     *   SEGMENT), segmentId (required with SEGMENT), title (1-160, one line), body (1-4000; at most 320 with SMS),
     *   optional sendAt (ISO 8601 with a time zone; sent at the later of first go-live and sendAt)
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function setAnnouncement(string $campaignId, array $request): array
    {
        return Envelope::data($this->invoker->call('setCampaignAnnouncement', ['campaignId' => $campaignId], $request));
    }

    /**
     * Removes the announcement; only before the campaign first goes live
     * (`DELETE /wallet/campaigns/:campaignId/announcement`).
     *
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function removeAnnouncement(string $campaignId): array
    {
        return Envelope::data($this->invoker->call('removeCampaignAnnouncement', ['campaignId' => $campaignId]));
    }

    /**
     * How many consenting customers the announcement would reach now: recipients, byChannel, scanned,
     * capped. Saves nothing (`POST /wallet/campaigns/:campaignId/announcement/preview`).
     *
     * @param array<string,mixed> $request same fields as setAnnouncement()
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function previewAnnouncement(string $campaignId, array $request): array
    {
        return Envelope::data($this->invoker->call('previewCampaignAnnouncement', ['campaignId' => $campaignId], $request));
    }
}
