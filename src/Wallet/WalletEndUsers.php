<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

use Generator;
use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Exception\WalletCustomerAttachUnconfirmedException;
use Lunixi\Sdk\Exception\WalletCustomerContactException;
use Lunixi\Sdk\Http\Envelope;

/**
 * Wallet end users (`$lunixi->wallet()->endUsers`). Reads need
 * `wallet:enduser:read`; changes `wallet:enduser:manage`; the KYC level PUT
 * `wallet:enduser:kyc-override`; limits `wallet:limit:read`.
 */
final class WalletEndUsers
{
    private WalletInvoker $invoker;

    public function __construct(WalletInvoker $invoker)
    {
        $this->invoker = $invoker;
    }

    /**
     * Creates an end user and their default wallet.
     *
     * With `customerContact: { email }` the customer's identity is prepared at
     * the same time for merchant-vouched sessions ({@see WalletCustomerSessions}):
     * the address the customer's codes go to is pinned here and cannot be
     * changed server to server later. It needs `externalCustomerId` and
     * `accountType` PERSONAL. The answer then also carries `customerContact`
     * (`emailMasked`, `phoneMasked`, `phoneVerified`) and `enrollment`
     * (`status` CREATED | ALREADY_ENROLLED | LINKED_EXISTING, `identityStatus`
     * PENDING_ACTIVATION | ACTIVE, `attachStatus` ATTACHED | ALREADY_ATTACHED).
     * Replays with the same Idempotency-Key are safe; send the phone in E.164
     * (`+90…`): the wallet hashes digits, so `0532…` and `+90532…` differ.
     *
     * `phone` is required for PERSONAL. A BUSINESS end user may be opened without it (e.g. the owner
     * already has a personal wallet with that phone); then `externalCustomerId` is required,
     * `phoneMasked` is null and the wallet cannot be found by phone.
     *
     * @param array<string,mixed> $request programId, accountType (WalletAccountType), phone (PERSONAL);
     *   optional externalCustomerId (required for BUSINESS without phone), kycRef, kycLevelCache,
     *   displayName, corporateAccountId, defaultCurrency, customerContact ({email}).
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws WalletCustomerContactException 409 `WALLET_CUSTOMER_CONTACT_PINNED` | `_CONFLICT`,
     *   `WALLET_ENDUSER_ATTACH_MISMATCH`, `WALLET_ENDUSER_EXISTS`.
     * @throws WalletCustomerAttachUnconfirmedException 503: send again with the same Idempotency-Key.
     * @throws ApiException
     */
    public function create(array $request, string $idempotencyKey): array
    {
        if (array_key_exists('customerContact', $request) && $request['customerContact'] !== null) {
            self::checkCustomerContact($request);
        }
        self::checkPhone($request);

        try {
            return Envelope::data($this->invoker->call('createEndUser', [], $request, $idempotencyKey));
        } catch (ApiException $error) {
            throw WalletCustomerErrors::map($error);
        }
    }

    /**
     * PERSONAL needs a phone; a BUSINESS end user without one needs externalCustomerId.
     *
     * @param array<string,mixed> $request
     * @throws ConfigurationException
     */
    private static function checkPhone(array $request): void
    {
        /** @param mixed $value */
        $hasText = static fn ($value): bool => is_string($value) && trim($value) !== '';
        if ($hasText($request['phone'] ?? null)) {
            return;
        }
        $accountType = $request['accountType'] ?? null;
        if ($accountType !== WalletAccountType::BUSINESS) {
            throw new ConfigurationException('createEndUser requires phone for accountType ' . (is_string($accountType) ? $accountType : 'PERSONAL') . '.');
        }
        if (!$hasText($request['externalCustomerId'] ?? null)) {
            throw new ConfigurationException('createEndUser requires externalCustomerId for a BUSINESS end user without phone.');
        }
    }

