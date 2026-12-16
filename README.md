<p align="center">

> Version 1.0.1 changes all money to canonical minor-unit strings. Read [the migration guide](MIGRATION-1.0.md).
  <a href="https://lunixi.com">
    <picture>
      <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/Lunixi-Payment/lunixi-php/main/.github/assets/lunixi-logo-dark.svg">
      <img src="https://raw.githubusercontent.com/Lunixi-Payment/lunixi-php/main/.github/assets/lunixi-logo.svg" alt="Lunixi" height="64">
    </picture>
  </a>
</p>

# Lunixi PHP SDK

Native commerce adapters can share durable checkout, webhook, capture and refund orchestration through the SDK's [Commerce integration guide](COMMERCE.md).

[![CI](https://github.com/Lunixi-Payment/lunixi-php/actions/workflows/ci.yml/badge.svg)](https://github.com/Lunixi-Payment/lunixi-php/actions/workflows/ci.yml) [![Packagist](https://img.shields.io/packagist/v/lunixi/php-sdk?label=packagist)](https://packagist.org/packages/lunixi/php-sdk) [![Downloads](https://img.shields.io/packagist/dt/lunixi/php-sdk)](https://packagist.org/packages/lunixi/php-sdk/stats) [![PHP](https://img.shields.io/packagist/dependency-v/lunixi/php-sdk/php)](https://packagist.org/packages/lunixi/php-sdk) [![License](https://img.shields.io/packagist/l/lunixi/php-sdk)](LICENSE) [![Docs](https://img.shields.io/badge/docs-docs.lunixi.com-FF6B35)](https://docs.lunixi.com/sdks/php)

**[Documentation](https://docs.lunixi.com/sdks/php) · [Changelog](https://github.com/Lunixi-Payment/lunixi-php/blob/main/CHANGELOG.md) · [Issues](https://github.com/Lunixi-Payment/lunixi-php/issues) · [Security](https://github.com/Lunixi-Payment/lunixi-php/blob/main/SECURITY.md)**

Framework-agnostic PHP client for the Lunixi payment gateway. Used standalone
(`composer require "lunixi/php-sdk:^1.0.1"`) or bundled — namespace-scoped via PHP-Scoper —
inside the WordPress/WooCommerce, OpenCart and other Lunixi integrations. For
Laravel use [`lunixi/laravel`](https://github.com/Lunixi-Payment/lunixi-laravel#readme), which builds on this SDK.

All money/auth/webhook logic lives here once; the platform plugins are thin
adapters over this SDK.

- **Requires:** PHP 7.4+, `ext-sodium`, `ext-curl`, `ext-json`
- **License:** MIT

**Version 1.0.1** is published on [Packagist](https://packagist.org/packages/lunixi/php-sdk) and requires the canonical money-string API.
PHP 8.5 error-handler compatibility is preserved.
The validated backend `paymentPageUrl` contract and merchant-site Lunixi form
remain available.


## Native framework integrations

- [CodeIgniter 4](samples/codeigniter/README.md): runnable native sessions, customer ownership, CSRF, SQLite checkout ledger and signed webhook/outbox workflow. [Türkçe](samples/codeigniter/README.tr.md).
- [Yii 2](samples/yii/README.md): native routing/authentication/CSRF and the same shared Commerce kernel on the framework SQL transaction. [Türkçe](samples/yii/README.tr.md).
- [Symfony Bundle](https://github.com/Lunixi-Payment/lunixi-symfony): service injection, private token caching and a transactional Doctrine ledger.
- [Laravel](https://github.com/Lunixi-Payment/lunixi-laravel): existing framework package.

Each framework guide includes explicit installation/schema commands, persistent secrets, TEST credentials, native checks and operator limits. Available form methods are configured in Lunixi; browser callback fields never confirm a payment.

## Status

Payment SDK v1 implemented & verified (**300 unit tests, 2041 assertions**, PHP 8.4):

| Component | Purpose |
|---|---|
| `Configuration` | Immutable, validated config (base URL, key id, Ed25519 key, env, retries). |
| `Auth\CanonicalRequest` | Builds the exact canonical string the gateway signs. |
| `Auth\Ed25519Signer` | Signs requests (libsodium); accepts the dashboard PKCS#8 PEM; derives the public key; can generate keypairs (onboarding). |
| `Auth\TokenManager` + `TokenStore*` | Signed `/auth/token` exchange → cached bearer; durable store injectable (WP transient). |
| `Http\HttpClientInterface` + `CurlHttpClient` + `HttpResponse` | Swappable transport (the WP plugin injects a `wp_remote_request` adapter). |
| `ApiClient` | Authenticated requests: bearer + Ed25519 step-up + Idempotency-Key + money-safe retry (401 re-auth; 5xx/network retried ONLY when idempotent). |
| `Payment\PaymentClient` | `createIntent` / `directMethodPayment` (card and other methods) / BIN-installments / stored cards / `capture` / `refund` / `void` / `get` / `list` against the verified gateway routes. |
| `Payment\PaymentLinkClient` | Payment links (`/api/v1/payments/links`): create, list/iterate, get, update, pause/resume/deactivate, send, QR, attempts, payments, image upload. Every gateway call is signed (the routes accept the API-key signature only); the image PUT to storage carries no credentials. |
| `Payment\*` (DTOs) | `CreateIntentRequest` (current CreatePaymentIntentDto fields) + `DirectMethodPaymentRequest`/`DirectPaymentRequest` (marketplace 2D/3D base)/`CardDetails`/`InstallmentOptionsRequest`/`StoreCardRequest` + `Buyer`/`Address`/`BasketItem` (`itemType` PHYSICAL/VIRTUAL; optional `productCategory`, codes in `ProductCategory`; optional insurance fields for `createIntent`, checked before sending, categories in `InsuranceItemCategory`); result objects `CheckoutIntent`/`PaymentIntent`/`PaymentList`; `PaymentStatus`/`Currency` constants. Payment links: `CreatePaymentLinkRequest`/`PaymentLinkItem`/`PaymentLinkCustomField`, `PaymentLink`/`PaymentLinkList`/`PaymentLinkQrCode`, `PaymentLinkUsage`/`PaymentLinkAmountMode`/`PaymentLinkState`/`PaymentLinkAttemptState`. |
| `Wallet\WalletClient` | Closed-loop wallet (`/api/v1/wallet/*`, 60 routes): `ping()` plus sub-clients `programs`, `endUsers`, `wallets`, `deposits`, `corporate`, `fees`, `transfers`, `withdrawals`, `operations`, `topups`, `payments`, `qr`, `bulkPayouts`. Every call is signed; requests are checked against `WalletRoutes` (unknown/missing field, non-digit amount, missing Idempotency-Key) before anything is sent. Lists return `WalletPage`; the QR image `WalletQrImage`; constants in `WalletAccountType`, `WalletKycLevel`, `WalletOtpChannel`, `WalletQrType`, `WalletQrImageFormat`, `WalletBulkTargetType`, `WalletEndUserStatus`, `WalletCorporateAccountStatus`. |
| `BankConnect\BankConnectClient` | Bank accounts (`/api/v1/bank-connect`, product BANK_CONNECT): `listBanks`, `listConnections`/`getConnection`, `listAccounts`/`getAccount`, `listBalances`, `listTransactions`/`getTransaction` (each list with an `iterate…`), `requestSync`. Every call is signed; filters are checked before sending (unknown filter, value outside its set, amount or 92-day window rule). Results: `BankConnectPage`, `BankConnectBank`, `BankConnectConnection`, `BankConnectAccount` (+ `BankConnectFreshness`), `BankConnectBalance`, `BankConnectTransaction`, `BankConnectSyncRequest`; constants `BankConnectionStatus`, `BankAccountStatus`, `BankTransactionDirection`, `BankTransactionType`, `BankAvailability`, `BankCapability`, `BankSyncStatus`, `BankProviderKind`, `BankOnboardingMode`, `BankCapabilityStatus`, `BankCapabilityStatusReason`; a bank's `providers()` (`BankConnectProvider`) and a connection's `capabilityStatus()` (`BankConnectionCapabilityStatus`); webhooks `BankConnectEvents` + `BankAccountTransactionReceived`, `BankConnectionEvents` + `BankConnectionProviderChanged` (+ `BankConnectionAccountLink`). Money movement (scope `bank-connect:transfer`, key with an IP allowlist): `->transfers()` (`BankTransferClient`: `listPurposes`, `create`, `list`/`iterate`, `get`) and `->fx()` (`BankFxClient`: `listRates`, `createQuote`, `createOrder`, `listOrders`/`iterateOrders`, `getOrder`); `Idempotency-Key` generated when not passed; routes `BankTransferRoutes`; webhook `BankTransferEvents` + `BankTransferEvent`. |
| `Sanction\SanctionClient` | Sanctions screening (`/api/v1/sanction/*`, product SANCTION_SERVICE, `sanction:view_results`; bearer only): `screenName` → `ScreenResult`, `screenWallet` → `WalletScreenResult`, `screenWebsite` → `WebsiteScreenResult`, `screenPublicProcurementBan` → `ProcurementBanScreenResult`, `screenAccount` / `screenTransaction` / `screenAdverseMedia` → `ScreenOutcome`; history, monitoring and entity-intelligence reads (`SanctionPage` lists with `iterate…`); bulk screening jobs (`createBatch`, `appendBatchRows` / `uploadBatchFile`, `submitBatch`, results, signed report URLs, erasure; writes take `$actorId` → `X-Actor-Id`). `isClear()` only with no match and `coverageStatus` COMPLETE; a screening that cannot run (503) throws. Requests are checked against `SanctionRoutes` (the Node SDK's `SANCTION_ROUTES`); constants `RiskDomain`, `ScreenMode`, `WalletScreenMode`, `SubjectType`, `CoverageStatus`, `HitType`. |
| `Payment\PromissoryNote*` + `Reference\ReferenceClient` | Senetle Ödeme (`PROMISSORY_NOTE`): plan rules `PromissoryNotePlan`, results `PromissoryNotes`/`PromissoryNote`/`PromissoryNoteDocument` (PDF), constants `PromissoryNoteStatus`/`PromissoryNoteCancelResult`/`PromissoryNoteEvents`, webhook `PromissoryNoteEvent`; Türkiye address codes for ADDRESS fields (`listProvinces`/`listDistricts`/`listNeighborhoods`). |
| `Insurance\InsuranceClient` | Insurance (`/api/v1/insurance`, product INSURANCE_SERVICE): `listProducts`/`searchProducts`, `listReferenceValues`, `createQuote`/`getQuote`, `createOrder`/`listOrders`/`getOrder`, `bindPayment`, `confirmPayment`, `issuePolicy`, `cancelOrder`, `refundPremium`, `getPolicyDocument`/`getPolicyReceipt`/`getPolicyCertificate` (PDF), `createLead`/`listLeads`/`getLead`, `getReconciliationSummary`/`listReconciliationOrders`/`exportReconciliation` (CSV); each list with an `iterate…`. Every call is signed; fields, filters and the `Idempotency-Key` are checked before sending. Helpers `consentFromQuote()` and `premiumBasketItem()`. Results: `InsuranceProduct`, `InsuranceQuoteSet`/`InsuranceQuoteOption` (`InsuranceUnderwriter`, `InsuranceExcludedQuoteOption`), `InsuranceOrder`, `InsuranceLead`, `InsurancePage`, `InsuranceReconciliation*`, `InsurancePolicyDocument`; value sets `Insurance*Status` (`InsuranceLeadStatus` included), `InsurancePremiumCollectedBy`, `InsurancePaymentMode`, `InsuranceReferenceKind`; webhook `InsuranceEvents` + `InsuranceWebhookData` (order events) and `InsuranceLeadWebhookData` (lead events). |
| `Webhook\WebhookVerifier` + `WebhookEvent` | Verifies inbound webhooks fail-closed: v2 = HMAC-SHA256 over the exact raw body (`v2=` header items; during a secret rotation any one matching item is enough). |
| `Exception\*` | Typed error hierarchy. |
| `LunixiClient` | Facade: `->payments()`, `->paymentLinks()`, `->wallet()`, `->bankConnect()`, `->sanction()`, `->reference()`, `->insurance()`, `->webhooks()`, `->api()`, `->tokens()`, `->signer()`. |

Native platform modules bundle this SDK through PHP-Scoper and use the shared checkout form on the merchant website. Enabled methods, installments and multi-card availability are managed by Lunixi; see [Commerce rendering](COMMERCE.md#checkout-rendering).

## Merchant-site checkout and optional redirect

Every merchant integration offers the existing Lunixi form on the merchant’s own page; embedded checkout is the default. Mount the official browser SDK using the create-intent `token` (or Commerce `browserConfig()`); enabled methods, multi-card, installments and insurance remain managed in the Lunixi form and panel.

PHP SDK **1.0.1** also exposes `$intent->paymentPageUrl()` and `$session->hostedUrl()` for optional redirects. They use the exact validated backend `paymentPageUrl`, not a URL built from the embedded token. The URL may carry a different origin-bound token and is encrypted in durable Commerce attempts. A missing legacy URL never authorizes a fresh intent or key. See [the complete rendering contract](COMMERCE.md#checkout-rendering).

## Quick examples

Runnable, production-oriented examples live in [`samples/`](samples/). Start
with `samples/.env.example`, then run a category sample such as:

```bash
php samples/02-payments/create-checkout-intent.php
php samples/04-reporting/installment-quote.php
```

### Sign & verify (auth)

```php
use Lunixi\Sdk\Auth\CanonicalRequest;
use Lunixi\Sdk\Auth\Ed25519Signer;

$signer = new Ed25519Signer($merchantPrivateKeyPem); // from the Lunixi dashboard
$date   = gmdate('Y-m-d\TH:i:s\Z');
$nonce  = bin2hex(random_bytes(16));

$canonical = CanonicalRequest::build('POST', '/auth/token', $date, $nonce);
$headers = [
    'X-Key-Id'    => $kid,
    'X-Date'      => $date,
    'X-Nonce'     => $nonce,
    'X-Signature' => $signer->sign($canonical),
];
```

### Verify an inbound webhook (fail-closed)

```php
use Lunixi\Sdk\Webhook\WebhookVerifier;
use Lunixi\Sdk\Exception\WebhookVerificationException;

try {
    $event = (new WebhookVerifier())->verify($rawBody, $requestHeaders, $endpointSecret);
} catch (WebhookVerificationException $e) {
    http_response_code(400);
    return; // never act on an unverified payload
}

// dedupe by $event->id() (delivery is at-least-once), then handle:
if ($event->matches('payment.*')) {
    // update order from $event->payload()  (webhook is the source of truth)
}
```

### Order details (required)

Payment providers do not start a payment without the buyer, so every payment
endpoint requires the order details: intents (`createIntent`,
`createMarketplaceIntent`, marketplace `createCheckoutIntent`),
`directMethodPayment` (card included), split payments, marketplace card charges
and card storage (`storeCard`: buyer and billing address only).

- `Buyer`: `name`, `surname`, `identityNumber` (Turkish ID or passport number),
  `email` (ASCII), `gsmNumber`, `city`, `country`, `zipCode`, `ip` (the buyer's
  browser IPv4/IPv6 address, not your server's). `createIntent()`,
  `createMarketplaceIntent()` and `CheckoutService::start()` may leave out
  `ip`: the buyer pays on the Lunixi form, which takes the IP from the buyer's
  browser (`OrderDetails::CHECKOUT_INTENT_BUYER_OPTIONAL_FIELDS`).
- `withBillingAddress(Address)`: `contactName`, `address`, `city`, `country`, `zipCode`.
- `withBasketItems([...])`: at least one `BasketItem`; the `price` values add up to the amount.
- `withShippingAddress(Address)`: required when an item is `BasketItem::TYPE_PHYSICAL`.
- A wallet card top-up takes `buyer` and `billingAddress` too.

The client throws `ConfigurationException` naming the missing paths before
sending (`OrderDetails::missing($body)` returns the same list). The gateway
answers a missing field with 400 `OrderFieldErrorCode::FIELD_REQUIRED`
(`payment.order.field_required`) and an invalid one with `FIELD_INVALID`; the
response `details` carry `field`, `reason` (`OrderFieldReason`) and `fields`.
`Commerce\OrderSnapshot` carries the same details (`withBuyer()`,
`withBillingAddress()`, `withShippingAddress()`, `withBasketItems()`) and
`CheckoutService::start()` sends them with the intent; they are not part of the
snapshot fingerprint.

```php
use Lunixi\Sdk\Payment\{Address, BasketItem, Buyer};

$buyer = new Buyer([
    'name' => 'Ada', 'surname' => 'Yilmaz', 'identityNumber' => '11111111111', 'email' => 'ada@example.com',
    'gsmNumber' => '+905350000000', 'city' => 'Istanbul', 'country' => 'Turkey', 'zipCode' => '34000', 'ip' => $buyerIp,
]);
$billingAddress = new Address([
    'contactName' => 'Ada Yilmaz', 'address' => 'Example Street 1', 'city' => 'Istanbul', 'country' => 'Turkey', 'zipCode' => '34000',
]);
$basketItems = [new BasketItem([
    'id' => 'SKU-1', 'name' => 'Gift card', 'category1' => 'Digital', 'itemType' => BasketItem::TYPE_VIRTUAL, 'price' => '1000',
])];
```

The examples below reuse `$buyer` and `$billingAddress`; `$basketItems` stands
for each order's items, whose `price` values add up to that request's amount.

### Server-side payments

```php
use Lunixi\Sdk\LunixiClient;
use Lunixi\Sdk\Payment\CreateIntentRequest;

$lunixi = LunixiClient::create([ /* baseUrl, keyId, privateKey, environment */ ]);

// 1) Create an intent on the server, hand the token to the browser SDK.
$intent = $lunixi->payments()->createIntent(
    (new CreateIntentRequest('1000', 'TRY', 'WC-1042'))->withCallbackUrl('https://shop.example/lunixi/return')
        ->withBuyer($buyer)
        ->withBillingAddress($billingAddress)
        ->withBasketItems($basketItems)
);
$token = $intent->token(); // → embedded JS SDK renders/submits the form

// 2) Admin actions (step-up + Idempotency-Key handled for you).
$lunixi->payments()->capture('pi_123', '500', $stableKey);   // partial capture
$lunixi->payments()->refund('pi_123', '300', 'return', $stableKey);
$lunixi->payments()->captureRemaining('pi_123', $stableKey);
$lunixi->payments()->refundRemaining('pi_123', 'return', $stableKey);
$payment = $lunixi->payments()->get('pi_123');             // reconciliation
if ($payment->isCaptured()) { /* … */ }
```

### Amounts

`amount` is the only amount field of a payment request: `CreateIntentRequest`
(also for the marketplace intent), `DirectPaymentRequest` (the marketplace 2D/3D
charge) and `DirectMethodPaymentRequest` (`direct/payment`, card included) all
take it as their first argument.

- It is the basket total in minor units: a canonical integer string, at least 1 (`"1000"` = 10.00
  TRY). A smaller value throws `ConfigurationException`.
- With basket items, the items' `price` values must add up to `amount`.
- `amount` does not include an installment fee. For an installment charge send
  the installment count and the quote token from `installmentOptions()`
  (`withInstallment($count, $quoteToken)` on the direct and marketplace requests; on the hosted
  form the buyer picks the installment). The system adds the fee to the charged
  amount.
- `price` and `paidPrice` are no longer request fields. A raw array that carries
  either (`createMarketplaceIntent()`, `chargeMarketplaceCard()`)
  throws `ConfigurationException` before sending; the gateway answers it with 400
  `payment.amount.field_removed`.
- Marketplace: the `MarketplaceSeller` amounts must add up to `amount`.
- In responses and webhooks `amount` is the charged amount, installment fee
  included.

### Product category

`productCategory` (optional, `ProductCategory`) is the Lunixi product category
of a basket item. It is used by payment methods with legal installment limits
(e.g. shopping loan) and other platform features. Every endpoint that takes
basket items accepts it, and so does a payment link item
(`PaymentLinkItem::withProductCategory()`). An unknown value is answered with
400; without it nothing changes. The list only grows by appending, so the SDK
sends the value as given.

```php
use Lunixi\Sdk\Payment\BasketItem;
use Lunixi\Sdk\Payment\ProductCategory;

new BasketItem([
    'id' => 'item-1', 'price' => '1500000', 'name' => 'Smartphone', 'category1' => 'phone',
    'itemType' => BasketItem::TYPE_PHYSICAL, 'productCategory' => ProductCategory::MOBILE_PHONE,
]);
```

Codes (`ProductCategory::ALL`): `MOBILE_PHONE`, `TABLET`, `COMPUTER`, `TV_AUDIO`,
`WHITE_GOODS`, `SMALL_APPLIANCE`, `CAMERA`, `GAME_CONSOLE`, `WEARABLE`,
`ELECTRONICS_ACCESSORY`, `ELECTRONICS_OTHER`, `GOLD`, `JEWELRY`, `WATCH`,
`APPAREL`, `SHOES_BAGS`, `COSMETICS`, `FURNITURE`, `HOME_LIVING`, `GROCERY`,
`BOOKS_MEDIA`, `TOYS`, `SPORTS_OUTDOOR`, `PET_SUPPLIES`, `AUTO_PARTS`,
`MUSICAL_INSTRUMENT`, `MICROMOBILITY`, `VEHICLE`, `TRANSPORT_TICKET`,
`EVENT_TICKET`, `ACCOMMODATION`, `TRAVEL_PACKAGE`, `HEALTH_SERVICE`, `EDUCATION`,
`SHIPPING_SERVICE`, `DIGITAL_GOODS`, `GIFT_CARD`, `SUBSCRIPTION`, `SERVICE_OTHER`,
`OTHER`.

### Pre-authorization (preauth)

`withPreauth(true)` holds the amount on the card instead of capturing it. The
payment becomes `AUTHORIZED`; take it with `capture()` or release it with
`void()`. It is available on `CreateIntentRequest` (hosted checkout and the
marketplace intent), on `DirectMethodPaymentRequest` (`direct/payment`, card
included) and on `DirectPaymentRequest` (`chargeMarketplaceCard2d`/`3d`).
Without it, or with `withPreauth(false)`, the amount is captured immediately.

```php
$intent = $lunixi->payments()->createIntent(
    (new CreateIntentRequest('1000', 'TRY', 'WC-1042'))->withPreauth(true)
        ->withBuyer($buyer)
        ->withBillingAddress($billingAddress)
        ->withBasketItems($basketItems)
);
// later, once the payment is AUTHORIZED:
$lunixi->payments()->captureRemaining($intent->paymentId(), $stableKey);
```

### Installment limits (enabledInstallments)

The buyer picks the installment on the hosted form. `withEnabledInstallments()`
limits the counts the form may offer for one payment (the same field as
iyzico's checkout form). The form shows only the counts that your panel
installment settings, the card and the platform maximum also allow, so the list
can narrow the choice but never widen it. Without it there is no restriction.

```php
// At most 3 installments for this order.
$intent = $lunixi->payments()->createIntent(
    (new CreateIntentRequest('1000', 'TRY', 'WC-1042'))->withEnabledInstallments(1, 2, 3)
        ->withBuyer($buyer)
        ->withBillingAddress($billingAddress)
        ->withBasketItems($basketItems)
);

// Single payment only (for example gold or gift cards).
(new CreateIntentRequest('1000', 'TRY', 'WC-1043'))->withEnabledInstallments(1); // + buyer, billing address, basket
```

The counts are integers from 1 to 36 and must include 1; a duplicate or an
empty list throws `ConfigurationException` before sending (a duplicate is not
removed for you). The list is sent in ascending order.

The installment table takes the same list, for example for a product page tab
(`format` `html` or `mobile` included). With an `intentId`, the intent's list
applies first and this one can only narrow it:

```php
use Lunixi\Sdk\Payment\InstallmentOptionsRequest;

$table = $lunixi->payments()->installmentOptions(
    (new InstallmentOptionsRequest('1000', 'TRY'))->withEnabledInstallments(1, 2, 3)
);
```

### Payment methods (Faturana Yansıt, wallets, open banking, shopping loan, promissory notes, card)

`directMethodPayment()` starts a payment with any payment method from your
server (`POST /api/v1/payments/direct/payment`), card included. `createIntent()`
works unchanged.

```php
use Lunixi\Sdk\Payment\DirectMethodPaymentRequest;
use Lunixi\Sdk\Payment\PaymentActionConfirmRequest;
use Lunixi\Sdk\Payment\PaymentActionType;
use Lunixi\Sdk\Payment\PaymentMethod;

// 1) Which methods are open, which providers, which fields?
$method = $lunixi->payments()->listPaymentMethods()->find(PaymentMethod::MOBILE_BILLING);
$provider = $method->providers()[0];   // the one your buyer picked; inputFields(): gsmNumber

// 2) Start the payment (Idempotency-Key required).
$request = (new DirectMethodPaymentRequest('5000', 'TRY', 'WC-1042'))
    ->withMethodFields(PaymentMethod::MOBILE_BILLING, $provider->providerCode(), ['gsmNumber' => '+905321234567'])
    ->withCallbackUrl('https://shop.example/lunixi/return')
    ->withBuyer($buyer)
    ->withBillingAddress($billingAddress)
    ->withBasketItems($basketItems);
$result = $lunixi->payments()->directMethodPayment($request, $stableKey);

// 3) The buyer must act (HTTP 202): confirm the code, or resend it.
$action = $result->action();
if ($action !== null && $action->type() === PaymentActionType::OTP) {
    $done = $lunixi->payments()->confirmPaymentAction(
        $result->paymentId(),
        $action->id(),
        PaymentActionConfirmRequest::otp($codeFromBuyer)
    );
}
```

- `listPaymentMethods(PaymentMethod::MOBILE_BILLING)` lists that method only
  (`?paymentMethod=`; empty when it is not open, 400 `payment.method.unknown`
  for an unknown code). `listPaymentMethods()` lists every open method.
- Methods and providers come in the order set in your form settings (the
  platform's default order when you set none); show them in this order. A
  provider turned off only in the checkout form stays in the list and can be
  used through the API.
- `withMethodFields($method, $providerCode, $fields)`: the fields are the
  provider's `inputFields()`; `$providerCode` is required when
  `requiresProviderCode()` (more than one provider). Card: `withCard($card)`,
  `withForce3D(true)` for 3D Secure (the result carries a `REDIRECT` action,
  `redirectUrl()`), `withInstallment($count, $quoteToken)`.
- `resendPaymentAction($paymentId, $actionId)` sends a new code; confirm with
  the new `action()->id()`.
- A declined payment is HTTP 400 and throws `ApiException`;
  `new MethodPaymentResult($e->getResponseBody() ?? [])` reads its fields. A wrong
  code is HTTP 422 and the action stays open (`details.attemptsRemaining`).
- `withPreauth(true)` holds the amount; a method that does not support it is
  refused with 422 `payment.preauth.unsupported_for_method`.
- The final result also arrives by webhook with `paymentMethod` and
  `providerCode`; `get()` returns them as `paymentMethod()` and `action()`.
- A merchant server confirms with its signature. The SDK never sends the
  checkout token fields (`token`, `checkoutSessionProof`).

#### Who picks the provider

In the Checkout Form the buyer always picks the provider of a non-card method
(with one provider no picker is shown and that provider is used).
`providerSelectionMode()` (`ProviderSelectionMode`) is the API behaviour, when
your own page or server sends the payment:

- `BUYER`: with more than one provider `requiresProviderCode()` is true and a
  request without `providerCode` is refused with 400 `payment.provider.required`.
  Show the providers (`displayName()`, `logoUrl()`) and send the chosen one.
- `PLATFORM` (Faturana Yansıt): `providerCode` may be null. The platform then
  picks one of the connected providers before any money moves and keeps it for
  the payment. When you let your buyer pick (as the Checkout Form does with more
  than one provider), send the chosen `providerCode`. When none of the connected
  providers can take a payment without `providerCode` the answer is 422
  `payment.provider.none_eligible` (`ApiException`, `getErrorCode()`): nothing
  was charged and `details.candidates[]` gives each provider's `outcome`
  (`INELIGIBLE`, or `UNAVAILABLE` / `NOT_CHECKED`, which may succeed on a later
  try).

`requiresProviderCode()` (`providerSelection` REQUIRED) remains the rule for
when `providerCode` must be sent.

```php
use Lunixi\Sdk\Payment\ProviderSelectionMode;

$method = $lunixi->payments()->listPaymentMethods(PaymentMethod::WALLET)->find(PaymentMethod::WALLET);

$providerCode = null;
if (count($method->providers()) > 1) {
    $providerCode = $codeTheBuyerPicked;            // your page lists displayName() + logoUrl(), in this order
} elseif ($method->requiresProviderCode()) {
    $providerCode = $method->providers()[0]->providerCode();
}
// PLATFORM without a pick: $providerCode stays null; the platform picks the provider.

$request = (new DirectMethodPaymentRequest('5000', 'TRY', 'WC-1043'))
    ->withMethodFields(PaymentMethod::WALLET, $providerCode, $fields)
    ->withBuyer($buyer)
    ->withBillingAddress($billingAddress)
    ->withBasketItems($basketItems);
```

#### Pinning a payment to a provider or connection (`routing`)

Every payment body (`DirectMethodPaymentRequest`, `CreateIntentRequest`,
`DirectPaymentRequest` for marketplace charges, `SplitPaymentRequest` legs,
`CreatePaymentLinkRequest`, `CreateSubscriptionRequest`,
`InstallmentOptionsRequest`) takes `withRouting(RoutingPin $pin)`:

- `RoutingPin::credential($credentialId, $mode)`: one of your connections, for
  example two accounts of the same provider with different settlement terms.
  List them once at setup time with `$lunixi->payments()->connections()->list()`
  (or copy the id from the panel) and keep the ids in your configuration; they
  do not change. `RoutingPin::provider($providerCode, $mode)` pins a provider.
- `RoutingPinMode::PREFER` (default) tries the target first and falls back to
  normal routing; `STRICT` uses only the target and answers 422
  `payment.routing.pin_not_eligible` (`details.reason`) before any bank call.
- Non-card methods: the block's `providerCode` stays strict; a pin's
  `providerCode` must equal it. `BANK_TRANSFER` takes no pin.
- A pinned payment's result carries `routing()` (`RoutingPinResult`:
  `requested()`, `outcome()`, `reason()`); without a pin it is null.
- `PaymentConnectionEvents::STATUS_CHANGED` (`payment.connection.status_changed`,
  `PaymentConnectionStatusChanged::fromEvent()`: `credentialId()`,
  `merchantId()`, `providerCode()`, `displayName()`, `environment()`,
  `status()`, `previousStatus()`) tells you when the status of a connection
  changes (maintenance, deactivated, reactivated or `DELETED`).
- A payment link takes the pin as `checkout.routing` (`withRouting()` sets it;
  an update changes it with the whole `checkout` array).
- A subscription stores the pin for its charges; change or remove it with
  `$lunixi->subscriptions()->updateRouting($id, $pin|null, $reason)`.
  `Subscription::routing()` (`SubscriptionRouting`: `requested()`,
  `isBlocked()`, `blockCode()`, `blockReason()`, `blockedAt()`) shows whether
  charges are stopped by the pin (`SubscriptionEvents::ROUTING_PIN_BLOCKED`,
  `SubscriptionRoutingPinBlocked::fromEvent()`).

```php
use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Payment\RoutingPin;
use Lunixi\Sdk\Payment\RoutingPinErrorCode;
use Lunixi\Sdk\Payment\RoutingPinMode;

$connections = $lunixi->payments()->connections()->list(PaymentMethod::CARD)->connections();
// e.g. keep $connections[$i]->credentialId() as $config['nextDayConnectionId']

$request = (new DirectMethodPaymentRequest('10000', 'TRY', 'WC-1044'))
    ->withCard($card)
    ->withRouting(RoutingPin::credential($config['nextDayConnectionId'], RoutingPinMode::STRICT))
    ->withBuyer($buyer)
    ->withBillingAddress($billingAddress)
    ->withBasketItems($basketItems);

try {
    $result = $lunixi->payments()->directMethodPayment($request, $idempotencyKey);
    $routing = $result->routing();                  // null on a payment without a pin
    $outcome = $routing !== null ? $routing->outcome() : null; // APPLIED
} catch (ApiException $e) {
    if ($e->getErrorCode() === RoutingPinErrorCode::PIN_NOT_ELIGIBLE) {
        // nothing was charged; details.reason, e.g. MAINTENANCE
    }
}
```

An installment quote is bound to the pin: ask `installmentOptions()` with the
same `withRouting()` you charge with (`installment.quote.pin_mismatch`
otherwise).

#### Open banking and shopping loan

`OPEN_BANKING` (pay from the buyer's bank account) and `SHOPPING_LOAN` (a loan
from the buyer's bank) take one field: `bankCode`, the 4-digit bank code the
buyer chose. Offer the banks of `$method->banks()` (`PaymentMethodBank`:
`bankCode()`, `bankName()`, `providerCode()`, sorted by name): only banks open
in the merchant's agreement permissions (panel → provider connection →
Agreement Permissions) are listed. `providerCode` may be null: the platform
then picks a connected provider that offers the bank, even when several are
connected. A code the provider does not support is refused with 400
`payment.method.block_invalid`; a bank not open in any connection with 422
`payment.method.bank_not_enabled` (`CheckoutFormErrorCode::BANK_NOT_ENABLED`,
`details.bankCode`). The bank order and visibility in the form settings affect
only the hosted Checkout Form, not this API.

```php
$method = $lunixi->payments()->listPaymentMethods(PaymentMethod::OPEN_BANKING)->find(PaymentMethod::OPEN_BANKING);
$banks = [];
foreach ($method->banks() as $bank) {
    $banks[$bank->bankCode()] = $bank->bankName();   // "0062" => "T. GARANTİ BANKASI A.Ş."
}

$request = (new DirectMethodPaymentRequest('5000', 'TRY', 'WC-1044'))
    ->withMethodFields(PaymentMethod::OPEN_BANKING, null, ['bankCode' => $bankTheBuyerPicked])
    ->withCallbackUrl('https://shop.example/lunixi/return')
    ->withBuyer($buyer)
    ->withBillingAddress($billingAddress)
    ->withBasketItems($basketItems);
$result = $lunixi->payments()->directMethodPayment($request, $stableKey);

$action = $result->action();
if ($action !== null && $action->type() === PaymentActionType::REDIRECT) {
    header('Location: ' . $action->redirectUrl());   // the buyer approves at the bank and returns to callbackUrl
}
```

A shopping loan is built the same way with `PaymentMethod::SHOPPING_LOAN` and
also needs the basket: `withBasketItems()` with 1 to 100 items
(`PaymentMethod::SHOPPING_LOAN_MAX_BASKET_ITEMS`), checked before sending. The
bank sets the loan term from the items' `productCategory`
(`ProductCategory::MOBILE_PHONE`, `COMPUTER` …), so send it on every item; a
basket with a `GOLD` item is refused.

- The result is HTTP 202 with a `REDIRECT` action. Send the buyer to
  `redirectUrl()`; the buyer returns to `callbackUrl`. Decide the order only
  from the webhook (`payment.captured` / `payment.failed`).
- A shopping loan may wait for the bank's approval. You then receive
  `payment.provider_pending`: the payment is not paid yet. Do not deliver the
  order; the result follows as `payment.captured` or `payment.failed`.
- Refunds: a shopping loan can be refunded in full (`refundRemaining()`) or in
  part (`refund()`). An open-banking payment has no refund or void.
- Neither method can be a split payment leg (`SplitPaymentRequest::LEG_BLOCK_FIELDS`).

Redirect wallets (`PaymentMethod::WALLET` with `providerCode`
`COMPAY_PAYCELL_WALLET`, `COMPAY_FASTPAY` or `COMPAY_PASSO_WALLET`) take no
fields: `withMethodFields(PaymentMethod::WALLET, 'COMPAY_FASTPAY')`. They answer
with a `REDIRECT` action the same way and have no refund or void. A meal card
(`MEAL_CARD`) is sent in the `mealCard` block:
`withMethodFields(PaymentMethod::MEAL_CARD, 'METROPOL')`.

### Split payments

`createSplitPayment()` funds one payment with several legs
(`POST /api/v1/payments/split`): stored cards of the same owner and, when split
payments with other methods are enabled in your form settings, non-card methods
with the same block as `direct/payment`. The platform sets the order of the
legs and returns it as `steps()`. Leg amounts are minor units and add up to
`totalAmount`; 1 to 5 legs. The builder checks the rules before sending
(`ConfigurationException`): one leg per card and per provider, card fields only
on card legs, `callbackUrl` with a 3D Secure leg, an installment quote from 2
installments, `noteCount` (no schedule) on a promissory-note leg.

Docs: [Split Payments](https://docs.lunixi.com/payments/split-payments),
[Multiple Cards](https://docs.lunixi.com/payments/split-payments/multi-card),
[Multiple Payment Methods](https://docs.lunixi.com/payments/split-payments/multi-method).

#### Multiple cards

Card legs only. Each card leg has its own 3D Secure (`$force3D`, then
`withCallbackUrl()` is required) and its own installments. An installment
quote is taken with that leg's amount, without an intent.

```php
use Lunixi\Sdk\Payment\InstallmentOptionsRequest;
use Lunixi\Sdk\Payment\SplitPaymentRequest;

// Card B in 3 installments: quote with the leg's amount and the stored card's BIN.
$quote = $lunixi->payments()->installmentOptions(
    (new InstallmentOptionsRequest('40000', 'TRY'))->withBinOrPan($cardBBin)->withInstallment(3)
);

$request = (new SplitPaymentRequest('100000', 'TRY', $cardUserKey))
    ->withOrderId('WC-1050')
    ->withCallbackUrl('https://shop.example/lunixi/return')
    ->withBuyer($buyer)
    ->withBillingAddress($billingAddress)
    ->withBasketItems($basketItems)
    ->addCardLeg($cardAToken, '60000', true)                                         // 3D Secure
    ->addCardLeg($cardBToken, '40000', false, 3, $quote['data']['quoteToken']);      // 3 installments

$key = 'split:WC-1050';                       // the identity of this split payment; reuse it on every call
$split = $lunixi->payments()->createSplitPayment($request, $key);
// Card A waits for 3D Secure: $split->pendingStep()->step() === 'THREE_DS' (see "Completing the pending step").
```

`$cardAToken` / `$cardBToken` are stored card tokens of `$cardUserKey`. The
cards are processed in the order you add them.

#### Multiple payment methods

Several cards together with non-card methods. Use providers with
`splitEligible()` from `listPaymentMethods()`; `splitBehavior()`
(`SplitBehavior`) tells how a provider is charged. The platform holds the cards
first (each with its own 3D Secure and installments), then charges reversible
methods (wallet), and the non-reversible method (Faturana Yansıt, promissory
note; at most one) last. More than one card needs the "Pay with Multiple
Cards" switch in your form settings; four legs need "Maximum parts" of at
least 4.

```php
use Lunixi\Sdk\Payment\PaymentMethod;
use Lunixi\Sdk\Payment\SplitPaymentRequest;

$methods = $lunixi->payments()->listPaymentMethods();
$splitProvider = static function (string $code) use ($methods): ?string {
    $method = $methods->find($code);
    foreach ($method !== null ? $method->providers() : [] as $provider) {
        if ($provider->splitEligible()) {
            return $provider->providerCode();
        }
    }
    return null;
};

// 2 cards + wallet + Faturana Yansıt = 100000
$request = (new SplitPaymentRequest('100000', 'TRY', $cardUserKey))
    ->withOrderId('WC-1051')
    ->withCallbackUrl('https://shop.example/lunixi/return')
    ->withBuyer($buyer)
    ->withBillingAddress($billingAddress)
    ->withBasketItems($basketItems)
    ->addCardLeg($cardAToken, '30000', true)
    ->addCardLeg($cardBToken, '25000', false, 3, $cardBQuoteToken)
    ->addMethodLeg(PaymentMethod::WALLET, (string) $splitProvider(PaymentMethod::WALLET), '20000', ['gsmNumber' => $buyerGsm])
    ->addMethodLeg(PaymentMethod::MOBILE_BILLING, (string) $splitProvider(PaymentMethod::MOBILE_BILLING), '25000', ['gsmNumber' => $buyerGsm]);

$key = 'split:WC-1051';
$split = $lunixi->payments()->createSplitPayment($request, $key);
```

`$buyerGsm` is the number your buyer entered for the wallet and Faturana Yansıt
(the provider's `inputFields()`). The method fields are not stored: send the
same request with the same key on every call.

#### Reading the steps

`steps()` is the order the platform set, one `SplitPaymentStep` per leg;
`pendingStep()` is what the payment waits for, `null` when nothing waits on
you. `expiresAt()` is the end of the payment window (`null` for cards only or
once the non-reversible leg has started).

```php
foreach ($split->steps() as $step) {
    $leg = $step->isCard() ? 'card' : sprintf('%s (%s)', $step->paymentMethod(), $step->providerCode());
    printf(
        "%d. %s %s %d %s%s\n",
        $step->sequence(),
        $leg,
        $step->splitBehavior(),
        (int) $step->amount(),
        $step->status(),
        $step->isCurrent() ? ' <- waiting' : ''
    );
}
```

#### Completing the pending step

`pendingStep()->step()` (`SplitPaymentPendingStep`) tells you what to do. After
each step call `createSplitPayment()` again with the same request and the same
key: no new payment is created (`isDuplicate()`) and the answer carries the
current steps.

- `THREE_DS`: send the buyer to `redirectPath()` on `https://api-gateway.lunixi.com`;
  the buyer returns to your `callbackUrl`.
- `ACTION`: the buyer's code for a non-card leg. Confirm it with
  `confirmPaymentAction($pending->paymentId(), $pending->actionId(), PaymentActionConfirmRequest::otp($code))`;
  `resendPaymentAction()` sends a new code.
- `START_METHOD`: the next non-card leg is waiting to start; call again.
- `RESULT_PENDING`, `CREDIT_APPROVAL`: wait. Read it later with
  `getSplitPayment($splitPaymentId)`; the result also arrives by webhook.

```php
use Lunixi\Sdk\Payment\PaymentActionConfirmRequest;
use Lunixi\Sdk\Payment\SplitPaymentPendingStep;
use Lunixi\Sdk\Payment\SplitPaymentRequest;
use Lunixi\Sdk\Payment\SplitPaymentResult;

/** @return array{split: SplitPaymentResult, redirectTo?: string, askBuyerForCode?: bool} */
function nextSplitStep($payments, SplitPaymentRequest $request, string $key, ?string $codeFromBuyer = null): array
{
    $split = $payments->createSplitPayment($request, $key);
    $pending = $split->pendingStep();
    if ($pending === null) {
        return ['split' => $split];
    }
    switch ($pending->step()) {
        case SplitPaymentPendingStep::THREE_DS:
            return ['split' => $split, 'redirectTo' => 'https://api-gateway.lunixi.com' . $pending->redirectPath()];
        case SplitPaymentPendingStep::ACTION:
            if ($codeFromBuyer === null) {
                return ['split' => $split, 'askBuyerForCode' => true];
            }
            $confirm = PaymentActionConfirmRequest::otp($codeFromBuyer);
            if ($pending->action() !== null && $pending->action()->consentRequired()) {
                $confirm = $confirm->withConsentAccepted(true);
            }
            $payments->confirmPaymentAction((string) $pending->paymentId(), (string) $pending->actionId(), $confirm);
            return nextSplitStep($payments, $request, $key);
        case SplitPaymentPendingStep::START_METHOD:
            return nextSplitStep($payments, $request, $key);
        default:
            return ['split' => $split];        // RESULT_PENDING, CREDIT_APPROVAL: wait for the webhook
    }
}
```

`$payments` is `$lunixi->payments()`.

#### Errors (`split_pay.*`)

- A rule broken before sending throws `ConfigurationException`; nothing was sent.
- Rule violations found by the gateway are HTTP 422 with a
  `split_pay.validation.*` code (`SplitPayErrorCode`, `ApiException`); nothing
  was charged. `details` in `getResponseBody()` gives the limit (`min`, `max`,
  `minLegAmount`, `minAmount`, `maxAmount`).
- While the payment runs the gateway answers HTTP 400 with the status as
  `code`; `createSplitPayment()` returns that answer
  (`SplitPaymentStatus::IN_PROGRESS`) instead of throwing.
- A failed payment (`VOIDED`, `FAILED`, `COMPENSATING`,
  `RECONCILIATION_REQUIRED`) throws `ApiException`;
  `new SplitPaymentResult($e->getResponseBody() ?? [])` reads it. The same key
  keeps returning this payment; a new attempt needs a new key.
- `split_pay.step.busy` (409): another request is processing the payment;
  retry shortly with the same key. `split_pay.step.not_allowed` (409): read the
  current step and follow it (`details.reason`).

```php
use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Payment\SplitPayErrorCode;
use Lunixi\Sdk\Payment\SplitPaymentResult;

try {
    $result = nextSplitStep($lunixi->payments(), $request, $key, $codeFromBuyer);
    // show $result['redirectTo'] / ask for the code / wait for the webhook
} catch (ApiException $e) {
    $body = $e->getResponseBody() ?? [];
    if (isset($body['data']['splitPaymentId'])) {
        $failed = new SplitPaymentResult($body);   // the split payment failed: $failed->status(), $failed->steps()
    } elseif ($e->getErrorCode() === SplitPayErrorCode::STEP_BUSY) {
        // retry in a few seconds with the same request and key
    } elseif ($e->getErrorCode() === SplitPayErrorCode::LEG_OUTSIDE_PROVIDER_LIMITS) {
        $limits = $body['details'] ?? [];          // minAmount, maxAmount: move the leg into this range
    } elseif (strpos((string) $e->getErrorCode(), 'split_pay.') === 0) {
        // see the Split Payments error table for what to do
    } else {
        throw $e;
    }
}
```

Error codes and what to do: [Split Payments › Errors](https://docs.lunixi.com/payments/split-payments#errors).

#### Refunds, listing and webhooks

- `getSplitPayment($id)` returns the legs with `chargeAmount()`,
  `capturedAmount()`, `refundedAmount()`, `refundState()` and `dispute()`, and
  `refundableAmount()` / `nonRefundableAmount()` / `hasDispute()` of the main
  payment. `listSplitPayments(['status' => ['COMPLETED', 'VOIDED'], 'limit' => 25])`
  pages with `endCursor()`.
- `refundSplitPayment($id, $amount, $reason, $key)` refunds the main payment:
  card legs first (partial allowed), then the other refundable legs in full;
  a non-reversible leg is never refunded. `split_pay.refund.incomplete`
  (`ApiException`) carries the per-leg result; retry with the same key. The main
  payment of a Checkout Form split is refunded with `refund()`.
- `list(['includeLegs' => true])` also returns each leg as a row;
  `PaymentIntent::split()` marks the main payment (`ROLE_PARENT`) and the legs
  (`ROLE_LEG`).
- Webhooks: deliver the order on the main payment's `payment.captured` /
  `payment.failed` (`settlementMode: SPLIT`, `legs[]`). `SplitPaymentEvents`
  lists the split events; add `SplitPaymentEvents::LEG_EVENTS_SUBSCRIPTION` to
  an endpoint's event types to also receive each leg's events.

### Senetle Ödeme (promissory notes)

`paymentMethod: PROMISSORY_NOTE` issues promissory notes (or payment orders,
by your provider connection settings) through the provider's API. There is no
buyer action: on success the payment is `CAPTURED` at once. The money does not
pass through Lunixi; each note is collected at its due date from the debtor to
your own account.

```php
use Lunixi\Sdk\Payment\DirectMethodPaymentRequest;
use Lunixi\Sdk\Payment\PaymentMethod;
use Lunixi\Sdk\Payment\PromissoryNoteDocument;

$request = (new DirectMethodPaymentRequest('300000', 'TRY', 'WC-2001'))
    ->withMethodFields(PaymentMethod::PROMISSORY_NOTE, null, [
        'debtorType' => 'INDIVIDUAL',
        'birthDate' => '1990-01-01',
        'address' => ['provinceCode' => '06', 'districtCode' => '1001', 'neighborhoodCode' => '2001', 'line' => 'Example Street 1'],
    ])
    ->withPromissoryNoteSchedule([
        ['amount' => '100000', 'dueDate' => '2030-01-15'],
        ['amount' => '200000', 'dueDate' => '2030-02-15'],
    ])
    ->withBuyer($buyer)
    ->withBillingAddress($billingAddress)
    ->withBasketItems($basketItems);
$result = $lunixi->payments()->directMethodPayment($request, $stableKey);   // status CAPTURED, no action

$notes = $lunixi->payments()->getPromissoryNotes($result->paymentId());
$pdf = $lunixi->payments()->downloadPromissoryNoteDocument($result->paymentId(), PromissoryNoteDocument::LOCALE_TR);
file_put_contents('notes.pdf', $pdf->bytes());
```

- Debtor and guarantor fields are the provider's `inputFields()`. Field types
  include ADDRESS (an associative array; codes from `$lunixi->reference()`),
  GROUP (a list of associative arrays, e.g. guarantors; `itemFields()`,
  `minItems()`, `maxItems()`) and VKN. A field with `requiredWhen()` is required
  only when that sibling field has that value, and must be left out otherwise.
- The plan is either `withPromissoryNoteSchedule($rows)` (amounts in minor units
  adding up to `amount`, `YYYY-MM-DD` dates at least 8 days after the issue date in ascending order, at
  most 24 rows) or `withPromissoryNoteCount($count)` (the amount is split evenly,
  due dates from your connection settings; allowed counts are the `noteCount`
  options in `inputFields()`), never both.
- Hosted form: `CreateIntentRequest::withPromissoryNoteSchedule($rows)` fixes the
  plan; without it the buyer chooses the number of notes.
- `cancelPromissoryNotes($paymentId, $serialNumbers = null)` cancels the given
  notes or every open note; `cancelResults()` per note (`CANCELLED`,
  `ALREADY_CLOSED`, `NOT_CANCELLABLE`, `FAILED`) with a Lunixi `errorCode`
  (`PromissoryNoteCancelResult::ERROR_*`: `…not_cancellable`, `…provider_unavailable`
  temporary, `…cancel_rejected` permanent) or null. The payment stays `CAPTURED`.
- `$lunixi->reference()->listProvinces()`, `listDistricts($provinceCode)`,
  `listNeighborhoods($districtCode)` return `[['code' => …, 'name' => …], …]`; an
  empty list means that level is not published yet.
- Webhooks `PromissoryNoteEvents::PAID|PROTESTED|CANCELLED`
  (`payment.promissory_note.*`); read them with `PromissoryNoteEvent::fromEvent($event)`.
- Errors: a malformed schedule is 400 `VALIDATION_ERROR` from the gateway (the SDK
  stops it first); plan and field rules are 400 `payment.method.block_invalid`
  (`details.errors[] = { field, reason }`; an intent schedule with another pinned
  method: `not_allowed_for_<METHOD>`),
  422 `payment.provider.not_available`, 404 `payment.promissory_note.not_found`,
  503 `payment.promissory_note.document_unavailable`.

### Direct card payments

A card is charged from your server with `directMethodPayment()` and
`DirectMethodPaymentRequest::withCard()` (`paymentMethod: CARD`). The former
`chargeCard()` / `chargeCard2d()` / `chargeCard3d()` methods and the direct
2D/3D card endpoints were removed (0.19.0). Direct card payments put the PAN on
your server (PCI DSS SAQ-D); most merchants should use `createIntent()`.

```php
use Lunixi\Sdk\Payment\CardDetails;
use Lunixi\Sdk\Payment\DirectMethodPaymentRequest;

$request = (new DirectMethodPaymentRequest('15000', 'TRY', 'WC-1042'))
    ->withCard(new CardDetails([
        'cardHolderName' => 'Ada Yilmaz',
        'cardNumber' => '5400000000000004',
        'expireMonth' => '12',
        'expireYear' => '28',
        'cvcNumber' => '123',
    ]))                                   // stored card: ['cardUserKey' => …, 'cardToken' => …]
    ->withForce3D(true)                   // leave out to charge without 3D Secure
    ->withInstallment(3, $quoteToken)     // quote from installmentOptions(); the system adds the fee
    ->withCallbackUrl('https://shop.example/lunixi/return')
    ->withBuyer($buyer)
    ->withBillingAddress($billingAddress)
    ->withBasketItems($basketItems);
$result = $lunixi->payments()->directMethodPayment($request, $stableKey);
$redirectUrl = $result->action() !== null ? $result->action()->redirectUrl() : null; // 3D Secure page
```

Migrating from `chargeCard2d(new DirectPaymentRequest($amount, $currency, $orderId, $card, $buyer, $billingAddress, $basketItems))`:
`(new DirectMethodPaymentRequest($amount, $currency, $orderId))->withCard($card)->withBuyer($buyer)->withBillingAddress($billingAddress)->withBasketItems($basketItems)`,
then `directMethodPayment($request, $idempotencyKey)`; for `chargeCard3d` add
`->withForce3D(true)`. The result is a `MethodPaymentResult` instead of the raw
array. A raw-array card body has no replacement: build the request.
`DirectPaymentRequest` stays as the base body of the marketplace 2D/3D charge.

### Payment links

```php
use Lunixi\Sdk\Payment\CreatePaymentLinkRequest;
use Lunixi\Sdk\Payment\PaymentLinkUsage;

// Build the body from your own record, not from the current time: a retry with
// the same Idempotency-Key must send the same body (a different body is 409).
$request = CreatePaymentLinkRequest::fixed(PaymentLinkUsage::SINGLE_USE, '150000', 'TRY', 'Consulting fee')
    ->withExpiresAt($invoice->dueAt())          // DateTimeInterface or ISO-8601, in the future
    ->withReference($invoice->number())
    ->withRecipient(['email' => $invoice->customerEmail()]);

$link = $lunixi->paymentLinks()->create($request, 'plink-' . $invoice->number());
echo $link->url(); // https://pay.lunixi.com/<code>

// Changes create a new version; pass the rowVersion you read.
$lunixi->paymentLinks()->update($link->id(), $link->rowVersion(), ['title' => 'Consulting fee (October)']);
```

`withCheckout($requireThreeDs, $paymentMethods, $enabledInstallments)` narrows
the link's checkout. `$enabledInstallments` follows the rules of
[installment limits](#installment-limits-enabledinstallments); an empty list
means no restriction:

```php
$request->withCheckout(false, [], [1, 2, 3]); // at most 3 installments
```

The key needs the `payment-link:create`, `:view`, `:manage` and `:send` scopes
and decides the environment (a TEST key sees only TEST links). Fulfil orders
from the `payment.captured` webhook, whose payload carries `paymentLinkId` and
`paymentLinkCode`.

Link images:

```php
use Lunixi\Sdk\Payment\PaymentLinkClient;

$image = $lunixi->paymentLinks()->uploadImage('cover.png', PaymentLinkClient::IMAGE_PNG, file_get_contents('cover.png'));

// The published image's assetId goes on a link (or an item) as imageAssetId.
$lunixi->paymentLinks()->update($link->id(), $link->rowVersion(), ['imageAssetId' => $image['assetId']]);
```

`uploadImage()` asks the gateway for a presigned upload URL, PUTs the file
straight to the storage host over the SDK's HTTP transport (not through
`ApiClient`, so the PUT carries only the upload headers, never the access token
or request signature) and confirms it. Media then checks the stored bytes (PNG,
JPEG or WebP, never SVG; at most 2 MiB and 4096×4096 px). To upload from
somewhere else, run the steps yourself: `createImageUpload()` returns the
`uploadUrl` and `uploadHeaders` to PUT the file with, then call
`confirmImageUpload($assetId)`.

### Wallet

```php
$transfers = $lunixi->wallet()->transfers;

// Amounts are minor units as digit strings: "12550" is 125.50 TRY. A float is
// refused locally; an int is sent as its string.
$transfer = [
    'endUserId' => $endUserId,                 // the end user the money leaves
    'sourceWalletAccountId' => $accountId,     // must be theirs, else 404 WALLET_NOT_FOUND
    'destinationWalletNo' => '5001234567',
    'amount' => '12550',
    'currency' => 'TRY',
];

$quote = $transfers->quoteW2W($transfer);      // fee preview, no Idempotency-Key

// Step 1 reserves the limit (and may send an OTP). Step 2 commits it. Each step
// has its own stable Idempotency-Key: a retry repeats the step, never the money.
$started = $transfers->initiateW2W(
    $transfer + ['feeQuoteToken' => $quote['feeQuoteToken'] ?? null],
    'w2w-' . $transferRef
);
$done = $transfers->completeW2W($started['operationId'], [
    'endUserId' => $endUserId,
    'integrityHash' => $started['integrityHash'],
    'nonce' => $started['nonce'],
    'otpCode' => $otpFromTheEndUser,           // when $started['otpRequired']
], 'w2w-' . $transferRef . '-complete');       // operationId is filled into the body
```

Every wallet route is signed per request, reads included. The API key needs
the `WALLET_SERVICE` product and the wallet scope behind each route (403
`WALLET_INSUFFICIENT_SCOPE` otherwise): `wallet:*:read` for reads;
`wallet:program|enduser|limit|fee:manage` for set-up;
`wallet:operation:intervene` for moving money inside the wallet (W2W,
payments, collect, top-ups); `wallet:bank-payout:operate` for IBAN transfers
and bank withdrawals (GROWTH plan); `wallet:qr:manage`; `wallet:bulk:create`
to create a bulk payout and `wallet:bulk:approve` to submit, approve, process
and retry it (the approving key must differ from the key that created and
submitted the batch); `wallet:enduser:kyc-override` for the
KYC level. Payment requests and collections credit the wallet terminal bound to
the signing key; `businessAccountId` is refused. See
[`samples/08-wallet/`](samples/08-wallet/).

#### Basket

`payments->request()` and `payments->collect()` require `basketItems`: what the buyer pays for, line by line. `qr->create()` requires it on a `MERCHANT_DYNAMIC` QR (kept with the QR and copied to the payment) and refuses it on the other QR types. An item (`WalletBasketItem`, an array, or a card `BasketItem` without insurance fields) is the card basket item (`id`, `name`, `price`, `category1`, `itemType`, optional `category2`, `productCategory`) plus optional wallet fields: `quantity` (decimal string, at most 3 fraction digits), `unit` (`WalletBasketUnit`), `unitPrice`, `discountAmount`, `vatRate`, `vatAmount`, `sku`, `barcode`, `description`, `imageUrl`, `productUrl` (https). `price` is the line total in minor units, and the prices add up to `amount`; shipping is an item too. With `unitPrice`, `price` = `unitPrice` × `quantity` − `discountAmount`. At most 200 items. `orderDescription` (at most 140 characters) is the order title on the buyer's approval screen, receipt and operation lists.

```php
use Lunixi\Sdk\Wallet\WalletBasketItem;
use Lunixi\Sdk\Wallet\WalletBasketUnit;

$lunixi->wallet()->payments->request([
    'buyerWalletNo' => $buyerWalletNo, 'amount' => '9900', 'currency' => 'TRY', 'paymentPurpose' => 'ORDER',
    'orderRef' => $orderRef, 'orderDescription' => '2 items — Coffee, Shipping',
    'basketItems' => [
        new WalletBasketItem(['id' => 'COFFEE-250', 'name' => 'Filter Coffee 250 g', 'price' => '8900', 'category1' => 'Food',
            'itemType' => 'PHYSICAL', 'quantity' => '2', 'unitPrice' => '4450']),
        ['id' => 'SHIPPING', 'name' => 'Shipping', 'price' => '1000', 'category1' => 'Shipping', 'itemType' => 'VIRTUAL',
            'unit' => WalletBasketUnit::SERVICE],
    ],
], 'wallet-pay-' . $orderRef);
```

The client checks the fields, formats and total before sending (`ConfigurationException`). The gateway answers a basket error with 400 and books nothing (`WalletBasketErrorCode`: `REQUIRED`, `INVALID`, `TOTAL_MISMATCH`, `TOO_LARGE`). `payments->get()` and `operations->get()` return the basket on `operation`: `basketItems` (each with `lineNo`), `orderDescription`, `basketItemCount`, `basketDigest` (all null without a basket); lists carry `orderDescription` and `basketItemCount`. The `wallet.payment.*` webhooks carry the basket; above 32 KB only the summary with `basketTruncated: true` (read the items with `payments->get()`).

#### Fee rules

Fee rules: quote with the customer (`endUserId`, and `rail` / `recipientType` / `merchantEndUserId` when the rule depends on them) and show the fee with its reason: `appliedRuleName` (the name you gave the rule in the panel, customer-facing), `resultKind` and the remaining free allowance (`allowance`: `unit`, `period`, `limit`, `remaining`). Send the quote's `feeQuoteToken` back when starting the operation: if the fee changed before the customer confirmed (a rule or schedule changed, the allowance was used, or the token is older than 10 minutes), the gateway refuses the start (400 `WALLET_VALIDATION` "… re-quote required", or `WALLET_INTEGRITY_INVALID` for an altered token) and no money moves. Quote again, show the new fee and ask the customer to confirm again with a new key; never retry silently. Operations carry `initiationChannel`, `feeRuleName` and `feeResultKind`.

Card spending quote (`operationType` `CARD_AUTH`): send the optional `merchantCode` (the merchant's 4-digit category code), `spendRegion` (`DOMESTIC`, `INTERNATIONAL`) and `cardEntryMode` (`CONTACTLESS`, `CHIP`, `ECOMMERCE`, `OTHER`) to get the fee a real card spend would be charged. A field you leave out counts as not provided with the spend: a fee rule that looks at it does not apply. With any other `operationType` the gateway refuses these fields (400 `WALLET_VALIDATION`). Values: `WalletFeeSpendRegion`, `WalletFeeCardEntryMode`.

Card top-up quote (`operationType` `TOPUP_CARD`): the card is charged the amount, and the fee and its tax come out of the money added to the wallet. When fee + tax is not less than the amount the quote carries `amountTooLow: true`, and starting that top-up is refused before the card is charged (422 `WALLET_TOPUP_AMOUNT_TOO_LOW`, `WalletFeeErrorCode::TOPUP_AMOUNT_TOO_LOW`): ask the customer for a higher amount. `amountTooLow` is `false` for every other movement; a gateway that does not send it yet means `false`.

```php
use Lunixi\Sdk\Wallet\WalletFeeErrorCode;
use Lunixi\Sdk\Wallet\WalletFeeOperationType;
use Lunixi\Sdk\Wallet\WalletFeeRail;

$quote = $lunixi->wallet()->fees->quote([
    'programId' => $programId, 'operationType' => WalletFeeOperationType::W2IBAN_WITHDRAW,
    'currency' => 'TRY', 'amount' => '50000', 'endUserId' => $endUserId, 'rail' => WalletFeeRail::FAST,
]);
// show feeAmount + taxTotal, appliedRuleName, allowance
try {
    $transfers->initiateW2Iban($ibanTransfer + ['feeQuoteToken' => $quote['feeQuoteToken']], $initKey);
} catch (\Lunixi\Sdk\Exception\ApiException $e) {
    if (!WalletFeeErrorCode::isRequoteRequired($e->getErrorCode(), $e->getMessage())) {
        throw $e;
    }
    // the fee changed: quote again, show the new fee, ask again (new key)
}

// what a card spend would cost (card spending only)
$cardQuote = $lunixi->wallet()->fees->quote([
    'programId' => $programId, 'operationType' => WalletFeeOperationType::CARD_AUTH,
    'currency' => 'TRY', 'amount' => '50000', 'endUserId' => $endUserId,
    'merchantCode' => '5411', 'spendRegion' => 'INTERNATIONAL', 'cardEntryMode' => 'CONTACTLESS',
]);
```


### Bank accounts

```php
use Lunixi\Sdk\BankConnect\BankConnectClient;
use Lunixi\Sdk\BankConnect\BankTransactionDirection;
use Lunixi\Sdk\Exception\ApiException;

$bankConnect = $lunixi->bankConnect();

foreach ($bankConnect->iterateAccounts() as $account) {
    echo $account->ibanMasked(), ' ', $account->freshness()->lastSuccessfulSyncAt(), PHP_EOL;
}

// Newest recorded first; bookedFrom/bookedTo filter on the bank date, at most 92 days apart.
foreach ($bankConnect->iterateTransactions([
    'bookedFrom' => new DateTimeImmutable('-7 days'),
    'direction' => BankTransactionDirection::CREDIT,
]) as $transaction) {
    // amountMinor is a canonical integer string in minor units: 150000 = 1,500.00 TRY.
    match_order($transaction->description(), $transaction->amountMinor());
}

try {
    $sync = $bankConnect->requestSync($accountId);   // 202: QUEUED or SCHEDULED (scheduledAt)
} catch (ApiException $e) {
    $wait = BankConnectClient::retryAfterSeconds($e); // 429 RATE_LIMITED: seconds to wait
}
```

The API reads: banks, connections, accounts, balances and transactions.
Connecting a bank and entering bank credentials happen in the Lunixi
dashboard. Every route is signed per request; the key needs the BANK_CONNECT
product, `bank-connect:view` (banks, connections, accounts, requestSync) and
`bank-connect:transactions:view` (balances, transactions), and decides the
environment (a TEST key reads only test-environment accounts). IBANs and
counterparty names are masked. New transactions arrive by the
`bank_account.transaction.received` webhook:

```php
use Lunixi\Sdk\BankConnect\BankAccountTransactionReceived;
use Lunixi\Sdk\BankConnect\BankConnectEvents;

$event = $lunixi->webhooks()->verify($rawBody, $headers, $secret);
if ($event->type() === BankConnectEvents::TRANSACTION_RECEIVED) {
    $transaction = BankAccountTransactionReceived::fromEvent($event); // dedupe on $event->id()
}
```

A bank lists the `providers()` it can be connected through (recommended
first); a connection has its `providerCode()` and the state of each feature in
`capabilityStatus()` (`capabilities()` lists the ENABLED ones). Choosing or
changing the provider and turning features on or off happen in the dashboard.
When the provider changes, the connection is replaced and
`bank_connection.provider_changed` maps the old account ids to the new ones:

```php
use Lunixi\Sdk\BankConnect\BankConnectionEvents;
use Lunixi\Sdk\BankConnect\BankConnectionProviderChanged;

if ($event->type() === BankConnectionEvents::PROVIDER_CHANGED) {
    $change = BankConnectionProviderChanged::fromEvent($event);
    foreach ($change->accountLinks() as $link) {
        replace_account_id($link->fromAccountId(), $link->toAccountId());
    }
}
```

See [`samples/09-bank-accounts/`](samples/09-bank-accounts/).

### Sanctions screening

```php
use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Sanction\RiskDomain;
use Lunixi\Sdk\Sanction\ScreenNameRequest;
use Lunixi\Sdk\Sanction\SubjectType;

try {
    $result = $lunixi->sanction()->screenName(
        (new ScreenNameRequest('Ayla Kurgu'))
            ->withSubjectType(SubjectType::PERSON)
            ->withCountry('TR')
            ->withRiskDomains([RiskDomain::SANCTIONS, RiskDomain::PEP])
            ->withCustomerReference('cust_84213')
    );
    if ($result->isClear()) {
        // no match AND coverageStatus COMPLETE
    } else {
        // matches (each with all its lists), or PARTIAL / DEGRADED coverage: review
    }
    $audit = [$result->screeningRequestId(), $result->publicationId(), $result->evidenceRef()];
} catch (ApiException $e) {
    // 503 sanction.screen_name.failed: no list publication, the screening did NOT run.
}
```

`ScreenResult::requestId()` is the HTTP request's id; the screening's id is
`screeningRequestId()`. A wallet result keeps `publicationHits()` (listed
parties holding the address) apart from `hits()` (your own list and crypto
intelligence). A procurement-ban result stays not clear while the Turkish KİK
list is in `uncoveredSources()`.

#### Country risk and website screening

`withNationality()`, `withResidenceCountry()` (a person) and
`withRegistrationCountry()` (an organization) take ISO 3166-1 alpha-2 codes read
only by the country risk lists (`JurisdictionListCode`): the FATF call-for-action
list turns an `allow` into a `review` (`decisionReasonCode()`
`REVIEW_HIGH_RISK_JURISDICTION`); the FATF increased-monitoring list and the EU
high-risk third countries are information only. A country never blocks, and
name matching does not read these fields.

```php
use Lunixi\Sdk\Sanction\JurisdictionRiskEffect;

$result = $lunixi->sanction()->screenName(
    (new ScreenNameRequest('Deniz Örnekoğlu'))->withSubjectType(SubjectType::PERSON)->withNationality('TR')
);
$risk = $result->jurisdictionRisk(); // null on older screenings
if ($risk !== null && $risk->effect() === JurisdictionRiskEffect::REVIEW) {
    foreach ($risk->matches() as $match) {
        // $match->field(), $match->country(), $match->listCode(), $match->listDate()
    }
}

$site = $lunixi->sanction()->screenWebsite(
    'https://www.example.com/path',
    ['customerReference' => 'cust_84213'],
    'site-check-cust_84213' // optional Idempotency-Key (8–120 characters)
);
// $site->domain(): the compared host; $site->hits()[0]->matchType(): EXACT_HOST | PARENT_DOMAIN
```

A field that does not apply to the subject type is refused with 400 `sanction.screen_name.failed`,
details.issues[].code `FIELD_NOT_APPLICABLE_FOR_SUBJECT_TYPE`; an invalid code likewise
(`NATIONALITY_INVALID`, `RESIDENCE_COUNTRY_INVALID`, `REGISTRATION_COUNTRY_INVALID`).
`JurisdictionRisk::status()` is `ASSESSED`, `NO_COUNTRY` or `UNAVAILABLE` (lists not
read; `coverageReasons()` has `JURISDICTION_LISTS_UNAVAILABLE`). A website hit is the
listed host itself (`EXACT_HOST`) or a subdomain of it (`PARENT_DOMAIN`); the decision
is `review` or `allow`. `screenName()`, `screenWallet()`, `screenWebsite()`,
`screenAccount()`, `screenTransaction()` and `screenPublicProcurementBan()` take an optional
`$idempotencyKey`, sent as the `Idempotency-Key` header (8–120 printable ASCII
characters without spaces; otherwise 400 `sanction.idempotency_key.invalid`). Bulk
rows and columns take the same three fields (`BatchMappingField::NATIONALITY`,
`RESIDENCE_COUNTRY`, `REGISTRATION_COUNTRY`); a row read with `getBatchResultRow()`
may carry `jurisdictionRisk` (`field`, `country`, `listCode`, `listName`, `effect`,
`listDate`). The
webhook `SanctionEvents::MONITORING_JURISDICTION_RISK_FOUND`
(`sanction.monitoring.jurisdiction_risk_found`) reports a monitored subject whose
country entered the FATF call-for-action list.

#### Bulk screening

Screen a whole customer file (or many API rows) as one job and download signed
reports. Writes need `sanction:batch_screen` and `$actorId` (sent as
`X-Actor-Id`: the person in your organization acting); reads need
`sanction:batch_view`.

```php
use Lunixi\Sdk\Sanction\BatchReportFormat;
use Lunixi\Sdk\Sanction\SanctionEvents;

$sanction = $lunixi->sanction();
$actor = 'compliance.analyst@example.com';

$batch = $sanction->createBatch(
    ['name' => 'Q4 customer review', 'retentionDays' => 30, 'listScope' => ['riskDomain' => 'sanctions']],
    $actor,
    'q4-customer-review' // Idempotency-Key
)['batch'];

// A .csv or .xlsx file: hashed, uploaded part by part to signed storage URLs, completed.
$upload = $sanction->uploadBatchFile($batch['batchId'], '/path/to/customers.csv', $actor);
$sanction->setBatchColumnMapping($batch['batchId'], $upload['suggestedMapping'], $actor);
// …or API rows instead of a file:
// $sanction->appendBatchRows($batch['batchId'], 0, [['name' => 'Deniz Örnekoğlu', 'country' => 'TR']], $actor);

// Once getBatchValidation() reports VALIDATED: confirm the estimate you showed, then submit.
$estimate = $sanction->getBatchEstimate($batch['batchId']);
$sanction->submitBatch($batch['batchId'], $estimate['estimateAmountMinor'], $actor);

// On the SanctionEvents::BATCH_SCREENING_COMPLETED webhook:
foreach ($sanction->iterateBatchResults($batch['batchId'], ['decision' => ['block', 'review']]) as $row) {
    // $row['rowNo'], $row['customerReference'], $row['decision']; getBatchResultRow() for the hits
}
$report = $sanction->getBatchReportUrl($batch['batchId'], BatchReportFormat::PDF, 'en'); // signed URL, 300 s
```

One active job per merchant; a file of at most 200 MB / 500,000 rows / 64
columns; 5000 API rows per chunk. Heavy writes may answer 503
`sanction.batch.capacity_busy` (`ApiException::getRetryAfter()`). A changed
price or row count at submit is 409 `sanction.batch.estimate_mismatch`. The
file parts go straight to the storage host with only the body and its
Content-Length; the access token is never sent there.

### Insurance

`$lunixi->insurance()` sells and services insurance for your basket items
(`/api/v1/insurance`, product INSURANCE_SERVICE). Every call is signed; the key
decides the environment. Amounts are canonical integer strings in minor units.

Collecting the premium in your own Lunixi payment:

```php
use Lunixi\Sdk\Insurance\InsuranceClient;
use Lunixi\Sdk\Payment\BasketItem;
use Lunixi\Sdk\Payment\CreateIntentRequest;
use Lunixi\Sdk\Payment\InsuranceItemCategory;

$insurance = $lunixi->insurance();
$ticket = new BasketItem([
    'id' => 'ticket-1', 'price' => '100000', 'name' => 'Izmir-Ankara train ticket', 'category1' => 'ticket',
    'itemType' => BasketItem::TYPE_VIRTUAL, 'insuranceCategory' => InsuranceItemCategory::TICKET,
    'insuranceTypes' => ['TICKET_CANCELLATION'],
]);

// 1. Eligibility: an empty list means insurance is not offered.
$products = $insurance->searchProducts(['currency' => 'TRY', 'context' => ['items' => [$ticket]]]);

// 2. Quote with the same items and the type's fields ($products[0]->fields() lists them).
$quote = $insurance->createQuote([
    'insuranceType' => 'TICKET_CANCELLATION', 'currency' => 'TRY', 'merchantOrderId' => 'ORD-1042',
    'context' => ['items' => [$ticket]], 'insured' => $insured, 'tickets' => $tickets, // from your checkout form
]);
$option = $quote->options()[0];

// 3. The buyer accepts the option's terms.
$order = $insurance->createOrder([
    'quoteId' => $option->quoteId(),
    'consent' => InsuranceClient::consentFromQuote($option, new DateTimeImmutable()),
], 'ins-order-ORD-1042');

// 4. Pay the insured items plus the premium item; amount is the sum.
$premium = InsuranceClient::premiumBasketItem($order, 'Ticket cancellation insurance', 'insurance');
$intent = $lunixi->payments()->createIntent(
    (new CreateIntentRequest(\Lunixi\Sdk\Commerce\Money::add('100000', $order->premiumAmount()), 'TRY', 'ORD-1042'))
        ->withBuyer($buyer)
        ->withBillingAddress($billingAddress)
        ->withBasketItems([$ticket, $premium]),
    'checkout-ORD-1042'
);

// 5. Bind the order to the payment. The policy is requested once the payment is captured.
$insurance->bindPayment($order->orderId(), $intent->paymentId(), 'ins-bind-ORD-1042');
```

- The basket of a quote is either a payment's recorded basket
  (`paymentIntentId`) or the items you will send in the payment
  (`context.items`); both is a `ConfigurationException`. To collect the
  premium in a Lunixi payment, quote with `context.items`.
- Insurance data on a basket item (`insuranceData`): what the quote needs that
  only you know (`insured`, the type object such as `tickets` — one object for
  the item, no `basketItemId`), so the buyer is not asked again. Partial data is
  allowed. It is personal data, stored encrypted by Lunixi for the quote only.
  `BasketItem` checks its shape before sending. `listProducts()` with the payment
  then reads `prefill()`, `providedFields()` (masked), `quoteReady()` and
  `insuranceDataIssues()`; with `quoteReady()`, `createQuote()` needs only
  `insuranceType`, `currency` and `paymentIntentId`
  (`samples/10-insurance/checkout-with-insurance-data.php`).
- Insurance sold without a basket item: `listProducts(['currency' => 'TRY'])`
  without `paymentIntentId` lists those types, and `createQuote()` with
  neither `paymentIntentId` nor `context` prices one (the insured value is in
  the type object). A type sold only with a basket item answers that quote
  with 412 `insurance.type.not_available`.
- `InsuranceQuoteOption::underwriter()` is the insurance company
  (`InsuranceUnderwriter`: code, name, logo, disclosure text) apart from
  `provider()`; the same company from two providers comes as two options with
  the same code. `InsuranceQuoteSet::excludedOptions()` lists the companies the
  request could not be priced with (`errorCode()`, `errors()` field paths);
  only they are left out. In `InsuranceProduct::fields()` a field may carry
  `requiredAt` and `requiredBy` when only some companies need it.
- The type's own fields (`insured` and the type object named by
  `InsuranceProduct::typeObject()`: `tickets`, `stay`, `device`, `product`,
  `vehicle`, `trip`, `rental`, `instrument`, `event`, `accident`, `procedure`,
  `pet`, `residence`, `abroadStay`) are passed through as given.
  Policy-stage fields (e.g. PNR, ticket number, the insured's e-mail and phone)
  are sent with the quote. A rule violation is a 422
  `insurance.validation.invalid` whose `getResponseBody()['details']['errors']`
  lists every `{field, reason}` at once.
- `premiumBasketItem()` builds `{id: orderId, itemType: VIRTUAL, price:
  premiumAmount}` for an order whose premium you collect
  (`premiumCollectedBy` MERCHANT); a PROVIDER order has no premium item.
- Premium collected outside Lunixi: `confirmPayment($orderId, ['externalPaymentId',
  'paidAmount', 'paidCurrency', 'paidAt'], $key)`, then `issuePolicy($orderId, $key)`.
- `cancelOrder()` cancels the issued policies (asynchronous, CANCEL_PENDING);
  it does not refund. `refundPremium($orderId, [], $key)` refunds from the
  Lunixi payment; `['externalRefund' => ['externalRefundId' => …, 'refundedAt' => …]]`
  records your own refund.
- `createOrder`, `confirmPayment`, `issuePolicy`, `cancelOrder` and
  `refundPremium` require an `Idempotency-Key` (8–200 printable ASCII
  characters, no spaces); `createQuote` and `bindPayment` take one optionally.
- `listReferenceValues($kind)` reads the Lunixi codes a type field takes
  (`InsuranceReferenceKind`, e.g. `OCCUPATION`, `MEDICAL_PROCEDURE_COVER`,
  `PET_BREED`). `DISTRICT`, `DEVICE_MODEL`, `VEHICLE_MODEL`, `BANK_BRANCH` and
  `PET_BREED` need `parentCode` (province, brand, bank, `CAT` | `DOG`).
- `getPolicyDocument($policyId)` returns the PDF; `getPolicyReceipt($policyId)`
  and `getPolicyCertificate($policyId)` return the provider's receipt and
  certificate the same way, only for products that issue them (otherwise 412
  `insurance.document.not_supported`); `exportReconciliation(['from'
  => …, 'to' => …])` returns the CSV with `truncated()` and `nextCursor()` for
  files over 20000 orders. `getReconciliationSummary()` and
  `listReconciliationOrders()` read the same report as objects.
- Webhooks (`insurance.*`): `InsuranceEvents::POLICY_ISSUED`, `POLICY_FAILED`,
  `REFUND_REQUIRED`, `POLICY_DOCUMENT_READY`, `POLICY_CANCELLED`,
  `REFUND_COMPLETED` (`InsuranceEvents::ORDER_EVENTS`); read the payload with
  `InsuranceWebhookData::fromEvent($event)` and dedupe on `$event->id()`.
  `LEAD_SUBMITTED` (`insurance.lead.submitted`, `InsuranceEvents::LEAD_EVENTS`)
  carries a lead summary instead: `InsuranceLeadWebhookData::fromEvent($event)->lead()`
  (`leadId()`, `insuranceType()`, `status()`, no personal data).
- The provider collecting the premium itself (`premiumCollectedBy` PROVIDER)
  cannot be completed through the API yet.

#### Leads

Some insurance types are sold by request only: the provider gives no quote, so
there is no premium, order, policy or document. `createLead()` sends the
request to the provider with your own connection, in the call:

```php
$lead = $insurance->createLead([
    'insuranceType' => 'MOTOR_COMPREHENSIVE',
    'policyholder' => ['identityType' => 'TCKN', 'identityNumber' => $identityNumber, 'birthDate' => $birthDate, 'email' => $email, 'phone' => $phone],
    'vehicle' => ['plate' => $plate, 'registrationDocument' => ['serial' => $serial, 'number' => $number]],
    'note' => 'Call in the afternoon',
], 'lead-ORD-1042');
// $lead->status(): SUBMITTED (the provider received it) or UNKNOWN (not known; it is not sent again)
```

- The fields follow the type's lead schema (`policyholder`, the type object,
  optional `note` up to 1000 characters): `MOTOR_THIRD_PARTY_LIABILITY` and
  `MOTOR_COMPREHENSIVE` take `vehicle`; `CARGO_TRANSIT` takes `shipment`, the
  carrying `vehicle` and an optional `company` (tax identity). A lead has no
  amount, currency, basket item or payment (`InsuranceClient::LEAD_FIELDS`).
- The `Idempotency-Key` is required; the same key with the same body returns
  the same lead. A provider refusal is 422 `insurance.lead.rejected`; a type or
  connection without leads is 412 `insurance.type.not_available`.
- `listLeads(['insuranceType' => …, 'status' => …])` / `iterateLeads()` and
  `getLead($leadId)` read your leads (`InsuranceLead`); `requestMasked()` shows
  the lead as sent with the personal fields and the note masked.
  `InsuranceLeadStatus`: `PENDING`, `SUBMITTED`, `UNKNOWN`, `FAILED` (`errorCode()`).

See [`samples/10-insurance/`](samples/10-insurance/).

### Identity analysis

`$client->identity()->analyzeSync(AnalyzeRequest)` / `analyze()` send a
replay-protection `requestNonce`: yours (`AnalyzeRequest::withRequestNonce()`,
1-200 characters) or a random one generated for the call. The server refuses a
synchronous analysis without it (`identity.analysis.nonce_required`). A repeated
attempt of the same call carries the same nonce and gets the stored result; a
nonce reused with a different body is refused (`identity.analysis.nonce_reuse`).

### Agents calling your API or MCP tools (identity)

When an AI agent calls your API or a tool of your own MCP server there is no
browser. `$client->identity()->agents->verify()` checks the agent's HTTP
message signature that reached your server and, optionally, an agent mandate:
what the customer allowed the agent to do. The answer is evidence; your own
rule decides. Both surfaces take an API key only.

```php
// Once: the customer allows an agent to pay up to TRY 500 per payment, TRY 2,000 in total.
$mandate = $client->identity()->agentMandates->create([
    'subject' => ['type' => 'account', 'id' => 'customer-42'],       // your customer id, stored as a keyed hash
    'agent' => ['issuerId' => 'agent.example'],                     // the publisher's agent
    'limits' => ['perTransactionMax' => '50000', 'totalMax' => '200000', 'currency' => 'TRY'],
    'validUntil' => '2027-01-08T00:00:00Z',
]);

// Per call: forward the signature headers exactly as received.
$evidence = $client->identity()->agents->verify([
    'agentProof' => ['httpSignature' => [
        'signature' => $signature, 'signatureInput' => $signatureInput, 'signatureAgent' => $signatureAgent,
        'method' => 'POST', 'authority' => 'shop.example.com', 'path' => '/mcp',
    ]],
    'surface' => 'mcp',
    'idempotencyKey' => 'order-42-attempt-1',
    'mandateId' => $mandate['id'], 'amount' => '12500', 'currency' => 'TRY', 'subjectRef' => 'customer-42',
    'consume' => true,
]);
// $evidence['agent']['classification']: verified_agent, verification_failed, none, ...
```

- Only an HTTP message signature is accepted as proof; `agentProof.botTrust`
  is refused before sending. An agent that cannot be verified is an answer
  (`verification_failed` or `none`), not an exception.
- The idempotency key is a body field (`idempotencyKey`, 8-128 characters), not
  a header. The same key returns the first answer (`replayed: true`) and never
  debits a mandate twice; the same key with another request is 409
  `identity.agent_verify.idempotency_conflict`.
- Amounts and limits are minor-unit strings (`'12500'`); `mandateId` needs
  `amount` unless `action` is given, and `amount` goes with `currency`.
- `proof.token` and the mandate's `documentJws` are returned only when
  `proof.verifiable` / `documentVerifiable` is true.
- Mandates: `agentMandates->get($id)`, `list(['status' => …, 'limit' => …,
  'cursor' => …])` (an `IdentityAgentMandatePage`), `iterate()`,
  `revoke($id, ['reason' => …])`. A mandate that is not found (or not yours)
  answers HTTP 404 and throws `ApiException` with status 404 and code
  `IdentityAgentErrorCode::MANDATE_NOT_FOUND`.

#### Action scope and two-step reservation

A mandate can name what the agent may do (`actions`, codes of the action
catalog such as `transfer.fast` or your own `custom:<name>`), which tools it
may call (`tools`), on which host (`audience`), how much per time window
(`velocity`) and above which amount the user must confirm
(`confirmationAbove`). A mandate without these fields behaves as before.

With `'reserve' => true`, `agents->verify()` holds the amount instead of
debiting it. Run your tool, then confirm the hold with `commitReservation()`,
or give it back with `releaseReservation()` when the tool failed or your own
rule refused. A hold that is neither confirmed nor released is given back when
it expires.

```php
use Lunixi\Sdk\Identity\ArgumentsDigest;

$mandate = $client->identity()->agentMandates->create([
    'subject' => ['type' => 'account', 'id' => 'customer-001'],
    'agent' => ['issuerId' => 'agent.example'],
    'limits' => ['perTransactionMax' => '50000', 'totalMax' => '200000', 'currency' => 'TRY'],
    'validUntil' => '2027-01-08T00:00:00Z',
    'actions' => [
        ['code' => 'transfer.fast', 'limits' => ['perTransactionMax' => '25000', 'allowList' => ['recipientRefs' => ['TR000000000000000000000001']]]],
        ['code' => 'account.transactions_read', 'limits' => ['dataScope' => ['lookbackDays' => 90]]],
    ],
    'tools' => ['create_transfer', 'read_transactions'],
    'velocity' => [['windowSeconds' => 86400, 'maxAmount' => '100000', 'maxCount' => 10]],
    'confirmationAbove' => '20000',
]);

// Per tool call: bind the hold to the exact arguments.
$args = ['amount' => '12500', 'currency' => 'TRY', 'recipient' => 'TR000000000000000000000001'];
$digest = ArgumentsDigest::of($args);                   // "sha256:…"
$evidence = $client->identity()->agents->verify([
    'agentProof' => ['httpSignature' => $httpSignature],
    'surface' => 'mcp',
    'idempotencyKey' => 'transfer-001-verify',
    'mandateId' => $mandate['id'], 'amount' => $args['amount'], 'currency' => $args['currency'],
    'subjectRef' => 'customer-001',
    'action' => 'transfer.fast', 'argumentsDigest' => $digest,
    'context' => ['toolName' => 'create_transfer', 'recipientRef' => $args['recipient']],
    'reserve' => true, 'reserveTtlSeconds' => 120,
]);
$hold = $evidence['mandateReservation'] ?? null;        // performed, outcome, reservationId, expiresAt, …
// `performed` only says the mandate was asked: the amount is held when `outcome` is 'allowed'.
$held = ($hold['performed'] ?? false) === true && ($hold['outcome'] ?? null) === 'allowed';

// Your own rule decides; the evidence never starts or stops a payment.
if ($held) {
    $agents = $client->identity()->agents;
    if (!myRuleAllows($evidence)) {
        $agents->releaseReservation($hold['reservationId'], ['idempotencyKey' => 'transfer-001-release']);
    } else {
        try {
            createTransfer($args);
            $agents->commitReservation($hold['reservationId'], [
                'amount' => $args['amount'], 'argumentsDigest' => $digest, 'idempotencyKey' => 'transfer-001-commit',
            ]);
        } catch (\Throwable $error) {
            $agents->releaseReservation($hold['reservationId'], ['idempotencyKey' => 'transfer-001-release']);
            throw $error;
        }
    }
}
```

- `reserve` and `consume` cannot both be true; `reserveTtlSeconds` (10-900,
  default 300) only with `'reserve' => true`. `context` also accepts
  `accountRef`, `lookbackDays` (0-3660), `instrumentRef` and `institutionRef`.
- `commitReservation()` needs the same `amount` and `argumentsDigest` as the
  hold. A hold that can no longer be confirmed or released is an answer
  (`applied: false` with `outcome`), not an exception. A reservation that is
  not found answers HTTP 404 (`IdentityAgentErrorCode::RESERVATION_NOT_FOUND`).
- `ArgumentsDigest::of($value)` is SHA-256 over canonical JSON (RFC 8785) of
  the value. Numbers must be whole and within ±9007199254740991 (a float
  such as `1.0` counts as the integer `1`): pass amounts and decimals as
  strings, a fraction throws `ConfigurationException`. A PHP list is a JSON array and any other array a
  JSON object; `[]` is the empty array, write the empty object as
  `new \stdClass()`. Decode JSON arguments with `json_decode($json)` (not
  `json_decode($json, true)`) so `{}` and `[]` stay apart.
- `IdentityAgentValues::IDENTITY_AGENT_ACTIONS` lists the 70 action codes of
  catalog version `IDENTITY_AGENT_ACTION_CATALOG_VERSION` (1), grouped by
  `IDENTITY_AGENT_ACTION_FAMILIES`. Codes outside the list are accepted; give
  their `attributes` (`nature`, `limitForms`, `risk`, `reversible`) in the
  mandate, otherwise the most cautious ones apply.

#### Request body bound to the signature

When the agent's signature covers `content-digest`, forward the request's
`Content-Digest` header and the digest of the body you received; the body
itself is never sent.

```php
use Lunixi\Sdk\Identity\ContentDigest;

$rawBody = file_get_contents('php://input');            // exactly as received, before parsing
$evidence = $client->identity()->agents->verify([
    'agentProof' => ['httpSignature' => [
        'signature' => $signature, 'signatureInput' => $signatureInput, 'signatureAgent' => $signatureAgent,
        'method' => 'POST', 'authority' => 'shop.example.com', 'path' => '/mcp',
        'contentDigest' => $_SERVER['HTTP_CONTENT_DIGEST'],  // the header, as received
        'bodyDigest' => ContentDigest::of($rawBody),         // "sha-256=:…:"
    ]],
    'surface' => 'mcp',
    'idempotencyKey' => 'order-42-attempt-1',
]);
// $evidence['bodyBound']: true when the agent's signature covers this exact body.
```

`ContentDigest::of($body)` hashes the string as it is (a PHP string is bytes;
a text body is its UTF-8 bytes), `sha-256` by default or `sha-512` as the
second argument; anything that is not a string throws
`ConfigurationException`. When the body does not match, `agent.reasonCodes`
carries one of `IDENTITY_AGENT_CONTENT_DIGEST_REASON_CODES`.

#### User confirmation with a passkey

A mandate can ask for the user's own confirmation (`requiresConfirmation` on an
action, `confirmationAbove`). The user confirms with a passkey on your domain;
Lunixi verifies the assertion against the public key you registered.

```php
// 1. Once per passkey: after the user created a passkey on your page, register its public key.
$client->identity()->agentConfirmationKeys->register([
    'subject' => ['type' => 'account', 'id' => 'customer-001'],
    'credentialId' => $credentialId,        // the passkey's rawId, base64url
    'publicKey' => $publicJwk,              // e.g. ['kty' => 'EC', 'crv' => 'P-256', 'x' => …, 'y' => …]
    'algorithm' => 'ES256',                 // ES256 | RS256 | EdDSA
    'rpId' => 'shop.example.com',           // one of your registered domains
]);

// 2. A hold that needs the user's confirmation: a single-use challenge (5 minutes).
//    recipientDisplay is optional: the recipient as you show it, masked by you (at most 6 digits).
$challenge = $client->identity()->agents->createReservationConfirmationChallenge($reservationId, [
    'recipientDisplay' => 'TR** **** **** **** **** **26',
]);
if (!\Lunixi\Sdk\Identity\ConfirmationChallenge::verify($challenge) || $challenge['context']['reservationId'] !== $reservationId) {
    throw new \RuntimeException('unexpected challenge');
}

// 3. Your page FIRST shows $challenge['statement'] exactly as returned
//    (action, amount, currency, recipient, agentPublisher), THEN runs the passkey prompt
//    (navigator.credentials.get) with $challenge['challenge'] and posts the assertion back
//    (rawId, clientDataJSON, authenticatorData, signature; base64url).

// 4. Confirm the hold with the assertion BEFORE your tool runs. The hold stays open.
$agents = $client->identity()->agents;
$confirmed = $agents->confirmReservation($reservationId, [
    'idempotencyKey' => 'transfer-001-confirm',
    'confirmation' => [
        'type' => 'webauthn', 'challengeId' => $challenge['challengeId'],
        'credentialId' => $assertion['rawId'], 'clientDataJSON' => $assertion['clientDataJSON'],
        'authenticatorData' => $assertion['authenticatorData'], 'signature' => $assertion['signature'],
    ],
]);
if ($confirmed['outcome'] !== 'confirmed') {           // confirmation_invalid ($confirmed['confirmationReason']), reservation_expired, …
    $agents->releaseReservation($reservationId, ['idempotencyKey' => 'transfer-001-release']);
    return;
}

// 5. Your tool, then commit (no assertion needed any more); release when the tool fails: the amount comes back.
try {
    createTransfer($args);
} catch (\Throwable $error) {
    $agents->releaseReservation($reservationId, ['idempotencyKey' => 'transfer-001-release']);
    throw $error;
}
$agents->commitReservation($reservationId, ['amount' => '12500', 'argumentsDigest' => $digest, 'idempotencyKey' => 'transfer-001-commit']);
```

- The challenge is derived from the hold: `challenge = base64url(SHA-256(serverNonce
  bytes || contextDigest bytes))`, `contextDigest` = SHA-256 of the canonical
  JSON of `context` (mandate, hold, action, amount, currency, recipient hash,
  arguments digest, agent publisher, agent key, expiry).
  `ConfirmationChallenge::verify($answer)` recomputes both and compares them in
  constant time; compare `context` with your own call as well. `statement`
  carries `recipient` only when you sent `recipientDisplay` (not stored by
  Lunixi); a display with more than 6 digits is refused before sending.
- `confirmReservation()` answers `confirmed` (`userConfirmed: true`; a
  hold confirmed before answers `confirmed` with `applied: false`),
  `confirmation_invalid` with `confirmationReason` (see
  `IDENTITY_AGENT_CONFIRMATION_REASON_CODES`), `reservation_expired`,
  `reservation_committed` or `reservation_released`; the hold stays open and
  can still be released. Every step answer (confirm, commit, release) carries
  `userConfirmed`.
- A commit of a hold that asks for confirmation and was not confirmed answers
  `confirmation_required` and the hold stays open; `commitReservation()` also
  still accepts `confirmation` directly (verified at commit, after your tool
  ran). A one-step debit (`consume`) of such a mandate is refused with
  `confirmation_required`. `agent.mandate.userConfirmed` in the verification
  evidence is true when the mandate itself was confirmed with a passkey.
- A mandate can be confirmed when it is created:
  `agentMandates->createConfirmationChallenge($body)` with the exact body you are
  about to send, then `agentMandates->create($body + ['confirmation' => …])`. A
  confirmation that is not accepted throws `ApiException` 400
  `IdentityAgentErrorCode::MANDATE_CONFIRMATION_INVALID`. The mandate then reads
  `userConfirmation` `['method' => 'passkey', 'confirmed' => true, 'confirmedAt' => …, 'credentialIdHash' => …]`.
- `agentConfirmationKeys->list(['subject' => …, 'status' => …, 'limit' => …,
  'cursor' => …])` (the customer id travels in the body) and `revoke($keyId)`.
  Lunixi does not check attestation.
- `agentMandates->listReservations($mandateId, ['status' => …, 'limit' => …,
  'cursor' => …])` lists the holds of a mandate with their state.
- A mandate is granted to the publisher's agent (`agent.issuerId`);
  `agent.actorId` is not accepted on creation (refused before sending; the
  server refuses it too). A mandate created earlier with an actor still shows
  `agent.actorId` and refuses a call that
  does not present that actor (`agent_mismatch`). After a customer's data is
  erased, a mandate's `subject.hash` is null and `subjectErasedAt` is set.

#### Integrity, binding on commit and transaction receipts

A mandate can ask that the agent's signature covers the request body: the
mandate is then neither debited nor held for an agent call whose body is not
bound to the signature (mandate reason `body_not_bound`). `requireBodyBound` on
an action overrides the mandate's value.

```php
$client->identity()->agentMandates->create([
    'subject' => ['type' => 'account', 'id' => 'customer-001'],
    'agent' => ['issuerId' => 'agent.example'],
    'limits' => ['perTransactionMax' => '50000', 'totalMax' => '200000', 'currency' => 'TRY'],
    'validUntil' => '2027-01-08T00:00:00Z',
    'integrity' => ['requireBodyBound' => true],
    'actions' => [['code' => 'transfer.fast'], ['code' => 'account.balance_read', 'requireBodyBound' => false]],
]);

// Commit: what you send is compared with the hold the user confirmed.
$step = $client->identity()->agents->commitReservation($reservationId, [
    'amount' => '12500', 'argumentsDigest' => $digest, 'idempotencyKey' => 'transfer-001-commit',
    'currency' => 'TRY', 'action' => 'transfer.fast', 'recipientRef' => 'beneficiary-42', 'agentKeyId' => 'agent-key-2026-01',
]);
// $step['outcome']: committed, or currency_mismatch | action_mismatch | recipient_mismatch | agent_key_mismatch (hold stays open)

$receipt = $client->identity()->agents->getReservationReceipt($reservationId);
// reservationId, mandateId, receipt, receiptDigest, signingAlg, verifiable, receiptJws?, signingKid?, createdAt, subjectErasedAt?
```

- Commit binding fields are optional and checked only when sent;
  `recipientRef` is hashed by the server and never stored.
- The `strict` agent policy denies a money movement or commitment by a
  verified agent whose signature does not cover the body (`body_not_bound`).
- The receipt holds the agent verification, the hold, the user's confirmation
  and the commit time, never a raw signature, recipient or credential;
  `receiptJws` only when `verifiable` is true. A hold that is not found throws
  `ApiException` 404 `RESERVATION_NOT_FOUND`; one without a receipt
  `IdentityAgentErrorCode::RECEIPT_NOT_FOUND`.

#### Agent policy and verification records

If you chose an agent policy in the panel (`strict`, `balanced` or `observe`),
`agents->verify()` answers `recommendation` (`decision` `allow`, `deny` or
`require_confirmation`, `reasonCodes`, `policy`, `policyVersion`; under
`observe` the decision is always `allow` and `wouldDecide` says what `strict`
would recommend). It is advice about this agent call: it never starts or stops
a payment, it is not a fraud decision, and Lunixi does not act on it (a hold
made by the call stays held until you commit or release it). Your own rule
decides.

```php
$policy = $client->identity()->agents->getPolicy();            // ['policy' => null|[…], 'history' => […]]; read only
$page = $client->identity()->agents->listVerifications(['recommendation' => 'deny', 'createdFrom' => '2026-12-01T00:00:00Z', 'limit' => 50]);
$record = $client->identity()->agents->getVerification($page->items()[0]['verificationId']);
```

`listVerifications()` filters: `classification`, `mandateId`, `action`,
`recommendation`, `sessionId`, `createdFrom`, `createdTo` (inclusive), `limit`
(1-100), `cursor`. A record holds ids, the classification, reason codes and the
mandate, hold and recommendation outcomes, never signature headers or customer
references. A record that is not yours throws `ApiException` 404
`IdentityAgentErrorCode::VERIFICATION_NOT_FOUND`.

#### Agent sessions

An agent can log in to your site with the customer's mandate instead of the
customer's password. `agents->openSession()` verifies the agent's signature of
its login request, debits one `auth.login` from the mandate and opens a
short-lived session bound to the mandate, the customer and the agent
(publisher and signing key). The mandate must be of action catalog version 2
and allow `auth.login` (`auth.token_refresh` for refresh); mandates created
before version 2 answer `catalog_version_unsupported`. At most 10 sessions are
open per mandate (`session_limit`). Whether to let the agent in is your
decision: the answer is evidence.

```php
$agents = $client->identity()->agents;

// 1. Login: the agent signed its request to your login endpoint.
$opening = $agents->openSession([
    'agentProof' => ['httpSignature' => [
        'signature' => $signature, 'signatureInput' => $signatureInput, 'signatureAgent' => $signatureAgent,
        'method' => 'POST', 'authority' => 'shop.example.com', 'path' => '/agent/login',
    ]],
    'surface' => 'api',
    'mandateId' => '3b2e8f4a-1c5d-4e7f-9a0b-c1d2e3f4a5b6',   // a mandate that allows auth.login
    'subjectRef' => 'customer-42',
    'idempotencyKey' => 'login-customer-42-0001',
    'ttlSeconds' => 900,              // 60-86400, never past the mandate's validity
    'idleTimeoutSeconds' => 300,      // 60-3600
]);
if (($opening['session']['opened'] ?? false) !== true) {
    return refuseLogin($opening['session']['reason'] ?? null);   // session_limit, catalog_version_unsupported, agent_not_verified, ...
}
// The token (ags_...) is returned ONCE. It stays on the server side: keep the
// session in your server-side store and hand the token to the agent only in the
// body of your login response. Never log it, never put it in a URL.
$sessionStore->save('customer-42', ['sessionId' => $opening['session']['id'], 'expiresAt' => $opening['session']['expiresAt']]);
respondToAgent(['sessionToken' => $opening['session']['token'], 'expiresAt' => $opening['session']['expiresAt']]);

// 2. Every agent call: the agent presents the token; verify it with the call's signature.
$evidence = $agents->verify([
    'agentProof' => ['httpSignature' => $callSignature],
    'surface' => 'api',
    'idempotencyKey' => 'balance-customer-42-0007',
    'mandateId' => '3b2e8f4a-1c5d-4e7f-9a0b-c1d2e3f4a5b6',
    'subjectRef' => 'customer-42',
    'action' => 'account.balance_read',
    'consume' => true,
    'sessionToken' => $presentedToken,
]);
if (($evidence['session']['status'] ?? null) !== 'active' || ($evidence['session']['binding'] ?? null) !== 'matched') {
    return refuseCall();   // ended, expired, not_found, or another agent holds the token
}
// (Without a mandate check: $agents->introspectSession(['sessionToken' => ..., 'agentProof' => ...]) answers the same session state.)

// 3. Logout.
$agents->endSession($opening['session']['id'], ['endReason' => 'logout']);
```

- `introspectSession(['sessionToken' => …, 'agentProof' => …])` answers
  `session` (`status` `active` | `ended` | `expired` | `not_found`, `id`,
  `mandateId`, `expiresAt`, `idleExpiresAt`, `endReason`?, `binding`?).
  `binding` (`matched`, `issuer_mismatch`, `key_mismatch`, `proof_failed`,
  `proof_missing`) is present only with `agentProof`. An unknown token and
  another merchant's token both answer `not_found`. A valid use renews the
  idle timeout.
- `verify()` with `sessionToken` neither debits nor holds the mandate unless the
  session is active and was opened by the agent that signed the call
  (`skippedReason` `session_not_active` / `session_binding_mismatch`).
- `refreshSession($sessionId, ['idempotencyKey' => …, 'ttlSeconds' => …])`
  extends an active session (the token does not change); `refreshed: false`
  with `reason` is an answer, not an error. `endSession($sessionId,
  ['endReason' => …])` is idempotent (`ended: false` when already over);
  `endReason` is `logout` (default) or `ended_by_merchant`. Revoking the
  mandate ends its sessions.
- `agentMandates->listSessions($mandateId, ['status' => …, 'limit' => …,
  'cursor' => …])` lists the sessions of a mandate, newest first; a session
  view never carries the token. A session that is not found throws
  `ApiException` 404 `IdentityAgentErrorCode::SESSION_NOT_FOUND`.
- A malformed `sessionToken` is refused before sending with a
  `ConfigurationException` naming the field, never the value.

Constants (`IdentityAgentValues`): `IDENTITY_AGENT_SESSION_STATUSES`,
`IDENTITY_AGENT_SESSION_LOOKUP_STATUSES`, `IDENTITY_AGENT_SESSION_END_REASONS`,
`IDENTITY_AGENT_SESSION_REQUESTED_END_REASONS`,
`IDENTITY_AGENT_SESSION_BINDINGS`; the `auth` family (`auth.login`,
`auth.token_refresh`, `auth.logout`, `auth.signup`, `auth.password_reset`,
`auth.session_list`) and the nature `access` are in action catalog version 2
(`IDENTITY_AGENT_ACTION_CATALOG_VERSION`).

#### One customer's mandates (`agentMandates->search()`)

`agentMandates->search(['subjectRef' => …, 'status'?, 'issuerId'?, 'limit'?, 'cursor'?])`
lists every mandate one customer granted (delegated mandates of the same customer
included), newest first, in the same page shape as `list()`. The customer id travels
in the request body, never in a URL, and Lunixi does not store it.

```php
$page = $identity->agentMandates->search(['subjectRef' => 'customer-001', 'status' => 'active', 'limit' => 50]);
foreach ($page->items() as $mandate) { /* $mandate['id'], $mandate['agent']['issuerId'] */ }
// next page: the same request with 'cursor' => $page->nextCursor() while $page->hasMore()
```

#### Revoking all mandates and the emergency stop

`agentMandates->revokeAll()` revokes every mandate of one customer (`subjectRef`,
your customer id, hashed by the server and never stored) or of one agent
publisher (`issuerId`); send exactly one (refused with `ConfigurationException` before sending
otherwise). Each mandate is revoked like a single revoke: its open holds are
released (`releaseReason` `mandate_revoked`), its agent sessions end and its
delegated mandates are revoked too. One call handles at most 500 mandates:
repeat the same request while `hasMore` is true.

```php
$identity = $client->identity();
do {
    $result = $identity->agentMandates->revokeAll(['issuerId' => 'agent.example', 'reason' => 'publisher_incident']);
} while ($result['hasMore']);
// selector, mandatesRevoked, alreadyRevoked, reservationsReleased, sessionsEnded, processed, hasMore, batchLimit
```

The emergency stop suspends every agent operation of your account at once:

```php
$identity->agents->setEmergencyStop(['suspended' => true, 'reason' => 'suspected agent abuse']);
$stop = $identity->agents->getEmergencyStop();   // suspended, version, changedBy, changedAt, reason, history
$identity->agents->setEmergencyStop(['suspended' => false]);
```

- While it is on, no agent debit, hold, confirmation, commit, session open or
  session refresh happens: the reason is `agent_operations_suspended` (mandate
  reason, hold step outcome, `skippedReason` of verify). If you chose an agent
  policy, every preset recommends `deny` with that code alone.
- What keeps working: verify still returns evidence about who the agent is;
  ending sessions, revoking mandates and releasing holds.
- `reason` (at most 256 characters) is required when turning the stop on.
  Setting the current state again changes nothing (`changed` false).

#### Delegation chain

A mandate created with `delegation` (`allowed` true, `maxDepth`) lets its
agent hand part of it to another publisher's agent. You call
`agentMandates->createDelegation()` on behalf of the delegating agent:

```php
$parent = $identity->agentMandates->create([
    'subject' => ['type' => 'account', 'id' => 'customer-001'],
    'agent' => ['issuerId' => 'agent.example'],
    'limits' => ['perTransactionMax' => '50000', 'totalMax' => '200000', 'currency' => 'TRY'],
    'validUntil' => '2027-01-08T00:00:00Z',
    'delegation' => ['allowed' => true, 'maxDepth' => 1],
]);

$child = $identity->agentMandates->createDelegation($parent['id'], [
    'subject' => ['type' => 'account', 'id' => 'customer-001'],
    'agent' => ['issuerId' => 'booking-helper.example'],
    'limits' => ['perTransactionMax' => '10000', 'totalMax' => '30000', 'currency' => 'TRY'],
    'validUntil' => '2026-12-31T00:00:00Z',
    'agentProof' => ['httpSignature' => $httpSignature],   // the DELEGATING agent's signature, as for verify()
    'idempotencyKey' => 'delegate-0001',
]);
$chain = $identity->agentMandates->getChain($child['id']);   // mandateId, depth, ancestors, children, childrenHasMore
$children = $identity->agentMandates->list(['parentMandateId' => $parent['id']]);
```

Rules (checked by the server; `delegation` and the required fields also before sending):

- `maxDepth` is 1-3 and required with `allowed` true (not sent with false);
  it is the deepest the chain may go, the root being depth 0.
- The delegating agent's proof is verified like verify (replay-protected) and
  must be the parent's publisher; the child's publisher (`agent.issuerId`) must
  be another publisher, registered and active at your account.
- The child fits inside the parent: same customer and currency, a subset of
  the scope, every limit at most the parent's, validity inside the parent's.
  What you leave out is inherited; `confirmation` is not accepted.
- Every use of the child also counts against every ancestor; revoking a
  mandate revokes its delegated mandates.
- A broken rule raises `ApiException` 400 `identity.agent_mandate.delegation_refused`
  with `details.field` and `details.reason`
  (`IDENTITY_AGENT_DELEGATION_REFUSAL_REASONS`). The same `idempotencyKey` and
  body return the first child (`replayed` true).

A refusal by an ancestor names it in `refusedByMandateId`; new reasons are
`parent_not_active` (an ancestor is revoked, expired, exhausted or not yet
valid) and `issuer_inactive` (the publisher of the mandate or of an ancestor is
inactive at your account).

#### No-money mandates

A mandate for actions that carry no amount (data reads, access, settings) can
leave out the money limits:

```php
$identity->agentMandates->create([
    'subject' => ['type' => 'account', 'id' => 'customer-001'],
    'agent' => ['issuerId' => 'agent.example'],
    'limits' => ['maxCount' => 100],                 // or no limits at all
    'actions' => [['code' => 'account.balance_read'], ['code' => 'account.transactions_read']],
    'validUntil' => '2027-01-08T00:00:00Z',
]);
```

`actions` must then list catalog actions only (no `custom:` code) and
`confirmationAbove` / `velocity[].maxAmount` cannot be given; the server
decides whether each action carries no amount. Such a mandate refuses every
use with an amount (`amount_not_allowed`) and reads back
`limits.perTransactionMax`, `totalMax` and `currency` as null.

#### Agent history and trust layers

Verify can add two answer blocks with `include`:

```php
$evidence = $identity->agents->verify($request + ['include' => ['trust', 'agentHistory']]);
// $evidence['trust']: publisher (verified | unverified | failed), session, bodyBound, userConfirmed, history
// $evidence['agentHistory']: issuerId, firstSeenAt, lastSeenAt, last24h, last30d, windowCapped (or null)
$detail = $identity->agents->getIssuerHistory('agent.example', ['keyId' => 'agent-key-2026-01']);
// + mandateRefusals, invalidConfirmations, sessionsEnded (by reason, 24 hours and 30 days), computedAt
```

- Verified is not the same as trusted: `publisher` `verified` says the
  publisher's signature checked out, nothing more. Each layer is a separate
  fact and they are never combined into a score or a verdict.
- History is facts, not a score: counts and timestamps at your account (the
  current call excluded), at most the newest 10,000 verifications of 30 days
  (`windowCapped`). No customer data. A publisher not registered for your
  account raises `ApiException` 404 `identity.agent_history.issuer_not_found`.
- Without `include` the answer is unchanged.

#### Agent endpoint domains and the publisher directory

The host names of your MCP / API servers are accepted as the `@authority` of an
agent signature, besides the origins of your identity SDK keys:

```php
$identity->agents->addEndpointDomain(['domain' => 'mcp.shop.example']);   // added, domain
$domains = $identity->agents->listEndpointDomains();                       // items, maxItems
$identity->agents->removeEndpointDomain($domains['items'][0]['id']);
```

A domain is a host name with an optional port; no scheme, path, wildcard or IP
address (refused before sending). At most 50 per account (409
`identity.agent_endpoint_domain.limit_reached`); adding a registered domain
answers `added` false. Passkey origins are not affected.

Lunixi keeps a shared directory of known agent publishers. Enabling an entry
registers that publisher for your account without manual setup:

```php
$directory = $identity->agents->listPublisherDirectory();          // items: directoryId, displayName, issuerId, status, enabled, …
$identity->agents->enablePublisherDirectoryEntry('example-agent');   // changed, entry
$identity->agents->disablePublisherDirectoryEntry('example-agent');  // changed, directoryId
```

Enabling a suspended entry raises 409
`identity.agent_publisher_directory.entry_suspended`; a publisher you
registered manually 409 `identity.agent_publisher_directory.issuer_conflict`.
A suspended entry makes the publisher inactive for every account that enabled
it (mandates then refuse with `issuer_inactive`).

## Develop

```bash
composer install
composer test     # phpunit
composer lint     # php -l on src/
```

## Gateway contract

The request signing this SDK implements is documented in
[REST without an SDK](https://docs.lunixi.com/getting-started/sdks#rest-without-an-sdk).

### Card rewards

See [Card rewards](docs/card-rewards.md) for signed balance queries, approved reward selections on direct or split payments, and allocation reporting.
