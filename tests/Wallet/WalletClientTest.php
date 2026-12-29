<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Tests\Wallet;

use Lunixi\Sdk\ApiClient;
use Lunixi\Sdk\Auth\Ed25519Signer;
use Lunixi\Sdk\Auth\InMemoryTokenStore;
use Lunixi\Sdk\Auth\TokenManager;
use Lunixi\Sdk\Configuration;
use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Http\HttpResponse;
use Lunixi\Sdk\LunixiClient;
use Lunixi\Sdk\Tests\Support\FakeHttpClient;
use Lunixi\Sdk\Tests\Support\OrderDetailsFixture;
use Lunixi\Sdk\Tests\Support\SignatureGuardStandIn;
use Lunixi\Sdk\Wallet\WalletAccounts;
use Lunixi\Sdk\Payment\BasketItem;
use Lunixi\Sdk\Wallet\WalletAccountType;
use Lunixi\Sdk\Wallet\WalletBasketErrorCode;
use Lunixi\Sdk\Wallet\WalletCampaignApplyMode;
use Lunixi\Sdk\Wallet\WalletCampaignCalculatorType;
use Lunixi\Sdk\Wallet\WalletCouponRedemptionChannel;
use Lunixi\Sdk\Wallet\WalletFundingCardFailureReason;
use Lunixi\Sdk\Wallet\WalletFundingCardSetupStatus;
use Lunixi\Sdk\Wallet\WalletPartnerCouponStatus;
use Lunixi\Sdk\Wallet\WalletPriceQuoteErrorCode;
use Lunixi\Sdk\Wallet\WalletTopupFormMethod;
use Lunixi\Sdk\Wallet\WalletLoanTopupErrorCode;
use Lunixi\Sdk\Wallet\WalletBasketItem;
use Lunixi\Sdk\Wallet\WalletBasketUnit;
use Lunixi\Sdk\Wallet\WalletBulkPayouts;
use Lunixi\Sdk\Wallet\WalletBulkTargetType;
use Lunixi\Sdk\Wallet\WalletClient;
use Lunixi\Sdk\Wallet\WalletCorporate;
use Lunixi\Sdk\Wallet\WalletCorporateAccountStatus;
use Lunixi\Sdk\Wallet\WalletCustomerSessions;
use Lunixi\Sdk\Wallet\WalletDeposits;
use Lunixi\Sdk\Wallet\WalletEndUsers;
use Lunixi\Sdk\Wallet\WalletEndUserStatus;
use Lunixi\Sdk\Wallet\WalletCardFeeStatus;
use Lunixi\Sdk\Wallet\WalletFeeAllowancePeriod;
use Lunixi\Sdk\Wallet\WalletFeeAllowanceUnit;
use Lunixi\Sdk\Wallet\WalletFeeCardEntryMode;
use Lunixi\Sdk\Wallet\WalletFeeClamp;
use Lunixi\Sdk\Wallet\WalletFeeErrorCode;
use Lunixi\Sdk\Wallet\WalletFeeOperationType;
use Lunixi\Sdk\Wallet\WalletFeeRail;
use Lunixi\Sdk\Wallet\WalletFeeReason;
use Lunixi\Sdk\Wallet\WalletFeeRecipientType;
use Lunixi\Sdk\Wallet\WalletFeeRefund;
use Lunixi\Sdk\Wallet\WalletFeeResultKind;
use Lunixi\Sdk\Wallet\WalletFeeSpendRegion;
use Lunixi\Sdk\Wallet\WalletFees;
use Lunixi\Sdk\Wallet\WalletInitiationChannel;
use Lunixi\Sdk\Wallet\WalletInvoker;
use Lunixi\Sdk\Wallet\WalletKycLevel;
use Lunixi\Sdk\Wallet\WalletOperations;
use Lunixi\Sdk\Wallet\WalletOperationType;
use Lunixi\Sdk\Wallet\WalletOtpChannel;
use Lunixi\Sdk\Wallet\WalletPayments;
use Lunixi\Sdk\Wallet\WalletPrograms;
use Lunixi\Sdk\Wallet\WalletQr;
use Lunixi\Sdk\Wallet\WalletQrImage;
use Lunixi\Sdk\Wallet\WalletQrImageFormat;
use Lunixi\Sdk\Wallet\WalletQrType;
use Lunixi\Sdk\Wallet\WalletRoutes;
use Lunixi\Sdk\Wallet\WalletTopups;
use Lunixi\Sdk\Wallet\WalletTransfers;
use Lunixi\Sdk\Wallet\WalletWithdrawals;
use Lunixi\Sdk\Wallet\WalletCampaigns;
use Lunixi\Sdk\Wallet\WalletCoupons;
use Lunixi\Sdk\Wallet\WalletLeaderboards;
use Lunixi\Sdk\Wallet\WalletLoyalty;
use Lunixi\Sdk\Wallet\WalletPromoCredits;
use Lunixi\Sdk\Wallet\WalletQuests;
use Lunixi\Sdk\Wallet\WalletReferrals;
use Lunixi\Sdk\Wallet\WalletRewards;
use Lunixi\Sdk\Wallet\WalletSegments;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

final class WalletClientTest extends TestCase
{
    private const BASE_URL = 'https://gw.example.com';

    private const PROGRAM = '10000000-0000-4000-8000-000000000001';
    private const END_USER = '10000000-0000-4000-8000-000000000002';
    private const ACCOUNT = '10000000-0000-4000-8000-000000000003';
    private const WALLET = '10000000-0000-4000-8000-000000000004';
    private const OPERATION = '10000000-0000-4000-8000-000000000005';
    private const CORPORATE = '10000000-0000-4000-8000-000000000006';
    private const QR = '10000000-0000-4000-8000-000000000007';
    private const BATCH = '10000000-0000-4000-8000-000000000008';
    private const BUSINESS = '10000000-0000-4000-8000-000000000009';
    private const CHALLENGE = '10000000-0000-4000-8000-00000000000a';
    private const REWARD = '10000000-0000-4000-8000-00000000000b';

    /** The sub-clients reachable from WalletClient, by property name. */
    private const SUB_CLIENTS = [
        'programs' => WalletPrograms::class,
        'endUsers' => WalletEndUsers::class,
        'wallets' => WalletAccounts::class,
        'deposits' => WalletDeposits::class,
        'corporate' => WalletCorporate::class,
        'fees' => WalletFees::class,
        'transfers' => WalletTransfers::class,
        'withdrawals' => WalletWithdrawals::class,
        'operations' => WalletOperations::class,
        'topups' => WalletTopups::class,
        'payments' => WalletPayments::class,
        'qr' => WalletQr::class,
        'bulkPayouts' => WalletBulkPayouts::class,
        'rewards' => WalletRewards::class,
        'promoCredits' => WalletPromoCredits::class,
        'segments' => WalletSegments::class,
        'loyalty' => WalletLoyalty::class,
        'referrals' => WalletReferrals::class,
        'coupons' => WalletCoupons::class,
        'quests' => WalletQuests::class,
        'leaderboards' => WalletLeaderboards::class,
        'campaigns' => WalletCampaigns::class,
        'customerSessions' => WalletCustomerSessions::class,
    ];

    /** Raw 32-byte Ed25519 public key of the client under test. */
    private string $publicKey = '';

    /** @return array{0:WalletClient,1:FakeHttpClient,2:ApiClient} */
    private function make(): array
    {
        $keys = Ed25519Signer::generateKeyPair();
        $this->publicKey = SignatureGuardStandIn::rawPublicKey($keys['publicKey']);

        $config = new Configuration([
            'baseUrl' => self::BASE_URL,
            'keyId' => 'mk_test_sk_kid_1',
            'privateKey' => $keys['privateKey'],
            'maxRetries' => 0,
        ]);
        $signer = new Ed25519Signer($keys['privateKey']);
        $http = new FakeHttpClient();
        $store = new InMemoryTokenStore();
        $store->set($config->tokenCacheKey(), 'at_test_seeded', 3600);
        $api = new ApiClient($config, $signer, new TokenManager($config, $signer, $http, $store), $http);

        return [new WalletClient($api), $http, $api];
    }

    /** @param array{method:string,url:string,headers:array<string,string>,body:?string} $call */
    private function signatureGuardVerdict(array $call): string
    {
        return SignatureGuardStandIn::verdict($call, $this->publicKey, self::BASE_URL);
    }

    /** @return array<string,mixed> */
    private static function envelope(array $data, array $extra = []): array
    {
        return array_merge(['status' => 'success', 'code' => 'SUCCESS', 'data' => $data, 'requestId' => 'req_1'], $extra);
    }

    /**
     * A basket of `$total` minor units: one line by unit price and a shipping line of 1000.
     *
     * @return array<int,array<string,string>>
     */
    private static function basket(string $total = '9900'): array
    {
        $goods = (string) ((int) $total - 1000);

        return [
            ['id' => 'KHV-250', 'name' => 'Filtre Kahve 250 g', 'price' => $goods, 'category1' => 'Gida', 'itemType' => 'PHYSICAL', 'unitPrice' => $goods, 'vatRate' => '1'],
            ['id' => 'KARGO', 'name' => 'Kargo', 'price' => '1000', 'category1' => 'Kargo', 'itemType' => 'VIRTUAL', 'unit' => 'SERVICE'],
        ];
    }

    /** @return array<string,mixed> */
    private static function w2wQuote(array $overrides = []): array
    {
        return array_merge([
            'endUserId' => self::END_USER,
            'sourceWalletAccountId' => self::ACCOUNT,
            'amount' => '12550',
            'currency' => 'TRY',
            'destinationWalletNo' => '5001234567',
        ], $overrides);
    }

    /** @return array<string,mixed> */
    private static function ibanQuote(array $overrides = []): array
    {
        return array_merge([
            'endUserId' => self::END_USER,
            'sourceWalletAccountId' => self::ACCOUNT,
            'beneficiaryName' => 'Ada Yilmaz',
            'iban' => 'TR330006100519786457841326',
            'amount' => '50000',
            'currency' => 'TRY',
        ], $overrides);
    }

    /**
     * @param array<string,string> $extra
     * @return array<string,string>
     */
    private static function customerTarget(array $extra = []): array
    {
        return array_merge(['programId' => self::PROGRAM, 'externalCustomerId' => 'wp:site:42', 'clientInstanceId' => 'wp-site-0123456789'], $extra);
    }

    /** @return array<string,string> */
    private static function completion(): array
    {
        return ['endUserId' => self::END_USER, 'integrityHash' => 'ih_1', 'nonce' => 'n_1', 'otpCode' => '123456'];
    }

