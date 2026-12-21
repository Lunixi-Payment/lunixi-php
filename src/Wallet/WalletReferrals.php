<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Http\Envelope;

/**
 * Referrals (invite and earn): referral codes, invites, attaching a referee, funnel and lists. Reached as
 * `$lunixi->wallet()->referrals`.
 */
final class WalletReferrals
{
    private WalletInvoker $invoker;

    public function __construct(WalletInvoker $invoker)
    {
        $this->invoker = $invoker;
    }

    /**
     * The end user's referral code; created on first call (`POST /wallet/end-users/:endUserId/referral-code`).
     *
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function getOrCreateCode(string $endUserId): array
    {
        return Envelope::data($this->invoker->call('getOrCreateReferralCode', ['endUserId' => $endUserId]));
    }

    /**
     * Sets a custom referral code for the end user (`PUT /wallet/end-users/:endUserId/referral-code`).
     *
     * @param array<string,mixed> $request referralCode; optional campaignId
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function setCustomCode(string $endUserId, array $request): array
    {
        return Envelope::data($this->invoker->call('setCustomReferralCode', ['endUserId' => $endUserId], $request));
    }

    /**
     * The end user's referral summary (code, invites, rewards) (`GET /wallet/end-users/:endUserId/referral`).
     * `rewardAvailable`: the referral campaign is live and its budget is not used up.
     *
     * @param array<string,mixed> $filters language
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function getSummary(string $endUserId, array $filters = []): array
    {
        return Envelope::data($this->invoker->call('getEndUserReferral', ['endUserId' => $endUserId], null, null, $filters));
    }

    /**
     * Invites a phone number on behalf of the end user (`POST /wallet/end-users/:endUserId/referral-invites`).
     * With sendSms true Lunixi sends the invite SMS with the SMS provider your business set up in the panel
     * (none: 422, no invite recorded). Returns invite and smsStatus (null without sendSms, else QUEUED; the
     * outcome arrives as wallet.referral.invite_sms_sent / wallet.referral.invite_sms_failed).
     *
     * @param array<string,mixed> $request phone; optional sendSms (bool), language (of the SMS text)
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function createInvite(string $endUserId, array $request): array
    {
        return Envelope::data($this->invoker->call('createReferralInvite', ['endUserId' => $endUserId], $request));
    }

    /**
     * The end user's invites (`GET /wallet/end-users/:endUserId/referral-invites`).
     *
     * @param array<string,mixed> $filters limit
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function listInvites(string $endUserId, array $filters = []): WalletPage
    {
        return new WalletPage($this->invoker->call('listReferralInvites', ['endUserId' => $endUserId], null, null, $filters));
    }

    /**
     * Checks a referral code before sign-up (an invalid code says only valid: false)
     * (`GET /wallet/referral-codes/:code`).
     *
     * @param array<string,mixed> $filters programId, language (programId required)
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function validateCode(string $code, array $filters): array
    {
        return Envelope::data($this->invoker->call('validateReferralCode', ['code' => $code], null, null, $filters));
    }

    /**
     * Attaches a new end user (referee) to the referrer, by code or by referrer id
     * (`POST /wallet/referrals/attach`).
     *
     * @param array<string,mixed> $request refereeEndUserId; optional referralCode, referrerEndUserId, deviceRef
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function attach(array $request): array
    {
        return Envelope::data($this->invoker->call('attachReferral', [], $request));
    }

    /**
     * Referral funnel counts (`GET /wallet/referrals/funnel`).
     *
     * @param array<string,mixed> $filters programId, campaignId, from, to
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function getFunnel(array $filters = []): array
    {
        return Envelope::data($this->invoker->call('getReferralFunnel', [], null, null, $filters));
    }

    /**
     * Referrers ranked by referral count (`GET /wallet/referrals/top-referrers`).
     *
     * @param array<string,mixed> $filters programId, campaignId, from, to, limit (programId required)
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function listTopReferrers(array $filters): WalletPage
    {
        return new WalletPage($this->invoker->call('listTopReferrers', [], null, null, $filters));
    }

    /**
     * Referrals (`GET /wallet/referrals`).
     *
     * @param array<string,mixed> $filters programId, campaignId, status, reason, referrerEndUserId,
     *   refereeEndUserId, from, to, cursor, limit
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function list(array $filters = []): WalletPage
    {
        return new WalletPage($this->invoker->call('listReferrals', [], null, null, $filters));
    }

    /**
     * One referral (`GET /wallet/referrals/:referralId`).
     *
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function get(string $referralId): array
    {
        return Envelope::data($this->invoker->call('getReferral', ['referralId' => $referralId]));
    }
}