    /**
     * @param array<string,mixed> $request
     * @throws ConfigurationException
     */
    private static function checkCustomerContact(array $request): void
    {
        $contact = $request['customerContact'];
        if (!is_array($contact)) {
            throw new ConfigurationException('customerContact must be an object with email.');
        }
        $unknown = array_diff(array_keys($contact), WalletRoutes::CUSTOMER_CONTACT_FIELDS);
        if ($unknown !== []) {
            throw new ConfigurationException('customerContact does not accept ' . implode(', ', $unknown) . '.');
        }
        $email = $contact['email'] ?? null;
        if (!is_string($email) || strlen(trim($email)) > 160 || filter_var(trim($email), FILTER_VALIDATE_EMAIL) === false) {
            throw new ConfigurationException('customerContact.email must be an e-mail address (at most 160 characters).');
        }
        $external = $request['externalCustomerId'] ?? null;
        if (!is_string($external) || trim($external) === '') {
            throw new ConfigurationException('customerContact requires externalCustomerId.');
        }
        if (($request['accountType'] ?? null) !== WalletAccountType::PERSONAL) {
            throw new ConfigurationException('customerContact requires accountType PERSONAL.');
        }
    }

    /**
     * One page of end users.
     *
     * @param array<string,mixed> $filters programId, accountType, status (WalletEndUserStatus),
     *   corporateAccountId, merchantCategoryState, limit, cursor.
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function list(array $filters = []): WalletPage
    {
        return new WalletPage($this->invoker->call('listEndUsers', [], null, null, $filters));
    }

    /**
     * Every end user matching the filters, following the cursors.
     *
     * @param array<string,mixed> $filters See {@see list()}.
     * @return Generator<int,array<string,mixed>>
     */
    public function iterate(array $filters = []): Generator
    {
        return WalletPage::paginate(fn (array $page): WalletPage => $this->list($page), $filters);
    }

    /**
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException 404 `WALLET_NOT_FOUND` for an end user of another merchant.
     */
    public function get(string $endUserId): array
    {
        return Envelope::data($this->invoker->call('getEndUser', ['endUserId' => $endUserId]));
    }