    /**
     * One valid call of every public wallet method, keyed `Class::method`.
     *
     * @return array<string,callable():mixed>
     */
    private static function invocations(WalletClient $w): array
    {
        return [
            'WalletClient::ping' => static fn () => $w->ping(),

            'WalletPrograms::listMine' => static fn () => $w->programs->listMine(),
            'WalletPrograms::setCollectionAnchor' => static fn () => $w->programs->setCollectionAnchor(self::PROGRAM, ['collectionEndUserId' => self::END_USER, 'expectedVersion' => 3]),

            'WalletEndUsers::create' => static fn () => $w->endUsers->create(['programId' => self::PROGRAM, 'accountType' => WalletAccountType::PERSONAL, 'phone' => '+905350000000', 'externalCustomerId' => 'cust-1', 'customerContact' => ['email' => 'ada@example.com']], 'eu-create-cust-1'),
            'WalletEndUsers::list' => static fn () => $w->endUsers->list(['programId' => self::PROGRAM, 'limit' => 20]),
            'WalletEndUsers::iterate' => static fn () => iterator_to_array($w->endUsers->iterate(['status' => 'ACTIVE'])),
            'WalletEndUsers::get' => static fn () => $w->endUsers->get(self::END_USER),
            'WalletEndUsers::getByExternalId' => static fn () => $w->endUsers->getByExternalId('cust-1', self::PROGRAM),
            'WalletEndUsers::freeze' => static fn () => $w->endUsers->freeze(self::END_USER, ['reason' => 'fraud review'], 'eu-freeze-1'),
            'WalletEndUsers::close' => static fn () => $w->endUsers->close(self::END_USER, ['reason' => 'customer request'], 'eu-close-1'),
            'WalletEndUsers::reopen' => static fn () => $w->endUsers->reopen(self::END_USER, ['reason' => 'returning customer', 'externalCustomerId' => 'cust-2'], 'eu-reopen-1'),
            'WalletEndUsers::getBalances' => static fn () => $w->endUsers->getBalances(self::END_USER),
            'WalletEndUsers::getKycLevel' => static fn () => $w->endUsers->getKycLevel(self::END_USER),
            'WalletEndUsers::updateKycLevel' => static fn () => $w->endUsers->updateKycLevel(self::END_USER, ['kycLevel' => WalletKycLevel::SUBSTANTIAL, 'sourceRef' => 'kyc-session-9'], 'eu-kyc-9'),
            'WalletEndUsers::getLimits' => static fn () => $w->endUsers->getLimits(self::END_USER, ['operationType' => 'W2W_TRANSFER', 'currency' => 'TRY']),
            'WalletEndUsers::createWallet' => static fn () => $w->endUsers->createWallet(self::END_USER, ['name' => 'Savings', 'currencies' => ['TRY']], 'eu-wallet-1'),
            'WalletEndUsers::startFundingCardSetup' => static fn () => $w->endUsers->startFundingCardSetup(self::END_USER, ['buyer' => OrderDetailsFixture::BUYER, 'billingAddress' => OrderDetailsFixture::ADDRESS, 'returnUrl' => 'https://shop.example.com/cards/result'], 'fc-setup-1'),
            'WalletEndUsers::getFundingCardSetup' => static fn () => $w->endUsers->getFundingCardSetup(self::END_USER, self::OPERATION),
            'WalletEndUsers::listFundingCards' => static fn () => $w->endUsers->listFundingCards(self::END_USER),
            'WalletEndUsers::deleteFundingCard' => static fn () => $w->endUsers->deleteFundingCard(self::END_USER, self::REWARD),

            'WalletAccounts::createAccount' => static fn () => $w->wallets->createAccount(self::WALLET, 'USD', 'acct-usd-1'),
            'WalletAccounts::lookup' => static fn () => $w->wallets->lookup(['programId' => self::PROGRAM, 'walletNo' => '5001234567']),

            'WalletDeposits::listInstructions' => static fn () => $w->deposits->listInstructions(self::END_USER),
            'WalletDeposits::createInstruction' => static fn () => $w->deposits->createInstruction(self::END_USER, ['walletAccountId' => self::ACCOUNT]),
            'WalletDeposits::simulateInboundCredit' => static fn () => $w->deposits->simulateInboundCredit(['programId' => self::PROGRAM, 'railId' => 'rail-1', 'amount' => '100000', 'currency' => 'TRY', 'rawReference' => 'W5001234567']),

            'WalletCorporate::create' => static fn () => $w->corporate->create(['programId' => self::PROGRAM, 'code' => 'ACME', 'name' => 'Acme A.S.', 'ownerEndUserId' => self::END_USER], 'corp-acme'),
            'WalletCorporate::list' => static fn () => $w->corporate->list(['programId' => self::PROGRAM]),
            'WalletCorporate::iterate' => static fn () => iterator_to_array($w->corporate->iterate()),
            'WalletCorporate::importEmployees' => static fn () => $w->corporate->importEmployees(self::CORPORATE, [['phone' => '+905350000001', 'displayName' => 'Can']], 'corp-import-1'),
            'WalletCorporate::offboardEmployees' => static fn () => $w->corporate->offboardEmployees(self::CORPORATE, [['externalCustomerId' => 'emp-7']], ['reason' => 'left'], 'corp-offboard-1'),

            'WalletFees::quote' => static fn () => $w->fees->quote(['programId' => self::PROGRAM, 'operationType' => 'W2W_TRANSFER', 'currency' => 'TRY', 'amount' => '12550']),

            'WalletTransfers::quoteW2W' => static fn () => $w->transfers->quoteW2W(self::w2wQuote()),
            'WalletTransfers::initiateW2W' => static fn () => $w->transfers->initiateW2W(self::w2wQuote(['otpChannel' => WalletOtpChannel::SMS]), 'w2w-order-1042'),
            'WalletTransfers::completeW2W' => static fn () => $w->transfers->completeW2W(self::OPERATION, self::completion(), 'w2w-order-1042-complete'),
            'WalletTransfers::resendW2WOtp' => static fn () => $w->transfers->resendW2WOtp(self::OPERATION, ['endUserId' => self::END_USER, 'locale' => 'tr']),
            'WalletTransfers::cancelW2W' => static fn () => $w->transfers->cancelW2W(self::OPERATION, ['endUserId' => self::END_USER]),
            'WalletTransfers::quoteW2Iban' => static fn () => $w->transfers->quoteW2Iban(self::ibanQuote()),
            'WalletTransfers::initiateW2Iban' => static fn () => $w->transfers->initiateW2Iban(self::ibanQuote(), 'w2iban-1'),
            'WalletTransfers::completeW2Iban' => static fn () => $w->transfers->completeW2Iban(self::OPERATION, self::completion(), 'w2iban-1-complete'),

            'WalletWithdrawals::quote' => static fn () => $w->withdrawals->quote(self::ibanQuote()),
            'WalletWithdrawals::initiate' => static fn () => $w->withdrawals->initiate(self::ibanQuote(), 'wd-1'),
            'WalletWithdrawals::complete' => static fn () => $w->withdrawals->complete(self::OPERATION, self::completion(), 'wd-1-complete'),
            'WalletWithdrawals::get' => static fn () => $w->withdrawals->get(self::OPERATION),

            'WalletOperations::list' => static fn () => $w->operations->list(['endUserId' => self::END_USER]),
            'WalletOperations::iterate' => static fn () => iterator_to_array($w->operations->iterate(['limit' => 50])),
            'WalletOperations::get' => static fn () => $w->operations->get(self::OPERATION),
            'WalletOperations::getReceipt' => static fn () => $w->operations->getReceipt(self::OPERATION),

            'WalletTopups::startCard' => static fn () => $w->topups->startCard(['creditWalletAccountId' => self::ACCOUNT, 'amount' => '25000', 'currency' => 'TRY', 'returnUrl' => 'https://shop.example.com/topup/return', 'buyer' => OrderDetailsFixture::BUYER, 'billingAddress' => OrderDetailsFixture::ADDRESS], 'topup-1'),
            'WalletTopups::get' => static fn () => $w->topups->get(self::OPERATION),
            'WalletTopups::refund' => static fn () => $w->topups->refund(self::OPERATION, ['reason' => 'customer request', 'requesterPrincipal' => 'ops-1', 'approverPrincipal' => 'ops-2']),
            'WalletTopups::agent' => static fn () => $w->topups->agent(['agentId' => 'agent-1', 'creditWalletAccountId' => self::ACCOUNT, 'amount' => '10000', 'currency' => 'TRY'], 'agent-topup-1'),
            'WalletTopups::startMethod' => static fn () => $w->topups->startMethod(['method' => 'OPEN_BANKING', 'creditWalletAccountId' => self::ACCOUNT, 'amount' => '25000', 'currency' => 'TRY'], 'startMethodTopup-1'),
            'WalletTopups::getMethods' => static fn () => $w->topups->getMethods(self::PROGRAM),
            'WalletTopups::listMethodBanks' => static fn () => $w->topups->listMethodBanks(['programId' => self::PROGRAM, 'method' => 'OPEN_BANKING']),
            'WalletTopups::startLoanVerification' => static fn () => $w->topups->startLoanVerification(self::OPERATION, ['identityNumber' => '00000000000', 'birthDate' => '1990-01-01', 'phone' => '+905301234567']),
            'WalletTopups::resendLoanVerification' => static fn () => $w->topups->resendLoanVerification(self::OPERATION),
            'WalletTopups::getLoanOffers' => static fn () => $w->topups->getLoanOffers(self::OPERATION, ['verificationId' => 'ver-1', 'code' => '123456']),
            'WalletTopups::startLoan' => static fn () => $w->topups->startLoan(self::OPERATION, ['offerId' => 'offer-1'], 'startLoanTopupOffer-1'),

            'WalletPayments::request' => static fn () => $w->payments->request(['amount' => '9900', 'currency' => 'TRY', 'paymentPurpose' => 'ORDER', 'buyerWalletNo' => '5001234567', 'orderRef' => 'ORD-1', 'basketItems' => self::basket('9900'), 'orderDescription' => '2 items'], 'pay-ORD-1'),
            'WalletPayments::platformBuy' => static fn () => $w->payments->platformBuy(['businessExternalCustomerId' => 'business-4821', 'buyerExternalCustomerId' => 'user-1093', 'amount' => '9900', 'currency' => 'TRY', 'paymentPurpose' => 'ORDER', 'orderRef' => 'ORD-P1', 'basketItems' => self::basket('9900'), 'orderDescription' => '2 items'], 'pay-platform-ORD-P1'),
            'WalletPayments::approve' => static fn () => $w->payments->approve(self::OPERATION, ['buyerEndUserId' => self::END_USER, 'integrityHash' => 'ih_1', 'nonce' => 'n_1'], 'pay-ORD-1-approve'),
            'WalletPayments::quote' => static fn () => $w->payments->quote(['amount' => '9900', 'currency' => 'TRY', 'buyerWalletNo' => '5001234567', 'couponCode' => 'YAZ2027', 'pointsToUse' => '500']),
            'WalletPayments::priceBasket' => static fn () => $w->payments->priceBasket(['amount' => '9900', 'currency' => 'TRY', 'buyerWalletNo' => '5001234567', 'basketItems' => self::basket('9900'), 'orderDescription' => '2 items']),
            'WalletPayments::collect' => static fn () => $w->payments->collect(['code' => '123456789012', 'amount' => '4500', 'currency' => 'TRY', 'basketItems' => self::basket('4500')], 'collect-1'),
            'WalletPayments::get' => static fn () => $w->payments->get(self::OPERATION),
            'WalletPayments::getCommission' => static fn () => $w->payments->getCommission(self::BUSINESS),
            'WalletPayments::refund' => static fn () => $w->payments->refund(self::OPERATION, ['amount' => '4990', 'currency' => 'TRY', 'orderRef' => 'ord-1', 'reason' => 'customer request'], 'pay-refund-1'),

            'WalletQr::create' => static fn () => $w->qr->create(['qrType' => WalletQrType::MERCHANT_DYNAMIC, 'currency' => 'TRY', 'amount' => '15000', 'metadata' => ['orderRef' => 'ORD-2'], 'basketItems' => self::basket('15000')], 'qr-ORD-2'),
            'WalletQr::list' => static fn () => $w->qr->list(['qrType' => WalletQrType::P2P_STATIC]),
            'WalletQr::iterate' => static fn () => iterator_to_array($w->qr->iterate()),
            'WalletQr::get' => static fn () => $w->qr->get(self::QR),
            'WalletQr::image' => static fn () => $w->qr->image(self::QR, ['format' => WalletQrImageFormat::PNG, 'scale' => 4]),
            'WalletQr::revoke' => static fn () => $w->qr->revoke(self::QR),
            'WalletQr::parse' => static fn () => $w->qr->parse('000201010212...'),

            'WalletBulkPayouts::create' => static fn () => $w->bulkPayouts->create(['programId' => self::PROGRAM, 'sourceWalletAccountId' => self::ACCOUNT, 'currency' => 'TRY', 'items' => [['targetType' => WalletBulkTargetType::WALLET, 'targetRef' => '5001234567', 'amount' => '5000'], ['targetType' => WalletBulkTargetType::IBAN, 'targetRef' => 'TR330006100519786457841326', 'amount' => '7500', 'beneficiaryName' => 'Ada Yilmaz']]], 'bulk-2026-10'),
            'WalletBulkPayouts::list' => static fn () => $w->bulkPayouts->list(['status' => 'DRAFT', 'limit' => 10]),
            'WalletBulkPayouts::get' => static fn () => $w->bulkPayouts->get(self::BATCH),
            'WalletBulkPayouts::listItems' => static fn () => $w->bulkPayouts->listItems(self::BATCH, ['status' => 'FAILED']),
            'WalletBulkPayouts::submit' => static fn () => $w->bulkPayouts->submit(self::BATCH),
            'WalletBulkPayouts::approve' => static fn () => $w->bulkPayouts->approve(self::BATCH),
            'WalletBulkPayouts::reject' => static fn () => $w->bulkPayouts->reject(self::BATCH, ['reason' => 'wrong amounts']),
            'WalletBulkPayouts::process' => static fn () => $w->bulkPayouts->process(self::BATCH),
            'WalletBulkPayouts::retryFailed' => static fn () => $w->bulkPayouts->retryFailed(self::BATCH),

            'WalletRewards::listEventTypes' => static fn () => $w->rewards->listEventTypes(['status' => 'ACTIVE']),
            'WalletRewards::submitEvent' => static fn () => $w->rewards->submitEvent(['programId' => self::PROGRAM, 'eventTypeCode' => 'PURCHASE', 'eventId' => 'evt-1', 'endUserId' => self::END_USER, 'occurredAt' => '2026-12-17T10:00:00Z']),
            'WalletRewards::dryRunEvent' => static fn () => $w->rewards->dryRunEvent(['programId' => self::PROGRAM, 'eventTypeCode' => 'PURCHASE', 'eventId' => 'evt-1', 'endUserId' => self::END_USER, 'occurredAt' => '2026-12-17T10:00:00Z']),
            'WalletRewards::attestEvent' => static fn () => $w->rewards->attestEvent(self::REWARD, ['attestation' => 'sig-1']),
            'WalletRewards::listEvents' => static fn () => $w->rewards->listEvents(),
            'WalletRewards::getEvent' => static fn () => $w->rewards->getEvent(self::REWARD),
            'WalletRewards::cancelEvent' => static fn () => $w->rewards->cancelEvent(self::REWARD),
            'WalletRewards::listAwards' => static fn () => $w->rewards->listAwards(),
            'WalletRewards::listGrants' => static fn () => $w->rewards->listGrants(),
            'WalletRewards::exportGrants' => static fn () => $w->rewards->exportGrants(),
            'WalletRewards::getEarnOpportunities' => static fn () => $w->rewards->getEarnOpportunities(self::END_USER, ['programId' => self::PROGRAM]),
            'WalletRewards::listHistory' => static fn () => $w->rewards->listHistory(self::END_USER, ['language' => 'tr', 'limit' => 20, 'kinds' => 'CASHBACK,REFERRAL']),
            'WalletRewards::exportLedger' => static fn () => $w->rewards->exportLedger(['types' => 'CASHBACK,BADGE']),
            'WalletSegments::list' => static fn () => $w->segments->list(),
            'WalletSegments::listMembers' => static fn () => $w->segments->listMembers(self::REWARD, ['limit' => 50]),
            'WalletSegments::addMembers' => static fn () => $w->segments->addMembers(self::REWARD, ['endUserIds' => [self::END_USER], 'reason' => 'store opening list'], 'addSegmentMembers-1'),
            'WalletSegments::removeMembers' => static fn () => $w->segments->removeMembers(self::REWARD, ['endUserIds' => [self::END_USER], 'reason' => 'store opening list'], 'removeSegmentMembers-1'),
            'WalletLoyalty::getSummary' => static fn () => $w->loyalty->getSummary(self::END_USER),
            'WalletLoyalty::listLedger' => static fn () => $w->loyalty->listLedger(self::END_USER, ['limit' => 20]),
            'WalletLoyalty::redeem' => static fn () => $w->loyalty->redeem(self::END_USER, ['loyaltyProgramId' => self::PROGRAM, 'walletAccountId' => self::ACCOUNT, 'points' => '500'], 'redeemLoyaltyPoints-1'),
            'WalletPromoCredits::grant' => static fn () => $w->promoCredits->grant(['programId' => self::PROGRAM, 'campaignId' => self::REWARD, 'endUserId' => self::END_USER, 'amountMinor' => '5000', 'reasonCode' => 'GOODWILL', 'externalRef' => 'promo-1'], 'grantPromoCredit-1'),
            'WalletPromoCredits::list' => static fn () => $w->promoCredits->list(),
            'WalletPromoCredits::reverse' => static fn () => $w->promoCredits->reverse(self::REWARD),
            'WalletReferrals::getOrCreateCode' => static fn () => $w->referrals->getOrCreateCode(self::END_USER),
            'WalletReferrals::setCustomCode' => static fn () => $w->referrals->setCustomCode(self::END_USER, ['referralCode' => 'ADA2026']),
            'WalletReferrals::getSummary' => static fn () => $w->referrals->getSummary(self::END_USER),
            'WalletReferrals::createInvite' => static fn () => $w->referrals->createInvite(self::END_USER, ['phone' => '+905301234567', 'sendSms' => true, 'language' => 'tr']),
            'WalletReferrals::listInvites' => static fn () => $w->referrals->listInvites(self::END_USER),
            'WalletReferrals::validateCode' => static fn () => $w->referrals->validateCode('ADA2026', ['programId' => self::PROGRAM]),
            'WalletReferrals::attach' => static fn () => $w->referrals->attach(['refereeEndUserId' => self::END_USER]),
            'WalletReferrals::getFunnel' => static fn () => $w->referrals->getFunnel(),
            'WalletReferrals::listTopReferrers' => static fn () => $w->referrals->listTopReferrers(['programId' => self::PROGRAM]),
            'WalletReferrals::list' => static fn () => $w->referrals->list(),
            'WalletReferrals::get' => static fn () => $w->referrals->get(self::REWARD),
            'WalletCoupons::redeem' => static fn () => $w->coupons->redeem(['programId' => self::PROGRAM, 'endUserId' => self::END_USER], 'redeemCoupon-1'),
            'WalletCoupons::claimCode' => static fn () => $w->coupons->claimCode(self::REWARD, ['programId' => self::PROGRAM, 'endUserId' => self::END_USER, 'requestRef' => 'claim-1', 'language' => 'tr']),
            'WalletCoupons::verifyPartner' => static fn () => $w->coupons->verifyPartner(['programId' => self::PROGRAM, 'couponCode' => 'PARTNER2027']),
            'WalletCoupons::redeemPartner' => static fn () => $w->coupons->redeemPartner(['programId' => self::PROGRAM, 'couponCode' => 'PARTNER2027', 'partnerReference' => 'pos-1'], 'partner-redeem-1'),
            'WalletCoupons::listForEndUser' => static fn () => $w->coupons->listForEndUser(self::END_USER, ['programId' => self::PROGRAM]),
            'WalletCoupons::createCode' => static fn () => $w->coupons->createCode(self::REWARD, ['code' => '123456']),
            'WalletCoupons::generateCodes' => static fn () => $w->coupons->generateCodes(self::REWARD, ['count' => 10], 'generateCouponCodes-1'),
            'WalletCoupons::listCodes' => static fn () => $w->coupons->listCodes(self::REWARD),
            'WalletCoupons::setCodeStatus' => static fn () => $w->coupons->setCodeStatus(self::REWARD, ['status' => 'ACTIVE']),
            'WalletCoupons::getCodeQr' => static fn () => $w->coupons->getCodeQr(self::REWARD),
            'WalletCoupons::listRedemptions' => static fn () => $w->coupons->listRedemptions(),
            'WalletQuests::listForEndUser' => static fn () => $w->quests->listForEndUser(self::END_USER, ['programId' => self::PROGRAM]),
            'WalletQuests::listProgress' => static fn () => $w->quests->listProgress(),
            'WalletLeaderboards::get' => static fn () => $w->leaderboards->get(self::REWARD),
            'WalletLeaderboards::listPeriods' => static fn () => $w->leaderboards->listPeriods(self::REWARD),
            'WalletLeaderboards::listStandings' => static fn () => $w->leaderboards->listStandings(self::REWARD),
            'WalletCampaigns::listTemplates' => static fn () => $w->campaigns->listTemplates(),
            'WalletCampaigns::createFromTemplate' => static fn () => $w->campaigns->createFromTemplate(['templateKey' => 'REFERRAL_BASIC', 'programId' => self::PROGRAM, 'name' => 'Spring', 'asset' => 'TRY', 'rewardQuantity' => '1000']),
            'WalletCampaigns::list' => static fn () => $w->campaigns->list(),
            'WalletCampaigns::create' => static fn () => $w->campaigns->create(['programId' => self::PROGRAM, 'name' => 'Spring', 'asset' => 'TRY']),
            'WalletCampaigns::get' => static fn () => $w->campaigns->get(self::REWARD),
            'WalletCampaigns::copy' => static fn () => $w->campaigns->copy(self::REWARD),
            'WalletCampaigns::createVersion' => static fn () => $w->campaigns->createVersion(self::REWARD),
            'WalletCampaigns::updateVersion' => static fn () => $w->campaigns->updateVersion(self::REWARD),
            'WalletCampaigns::submitVersion' => static fn () => $w->campaigns->submitVersion(self::REWARD),
            'WalletCampaigns::setStatus' => static fn () => $w->campaigns->setStatus(self::REWARD, ['targetStatus' => 'PAUSED']),
            'WalletCampaigns::resume' => static fn () => $w->campaigns->resume(self::REWARD),
            'WalletCampaigns::updateDisplay' => static fn () => $w->campaigns->updateDisplay(self::REWARD, ['displayMetadata' => ['title' => 'Spring']]),
            'WalletCampaigns::updateEngagementSettings' => static fn () => $w->campaigns->updateEngagementSettings(self::REWARD),
            'WalletCampaigns::updateCouponPaymentSettings' => static fn () => $w->campaigns->updateCouponPaymentSettings(self::REWARD, ['usableAtPayment' => false]),
            'WalletCampaigns::requestSponsorActivation' => static fn () => $w->campaigns->requestSponsorActivation(self::REWARD),
            'WalletCampaigns::resendSponsorCode' => static fn () => $w->campaigns->resendSponsorCode(self::REWARD),
            'WalletCampaigns::confirmSponsorCode' => static fn () => $w->campaigns->confirmSponsorCode(self::REWARD, ['code' => '123456']),
            'WalletCampaigns::cancelSponsorRequest' => static fn () => $w->campaigns->cancelSponsorRequest(self::REWARD),
            'WalletCampaigns::getSponsorBudget' => static fn () => $w->campaigns->getSponsorBudget(self::REWARD),
            'WalletCampaigns::increaseSponsorBudget' => static fn () => $w->campaigns->increaseSponsorBudget(self::REWARD, ['newTotalBudgetMinor' => '100000']),
            'WalletCampaigns::decreaseSponsorBudget' => static fn () => $w->campaigns->decreaseSponsorBudget(self::REWARD, ['newTotalBudgetMinor' => '100000']),
            'WalletCampaigns::getEngagementReport' => static fn () => $w->campaigns->getEngagementReport(self::REWARD),
            'WalletCampaigns::requestBudgetChange' => static fn () => $w->campaigns->requestBudgetChange(self::REWARD, ['newBudgetMinor' => '2500000', 'reason' => 'holiday demand']),
            'WalletCampaigns::listBudgetChanges' => static fn () => $w->campaigns->listBudgetChanges(self::REWARD, ['status' => 'PENDING', 'limit' => 20]),
            'WalletCampaigns::getAnnouncement' => static fn () => $w->campaigns->getAnnouncement(self::REWARD),
            'WalletCampaigns::setAnnouncement' => static fn () => $w->campaigns->setAnnouncement(self::REWARD, ['channels' => ['IN_APP', 'EMAIL'], 'audience' => 'SEGMENT', 'segmentId' => self::REWARD, 'title' => 'Weekend cashback', 'body' => '10 percent back on weekend payments.', 'sendAt' => '2027-03-06T10:00:00+03:00']),
            'WalletCampaigns::removeAnnouncement' => static fn () => $w->campaigns->removeAnnouncement(self::REWARD),
            'WalletCampaigns::previewAnnouncement' => static fn () => $w->campaigns->previewAnnouncement(self::REWARD, ['channels' => ['SMS'], 'audience' => 'CAMPAIGN_ELIGIBLE', 'title' => 'Weekend cashback', 'body' => '10 percent back.']),

            'WalletCustomerSessions::start' => static fn () => $w->customerSessions->start(self::customerTarget(['clientLabel' => 'Store: shop.example', 'locale' => 'tr']), 'cs-start-1'),
            'WalletCustomerSessions::resend' => static fn () => $w->customerSessions->resend(self::customerTarget(['challengeId' => self::CHALLENGE])),
            'WalletCustomerSessions::complete' => static fn () => $w->customerSessions->complete(self::customerTarget(['challengeId' => self::CHALLENGE, 'code' => '123456', 'newPassword' => 'a-good-wallet-pass'])),
            'WalletCustomerSessions::refresh' => static fn () => $w->customerSessions->refresh('at_custr_refresh1'),
            'WalletCustomerSessions::revoke' => static fn () => $w->customerSessions->revoke(self::customerTarget(), 'USER_DELETED'),
        ];
    }

    /**
     * Runs every invocation against the fake transport.
     *
     * @return array<int,array{name:string, call:array{method:string,url:string,headers:array<string,string>,body:?string}, route:string}>
     */
    private function runAll(): array
    {
        [$wallet, $http] = $this->make();
        $records = [];
        foreach (self::invocations($wallet) as $name => $invoke) {
            $before = $http->callCount();
            $http->push($name === 'WalletQr::image'
                ? new HttpResponse(200, ['content-type' => 'image/png'], "\x89PNG")
                : new HttpResponse(200, [], (string) json_encode(self::envelope(['items' => [['id' => 'row_1']], 'nextCursor' => null]))));
            $invoke();
            $sent = array_slice($http->calls, $before);
            $this->assertCount(1, $sent, "{$name} sends exactly one request");
            $records[] = ['name' => $name, 'call' => $sent[0], 'route' => self::routeOf($sent[0])];
        }

        return $records;
    }

    /**
     * The WalletRoutes entry a recorded request matches: method plus path
     * template, `:name` standing for one path segment. When several match
     * (`/referrals/funnel` also fits `/referrals/:referralId`), the most literal
     * template wins; a tie is a table error.
     *
     * @param array{method:string,url:string} $call
     */
    private static function routeOf(array $call): string
    {
        $path = (string) parse_url($call['url'], PHP_URL_PATH);
        $matches = [];
        foreach (WalletRoutes::ROUTES as $name => $route) {
            $pattern = '#^' . preg_replace('/:[A-Za-z]+/', '[^/]+', $route['path']) . '$#';
            if ($route['method'] === $call['method'] && preg_match($pattern, $path) === 1) {
                $matches[] = $name;
            }
        }
        self::assertNotEmpty($matches, "{$call['method']} {$path} must match a wallet route");
        $literal = static fn (string $name): int => strlen((string) preg_replace('/:[A-Za-z]+/', '', WalletRoutes::ROUTES[$name]['path']));
        usort($matches, static fn (string $a, string $b): int => $literal($b) <=> $literal($a));
        if (count($matches) > 1) {
            self::assertNotSame($literal($matches[0]), $literal($matches[1]), "{$call['method']} {$path} matches two equally literal routes");
        }

        return $matches[0];
    }