    /**
     * Finds an end user by the merchant's own customer id.
     *
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function getByExternalId(string $externalCustomerId, ?string $programId = null): array
    {
        return Envelope::data($this->invoker->call(
            'getEndUserByExternalId',
            ['externalCustomerId' => $externalCustomerId],
            null,
            null,
            ['programId' => $programId]
        ));
    }

    /**
     * Freezes the end user: no money moves until they are unfrozen.
     *
     * @param array{reason?:string} $request
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function freeze(string $endUserId, array $request, string $idempotencyKey): array
    {
        return Envelope::data($this->invoker->call('freezeEndUser', ['endUserId' => $endUserId], $request, $idempotencyKey));
    }

    /**
     * Closes the end user (`POST /wallet/end-users/:endUserId/close`): every balance must be zero
     * (409 WALLET_BALANCE_NOT_ZERO) and nothing may be pending (409 WALLET_ENDUSER_PENDING_OPERATIONS);
     * pending rewards are taken back. Returns `endUser`.
     *
     * @param array{reason?:string} $request
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function close(string $endUserId, array $request, string $idempotencyKey): array
    {
        return Envelope::data($this->invoker->call('closeEndUser', ['endUserId' => $endUserId], $request, $idempotencyKey));
    }

    /**
     * Reopens a CLOSED end user, a returning customer (`POST /wallet/end-users/:endUserId/reopen`).
     * `externalCustomerId` links the customer's new number at your business (kept when omitted); when
     * another end user has it the gateway answers 409 WALLET_ENDUSER_EXISTS with
     * `details` {endUserId, status, matchedBy} (ApiException::getResponseBody()['details']). Returns `endUser`.
     *
     * @param array{reason?:string,externalCustomerId?:string} $request
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function reopen(string $endUserId, array $request, string $idempotencyKey): array
    {
        return Envelope::data($this->invoker->call('reopenEndUser', ['endUserId' => $endUserId], $request, $idempotencyKey));
    }

    /**
     * Balances of every account of the end user, in minor-unit strings. Each row carries `rewardScopes`
     * (amountMinor, categories, merchantIds, storeCodes, earliestExpiresAt): the part of
     * `rewardSpendableMinor` spendable only there.
     *
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function getBalances(string $endUserId): array
    {
        return Envelope::data($this->invoker->call('getBalances', ['endUserId' => $endUserId]));
    }

    /**
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function getKycLevel(string $endUserId): array
    {
        return Envelope::data($this->invoker->call('getKycLevel', ['endUserId' => $endUserId]));
    }

    /**
     * Records the KYC level from your own verification (`sourceRef` = your
     * KYC session id). Needs `wallet:enduser:kyc-override`.
     *
     * @param array<string,mixed> $request kycLevel (WalletKycLevel), sourceRef; optional externalCustomerId,
     *   programId, reason, effectiveAt, expectedCurrentLevel.
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function updateKycLevel(string $endUserId, array $request, string $idempotencyKey): array
    {
        return Envelope::data($this->invoker->call('updateKycLevel', ['endUserId' => $endUserId], $request, $idempotencyKey));
    }

    /**
     * Limit usage per operation type; `operationType` and `currency` narrow the answer.
     *
     * @param array{operationType?:string, currency?:string} $filters
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function getLimits(string $endUserId, array $filters = []): array
    {
        return Envelope::data($this->invoker->call('getLimits', ['endUserId' => $endUserId], null, null, $filters));
    }

    /**
     * Opens another wallet for the end user.
     *
     * @param array{name?:string, currencies?:string[]} $request
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function createWallet(string $endUserId, array $request, string $idempotencyKey): array
    {
        return Envelope::data($this->invoker->call('createWallet', ['endUserId' => $endUserId], $request, $idempotencyKey));
    }

    /**
     * Starts adding a funding card to the end user's wallet without a charge
     * (`POST /wallet/end-users/:endUserId/funding-cards/setup`, key required). Send the customer to `url`
     * (30 minutes, 3-D Secure). The result comes with `wallet.funding_card.added` /
     * `wallet.funding_card.failed`, or read it with getFundingCardSetup(). A missing buyer or billing
     * field is 400 `payment.order.field_required` (paths in `details.fields`).
     *
     * @param array<string,mixed> $request buyer, billingAddress; optional returnUrl (https, at most 2048, no
     *   fragment), shippingAddress.
     * @return array<string,mixed> setupId, endUserId, status, url, expiresAt, cardId, card, alreadySaved,
     *   failureReason, createdAt, completedAt
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function startFundingCardSetup(string $endUserId, array $request, string $idempotencyKey): array
    {
        return Envelope::data($this->invoker->call('startFundingCardSetup', ['endUserId' => $endUserId], $request, $idempotencyKey));
    }

    /**
     * A funding card setup: the start answer's shape; `url` only while PENDING ({@see WalletFundingCardSetupStatus}).
     *
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function getFundingCardSetup(string $endUserId, string $setupId): array
    {
        return Envelope::data($this->invoker->call('getFundingCardSetup', ['endUserId' => $endUserId, 'setupId' => $setupId]));
    }

    /**
     * The end user's saved funding cards, masked only.
     *
     * @return array<string,mixed> items (id, name, maskedNumber, lastFour, expireMonth, expireYear, brand,
     *   bankName, createdAt), cardStorageEnabled
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function listFundingCards(string $endUserId): array
    {
        return Envelope::data($this->invoker->call('listFundingCards', ['endUserId' => $endUserId]));
    }

    /**
     * Removes a saved funding card from the end user's wallet.
     *
     * @return array<string,mixed> deleted
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function deleteFundingCard(string $endUserId, string $cardId): array
    {
        return Envelope::data($this->invoker->call('deleteFundingCard', ['endUserId' => $endUserId, 'cardId' => $cardId]));
    }
}