    /** @return array<string,mixed> */
    private static function bodyOf(array $call): array
    {
        return $call['body'] === null ? [] : (array) json_decode($call['body'], true, 512, JSON_THROW_ON_ERROR);
    }

    // --- Locks over every method and every route ----------------------------------------

    /**
     * Lock: the invocation table covers every public wallet method. The
     * method list is read from the classes, so a method added later without
     * an entry here fails.
     */
    public function testTheLockCoversEveryPublicWalletMethod(): void
    {
        [$wallet] = $this->make();
        $public = [];
        foreach (array_merge([WalletClient::class], array_values(self::SUB_CLIENTS)) as $class) {
            $reflection = new ReflectionClass($class);
            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if (!$method->isConstructor() && !$method->isStatic()) {
                    $public[] = $reflection->getShortName() . '::' . $method->getName();
                }
            }
        }
        $covered = array_keys(self::invocations($wallet));
        sort($public);
        sort($covered);

        $this->assertSame($public, $covered);
    }

    public function testEverySubClientIsAPublicPropertyOfTheWalletClient(): void
    {
        [$wallet] = $this->make();
        foreach (self::SUB_CLIENTS as $property => $class) {
            $this->assertInstanceOf($class, $wallet->{$property});
        }
    }

    /** Lock: every method sends a request the gateway's SignatureGuard accepts (reads included). */
    public function testEveryWalletMethodSendsASignedRequest(): void
    {
        foreach ($this->runAll() as $record) {
            $call = $record['call'];
            $this->assertSame('mk_test_sk_kid_1', $call['headers']['X-Key-Id'] ?? null, $record['name']);
            $this->assertSame(
                'OK',
                $this->signatureGuardVerdict($call),
                "{$record['name']}: {$call['method']} {$call['url']} must carry a valid API-key signature"
            );
        }
    }

    /** Lock: the routes the methods actually hit are exactly the route table — all 162 of them. */
    public function testTheMethodsHitEveryRouteOfTheTable(): void
    {
        $hit = array_values(array_unique(array_column($this->runAll(), 'route')));
        $table = array_keys(WalletRoutes::ROUTES);
        sort($hit);
        sort($table);

        $this->assertCount(162, $table);
        $this->assertSame($table, $hit);
    }

    /** Lock: the Idempotency-Key header goes out on exactly the routes that require it. */
    public function testTheIdempotencyKeyIsSentExactlyOnTheRoutesThatRequireIt(): void
    {
        $withKey = 0;
        foreach ($this->runAll() as $record) {
            $required = WalletRoutes::ROUTES[$record['route']]['idempotencyKey'];
            $sent = isset($record['call']['headers']['Idempotency-Key']);
            $this->assertSame($required, $sent, "{$record['route']}: Idempotency-Key " . ($required ? 'required' : 'not taken'));
            $withKey += $sent ? 1 : 0;
        }
        $this->assertSame(
            count(array_filter(WalletRoutes::ROUTES, static fn (array $route): bool => $route['idempotencyKey'])),
            $withKey
        );
    }

    /** Lock: every body is one the gateway DTO accepts (no unknown key, every required key, amounts as digit strings). */
    public function testEveryBodyFitsTheGatewayDto(): void
    {
        foreach ($this->runAll() as $record) {
            $route = WalletRoutes::ROUTES[$record['route']];
            $body = self::bodyOf($record['call']);
            if ($route['method'] === 'GET') {
                $this->assertNull($record['call']['body'], "{$record['route']} is sent without a body");
            }
            $allowed = array_merge($route['required'] ?? [], $route['optional'] ?? []);
            $this->assertSame([], array_values(array_diff(array_keys($body), $allowed)), "{$record['route']}: unknown body keys");
            $this->assertSame([], array_values(array_diff($route['required'] ?? [], array_keys($body))), "{$record['route']}: missing body keys");
            if (isset($body['amount'])) {
                $this->assertIsString($body['amount'], "{$record['route']}: amount is a string");
            }
            $query = (string) parse_url($record['call']['url'], PHP_URL_QUERY);
            parse_str($query, $params);
            $this->assertSame([], array_values(array_diff(array_keys($params), $route['query'] ?? [])), "{$record['route']}: unknown query keys");
        }
    }

    // --- Local validation ----------------------------------------------------------------

    /** @return array<string,array{0:callable(WalletClient):mixed}> */
    public static function invalidCalls(): array
    {
        return [
            'unknown body field' => [static fn (WalletClient $w) => $w->endUsers->create(['programId' => self::PROGRAM, 'accountType' => 'PERSONAL', 'phone' => '+905350000000', 'email' => 'a@example.com'], 'eu-1')],
            'personal end user without phone' => [static fn (WalletClient $w) => $w->endUsers->create(['programId' => self::PROGRAM, 'accountType' => 'PERSONAL', 'externalCustomerId' => 'cust-1'], 'eu-1')],
            'business end user without phone or externalCustomerId' => [static fn (WalletClient $w) => $w->endUsers->create(['programId' => self::PROGRAM, 'accountType' => 'BUSINESS'], 'eu-1')],
            'businessAccountId on a payment request' => [static fn (WalletClient $w) => $w->payments->request(['amount' => '100', 'currency' => 'TRY', 'paymentPurpose' => 'ORDER', 'businessAccountId' => self::BUSINESS], 'pay-1')],
            'missing required field' => [static fn (WalletClient $w) => $w->transfers->initiateW2W(self::w2wQuote(['amount' => null]), 'w2w-1')],
            'empty required field' => [static fn (WalletClient $w) => $w->transfers->quoteW2W(self::w2wQuote(['endUserId' => '']))],
            'card top-up without the billing address' => [static fn (WalletClient $w) => $w->topups->startCard(['creditWalletAccountId' => self::ACCOUNT, 'amount' => '25000', 'currency' => 'TRY', 'buyer' => OrderDetailsFixture::BUYER], 'topup-1')],
            'missing buyerEndUserId' => [static fn (WalletClient $w) => $w->payments->approve(self::OPERATION, ['integrityHash' => 'ih', 'nonce' => 'n'], 'pay-1-approve')],
            'float amount' => [static fn (WalletClient $w) => $w->transfers->quoteW2W(self::w2wQuote(['amount' => 125.5]))],
            'numeric integer amount' => [static fn (WalletClient $w) => $w->transfers->quoteW2W(self::w2wQuote(['amount' => 100]))],
            'whole float amount' => [static fn (WalletClient $w) => $w->transfers->quoteW2W(self::w2wQuote(['amount' => 100.0]))],
            'decimal string amount' => [static fn (WalletClient $w) => $w->transfers->quoteW2W(self::w2wQuote(['amount' => '125.50']))],
            'negative amount' => [static fn (WalletClient $w) => $w->transfers->quoteW2W(self::w2wQuote(['amount' => '-1']))],
            'leading-zero amount' => [static fn (WalletClient $w) => $w->transfers->quoteW2W(self::w2wQuote(['amount' => '01234567890123456789']))],
            'boolean amount' => [static fn (WalletClient $w) => $w->transfers->quoteW2W(self::w2wQuote(['amount' => true]))],
            'float amount in a bulk item' => [static fn (WalletClient $w) => $w->bulkPayouts->create(['programId' => self::PROGRAM, 'sourceWalletAccountId' => self::ACCOUNT, 'currency' => 'TRY', 'items' => [['targetType' => 'WALLET', 'targetRef' => '1', 'amount' => 10.5]]], 'bulk-1')],
            'unknown bulk item field' => [static fn (WalletClient $w) => $w->bulkPayouts->create(['programId' => self::PROGRAM, 'sourceWalletAccountId' => self::ACCOUNT, 'currency' => 'TRY', 'items' => [['targetType' => 'WALLET', 'targetRef' => '1', 'amount' => '10', 'note' => 'x']]], 'bulk-1')],
            'no bulk items' => [static fn (WalletClient $w) => $w->bulkPayouts->create(['programId' => self::PROGRAM, 'sourceWalletAccountId' => self::ACCOUNT, 'currency' => 'TRY', 'items' => []], 'bulk-1')],
            'employee row without phone' => [static fn (WalletClient $w) => $w->corporate->importEmployees(self::CORPORATE, [['displayName' => 'Can']], 'corp-1')],
            'employee rows as a map' => [static fn (WalletClient $w) => $w->corporate->importEmployees(self::CORPORATE, ['a' => ['phone' => '+90535']], 'corp-1')],
            'empty Idempotency-Key' => [static fn (WalletClient $w) => $w->transfers->initiateW2W(self::w2wQuote(), '')],
            'blank Idempotency-Key' => [static fn (WalletClient $w) => $w->transfers->initiateW2W(self::w2wQuote(), "  \t ")],
            'oversized Idempotency-Key' => [static fn (WalletClient $w) => $w->transfers->initiateW2W(self::w2wQuote(), str_repeat('k', 129))],
            'Idempotency-Key with a control character' => [static fn (WalletClient $w) => $w->transfers->initiateW2W(self::w2wQuote(), "w2w\n1")],
            'blank path id' => [static fn (WalletClient $w) => $w->endUsers->get('  ')],
            'blank operation id' => [static fn (WalletClient $w) => $w->transfers->completeW2W('', self::completion(), 'w2w-1-complete')],
            'unknown filter' => [static fn (WalletClient $w) => $w->operations->list(['endUser' => self::END_USER])],
            'array filter' => [static fn (WalletClient $w) => $w->endUsers->list(['status' => ['ACTIVE', 'FROZEN']])],
            'cursor on bulk payouts' => [static fn (WalletClient $w) => $w->bulkPayouts->list(['cursor' => 'c2'])],
            'unknown QR image format' => [static fn (WalletClient $w) => $w->qr->image(self::QR, ['format' => 'jpg'])],
            'QR image scale 0' => [static fn (WalletClient $w) => $w->qr->image(self::QR, ['scale' => 0])],
            'QR image scale 21' => [static fn (WalletClient $w) => $w->qr->image(self::QR, ['scale' => 21])],
            'QR image scale as a string' => [static fn (WalletClient $w) => $w->qr->image(self::QR, ['scale' => '4'])],
            'unknown QR image option' => [static fn (WalletClient $w) => $w->qr->image(self::QR, ['size' => 512])],
            'non-boolean approve' => [static fn (WalletClient $w) => $w->bulkPayouts->approve(self::BATCH, ['approve' => 'yes'])],
            'unknown option on freeze' => [static fn (WalletClient $w) => $w->endUsers->freeze(self::END_USER, ['note' => 'x'], 'eu-freeze-1')],
            'customerContact without externalCustomerId' => [static fn (WalletClient $w) => $w->endUsers->create(['programId' => self::PROGRAM, 'accountType' => 'PERSONAL', 'phone' => '+905350000000', 'customerContact' => ['email' => 'a@example.com']], 'eu-1')],
            'customerContact on a business account' => [static fn (WalletClient $w) => $w->endUsers->create(['programId' => self::PROGRAM, 'accountType' => 'BUSINESS', 'phone' => '+905350000000', 'externalCustomerId' => 'c-1', 'customerContact' => ['email' => 'a@example.com']], 'eu-1')],
            'customerContact with a phone' => [static fn (WalletClient $w) => $w->endUsers->create(['programId' => self::PROGRAM, 'accountType' => 'PERSONAL', 'phone' => '+905350000000', 'externalCustomerId' => 'c-1', 'customerContact' => ['email' => 'a@example.com', 'phone' => '+905350000000']], 'eu-1')],
            'customerContact with a bad e-mail' => [static fn (WalletClient $w) => $w->endUsers->create(['programId' => self::PROGRAM, 'accountType' => 'PERSONAL', 'phone' => '+905350000000', 'externalCustomerId' => 'c-1', 'customerContact' => ['email' => 'not-an-email']], 'eu-1')],
            'customer session start with a channel' => [static fn (WalletClient $w) => $w->customerSessions->start(self::customerTarget(['clientLabel' => 'Store', 'locale' => 'tr', 'otpChannel' => 'SMS']), 'cs-1')],
            'customer session start with an end user id' => [static fn (WalletClient $w) => $w->customerSessions->start(self::customerTarget(['clientLabel' => 'Store', 'locale' => 'tr', 'endUserId' => self::END_USER]), 'cs-1')],
            'customer session start without a key' => [static fn (WalletClient $w) => $w->customerSessions->start(self::customerTarget(['clientLabel' => 'Store', 'locale' => 'tr']), '')],
            'short clientInstanceId' => [static fn (WalletClient $w) => $w->customerSessions->start(self::customerTarget(['clientInstanceId' => 'wp-1', 'clientLabel' => 'Store', 'locale' => 'tr']), 'cs-1')],
            'clientLabel with markup' => [static fn (WalletClient $w) => $w->customerSessions->start(self::customerTarget(['clientLabel' => 'Store <b>', 'locale' => 'tr']), 'cs-1')],
            'clientLabel starting with a symbol' => [static fn (WalletClient $w) => $w->customerSessions->start(self::customerTarget(['clientLabel' => '-Store', 'locale' => 'tr']), 'cs-1')],
            'locale not a tag' => [static fn (WalletClient $w) => $w->customerSessions->start(self::customerTarget(['clientLabel' => 'Store', 'locale' => 'Turkish']), 'cs-1')],
            'resend without a challenge' => [static fn (WalletClient $w) => $w->customerSessions->resend(self::customerTarget())],
            'complete with letters in the code' => [static fn (WalletClient $w) => $w->customerSessions->complete(self::customerTarget(['challengeId' => self::CHALLENGE, 'code' => '12ab56']))],
            'complete with a short password' => [static fn (WalletClient $w) => $w->customerSessions->complete(self::customerTarget(['challengeId' => self::CHALLENGE, 'code' => '123456', 'newPassword' => 'short']))],
            'refresh with an access token' => [static fn (WalletClient $w) => $w->customerSessions->refresh('at_cust_access')],
            'revoke with an unknown reason' => [static fn (WalletClient $w) => $w->customerSessions->revoke(self::customerTarget(), 'LOGOUT')],
            'revoke without the installation' => [static fn (WalletClient $w) => $w->customerSessions->revoke(['programId' => self::PROGRAM, 'externalCustomerId' => 'wp:site:42'])],
            'payment request without a basket' => [static fn (WalletClient $w) => $w->payments->request(['amount' => '9900', 'currency' => 'TRY', 'paymentPurpose' => 'ORDER', 'buyerWalletNo' => '5001234567'], 'pay-1')],
            'collect without a basket' => [static fn (WalletClient $w) => $w->payments->collect(['code' => '123456789012', 'amount' => '4500', 'currency' => 'TRY'], 'collect-1')],
            'empty basket' => [static fn (WalletClient $w) => $w->payments->request(['amount' => '9900', 'currency' => 'TRY', 'paymentPurpose' => 'ORDER', 'basketItems' => []], 'pay-1')],
            'basket as a map' => [static fn (WalletClient $w) => $w->payments->request(['amount' => '9900', 'currency' => 'TRY', 'paymentPurpose' => 'ORDER', 'basketItems' => ['a' => self::basket()[0]]], 'pay-1')],
            'basket of 201 items' => [static fn (WalletClient $w) => $w->payments->request(['amount' => '201', 'currency' => 'TRY', 'paymentPurpose' => 'ORDER', 'basketItems' => array_fill(0, 201, ['id' => 'A', 'name' => 'A', 'price' => '1', 'category1' => 'C', 'itemType' => 'VIRTUAL'])], 'pay-1')],
            'basket total not the amount' => [static fn (WalletClient $w) => $w->payments->request(['amount' => '9901', 'currency' => 'TRY', 'paymentPurpose' => 'ORDER', 'basketItems' => self::basket('9900')], 'pay-1')],
            'basket item with an insurance field' => [static fn (WalletClient $w) => $w->payments->collect(['code' => '123456789012', 'amount' => '1000', 'currency' => 'TRY', 'basketItems' => [self::basket()[1] + ['insuranceCategory' => 'TRAVEL']]], 'collect-1')],
            'basket item without category1' => [static fn (WalletClient $w) => $w->payments->collect(['code' => '123456789012', 'amount' => '1000', 'currency' => 'TRY', 'basketItems' => [array_merge(self::basket()[1], ['category1' => ''])]], 'collect-1')],
            'basket item with a numeric price' => [static fn (WalletClient $w) => $w->payments->collect(['code' => '123456789012', 'amount' => '1000', 'currency' => 'TRY', 'basketItems' => [array_merge(self::basket()[1], ['price' => 1000])]], 'collect-1')],
            'basket item with an unknown item type' => [static fn (WalletClient $w) => $w->payments->collect(['code' => '123456789012', 'amount' => '1000', 'currency' => 'TRY', 'basketItems' => [array_merge(self::basket()[1], ['itemType' => 'SERVICE'])]], 'collect-1')],
            'basket item with an unknown unit' => [static fn (WalletClient $w) => $w->payments->collect(['code' => '123456789012', 'amount' => '1000', 'currency' => 'TRY', 'basketItems' => [array_merge(self::basket()[1], ['unit' => 'BOX'])]], 'collect-1')],
            'basket item with a zero quantity' => [static fn (WalletClient $w) => $w->payments->collect(['code' => '123456789012', 'amount' => '1000', 'currency' => 'TRY', 'basketItems' => [array_merge(self::basket()[1], ['quantity' => '0.000'])]], 'collect-1')],
            'basket item with four quantity decimals' => [static fn (WalletClient $w) => $w->payments->collect(['code' => '123456789012', 'amount' => '1000', 'currency' => 'TRY', 'basketItems' => [array_merge(self::basket()[1], ['quantity' => '1.2345'])]], 'collect-1')],
            'basket item with a VAT rate above 100' => [static fn (WalletClient $w) => $w->payments->collect(['code' => '123456789012', 'amount' => '1000', 'currency' => 'TRY', 'basketItems' => [array_merge(self::basket()[1], ['vatRate' => '100.5'])]], 'collect-1')],
            'basket item with a decimal VAT amount' => [static fn (WalletClient $w) => $w->payments->collect(['code' => '123456789012', 'amount' => '1000', 'currency' => 'TRY', 'basketItems' => [array_merge(self::basket()[1], ['vatAmount' => '1.5'])]], 'collect-1')],
            'order description too long' => [static fn (WalletClient $w) => $w->payments->request(['amount' => '9900', 'currency' => 'TRY', 'paymentPurpose' => 'ORDER', 'basketItems' => self::basket(), 'orderDescription' => str_repeat('x', 141)], 'pay-1')],
            'merchant dynamic QR without a basket' => [static fn (WalletClient $w) => $w->qr->create(['qrType' => WalletQrType::MERCHANT_DYNAMIC, 'currency' => 'TRY', 'amount' => '9900'], 'qr-1')],
            'basket on a person-to-person QR' => [static fn (WalletClient $w) => $w->qr->create(['qrType' => WalletQrType::P2P_DYNAMIC, 'currency' => 'TRY', 'amount' => '9900', 'basketItems' => self::basket()], 'qr-1')],
            'order description on a static QR' => [static fn (WalletClient $w) => $w->qr->create(['qrType' => WalletQrType::MERCHANT_STATIC, 'currency' => 'TRY', 'orderDescription' => 'x'], 'qr-1')],
        ];
    }

    /** Lock: an invalid call is a ConfigurationException and nothing is sent. */
    #[DataProvider('invalidCalls')]
    public function testInvalidCallsAreRefusedBeforeAnythingIsSent(callable $invalid): void
    {
        [$wallet, $http] = $this->make();
        try {
            $invalid($wallet);
            $this->fail('expected a ConfigurationException');
        } catch (ConfigurationException $expected) {
            $this->assertSame(0, $http->callCount(), 'nothing was sent');
        }
    }

    public function testTheInvokerRefusesWhatNoPublicMethodCanSend(): void
    {
        [, $http, $api] = $this->make();
        $invoker = new WalletInvoker($api);
        $refused = [
            'an Idempotency-Key on a route that takes none' => static fn () => $invoker->call('quoteW2W', [], self::w2wQuote(), 'quote-1'),
            'an unknown route' => static fn () => $invoker->call('deleteEndUser'),
            'a body on a route without fields' => static fn () => $invoker->call('submitBulkPayout', ['batchId' => self::BATCH], ['force' => true]),
            'a JSON read of the image route' => static fn () => $invoker->call('getQrImage', ['qrId' => self::QR]),
            'a binary read of a JSON route' => static fn () => $invoker->callBinary('getQr', ['qrId' => self::QR]),
            'a missing path parameter' => static fn () => $invoker->call('getEndUser'),
        ];
        foreach ($refused as $case => $send) {
            try {
                $send();
                $this->fail("expected a ConfigurationException for {$case}");
            } catch (ConfigurationException $expected) {
                $this->assertSame(0, $http->callCount(), "{$case}: nothing was sent");
            }
        }
    }

    public function testCanonicalAmountsAreSentAsMinorUnitStrings(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(200, self::envelope(['operationId' => self::OPERATION]));
        $http->pushJson(201, self::envelope(['batchId' => self::BATCH]));

        $wallet->transfers->quoteW2W(self::w2wQuote(['amount' => '12550']));
        $wallet->bulkPayouts->create(['programId' => self::PROGRAM, 'sourceWalletAccountId' => self::ACCOUNT, 'currency' => 'TRY', 'items' => [['targetType' => 'WALLET', 'targetRef' => '5001234567', 'amount' => '0']]], 'bulk-zero');

        $this->assertSame('12550', self::bodyOf($http->calls[0])['amount']);
        $this->assertStringContainsString('"amount":"12550"', (string) $http->calls[0]['body']);
        $this->assertSame('0', self::bodyOf($http->calls[1])['items'][0]['amount']);
    }

    public function testTheIdempotencyKeyIsTrimmedAndMayBe128Characters(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(201, self::envelope([]));
        $http->pushJson(201, self::envelope([]));

        $wallet->transfers->initiateW2W(self::w2wQuote(), '  w2w-order-1042  ');
        $wallet->transfers->initiateW2W(self::w2wQuote(), str_repeat('k', 128));

        $this->assertSame('w2w-order-1042', $http->calls[0]['headers']['Idempotency-Key']);
        $this->assertSame(str_repeat('k', 128), $http->calls[1]['headers']['Idempotency-Key']);
    }

    public function testABusinessEndUserWithoutPhoneCancelAndOperationLookupFilters(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(201, self::envelope(['endUser' => ['id' => self::END_USER, 'phoneMasked' => null]]));
        $http->pushJson(200, self::envelope(['operationId' => self::OPERATION, 'status' => 'FAILED', 'failureCode' => 'WALLET_TRANSFER_CANCELLED']));
        $http->pushJson(200, self::envelope(['operations' => [], 'nextCursor' => null]));

        $wallet->endUsers->create(['programId' => self::PROGRAM, 'accountType' => 'BUSINESS', 'externalCustomerId' => 'biz-1'], 'eu-biz-1');
        $cancelled = $wallet->transfers->cancelW2W(self::OPERATION, ['endUserId' => self::END_USER]);
        $wallet->operations->list(['createdFrom' => '2026-12-22T00:00:00Z', 'orderRefPrefix' => 'TABLE-12-', 'idempotencyKey' => 'ord-1']);

        $this->assertSame(['programId' => self::PROGRAM, 'accountType' => 'BUSINESS', 'externalCustomerId' => 'biz-1'], self::bodyOf($http->calls[0]));
        $this->assertSame('WALLET_TRANSFER_CANCELLED', $cancelled['failureCode']);
        $this->assertStringEndsWith('/transfers/w2w/' . self::OPERATION . '/cancel', (string) $http->calls[1]['url']);
        $this->assertArrayNotHasKey('Idempotency-Key', $http->calls[1]['headers']);
        $this->assertSame(['endUserId' => self::END_USER], self::bodyOf($http->calls[1]));
        $query = (string) parse_url((string) $http->calls[2]['url'], PHP_URL_QUERY);
        parse_str($query, $sent);
        $this->assertSame(['createdFrom' => '2026-12-22T00:00:00Z', 'orderRefPrefix' => 'TABLE-12-', 'idempotencyKey' => 'ord-1'], $sent);
    }

    // --- Two-step money movement ---------------------------------------------------------

    public function testCompleteW2WPutsTheOperationIdInTheBody(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(200, self::envelope(['operationId' => self::OPERATION, 'status' => 'COMPLETED']));

        $result = $wallet->transfers->completeW2W(self::OPERATION, self::completion(), 'w2w-order-1042-complete');

        $call = $http->lastCall();
        $this->assertSame('COMPLETED', $result['status']);
        $this->assertSame('POST', $call['method']);
        $this->assertSame(self::BASE_URL . '/api/v1/wallet/transfers/w2w/' . self::OPERATION . '/complete', $call['url']);
        $this->assertSame(
            ['endUserId' => self::END_USER, 'integrityHash' => 'ih_1', 'nonce' => 'n_1', 'otpCode' => '123456', 'operationId' => self::OPERATION],
            self::bodyOf($call)
        );
        $this->assertSame('w2w-order-1042-complete', $call['headers']['Idempotency-Key']);
        $this->assertSame('OK', $this->signatureGuardVerdict($call));
    }

    public function testEveryCompleteStepRefusesAMismatchingOperationId(): void
    {
        [$wallet, $http] = $this->make();
        $request = self::completion() + ['operationId' => '10000000-0000-4000-8000-0000000000ff'];
        $completes = [
            'completeW2W' => static fn () => $wallet->transfers->completeW2W(self::OPERATION, $request, 'c-1'),
            'completeW2Iban' => static fn () => $wallet->transfers->completeW2Iban(self::OPERATION, $request, 'c-2'),
            'completeBankWithdrawal' => static fn () => $wallet->withdrawals->complete(self::OPERATION, $request, 'c-3'),
        ];
        foreach ($completes as $name => $complete) {
            try {
                $complete();
                $this->fail("{$name} must refuse a body operationId that differs from the path");
            } catch (ConfigurationException $expected) {
                $this->assertSame(0, $http->callCount(), "{$name}: nothing was sent");
            }
        }

        $http->pushJson(200, self::envelope([]));
        $wallet->withdrawals->complete(self::OPERATION, self::completion() + ['operationId' => self::OPERATION], 'c-4');
        $this->assertSame(self::OPERATION, self::bodyOf($http->lastCall())['operationId'], 'a matching operationId is sent');
    }

    public function testAnEmptyOptionalBodyIsSentWithoutABody(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(200, self::envelope(['status' => 'FROZEN']));
        $http->pushJson(200, self::envelope(['collectionEndUserId' => null]));

        $wallet->endUsers->freeze(self::END_USER, [], 'eu-freeze-2');
        $wallet->programs->setCollectionAnchor(self::PROGRAM, ['reason' => null]);

        foreach ($http->calls as $call) {
            $this->assertNull($call['body']);
            $this->assertArrayNotHasKey('Content-Type', $call['headers']);
            $this->assertSame('OK', $this->signatureGuardVerdict($call));
        }
    }

    public function testBulkApproveDefaultsToApproveAndCanDecline(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(200, self::envelope([]));
        $http->pushJson(200, self::envelope([]));

        $wallet->bulkPayouts->approve(self::BATCH);
        $wallet->bulkPayouts->approve(self::BATCH, ['reason' => 'over budget', 'approve' => false]);

        $this->assertSame('{"approve":true}', $http->calls[0]['body']);
        $this->assertSame('{"approve":false,"reason":"over budget"}', $http->calls[1]['body']);
    }

    public function testQrMetadataIsAlwaysAnObjectAndIntegerKeysKeepTheSignatureValid(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(201, self::envelope([]));
        $http->pushJson(201, self::envelope([]));

        $wallet->qr->create(['qrType' => WalletQrType::P2P_STATIC, 'currency' => 'TRY', 'metadata' => []], 'qr-1');
        $wallet->qr->create(['qrType' => WalletQrType::P2P_STATIC, 'currency' => 'TRY', 'metadata' => ['shelf' => 'A', '2024' => 'y']], 'qr-2');

        $this->assertStringContainsString('"metadata":{}', (string) $http->calls[0]['body']);
        $this->assertStringContainsString('"metadata":{"2024":"y","shelf":"A"}', (string) $http->calls[1]['body']);
        $this->assertSame('OK', $this->signatureGuardVerdict($http->calls[1]));
    }

    public function testPathIdsAreTrimmedAndEncoded(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(200, self::envelope([]));

        $wallet->endUsers->getByExternalId(' crm/42 ', self::PROGRAM);

        $call = $http->lastCall();
        $this->assertSame(self::BASE_URL . '/api/v1/wallet/end-users/by-external/crm%2F42?programId=' . self::PROGRAM, $call['url']);
        $this->assertSame('OK', $this->signatureGuardVerdict($call));
    }

    // --- Lists ---------------------------------------------------------------------------

    public function testAListReadsItemsAndNextCursor(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(200, self::envelope(['items' => [['id' => 'eu_1'], ['id' => 'eu_2']], 'nextCursor' => 'cur/2+=']));

        $page = $wallet->endUsers->list(['limit' => 2, 'programId' => self::PROGRAM, 'status' => null]);

        $this->assertSame(['eu_1', 'eu_2'], array_column($page->items(), 'id'));
        $this->assertSame(2, $page->count());
        $this->assertSame('cur/2+=', $page->nextCursor());
        $this->assertTrue($page->hasMore());
        $this->assertSame('cur/2+=', $page->raw()['nextCursor']);
        $this->assertSame(
            self::BASE_URL . '/api/v1/wallet/end-users?programId=' . self::PROGRAM . '&limit=2',
            $http->lastCall()['url'],
            'filters go out in the route order, without empty values'
        );
        $this->assertSame('OK', $this->signatureGuardVerdict($http->lastCall()));
    }

    public function testOperationsReadTheOperationsCollection(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(200, self::envelope(['operations' => [['id' => 'op_1']], 'nextCursor' => null]));

        $page = $wallet->operations->list(['endUserId' => self::END_USER]);

        $this->assertSame([['id' => 'op_1']], $page->items());
        $this->assertNull($page->nextCursor());
        $this->assertFalse($page->hasMore());
    }

    public function testAPageInfoBesideDataIsHonoured(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(200, self::envelope(
            ['operations' => [['id' => 'op_1']], 'nextCursor' => null],
            ['pageInfo' => ['hasMore' => true, 'nextCursor' => 'c-top']]
        ));

        $page = $wallet->operations->list();

        $this->assertSame('c-top', $page->nextCursor());
        $this->assertTrue($page->hasMore());
    }

    public function testIterateFollowsTheCursorsUntilTheLastPage(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(200, self::envelope(['operations' => [['id' => 'op_1'], ['id' => 'op_2']], 'nextCursor' => 'c2']));
        $http->pushJson(200, self::envelope(['operations' => [['id' => 'op_3']], 'nextCursor' => null]));

        $ids = array_column(iterator_to_array($wallet->operations->iterate(['limit' => 2]), false), 'id');

        $this->assertSame(['op_1', 'op_2', 'op_3'], $ids);
        $this->assertSame(2, $http->callCount());
        $this->assertSame(self::BASE_URL . '/api/v1/wallet/operations?limit=2&cursor=c2', $http->calls[1]['url']);
        $this->assertSame('OK', $this->signatureGuardVerdict($http->calls[1]));
    }

    // --- QR image ------------------------------------------------------------------------

    public function testQrImageReturnsTheBytes(): void
    {
        [$wallet, $http] = $this->make();
        $png = "\x89PNG\r\n\x1a\n\x00\x00\x00\x0d";
        $http->push(new HttpResponse(200, ['content-type' => 'image/png'], $png));

        $image = $wallet->qr->image(self::QR, ['format' => WalletQrImageFormat::PNG, 'scale' => 8]);

        $this->assertInstanceOf(WalletQrImage::class, $image);
        $this->assertSame($png, $image->bytes());
        $this->assertSame('image/png', $image->contentType());
        $this->assertSame('png', $image->extension());

        $call = $http->lastCall();
        $this->assertSame('GET', $call['method']);
        $this->assertSame(self::BASE_URL . '/api/v1/wallet/qr/' . self::QR . '/image?format=png&scale=8', $call['url']);
        $this->assertStringContainsString('image/png', $call['headers']['Accept']);
        $this->assertSame('OK', $this->signatureGuardVerdict($call));
    }

    public function testAQrImageErrorIsReadAsAJsonError(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(404, ['status' => 'error', 'code' => 'WALLET_NOT_FOUND', 'message' => 'QR code not found']);

        try {
            $wallet->qr->image(self::QR);
            $this->fail('expected an ApiException');
        } catch (ApiException $e) {
            $this->assertSame(404, $e->getStatusCode());
            $this->assertSame('WALLET_NOT_FOUND', $e->getErrorCode());
        }
    }

    // --- Facade and constants ------------------------------------------------------------

    public function testTheFacadeExposesTheWalletClient(): void
    {
        $keys = Ed25519Signer::generateKeyPair();
        $lunixi = LunixiClient::create(['baseUrl' => self::BASE_URL, 'keyId' => 'kid_1', 'privateKey' => $keys['privateKey']], new FakeHttpClient());

        $this->assertInstanceOf(WalletClient::class, $lunixi->wallet());
        $this->assertSame($lunixi->wallet(), $lunixi->wallet());
        $this->assertInstanceOf(WalletTransfers::class, $lunixi->wallet()->transfers);
    }

    public function testEnumClassesListEveryConstantInAll(): void
    {
        $classes = [
            WalletAccountType::class, WalletKycLevel::class, WalletOtpChannel::class, WalletQrType::class,
            WalletQrImageFormat::class, WalletBulkTargetType::class,
            WalletEndUserStatus::class, WalletCorporateAccountStatus::class,
            WalletFeeOperationType::class, WalletOperationType::class, WalletFeeResultKind::class,
            WalletFeeReason::class, WalletFeeRail::class, WalletFeeRecipientType::class, WalletFeeClamp::class,
            WalletFeeSpendRegion::class, WalletFeeCardEntryMode::class,
            WalletFeeAllowanceUnit::class, WalletFeeAllowancePeriod::class, WalletInitiationChannel::class,
            WalletCardFeeStatus::class, WalletBasketUnit::class,
        ];
        foreach ($classes as $class) {
            $reflection = new ReflectionClass($class);
            $constants = $reflection->getConstants();
            $all = $constants['ALL'];
            unset($constants['ALL']);
            $this->assertSame(array_values($constants), $all, "{$class}::ALL");
            $this->assertTrue($reflection->getConstructor() !== null && $reflection->getConstructor()->isPrivate(), "{$class} is not instantiable");
        }
    }

    // --- Fee rules -----------------------------------------------------------------------

    public function testTheFeeQuoteTakesTheCustomerAndInitiateTakesTheSignedQuoteBack(): void
    {
        [$wallet, $http] = $this->make();
        $quote = [
            'feeAmount' => '250', 'taxTotal' => '0', 'totalCharge' => '250', 'clamp' => null,
            'appliedRuleKey' => 'r-1', 'appliedRuleName' => 'First 3 transfers free', 'resultKind' => 'ALLOWANCE',
            'tariffFee' => '250', 'feeQuoteToken' => 'signed.quote',
            'allowance' => ['unit' => 'COUNT', 'period' => 'MONTH', 'limit' => '3', 'remaining' => '2', 'partial' => false],
        ];
        $http->pushJson(200, self::envelope($quote));
        $http->pushJson(200, self::envelope(['operationId' => self::OPERATION]));
        $http->pushJson(200, self::envelope(['operationId' => self::OPERATION]));
        $http->pushJson(200, self::envelope(['operationId' => self::OPERATION]));

        $answer = $wallet->fees->quote([
            'programId' => self::PROGRAM, 'operationType' => WalletFeeOperationType::W2IBAN_WITHDRAW, 'currency' => 'TRY',
            'amount' => '50000', 'endUserId' => self::END_USER, 'rail' => WalletFeeRail::FAST,
            'recipientType' => WalletFeeRecipientType::PERSONAL, 'merchantEndUserId' => self::BUSINESS,
        ]);
        $this->assertSame($quote, $answer);
        $this->assertSame(self::END_USER, self::bodyOf($http->lastCall())['endUserId']);

        $wallet->transfers->initiateW2Iban(self::ibanQuote(['feeQuoteToken' => $answer['feeQuoteToken']]), 'w2iban-fee-1');
        $this->assertSame('signed.quote', self::bodyOf($http->lastCall())['feeQuoteToken']);
        $wallet->transfers->initiateW2W(self::w2wQuote(['feeQuoteToken' => 'signed.quote']), 'w2w-fee-1');
        $this->assertSame('signed.quote', self::bodyOf($http->lastCall())['feeQuoteToken']);
        $wallet->withdrawals->initiate(self::ibanQuote(['feeQuoteToken' => 'signed.quote']), 'wd-fee-1');
        $this->assertSame('signed.quote', self::bodyOf($http->lastCall())['feeQuoteToken']);
    }

    public function testACardSpendingQuoteCarriesTheMerchantCodeSpendRegionAndCardEntryMode(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(200, self::envelope(['feeAmount' => '150', 'taxTotal' => '0', 'totalCharge' => '150']));

        $wallet->fees->quote([
            'programId' => self::PROGRAM, 'operationType' => WalletFeeOperationType::CARD_AUTH, 'currency' => 'TRY',
            'amount' => '50000', 'merchantCode' => '5411', 'spendRegion' => WalletFeeSpendRegion::INTERNATIONAL,
            'cardEntryMode' => WalletFeeCardEntryMode::CONTACTLESS,
        ]);

        $body = self::bodyOf($http->lastCall());
        $this->assertSame('CARD_AUTH', $body['operationType']);
        $this->assertSame('5411', $body['merchantCode']);
        $this->assertSame('INTERNATIONAL', $body['spendRegion']);
        $this->assertSame('CONTACTLESS', $body['cardEntryMode']);
        $this->assertSame(['DOMESTIC', 'INTERNATIONAL'], WalletFeeSpendRegion::ALL);
        $this->assertSame(['CONTACTLESS', 'CHIP', 'ECOMMERCE', 'OTHER'], WalletFeeCardEntryMode::ALL);
    }

    public function testACardTopUpQuoteFlagsAnAmountTheFeeWouldConsume(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(200, self::envelope([
            'feeAmount' => '500', 'taxTotal' => '0', 'totalCharge' => '500', 'amountTooLow' => true,
        ]));

        $answer = $wallet->fees->quote([
            'programId' => self::PROGRAM, 'operationType' => WalletFeeOperationType::TOPUP_CARD, 'currency' => 'TRY',
            'amount' => '300',
        ]);

        $this->assertTrue($answer['amountTooLow']);
        $this->assertSame('WALLET_TOPUP_AMOUNT_TOO_LOW', WalletFeeErrorCode::TOPUP_AMOUNT_TOO_LOW);
    }

    public function testFeeValuesFollowTheGateway(): void
    {
        $this->assertCount(15, WalletFeeOperationType::ALL);
        $this->assertContains('CARD_AUTH', WalletFeeOperationType::ALL);
        $this->assertContains('CASHOUT_ATM', WalletFeeOperationType::ALL);
        $this->assertContains('BULK_PAYOUT_IBAN', WalletFeeOperationType::ALL);
        $this->assertContains('CRYPTO_TRANSFER', WalletFeeOperationType::ALL);
        $this->assertContains('FEE_GOODWILL_CREDIT', WalletOperationType::ALL);
        $this->assertSame(['NO_TARIFF', 'TARIFF', 'OWN_FEE', 'DISCOUNT', 'FREE', 'ALLOWANCE'], WalletFeeResultKind::ALL);
        $this->assertSame(['NO_FEE', 'TARIFF', 'OWN_FEE', 'DISCOUNT', 'FREE', 'ALLOWANCE'], WalletFeeReason::ALL);
        $this->assertCount(14, WalletInitiationChannel::ALL);
        $this->assertSame('WALLET_BULK_INSUFFICIENT_FUNDS', WalletFeeErrorCode::BULK_INSUFFICIENT_FUNDS);
    }

    public function testAChangedFeeAsksForANewQuoteAndOtherRefusalsDoNot(): void
    {
        foreach ([
            'quote expired: fee changed since quote — re-quote required',
            'quote expired: fee quote is no longer valid — re-quote required',
            'quote expired: fee schedule version changed since quote — re-quote required',
        ] as $message) {
            $this->assertTrue(WalletFeeErrorCode::isRequoteRequired('WALLET_VALIDATION', $message), $message);
        }
        $this->assertTrue(WalletFeeErrorCode::isRequoteRequired('WALLET_INTEGRITY_INVALID', 'fee quote token invalid'));
        $this->assertFalse(WalletFeeErrorCode::isRequoteRequired('WALLET_VALIDATION', 'amount must be positive'));
        $this->assertFalse(WalletFeeErrorCode::isRequoteRequired('WALLET_LIMIT_EXCEEDED', 'quote expired: re-quote required'));
        $this->assertFalse(WalletFeeErrorCode::isRequoteRequired(null, null));

        [$wallet, $http] = $this->make();
        $http->pushJson(400, ['status' => 'error', 'code' => 'WALLET_VALIDATION', 'message' => 'quote expired: fee changed since quote — re-quote required']);
        try {
            $wallet->transfers->initiateW2Iban(self::ibanQuote(['feeQuoteToken' => 'signed.quote']), 'w2iban-requote');
            $this->fail('expected an ApiException');
        } catch (ApiException $e) {
            $this->assertTrue(WalletFeeErrorCode::isRequoteRequired($e->getErrorCode(), $e->getMessage()));
        }
    }

    public function testCardFeeStatusBulkShortfallAndFeeRefundPurpose(): void
    {
        $this->assertSame(['NONE', 'RESERVED', 'CHARGED', 'RETURNED'], WalletCardFeeStatus::ALL);
        $this->assertSame('CASHOUT_ATM', WalletFeeRefund::movementOf('FEE_REFUND:CASHOUT_ATM'));
        $this->assertSame('CARD_AUTH', WalletFeeRefund::movementOf('FEE_REFUND:CARD_AUTH'));
        foreach ([null, '', 'ORDER', 'FEE_REFUND:', 'FEE_REFUND:x y'] as $purpose) {
            $this->assertNull(WalletFeeRefund::movementOf($purpose));
        }

        [$wallet, $http] = $this->make();
        $details = ['requiredMinor' => '150310', 'availableMinor' => '150000', 'shortfallMinor' => '310',
            'amountMinor' => '150000', 'feeTotalMinor' => '300', 'taxTotalMinor' => '10', 'currency' => 'TRY'];
        $this->assertSame(WalletFeeErrorCode::BULK_INSUFFICIENT_FUNDS_DETAIL_FIELDS, array_keys($details));
        $http->pushJson(422, ['status' => 'error', 'code' => 'WALLET_BULK_INSUFFICIENT_FUNDS', 'message' => 'source balance does not cover', 'details' => $details]);
        try {
            $wallet->bulkPayouts->approve(self::BATCH);
            $this->fail('expected an ApiException');
        } catch (ApiException $e) {
            $this->assertSame('WALLET_BULK_INSUFFICIENT_FUNDS', $e->getErrorCode());
            $this->assertSame(422, $e->getStatusCode());
        }
    }

    // --- Basket --------------------------------------------------------------------------

    public function testABasketIsSentAsTheGatewayValidatesIt(): void
    {
        [$wallet, $http] = $this->make();
        for ($i = 0; $i < 4; $i++) {
            $http->pushJson(200, self::envelope(['requestId' => self::OPERATION]));
        }
        $card = new BasketItem(['id' => 'KUPA-01', 'name' => 'Kupa', 'price' => '9900', 'category1' => 'Ev', 'itemType' => BasketItem::TYPE_PHYSICAL]);
        $wallet->payments->request(['amount' => '9900', 'currency' => 'TRY', 'paymentPurpose' => 'ORDER', 'buyerPhone' => '+905350000000', 'basketItems' => [$card], 'orderDescription' => 'Kupa'], 'basket-1');
        $body = self::bodyOf($http->lastCall());
        $this->assertSame([['id' => 'KUPA-01', 'price' => '9900', 'name' => 'Kupa', 'category1' => 'Ev', 'itemType' => 'PHYSICAL']], $body['basketItems']);
        $this->assertSame('Kupa', $body['orderDescription']);

        $item = new WalletBasketItem(['id' => 'SU-05', 'name' => 'Su', 'price' => '1500', 'category1' => 'Gida', 'itemType' => 'PHYSICAL', 'quantity' => '2', 'unit' => WalletBasketUnit::PIECE, 'unitPrice' => '750', 'discountAmount' => '0', 'sku' => null]);
        $wallet->payments->collect(['code' => '123456789012', 'amount' => '2500', 'currency' => 'TRY', 'basketItems' => [$item, self::basket('2000')[1]]], 'basket-2');
        $body = self::bodyOf($http->lastCall());
        $this->assertSame(['id' => 'SU-05', 'price' => '1500', 'name' => 'Su', 'category1' => 'Gida', 'itemType' => 'PHYSICAL', 'quantity' => '2', 'unit' => 'PIECE', 'unitPrice' => '750', 'discountAmount' => '0'], $body['basketItems'][0]);

        $wallet->qr->create(['qrType' => WalletQrType::MERCHANT_DYNAMIC, 'currency' => 'TRY', 'amount' => '9900', 'basketItems' => self::basket()], 'basket-3');
        $this->assertCount(2, self::bodyOf($http->lastCall())['basketItems']);
        $wallet->qr->create(['qrType' => WalletQrType::MERCHANT_STATIC, 'currency' => 'TRY'], 'basket-4');
        $this->assertArrayNotHasKey('basketItems', self::bodyOf($http->lastCall()));
    }

    public function testBasketValuesFollowTheGateway(): void
    {
        $this->assertSame(['PIECE', 'KG', 'G', 'L', 'ML', 'M', 'HOUR', 'DAY', 'MONTH', 'SERVICE'], WalletBasketUnit::ALL);
        $this->assertSame('WALLET_BASKET_REQUIRED', WalletBasketErrorCode::REQUIRED);
        $this->assertSame('WALLET_BASKET_INVALID', WalletBasketErrorCode::INVALID);
        $this->assertSame('WALLET_BASKET_TOTAL_MISMATCH', WalletBasketErrorCode::TOTAL_MISMATCH);
        $this->assertSame('WALLET_BASKET_TOO_LARGE', WalletBasketErrorCode::TOO_LARGE);
        $this->assertSame(['id', 'name', 'price', 'category1', 'itemType'], WalletBasketItem::REQUIRED_FIELDS);
        $this->assertContains('basketItems', WalletRoutes::ROUTES['requestPayment']['required']);
        $this->assertContains('basketItems', WalletRoutes::ROUTES['collectByCode']['required']);
        $this->assertContains('basketItems', WalletRoutes::ROUTES['createQr']['optional']);

        [$wallet, $http] = $this->make();
        $http->pushJson(400, ['status' => 'error', 'code' => 'WALLET_BASKET_TOTAL_MISMATCH', 'message' => 'basketItems: sum of item prices must equal amount']);
        try {
            $wallet->payments->request(['amount' => '9900', 'currency' => 'TRY', 'paymentPurpose' => 'ORDER', 'buyerWalletNo' => '5001234567', 'basketItems' => self::basket()], 'basket-err');
            $this->fail('expected an ApiException');
        } catch (ApiException $e) {
            $this->assertSame(WalletBasketErrorCode::TOTAL_MISMATCH, $e->getErrorCode());
        }
    }

    public function testPriceBasketIsSentWithoutAKeyAndThePaymentsCarryTheQuote(): void
    {
        [$wallet, $http] = $this->make();
        $http->pushJson(200, self::envelope(['quoteId' => 'q-1', 'payableAmount' => '8900']));
        $http->pushJson(200, self::envelope(['operationId' => self::OPERATION]));
        $http->pushJson(200, self::envelope(['operationId' => self::OPERATION]));

        $quote = $wallet->payments->priceBasket(['paymentCode' => '123456789012', 'amount' => '9900', 'currency' => 'TRY', 'basketItems' => self::basket('9900')]);
        $wallet->payments->request(['amount' => '9900', 'currency' => 'TRY', 'paymentPurpose' => 'ORDER', 'buyerWalletNo' => '5001234567', 'basketItems' => self::basket('9900'), 'priceQuoteId' => $quote['quoteId']], 'pq-1');
        $wallet->payments->collect(['code' => '123456789012', 'amount' => '9900', 'currency' => 'TRY', 'basketItems' => self::basket('9900'), 'priceQuoteId' => 'q-1'], 'pq-2');

        $this->assertSame('POST', $http->calls[0]['method']);
        $this->assertStringEndsWith('/api/v1/wallet/baskets/price', (string) $http->calls[0]['url']);
        $this->assertArrayNotHasKey('Idempotency-Key', $http->calls[0]['headers']);
        $this->assertSame('q-1', self::bodyOf($http->calls[1])['priceQuoteId']);
        $this->assertSame('q-1', self::bodyOf($http->calls[2])['priceQuoteId']);

        foreach ([
            static fn () => $wallet->payments->priceBasket(['amount' => '9900', 'currency' => 'TRY', 'basketItems' => self::basket('9900'), 'businessAccountId' => self::BUSINESS]),
            static fn () => $wallet->payments->priceBasket(['amount' => '9900', 'currency' => 'TRY']),
            static fn () => $wallet->payments->priceBasket(['amount' => '9901', 'currency' => 'TRY', 'basketItems' => self::basket('9900')]),
        ] as $refused) {
            try {
                $refused();
                $this->fail('expected a ConfigurationException');
            } catch (ConfigurationException $e) {
                $this->assertSame(3, $http->callCount());
            }
        }
    }

    public function testFundingCardsAreSetUpReadListedAndDeleted(): void
    {
        [$wallet, $http] = $this->make();
        for ($i = 0; $i < 4; $i++) {
            $http->pushJson(200, self::envelope(['setupId' => self::OPERATION]));
        }

        $wallet->endUsers->startFundingCardSetup(self::END_USER, ['buyer' => OrderDetailsFixture::BUYER, 'billingAddress' => OrderDetailsFixture::ADDRESS], 'fc-setup-1');
        $wallet->endUsers->getFundingCardSetup(self::END_USER, self::OPERATION);
        $wallet->endUsers->listFundingCards(self::END_USER);
        $wallet->endUsers->deleteFundingCard(self::END_USER, self::REWARD);

        [$start, $get, $list, $delete] = $http->calls;
        $this->assertStringEndsWith('/end-users/' . self::END_USER . '/funding-cards/setup', (string) $start['url']);
        $this->assertSame('fc-setup-1', $start['headers']['Idempotency-Key']);
        $this->assertStringEndsWith('/funding-cards/setups/' . self::OPERATION, (string) $get['url']);
        $this->assertSame('GET', $list['method']);
        $this->assertStringEndsWith('/funding-cards', (string) $list['url']);
        $this->assertSame('DELETE', $delete['method']);
        $this->assertStringEndsWith('/funding-cards/' . self::REWARD, (string) $delete['url']);

        $this->expectException(ConfigurationException::class);
        $wallet->endUsers->startFundingCardSetup(self::END_USER, ['returnUrl' => 'https://shop.example.com/r'], 'fc-setup-2');
    }

    public function testCouponCodesAreClaimedAndPartnerCodesVerifiedAndRedeemed(): void
    {
        [$wallet, $http] = $this->make();
        for ($i = 0; $i < 4; $i++) {
            $http->pushJson(200, self::envelope(['coupon' => null]));
        }

        $wallet->coupons->claimCode(self::REWARD, ['programId' => self::PROGRAM, 'endUserId' => self::END_USER, 'requestRef' => 'claim-1']);
        $wallet->coupons->verifyPartner(['programId' => self::PROGRAM, 'couponCode' => 'PARTNER2027']);
        $wallet->coupons->redeemPartner(['programId' => self::PROGRAM, 'couponCode' => 'PARTNER2027', 'partnerReference' => 'pos-1'], 'partner-redeem-1');
        $wallet->coupons->listRedemptions(['channel' => 'PARTNER']);

        [$claim, $verify, $redeem, $list] = $http->calls;
        $this->assertStringEndsWith('/campaigns/' . self::REWARD . '/claim-code', (string) $claim['url']);
        $this->assertArrayNotHasKey('Idempotency-Key', $claim['headers']);
        $this->assertStringEndsWith('/coupons/partner/verify', (string) $verify['url']);
        $this->assertArrayNotHasKey('Idempotency-Key', $verify['headers']);
        $this->assertStringEndsWith('/coupons/partner/redeem', (string) $redeem['url']);
        $this->assertSame('partner-redeem-1', $redeem['headers']['Idempotency-Key']);
        $this->assertSame(['programId' => self::PROGRAM, 'couponCode' => 'PARTNER2027', 'partnerReference' => 'pos-1'], self::bodyOf($redeem));
        $this->assertStringContainsString('channel=PARTNER', (string) $list['url']);
    }

    public function testTopupFormMethodsAndTheNewCampaignFieldsAreSentAsGiven(): void
    {
        [$wallet, $http] = $this->make();
        for ($i = 0; $i < 3; $i++) {
            $http->pushJson(200, self::envelope(['id' => self::REWARD]));
        }

        $wallet->topups->startCard(['creditWalletAccountId' => self::ACCOUNT, 'amount' => '25000', 'currency' => 'TRY', 'buyer' => OrderDetailsFixture::BUYER, 'billingAddress' => OrderDetailsFixture::ADDRESS, 'paymentMethods' => [WalletTopupFormMethod::CARD, WalletTopupFormMethod::BANK_TRANSFER]], 'tc-1');
        $wallet->campaigns->create(['programId' => self::PROGRAM, 'name' => 'Till', 'asset' => 'TRY', 'calculatorType' => WalletCampaignCalculatorType::NTH_ITEM_DISCOUNT, 'calculatorParams' => ['nth' => 2, 'bps' => 5000], 'applyMode' => WalletCampaignApplyMode::INSTANT, 'redemptionChannel' => WalletCouponRedemptionChannel::WALLET]);
        $wallet->campaigns->createFromTemplate(['templateKey' => 'BUNDLE', 'programId' => self::PROGRAM, 'name' => 'Bundle', 'asset' => 'TRY', 'rewardQuantity' => '0', 'basketMatch' => ['minQuantity' => '2'], 'rewardBasketMatch' => ['anyOf' => ['sku' => 'B-1']]]);

        $this->assertSame(['CARD', 'BANK_TRANSFER'], self::bodyOf($http->calls[0])['paymentMethods']);
        $this->assertSame('INSTANT', self::bodyOf($http->calls[1])['applyMode']);
        $this->assertSame('nth_item_discount', self::bodyOf($http->calls[1])['calculatorType']);
        $this->assertSame(['anyOf' => ['sku' => 'B-1']], self::bodyOf($http->calls[2])['rewardBasketMatch']);
    }

    public function testInstantDiscountFundingCardAndPartnerValuesFollowTheGateway(): void
    {
        $this->assertSame('WALLET_PRICE_QUOTE_MISMATCH', WalletPriceQuoteErrorCode::MISMATCH);
        $this->assertSame('WALLET_PRICE_QUOTE_EXPIRED', WalletPriceQuoteErrorCode::EXPIRED);
        $this->assertSame('bundle', WalletCampaignCalculatorType::BUNDLE);
        $this->assertSame('fixed_price', WalletCampaignCalculatorType::FIXED_PRICE);
        $this->assertSame('PARTNER', WalletCouponRedemptionChannel::PARTNER);
        $this->assertSame('NOT_CLAIMED', WalletPartnerCouponStatus::NOT_CLAIMED);
        $this->assertSame('PENDING', WalletFundingCardSetupStatus::PENDING);
        $this->assertSame('CARD_STORAGE_DISABLED', WalletFundingCardFailureReason::CARD_STORAGE_DISABLED);
        $this->assertSame('SHOPPING_LOAN', WalletTopupFormMethod::SHOPPING_LOAN);
    }

    public function testTopupMethodsBanksLoanResendAndConsent(): void
    {
        [$wallet, $http] = $this->make();
        for ($i = 0; $i < 5; $i++) {
            $http->pushJson(200, self::envelope(['ok' => true]));
        }
        $consent = ['textId' => 'loan-consent-tr', 'version' => '2026-12-01', 'acceptedAt' => '2026-12-27T10:15:00Z'];

        $wallet->topups->getMethods(self::PROGRAM);
        $wallet->topups->listMethodBanks(['programId' => self::PROGRAM, 'method' => 'OPEN_BANKING']);
        $wallet->topups->resendLoanVerification(self::OPERATION);
        $wallet->topups->startLoan(self::OPERATION, ['offerId' => 'offer-1', 'consent' => $consent], 'loan-start-1');
        $wallet->topups->startCard(['creditWalletAccountId' => self::ACCOUNT, 'amount' => '25000', 'currency' => 'TRY', 'buyer' => OrderDetailsFixture::BUYER, 'billingAddress' => OrderDetailsFixture::ADDRESS, 'fundingCardId' => self::REWARD, 'endUserId' => self::END_USER], 'tc-fc-1');

        $this->assertSame('GET', $http->calls[0]['method']);
        $this->assertStringEndsWith('/api/v1/wallet/programs/' . self::PROGRAM . '/topup-methods', (string) $http->calls[0]['url']);
        $this->assertSame('GET', $http->calls[1]['method']);
        $this->assertStringContainsString('/api/v1/wallet/topups/method/banks?', (string) $http->calls[1]['url']);
        $this->assertStringContainsString('method=OPEN_BANKING', (string) $http->calls[1]['url']);
        $this->assertSame('POST', $http->calls[2]['method']);
        $this->assertStringEndsWith('/topups/' . self::OPERATION . '/loan/verification/resend', (string) $http->calls[2]['url']);
        $this->assertArrayNotHasKey('Idempotency-Key', $http->calls[2]['headers']);
        $this->assertSame(['offerId' => 'offer-1', 'consent' => $consent], self::bodyOf($http->calls[3]));
        $this->assertSame(self::REWARD, self::bodyOf($http->calls[4])['fundingCardId']);
        $this->assertSame(self::END_USER, self::bodyOf($http->calls[4])['endUserId']);

        $this->expectException(ConfigurationException::class);
        $wallet->topups->listMethodBanks(['programId' => self::PROGRAM]);
    }

    public function testLoanTopupErrorCodesFollowTheGateway(): void
    {
        $this->assertSame('WALLET_LOAN_CODE_INVALID', WalletLoanTopupErrorCode::CODE_INVALID);
        $this->assertSame('WALLET_LOAN_APPLICANT_INVALID', WalletLoanTopupErrorCode::APPLICANT_INVALID);
        $this->assertSame('WALLET_LOAN_NOT_ELIGIBLE', WalletLoanTopupErrorCode::NOT_ELIGIBLE);
        $this->assertSame('WALLET_OTP_RESEND_LIMIT', WalletLoanTopupErrorCode::OTP_RESEND_LIMIT);
        $this->assertSame('WALLET_PAYMENT_UNAVAILABLE', WalletLoanTopupErrorCode::PAYMENT_UNAVAILABLE);
    }
}
