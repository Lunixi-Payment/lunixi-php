# Changelog

## 2.21.0 — 2026-12-29

- Wallet top-ups: new `$wallet->topups->getMethods($programId)` lists the top-up methods of a program (`GET /api/v1/wallet/programs/{programId}/topup-methods`): `topupMethods` (the methods a method top-up opens: `OPEN_BANKING`, `REQUEST_TO_PAY`, `SHOPPING_LOAN`; empty when none) and `topupFormMethods` (the methods the card top-up form opens; `["CARD"]` without a setting). New `$wallet->topups->listMethodBanks(['programId' => …, 'method' => …])` lists the banks the customer can choose for a method top-up (`GET /api/v1/wallet/topups/method/banks`; `programId` and `method` required): `items` of `bankCode` and `bankName`, empty when the program does not offer the method.
- Wallet card top-ups: `$wallet->topups->startCard` takes `fundingCardId` (a saved funding card of the credited account's owner; the key also needs `wallet:enduser:manage`) and `endUserId` (that owner). A saved funding card cannot be sent with the saved-card fields (400); an unknown or removed card is 404 `WALLET_NOT_FOUND`. A new card always goes through 3-D Secure; a saved funding card may be 2D when the POS limits allow it. `force3D: true` forces 3-D Secure (`false`: 400). On the form path the answer also carries `checkoutToken` (the form session), `checkoutTokenExpiresAt` (ISO-8601; start a new top-up after it), `threeDsRequired` (true: send the card to `payments/form/3d`, false: `payments/form/2d`) and `cvcRequired` (ask for the CVC unless it is false).
- Wallet top-ups: `$wallet->topups->get` carries `operation.declineCode` on a refused top-up: the bank's reason as a normalized key (for example `INSUFFICIENT_FUNDS`, `EXPIRED_CARD`, `THREE_DS_FAILED`), `null` otherwise. `failureCode` stays as it was.
- Wallet shopping-loan top-ups: new `$wallet->topups->resendLoanVerification($operationId)` sends the verification code again (`POST /api/v1/wallet/topups/{operationId}/loan/verification/resend`, no body, no Idempotency-Key): `verificationId`, `maskedPhone`, `expiresAt`, `resendAvailableAt`. Within 60 seconds it is refused with 429 `WALLET_OTP_COOLDOWN` (`details.retryAfterSeconds`); after five codes with 429 `WALLET_OTP_RESEND_LIMIT`. `$wallet->topups->startLoan` takes `consent` (`textId` at most 128, `version` at most 32, `acceptedAt` ISO-8601 with a time zone): the consent text the customer accepted.
- New wallet values: `WalletLoanTopupErrorCode`, the error codes of the shopping-loan steps: `WALLET_LOAN_CODE_INVALID` (`details.attemptsRemaining`), `WALLET_OTP_MAX_ATTEMPTS`, `WALLET_OTP_EXPIRED`, `WALLET_OTP_NOT_FOUND`, `WALLET_OTP_COOLDOWN`, `WALLET_OTP_RESEND_LIMIT`, `WALLET_LOAN_APPLICANT_INVALID` (`details.field`), `WALLET_LOAN_NOT_ELIGIBLE`, `WALLET_OPERATION_STATE_INVALID`, `WALLET_PAYMENT_UNAVAILABLE`.

## 2.20.0 — 2026-12-27

- Payment methods: a method whose commission you pass on to the buyer now carries `pricing` when you list the methods with an amount and currency. Show `pricing.chargeAmount` and start the payment with `methodFeeQuoteToken` (direct payment and non-card split legs); `amount` stays the sale amount.

## 2.19.0 — 2026-12-27

- Wallet funding cards: new `$wallet->endUsers->startFundingCardSetup($endUserId, $request, $idempotencyKey)` starts adding a card to the end user's wallet without a charge (`POST /api/v1/wallet/end-users/{endUserId}/funding-cards/setup`, Idempotency-Key required): `buyer` and `billingAddress` required (as for a card top-up), `returnUrl` (https, at most 2048, no fragment; `setupId` and `status` are added to it) and `shippingAddress` optional. Send the customer to `url` (valid 30 minutes). The answer carries `setupId`, `status` (`PENDING`, `COMPLETED`, `FAILED`), `url`, `expiresAt`, `cardId`, `card`, `alreadySaved` (the card was already in the wallet; its existing `cardId` is returned) and `failureReason`. New `$wallet->endUsers->getFundingCardSetup($endUserId, $setupId)` (`GET /api/v1/wallet/end-users/{endUserId}/funding-cards/setups/{setupId}`; the same shape, `url` only while `PENDING`), `$wallet->endUsers->listFundingCards($endUserId)` (`GET /api/v1/wallet/end-users/{endUserId}/funding-cards`; masked cards only, with `cardStorageEnabled`) and `$wallet->endUsers->deleteFundingCard($endUserId, $cardId)` (`DELETE /api/v1/wallet/end-users/{endUserId}/funding-cards/{cardId}`). The result also comes as the new webhooks `wallet.funding_card.added` and `wallet.funding_card.failed`.
- Wallet top-ups: `$wallet->topups->startCard` takes `paymentMethods` (`CARD`, `BANK_TRANSFER`, `OPEN_BANKING`, `SHOPPING_LOAN`; at most 16) to narrow the methods the payment form opens. It only narrows the program's top-up form setting; a method the form does not offer is refused (400).
- Wallet payments: new `$wallet->payments->priceBasket($request)` gives the instant discount at the till before payment (`POST /api/v1/wallet/baskets/price`, no Idempotency-Key). Body: `amount`, `currency`, `basketItems` (checked as for a payment), the customer as `buyerWalletNo`, `buyerPhone` or `paymentCode` (only read, not used up), optional `orderDescription`. Answer: `quoteId`, `currency`, `amount`, `discountTotal`, `payableAmount`, `expiresAt` and `discounts` (`campaignId`, `amount`, `lines`). `quoteId` is `null` when no instant campaign applies; otherwise send it as `priceQuoteId` on `payments/buy`, `payments/platform/buy` or `collect` within 2 minutes, with the same customer, terminal, basket and amount (single use). Refusals: `WALLET_PRICE_QUOTE_INVALID` (422), `WALLET_PRICE_QUOTE_EXPIRED` (410), `WALLET_PRICE_QUOTE_USED` (409), `WALLET_PRICE_QUOTE_MISMATCH` (409; customer, terminal, basket or amount differs) and `WALLET_PRICE_QUOTE_NOT_FOUND` (404).
- Wallet customer portal: new `WalletPortalClient::priceQrPay($request)` prices a business dynamic QR before paying it (`POST /api/portal/v1/wallet/me/qr/pay/price`, no Idempotency-Key): `payload` and `sourceWalletAccountId` required; a static QR is refused. The answer has the shape of the till quote; pass its `quoteId` to `WalletPortalClient::payQr` as `priceQuoteId` within 2 minutes.
- Wallet coupons: new `$wallet->coupons->claimCode($campaignId, $request)` is "Get code" for a customer (`POST /api/v1/wallet/campaigns/{campaignId}/claim-code`, no Idempotency-Key, key permission `wallet:reward:event`): `programId`, `endUserId` required, `requestRef` (the same reference returns the same code) and `language` optional. Answer: `coupon` (`code`, `campaignId`, `title`, `description`, `imageUrl`, `validUntil`, `redemptionChannel`, `partnerName`) and `alreadyClaimed` (the customer was at the per-customer limit: the code they hold); no code left is 409 `WALLET_COUPON_OUT_OF_STOCK`. New webhook `wallet.coupon.claimed` (without the code). For the partner's key (permission `wallet:coupon:partner`): new `$wallet->coupons->verifyPartner($request)` checks a partner coupon code without using it (`POST /api/v1/wallet/coupons/partner/verify`, no Idempotency-Key) and `$wallet->coupons->redeemPartner($request, $idempotencyKey)` marks it as used (`POST /api/v1/wallet/coupons/partner/redeem`, Idempotency-Key required). Body: `programId`, `couponCode`; `partnerReference` (your order or receipt number) optional on redeem. The coupon carries `couponCode`, `campaignId`, `campaignName`, `partnerName`, `status` (`VALID`, `REDEEMED`, `EXPIRED`, `INACTIVE`, `NOT_CLAIMED`), `validUntil`, `claimedAt`, `redemptionId`, `redeemedAt` and `partnerReference`; only the partner's own codes are visible. The same code with the same reference returns the same use with `replayed: true`; another reference is 409 `WALLET_COUPON_ALREADY_REDEEMED`. `$wallet->coupons->listRedemptions($filters)` takes the `channel` filter (`APP`, `QR`, `API`, `PANEL`, `PAYMENT`, `PARTNER`).
- Wallet campaigns: new calculator types `nth_item_discount`, `fixed_price` and `bundle` work on the basket lines (cashback only). Campaigns take `applyMode` (`CASHBACK`, `INSTANT`; `INSTANT` discounts at the till through the basket quote), `rewardSpendScope` (spendable rewards only: `categories`, `merchants`, `storeCodes`), `redemptionChannel` (coupon campaigns only, fixed at creation: `WALLET`, `PARTNER`) and `partnerName` (required with `PARTNER`); reads carry `redemptionChannel` and `partnerName`. Templates take `basketMatch` (the campaign product) and `rewardBasketMatch` (the reward product of a bundle). Campaign versions take `rewardSpendScope` (not inherited from the previous version; on a change, leave it out to keep it, `{}` removes it) and `applyMode`.
- Wallet payment refunds: the `$wallet->payments->refund` answer carries `customerRefundAmount` (`customerCashAmount` to the main balance, `customerRewardAmount` to the reward balance), `discountRefundAmount` (to the discount's payer) and `totalCustomerRefunded` (every refund summed); `refundedAmount` includes the coupon or points discount. They are `null` on an old refund whose split cannot be proven. `$wallet->endUsers->getBalances` rows carry `rewardScopes` (`amountMinor`, `categories`, `merchantIds`, `storeCodes`, `earliestExpiresAt`): the part of `rewardSpendableMinor` spendable only there.
- New wallet values: `WalletPriceQuoteErrorCode`, `WalletCampaignCalculatorType`, `WalletCampaignApplyMode`, `WalletCouponRedemptionChannel`, `WalletPartnerCouponStatus`, `WalletFundingCardSetupStatus`, `WalletFundingCardFailureReason`, `WalletTopupFormMethod`.

## 2.18.0 — 2026-12-22

- Wallet payments: new `$wallet->payments->platformBuy($request, $idempotencyKey)` starts a platform payment (`POST /api/v1/wallet/payments/platform/buy`, Idempotency-Key required, key permission `wallet:payment:platform`): the buyer pays any business wallet of the program, named by your own customer id of the business (`businessExternalCustomerId`, required, 1-128; a business wallet in the buyer's program). The buyer is `buyerExternalCustomerId` (at most 128), `buyerWalletNo` or `buyerPhone`. The rest of the body and the answer are those of `payments/buy`; `cashierRef` and `businessAccountId` are refused (400). Approve with the payment approve route (`wallet:operation:intervene`); with `wallet:payment:platform` the refund route works only on payments started this way.
- Wallet transfers: new `$wallet->transfers->resendW2WOtp($operationId, $request)` sends the code of a W2W transfer again (`POST /api/v1/wallet/transfers/w2w/{operationId}/otp/resend`, no Idempotency-Key): `endUserId` required, `otpDestination` (at most 255; the first send's) and `locale` (at most 16) optional. Only for transfers started with the merchant API that still wait for the code; the channel and the destination stay as on the first send, a send before the cooldown or after the most sends is refused, and the previous code stops working. Answer: `operationId`, `otpChannel`, `destinationMasked`, `expiresAt`, `resendAvailableAt`.
- Wallet transfers: new `$wallet->transfers->cancelW2W($operationId, $request)` cancels a W2W transfer the customer abandons (`POST /api/v1/wallet/transfers/w2w/{operationId}/cancel`, no Idempotency-Key, key permission `wallet:operation:intervene`): `endUserId` required. Only a transfer started with the merchant API that is not completed (`INITIALIZED`, `CHALLENGED`) can be cancelled; a completed or held one is refused with `WALLET_OPERATION_STATE_INVALID`. The transfer becomes `FAILED` with `failureCode` `WALLET_TRANSFER_CANCELLED`, the reserved limit is released at once and `wallet.transfer.failed` is sent; no money moves. A repeat returns the same answer (`operationId`, `status`, `failureCode`).
- Wallet operations: `$wallet->operations->list($filters)` takes `createdFrom` (inclusive) and `createdTo` (exclusive), ISO 8601; `orderRefPrefix` (start of `orderRef`, case-sensitive, at most 128 characters); and `idempotencyKey` (the exact Idempotency-Key of the request that opened the operation, at most 128 characters) to find a request whose answer was lost. An empty list means no operation was opened with that key yet; the request may still be in progress.
- Wallet end users: `$wallet->endUsers->create` accepts a `BUSINESS` end user without `phone`; then `externalCustomerId` is required, `phoneMasked` is `null` in the answer and the wallet cannot be found by phone. `PERSONAL` still requires `phone`. The route table lists `phone` as optional and the SDK checks this rule before sending.
- Wallet webhooks: `wallet.topup.completed` carries `feeTotal`, `taxTotal` and `netAmount` for card, payment method and agent top-ups too (bank transfer top-ups already had them). `netAmount` is the amount credited to the wallet: `amount` − `feeTotal` − `taxTotal`, and equal to `amount` for an agent top-up (the agent pays the fee).
- Wallet top-ups: the card top-up start answer carries `paymentPageUrl` (the ready hosted payment page URL, or `null`).
- Wallet webhooks: the money events (`wallet.topup.*`, `wallet.transfer.*`, `wallet.payment.*`, `wallet.refund.*`) carry `endUserId`, `externalCustomerId`, `sourceEndUserId`, `sourceExternalCustomerId`, `destinationEndUserId` and `destinationExternalCustomerId`.

## 2.17.0 — 2026-12-21

- Wallet: a business's own campaign — the `createCampaign` route takes optional `ownerMerchantId` (a business end user of the program). The campaign is bound to that business for good: cashback / quest / coupon / event only; rules and quest steps may name only that business; cash rewards are paid only from the business's own account (`payerType: SPONSOR`); its coupon is accepted only on payments to that business (409 `WALLET_COUPON_WRONG_MERCHANT`). Campaign reads carry `ownerMerchantId`. No new routes.
- Wallet: campaigns at a business — the `listCampaigns` and `getEarnOpportunities` routes take optional `merchantId` and then return only the campaigns valid at that business.
- Wallet quests: an `OPERATION` step in `rewardConfig.steps` takes optional `merchants` (1–100 business end-user ids); only payments to these businesses count (e.g. a café stamp card: 10 drinks → 1 free).

## 2.16.0 — 2026-12-21

- Wallet customer groups: `wallet()->segments` (`list`, `listMembers`, `addMembers`, `removeMembers`) — list groups and members (cursor paged), add or remove up to 1000 customers per request on a manually managed group (required Idempotency-Key; row results `ADDED` / `ALREADY_MEMBER` / `NOT_FOUND`, `REMOVED` / `NOT_MEMBER`). Permissions `wallet:segment:read` / `wallet:segment:write`.
- Wallet loyalty: `wallet()->loyalty` (`getSummary`, `listLedger`, `redeem`) — the end user's points balance with points about to expire, tier with distance to the next tier, badges; the points ledger (cursor paged); converting points into balance on the customer's own wallet account (required Idempotency-Key). Permissions `wallet:loyalty:read` / `wallet:loyalty:redeem`.
- Wallet unified reward ledger: `wallet()->rewards->exportLedger` — every reward type (cashback, event, referral, promo credit, coupon, quest, leaderboard, badge) in one stream, amounts as minor-unit strings. Permission `wallet:report:read`.
- `WalletRoutes::ROUTES`: 8 new merchant routes (128 → 136).
- Wallet coupons and points at payment: `wallet()->payments` `request` takes optional `couponCode` and `pointsToUse` (positive integer string), `collect` takes optional `couponCode` (points are attached to the payment code by the customer; `pointsToUse` on collect is refused locally, the gateway answers 400 `WALLET_POINTS_NOT_ACCEPTED`). Both answers add `discountTotal`, `customerCharge` (taken from the buyer's balance) and `discounts` (`type` `COUPON` / `POINTS`, `code`, `points`, `amount`, `campaignId`, `status`, `refundedAmount`, `pointsRestored`); the business receives the full amount. New `quote` (`POST /payments/quote`): coupon discount, points value, remaining amount and the most points usable, nothing reserved. `get` and the operation read carry `discountAmount` and `discounts`; `wallet.payment.completed` carries `discountTotal` and `discounts` on a discounted payment, and `wallet.coupon.redeemed` for a coupon used at payment adds `channel: PAYMENT`, `operationId`, `discountAmount`, `currency`.
- Wallet campaign budget change: `wallet()->campaigns` `requestBudgetChange`, `listBudgetChanges` — request a new total budget (`newBudgetMinor`, `reason`) for a live campaign you fund yourself; another person approves it in the panel. An applied change is sent as the new `wallet.campaign.budget_changed` webhook (`previousBudgetMinor`, `totalBudgetMinor`, `budgetSpentMinor`, `requestedBy`, `approvedBy`).
- Wallet campaign announcement: `wallet()->campaigns` `getAnnouncement`, `setAnnouncement`, `removeAnnouncement`, `previewAnnouncement` — a message sent once when the campaign first goes live (`channels` `IN_APP` / `EMAIL` / `SMS`, `audience` `CAMPAIGN_ELIGIBLE` / `SEGMENT` with `segmentId`, `title`, `body`), changeable only before that, and the consenting audience estimate. Permission `wallet:campaign:api`.
- Wallet campaign announcement scheduling: `wallet()->campaigns` `setAnnouncement` and `previewAnnouncement` accept an optional `sendAt` (ISO 8601 with a time zone). Without it the announcement is sent when the campaign first goes live, as before; with it, at the later of first go-live and `sendAt`. `sendAt` must be in the future, before the campaign end and at most 365 days after the campaign start; preview only checks its format. The announcement read carries `sendAt` (`null` = on go-live). No new routes.
- `WalletRoutes::ROUTES`: 7 new merchant routes (136 → 143).
- Wallet end user close / reopen: `wallet()->endUsers` `close`, `reopen` — close an end user (every balance must be zero and nothing pending: 409 `WALLET_BALANCE_NOT_ZERO` / `WALLET_ENDUSER_PENDING_OPERATIONS`; pending rewards are taken back) and reopen a CLOSED one when the customer comes back, optionally linking a new `externalCustomerId`. Both require an Idempotency-Key. Permission `wallet:enduser:manage`.
- Wallet reward history: `wallet()->rewards` `listHistory` — the end user's reward movements (cashback, event, referral, promo credit, coupon, quest, leaderboard), newest first and cursor paged; filters `language`, `limit` (1-100), `cursor`, `kinds` (comma-separated). Permission `wallet:enduser:read`.
- Wallet campaigns: `wallet()->campaigns` `resume` resumes a paused campaign on its approved version (409 `WALLET_CAMPAIGN_ENDS_AT_PASSED` / `WALLET_CAMPAIGN_BUDGET_EXHAUSTED`); `updateCouponPaymentSettings` turns payment-time use of a coupon campaign's coupons on or off (`usableAtPayment`, optional `minPaymentAmountMinor`), also on a live campaign. Permission `wallet:campaign:api`.
- Wallet reward event types: `wallet()->rewards` `listEventTypes` takes a `status` filter (`ACTIVE`, `DISABLED`, `ARCHIVED`; all when omitted). An event for an archived type is refused, 409 `WALLET_REWARD_EVENT_TYPE_ARCHIVED`.
- Wallet referral invite SMS: `wallet()->referrals` `createInvite` takes optional `sendSms` and `language`; with `sendSms` Lunixi sends the invite SMS through the SMS provider your business set up in the panel and the answer's `smsStatus` is `QUEUED` (`null` without it). Without a provider the invite is not recorded (422 `WALLET_REFERRAL_SMS_PROVIDER_NOT_CONFIGURED`); other refusals are `WALLET_REFERRAL_SMS_*`. `getSummary` answers `rewardAvailable` (the referral campaign is live and has budget left).
- 409 `WALLET_ENDUSER_EXISTS` (end user create and reopen): `ApiException::getResponseBody()['details']` carries the `endUserId`, `status` and `matchedBy` of the end user that was found.
- New wallet webhooks `wallet.card.refunded`, `wallet.reward.released_to_balance`, `wallet.reward.held_balance_cap`, `wallet.reward.balance_cap_released`, `wallet.campaign.paused_budget_exhausted`, `wallet.campaign.resumed_budget_available`, `wallet.referral.invite_sms_sent`, `wallet.referral.invite_sms_failed`: verified with the existing webhook signature helper; no new constants.
- `WalletRoutes::ROUTES`: 5 new merchant routes (143 → 148).

## 2.15.0 — 2026-12-20

- Wallet rewards: 62 new merchant routes in `WalletRoutes::ROUTES` (66 → 128) and seven resources: `wallet()->rewards()`, `promoCredits()`, `referrals()`, `coupons()`, `quests()`, `leaderboards()`, `campaigns()`. Event rewards (report an event — the same `eventId` again answers `replayed: true` —, dry-run, attestation, cancel, event/award/grant lists and grant export), promo credit (grant with a required Idempotency-Key, list, reverse), referrals (the end user's code and invites, code check before sign-up, attach, funnel, top referrers, lists), coupons (redeem with a required Idempotency-Key, the end user's coupons, coupon codes, code QR, redemptions), quests, leaderboards and the end user's earn opportunities.
- Wallet campaigns through the API (permission `wallet:campaign:api`, no money movement): templates, create / copy / version / submit, status, display, engagement settings, business-funded budget (sponsor activation, one-time code confirm / resend / cancel, budget increase / decrease) and the engagement report. Approval stays in the panel.
- Wallet top-ups by open banking, request-to-pay or shopping loan: `wallet()->topups()->startMethod()`, `startLoanVerification()`, `getLoanOffers()`, `startLoan()` (method and loan start take a required Idempotency-Key).
- Wallet end users: `createEndUser` accepts `referralCode` (the code the customer signed up with) and `deviceRef` (your device reference for referral abuse checks).
- Reward webhooks (`wallet.reward.*`, `wallet.promo.*`, `wallet.referral.*`, `wallet.coupon.redeemed`, `wallet.quest.completed`, `wallet.leaderboard.closed`, `wallet.campaign.*`) are verified with the existing webhook signature helper; no new constants.

## 2.14.0 — 2026-12-17

- Wallet payments: `payments.refund` now refunds a wallet payment in full or in part. Without `amount` and `items` the remaining amount is refunded; `amount` refunds part of it, at most the unrefunded amount. Each call with a new idempotency key is a new refund; the same key returns the same refund (`replayed: true`).
- Wallet payments: optional `items` (`[{ lineNo, amount?, quantity? }]`, at most 200) names the returned basket lines of a payment made with a basket; without `amount`, the amount is their sum. A line's `amount` defaults to its price share of `quantity`, else to the line's unrefunded rest; a line or quantity beyond what is left is 400 `WALLET_VALIDATION`.
- Wallet payments: the payer's fee, tax and the commission go back in proportion to each refund. The payment stays `COMPLETED` until the last refund, which makes it `REVERSED` (and sends `wallet.payment.reversed` as before).
- Wallet payments: the refund answer now carries `refundId`, `totalRefunded`, `remainingAmount` and `items`; `refundedAmount` is this refund's amount. A partial amount is no longer refused with `WALLET_REFUND_PARTIAL_UNSUPPORTED`.
- Webhooks: new event `wallet.payment.refunded` for every refund (`refundId`, `amount`, `feeReversed`, `taxReversed`, `commissionReversed`, `totalRefunded`, `remainingAmount`, `fullyRefunded`, `items`, `orderRef`).
- Wallet operations: a wallet payment row carries `refundedAmount`, the total refunded so far.

## 2.13.0 — 2026-12-17

- Wallet payments: new `$wallet->payments->refund($operationId, $request, $idempotencyKey)` refunds a completed wallet payment in full (`POST /api/v1/wallet/payments/{operationId}/refund`); the amount, the payer's fee and the commission go back and the payment becomes `REVERSED`. `amount` (must equal the paid amount; a smaller one is 422 `WALLET_REFUND_PARTIAL_UNSUPPORTED`), `currency` and `orderRef` are optional checks, `reason` is optional. The idempotency key is required and is the refund's identity: retry with the same key; a repeat returns `replayed: true`. Send it with the key of a terminal bound to the business account that received the payment; another business account's key gets 404.
- Wallet operations: operation rows (`GET /api/v1/wallet/operations`, the single operation read and the export) now carry `sourceNameMasked`, the sender's masked name in the same format as `destinationNameMasked`; it is set on `W2W_TRANSFER` and `PAYMENT_BUY`, carries the wallet program's trading name on `REFUND_CREDIT` and `FEE_GOODWILL_CREDIT`, and is `null` on top-ups and for users without a name. Rows are returned as JSON objects, so no code change is needed to read it.

## 2.12.0 — 2026-12-16

- Wallet operations: new list filter `participantWalletAccountId` on `GET /api/v1/wallet/operations` returns the operations whose source OR destination account is that account, both directions in one list, newest first, with one `nextCursor`; a transfer between the same account is returned once. Read the direction from each row's `sourceWalletAccountId` / `destinationWalletAccountId`.
- Wallet operations: `participantWalletAccountId` cannot be combined with `endUserId`, `walletAccountId` or `destinationWalletAccountId` (400 `WALLET_VALIDATION`); those filters keep their one-sided meaning.
- Wallet customer portal: `me/operations` (and its export) now lists the operations the customer received as well as sent; a received row appears once its money has moved (`COMPLETED`, `REVERSING`, `REVERSED`), carries `direction: "INCOMING"` and only `id`, `operationType`, `status`, `destinationWalletAccountId`, `asset`, `amount`, `paymentPurpose`, `createdAt`, `updatedAt`.

## 2.11.0 — 2026-12-16

- Breaking (wallet payments): `basketItems` is now required on wallet payment requests (`POST /api/v1/wallet/payments/buy`) and on collections by payment code (`POST /api/v1/wallet/collect`); a call without a basket is refused before it is sent, and the gateway answers it with 400 `payment.order.field_required` and books nothing.
- Wallet basket: 1 to 200 items whose `price` values (line totals, minor units) add up to `amount`; shipping is an item too. An item is the card basket item (`id`, `name`, `price`, `category1`, `itemType`, optional `category2`, `productCategory`) plus optional `quantity` (decimal string, at most 3 fraction digits), `unit` (`PIECE`, `KG`, `G`, `L`, `ML`, `M`, `HOUR`, `DAY`, `MONTH`, `SERVICE`), `unitPrice`, `discountAmount`, `vatRate`, `vatAmount`, `sku`, `barcode`, `description`, `imageUrl` and `productUrl` (https only); with `unitPrice`, `price` must equal `unitPrice` × `quantity` − `discountAmount`.
- Wallet basket: optional `orderDescription` (at most 140 characters, only with `basketItems`) is the order title on the buyer's approval screen, receipt and operation lists.
- Wallet QR: creating a `MERCHANT_DYNAMIC` QR requires `basketItems` (kept with the QR and copied to the payment); a basket on any other QR type is refused with 400 `WALLET_BASKET_INVALID`.
- Wallet answers: payment and operation details carry `basketItems` (each item with `lineNo`), `orderDescription`, `basketItemCount` and `basketDigest`, all `null` without a basket; operation lists carry `orderDescription` and `basketItemCount`.
- Wallet webhooks: `wallet.payment.completed`, `wallet.payment.failed` and `wallet.payment.reversed` carry the basket; a basket larger than 32 KB is sent as its summary (`orderDescription`, `basketItemCount`, `basketDigest`) with `basketTruncated: true`, and a refund carries the summary only.
- New wallet values: basket units, basket error codes (`WALLET_BASKET_REQUIRED`, `WALLET_BASKET_INVALID`, `WALLET_BASKET_TOTAL_MISMATCH`, `WALLET_BASKET_TOO_LARGE`) and the basket item field list.
- Wallet basket: the item fields, formats and the total are checked before the call is sent.

## 2.10.0 — 2026-12-14

- Wallet fee rules: the fee quote takes the customer and the context of the fee rules — optional `endUserId`, `rail` (`FAST`, `EFT`, `HAVALE`), `recipientType` (`PERSONAL`, `BUSINESS`) and `merchantEndUserId`. The answer adds why the fee applies: `appliedRuleKey`, `appliedRuleName` (the rule's name from the panel, fine to show the customer), `resultKind`, `tariffFee` (the default fee without the rule), `clamp` and the customer's remaining free allowance `allowance` (`unit`, `period`, `limit`, `remaining`, `partial`). The wallet-to-wallet, IBAN and bank withdrawal quotes carry the same fields.
- Wallet: the quote with `endUserId` returns a signed `feeQuoteToken` (valid 10 minutes); send it back as `feeQuoteToken` when starting a wallet-to-wallet transfer, an IBAN transfer or a bank withdrawal (and on the customer portal's wallet-to-wallet start). If the fee changed before the customer confirmed, the start is refused and no money moves: quote again, show the new fee and ask the customer again — never retry silently. `scheduleVersionId` keeps working for integrations that do not send the token.
- Wallet: operations carry `initiationChannel`, `feeRuleName` and `feeResultKind`; fees can be defined for 15 movements (new: ATM and QR cash withdrawal, bank transfer top-up, bulk payout to a wallet / to an IBAN, crypto swap and transfer, card spending `CARD_AUTH`); operation type `FEE_GOODWILL_CREDIT` is a fee refund. Bulk payouts carry `feeTotalMinor` / `taxTotalMinor` (batch) and `feeTotal`, `taxTotal`, `feeRuleName`, `feeResultKind` (item); a batch with fees whose balance does not cover amounts + fees + taxes is not approved (422 `WALLET_BULK_INSUFFICIENT_FUNDS`, `details`: `requiredMinor`, `availableMinor`, `shortfallMinor`, `amountMinor`, `feeTotalMinor`, `taxTotalMinor`, `currency`). The `wallet.topup.completed` event of a bank transfer top-up carries `feeTotal`, `taxTotal` and `netAmount`. The commission view adds `matrixSchema`, `rules`, `effectiveFrom`, the `SCHEDULED` status, `programId` and `scheduledVersion`.
- Wallet portal answers no longer carry internal fields: `failureReason` (use `failureCode`), `fraudDecision`, `fraudTraceId`, `commissionTotal`, `commissionScheduleVersionId`, `scheduleVersionId` and `ledgerTxnRef` of operations, `agentId`, `bankStatus`; `reason` / `actor` of the operation history; `ledgerTxnRef` / `programId` of receipts; `expenseAmount` of the fee quote. The portal quote adds `appliedRuleName`, `feeReason`, `feeQuoteToken` and `allowance`.
- New wallet values: `WalletFeeOperationType` (15 movements), `WalletOperationType`, `WalletFeeResultKind`, `WalletFeeReason`, `WalletFeeRail`, `WalletFeeRecipientType`, `WalletFeeClamp`, `WalletFeeAllowanceUnit`, `WalletFeeAllowancePeriod`, `WalletInitiationChannel`, `WalletFeeErrorCode`; `WalletFeeErrorCode::isRequoteRequired($code, $message)` tells a refused start whose fee changed from other refusals.
- Wallet card spending fee: a card spend's movement carries `feeTotal`, `taxTotal`, `totalCharge`, `feeStatus` (`NONE`, `RESERVED`, `CHARGED`, `RETURNED`), `appliedRuleName` and `resultKind` (customer portal card movements). A fee refund credit (`FEE_GOODWILL_CREDIT`) carries `paymentPurpose` `FEE_REFUND:<movement>` and `destinationRef` = the record the fee was taken on. Portal crypto answers no longer carry `providerCode` and add `grossToAmount`, `feeAsset`, `feeTotal`, `taxTotal`, `appliedRuleName`, `resultKind`; portal bill payments no longer carry `providerRef`.
- New: `WalletCardFeeStatus`, `WalletFeeErrorCode::BULK_INSUFFICIENT_FUNDS_DETAIL_FIELDS` (the `ApiException` response body), `WalletFeeRefund::movementOf($paymentPurpose)`.
- Behaviour change (wallet card top-up): `totalCharge` of a card top-up operation (`TOPUP_CARD`) is now the amount charged to the card, equal to `amount`; the fee and its tax come out of the money added to the wallet (credited = `amount` − `feeTotal` − `taxTotal`). It used to be `amount` + `feeTotal` + `taxTotal`. Example: a 100.00 top-up with a 2.00 fee has `amount` `10000`, `feeTotal` `200`, `totalCharge` `10000`, and the wallet receives 98.00. Operations recorded before the change keep the old value. `totalCharge` of a fee quote (fee + tax) is unchanged. No SDK code changed.
- Wallet fee quote for card spending: the fee quote (`POST /fees/quote`) accepts the optional `merchantCode` (the merchant's 4-digit category code), `spendRegion` (`DOMESTIC`, `INTERNATIONAL`) and `cardEntryMode` (`CONTACTLESS`, `CHIP`, `ECOMMERCE`, `OTHER`) with `operationType` `CARD_AUTH`, so the quote is the fee a real card spend would be charged. A field left out counts as not provided with the spend (a fee rule that looks at it does not apply); with another `operationType` the gateway refuses these fields (400 `WALLET_VALIDATION`). The customer portal quote does not take them. New: `WalletFeeSpendRegion`, `WalletFeeCardEntryMode`.
- Wallet card top-up: a top-up whose fee + tax is not less than the amount is refused before the card is charged (422 `WALLET_TOPUP_AMOUNT_TOO_LOW`; the merchant API and the customer portal answer the same). The fee quote (`POST /fees/quote`, and the customer portal quote) carries `amountTooLow` (boolean): `true` only on a `TOPUP_CARD` quote that would be refused, `false` otherwise; absent on a gateway that does not send it yet (read it as `false`). New: `WalletFeeErrorCode::TOPUP_AMOUNT_TOO_LOW`.

## 2.9.1 — 2026-12-13

- CodeIgniter example: `codeigniter4/framework` 4.7.7 (4.7.6 is withdrawn by security advisories and no longer installs). No change to the installed package.

## 2.9.0 — 2026-12-13

- `identity` analysis (`analyzeSync` / `analyze`, `AnalyzeRequest::withTelemetry()`) accepts `telemetry` (an object, forwarded as given). Put the interaction trace the Web SDK returns from `Lunixi.identity.agentSignals.snapshot()` in `telemetry.agentSignals` when your server requests the analysis, so the answer's `agent` block is filled for pages that do not call `analyze()` in the browser. `The analysis body` gains `telemetry`.

## 2.8.0 — 2026-12-09

- New `identity()->agentMandates->search(['subjectRef' => …, 'status'?, 'issuerId'?, 'limit'?, 'cursor'?])`: every mandate one customer granted (delegated mandates of the same customer included), newest first, as an `IdentityAgentMandatePage` like `list()`. The customer reference travels in the request body, never in a URL; `subjectRef` is checked like `revokeAll()`. New `IdentityAgentValues::IDENTITY_AGENT_MANDATE_SEARCH_FIELDS`. Backend not live yet.
- Fix: `identity()->analyzeSync()` and `analyze()` send a replay-protection `requestNonce`, generated at random per call unless given with the new `AnalyzeRequest::withRequestNonce()` (1-200 characters), so a default call is no longer refused with `identity.analysis.nonce_required`. Every attempt of the same call sends the same nonce (the server answers a repeat with the stored result); a nonce reused with a different body is refused (`identity.analysis.nonce_reuse`).
- New `identity()->agentMandates->revokeAll()` (exactly one of `subjectRef` / `issuerId`, `reason`?): revokes every mandate of one customer or of one agent publisher (at most 500 per call; repeat while `hasMore`). A single `revoke()` now also releases the mandate's open holds (`releaseReason` `mandate_revoked`) and revokes its delegated mandates. New `IdentityAgentValues::IDENTITY_AGENT_REVOKE_ALL_FIELDS`, `IDENTITY_AGENT_REVOKE_ALL_SELECTORS`, `IDENTITY_AGENT_REVOKE_ALL_RESULT_FIELDS`, `IDENTITY_AGENT_REVOKE_ALL_BATCH_LIMIT`, `IDENTITY_AGENT_RESERVATION_RELEASE_REASONS`.
- New `agents->getEmergencyStop()` / `setEmergencyStop()` (`suspended`, `reason` required when turning it on). While on, no agent debit, hold, confirmation, commit, session open or refresh happens (`agent_operations_suspended`, added to the mandate reasons, hold outcomes, skip reasons and recommendation reason codes); verify still returns evidence.
- Delegation chain: mandates accept `delegation` (`allowed`, `maxDepth` 1-3); new `agentMandates->createDelegation($mandateId, $request)` (the delegating agent's `agentProof` and an `idempotencyKey` are required, `confirmation` is refused) and `agentMandates->getChain($mandateId)`; `agentMandates->list()` accepts `parentMandateId`. New mandate reasons and hold outcomes `issuer_inactive`, `parent_not_active`; `IdentityAgentErrorCode::MANDATE_DELEGATION_REFUSED` with `IDENTITY_AGENT_DELEGATION_REFUSAL_REASONS`.
- No-money mandates: `limits` (or its money members) may be left out when `actions` lists only catalog actions; such a mandate refuses a use with an amount (`amount_not_allowed`) and reads its money limits back as null.
- `agents->verify()` accepts `include` (`trust`, `agentHistory`); new `agents->getIssuerHistory($issuerId, ['keyId' => …])`.
- New `agents->listEndpointDomains()`, `addEndpointDomain()` (checked before sending with the server's rules), `removeEndpointDomain()`, and `agents->listPublisherDirectory()`, `enablePublisherDirectoryEntry()`, `disablePublisherDirectoryEntry()`. New `IdentityAgentErrorCode` constants for the history, endpoint domain, publisher directory, policy and registry errors.
- `identity()->agentMandates->create()` (and `createConfirmationChallenge()`) accept `integrity` (`requireBodyBound`) and `actions[].requireBodyBound`: the mandate is then neither debited nor held for an agent call whose signature does not cover the request body (new mandate reason `body_not_bound`). New `IdentityAgentValues::IDENTITY_AGENT_MANDATE_INTEGRITY_FIELDS`, `IDENTITY_AGENT_MANDATE_ACTION_FIELDS`; `IDENTITY_AGENT_RECOMMENDATION_REASON_CODES` gains `body_not_bound` (policy `strict`).
- `agents->commitReservation()` accepts `currency`, `action`, `recipientRef` and `agentKeyId`; each one sent must match the hold (new outcomes `currency_mismatch`, `action_mismatch`, `recipient_mismatch`, `agent_key_mismatch`; the hold stays open).
- `agents->createReservationConfirmationChallenge($reservationId, ['recipientDisplay' => …])`: a masked recipient (1-128 characters, at most 6 digits; refused before sending otherwise) that comes back in `statement.recipient`. The answer carries `serverNonce`, `contextDigest`, `context` and `statement`; show the statement verbatim before the passkey prompt. New `ConfirmationChallenge::verify()`, `contextDigest()`, `derive()`; new constants `IDENTITY_AGENT_RESERVATION_CHALLENGE_FIELDS`, `IDENTITY_AGENT_CONFIRMATION_CONTEXT_FIELDS`, `IDENTITY_AGENT_CONFIRMATION_STATEMENT_FIELDS`, `IDENTITY_AGENT_RECIPIENT_DISPLAY_MAX_LENGTH`, `IDENTITY_AGENT_RECIPIENT_DISPLAY_MAX_DIGITS`, `IDENTITY_AGENT_CONFIRMATION_CONTEXT_VERSION`.
- New `agents->getReservationReceipt($reservationId)`: the transaction receipt of a committed hold; `IdentityAgentErrorCode::RECEIPT_NOT_FOUND`.
- New agent sessions: `identity()->agents->openSession()` (the agent logs in with the customer's mandate; the answer carries `session` with `opened: true`, `id`, `mandateId`, `token`, `tokenReturned`, `expiresAt`, `idleExpiresAt`, or `opened: false` with `reason`; the token is returned once), `agents->introspectSession()`, `agents->refreshSession()`, `agents->endSession()` and `agentMandates->listSessions()`. A malformed session token is refused before sending, naming the field only.
- `agents->verify()` accepts `sessionToken`; the answer then carries `session` (`status`, `binding`) and the mandate is debited or held only for an active session opened by the agent that signed the call (new skip reasons `session_not_active`, `session_binding_mismatch`; opening adds `session_limit`, `catalog_version_unsupported`). `agents->listVerifications()` accepts a `sessionId` filter and records carry `sessionId`.
- Action catalog version 2: `IdentityAgentValues::IDENTITY_AGENT_ACTION_CATALOG_VERSION` is 2, new family `auth` (`auth.login`, `auth.token_refresh`, `auth.logout`, `auth.signup`, `auth.password_reset`, `auth.session_list`) and nature `access`. New constants `IDENTITY_AGENT_SESSION_STATUSES`, `IDENTITY_AGENT_SESSION_LOOKUP_STATUSES`, `IDENTITY_AGENT_SESSION_END_REASONS`, `IDENTITY_AGENT_SESSION_REQUESTED_END_REASONS`, `IDENTITY_AGENT_SESSION_BINDINGS` and the session field lists; `IDENTITY_AGENT_RECOMMENDATION_REASON_CODES` gains `session_not_active` and `session_binding_mismatch`; `IdentityAgentErrorCode` gains the `identity.agent_session.*` codes.
- `identity.agentMandates.create` no longer accepts `agent.actorId`: a mandate is granted to the publisher's agent, and the server refuses the field. The SDK refuses it before sending (also in `agentMandates->createConfirmationChallenge()`); `agent.actorId` may still be present on mandates created before this change.

## 2.7.0 — 2026-12-08

- New `identity.agentConfirmationKeys` (`register`, `list`, `revoke`): register the public key of a user's passkey so that the user's confirmation of an agent mandate or of a held amount can be verified.
- New `identity.agentMandates.createConfirmationChallenge` and `identity.agents.createReservationConfirmationChallenge`: a single-use challenge for the passkey prompt. `identity.agentMandates.create` and `identity.agents.commitReservation` accept `confirmation` (the passkey assertion). When a mandate asks for the user's confirmation, a commit without it answers `confirmation_required` and the hold stays open; a one-step debit is refused with `confirmation_required`.
- New `identity.agentMandates.listReservations`: the holds of a mandate with their state.
- New `identity.agents.confirmReservation`: verify the user's passkey confirmation of a held amount before your tool runs; the hold stays open and can still be released. Its answer is `confirmed` (an already confirmed hold answers `confirmed` with `applied: false`), `confirmation_invalid`, `reservation_expired`, `reservation_committed` or `reservation_released`; a confirmed hold commits without an assertion. Every step answer (commit, confirm, release) carries `userConfirmed`; `agent.mandate.userConfirmed` in the verification evidence is true for a mandate confirmed with a passkey. PHP: `$client->identity()->agents->confirmReservation($reservationId, ['confirmation' => …, 'idempotencyKey' => …])`, `IdentityAgentValues::IDENTITY_AGENT_RESERVATION_CONFIRM_FIELDS`; `IDENTITY_AGENT_RESERVATION_OUTCOMES` gains `confirmed`.
- `identity.agents.verify` accepts `agentProof.httpSignature.contentDigest` and `bodyDigest` (the agent's signature can cover the request body) and answers `bodyBound`; a `contentDigest` helper builds the digest of the body you received.
- New `identity.agents.getPolicy`; when you chose an agent policy in the panel, `identity.agents.verify` answers `recommendation` (`allow`, `deny` or `require_confirmation` with reason codes). It is advice about the agent's call: your own rule still decides.
- New `identity.agents.listVerifications` and `identity.agents.getVerification`: the durable record of every agent verification.
- A mandate limited to one agent actor (`agent.actorId`) now refuses a call that does not present that actor (`agent_mismatch`).
- PHP: `$client->identity()->agentConfirmationKeys` (`IdentityAgentConfirmationKeysClient`), `ContentDigest::of($body)`; list calls return `IdentityAgentMandatePage`. New `IdentityAgentValues` lists `IDENTITY_AGENT_RECOMMENDATION_DECISIONS`, `IDENTITY_AGENT_POLICY_PRESETS`, `IDENTITY_AGENT_RECOMMENDATION_REASON_CODES`, `IDENTITY_AGENT_CONFIRMATION_REASON_CODES`, `IDENTITY_AGENT_CONFIRMATION_ALGORITHMS`, `IDENTITY_AGENT_CONFIRMATION_KEY_STATUSES`, `IDENTITY_AGENT_CONTENT_DIGEST_ALGORITHMS`, `IDENTITY_AGENT_CONTENT_DIGEST_REASON_CODES`, `IDENTITY_AGENT_HTTP_SIGNATURE_FIELDS`, `IDENTITY_AGENT_CONFIRMATION_FIELDS`, `IDENTITY_AGENT_CONFIRMATION_KEY_REGISTER_FIELDS`, `IDENTITY_AGENT_CONFIRMATION_KEY_PUBLIC_KEY_FIELDS`; `IDENTITY_AGENT_MANDATE_REASON_CODES` gains `confirmation_required`, `IDENTITY_AGENT_RESERVATION_OUTCOMES` gains `confirmation_required` and `confirmation_invalid`; `IdentityAgentErrorCode` gains the confirmation key, confirmation, verification record and policy codes.

- `identity.agents.verify` accepts `reserve` (hold the amount or count instead of debiting it), `reserveTtlSeconds` (10–900, default 300), `action` (what the agent is about to do, e.g. `transfer.fast` or `custom:<name>`) and `argumentsDigest` (binds the hold to the exact tool arguments). The answer carries `mandateReservation` with the `reservationId` and its expiry.
- New `identity.agents.commitReservation` and `identity.agents.releaseReservation`: confirm the hold once your tool succeeded, give it back when it failed or your own rule refused. A hold that is neither confirmed nor released is given back when it expires.
- `identity.agentMandates.create` accepts `actions` (allowed action types, each with its own limits and a "user confirmation required" flag), `tools`, `audience`, `velocity` (limits per time window) and `confirmationAbove`. Mandates without these fields behave as before.
- `agents.verify` context accepts `accountRef`, `lookbackDays`, `instrumentRef` and `institutionRef` for actions limited by data scope or by an allow-list. `amount` is no longer required with `mandateId` when `action` is given (actions that move no money).
- New constants for the action types of catalog version 1 (accounts, transfers, payees, cards, payments, wallet, loans, investments, insurance, open banking, commercial, profile and security, support) and an `argumentsDigest` helper (SHA-256 over canonical JSON, RFC 8785; integers only — pass amounts and decimals as strings).
- Documentation fix: a mandate or reservation that is not found answers HTTP 404, not HTTP 200.
- Fraud: history import (`/api/v1/fraud/history-imports`): send up to 13 months of past events, outcome labels, block / trusted list entries and declared customer profiles before going live, so customer history, amount rules and outcome-based checks work from the first decision. Imported rows are not billed and raise no alerts. `$client->fraud()->historyImports->create(array $job, string $actorId, ?string $idempotencyKey)` (`rangeFrom`, `cutoverAt`, `kinds`, `label`), `get(string $jobId)`, `list(array $filters)` (`limit`, `cursor`, `status`), `listRejections(string $jobId, array $filters)` (`limit`, `cursor`), `recordEvents` / `recordLabels` / `recordListEntries` / `recordCustomerProfiles(string $jobId, int $batchSeq, array $rows, string $actorId, ?string $idempotencyKey)`, `upload(string $jobId, string $kind, array $rows, string $actorId, int $startBatchSeq = 1)` (splits into batches of the allowed size and sends them in order; returns `batches`, `lastBatchSeq`, the totals and every rejected row with its `batchSeq`), `seal`, `cancel`, `rollback`, `retryRebuild(string $jobId, string $actorId)`. `list` and `listRejections` return `items`, `hasMore`, `nextCursor`, `totalCount`. Writes need the `fraud:override` permission and send `$actorId` as `X-Actor-Id`; reads need `fraud:view_decisions`. A batch is identified by kind + `batchSeq`; sending the same batch again returns the stored result (`replayed: true`). A bad row is rejected with a code (`rejections[]`), the rest of the batch is kept. Unknown fields, timestamps without an offset, numeric money amounts, a job id that is not a UUID and oversized batches are rejected before sending. New constants in `Fraud\HistoryImportValues` (`HISTORY_IMPORT_KINDS`, `HISTORY_IMPORT_STATUSES`, `HISTORY_IMPORT_LABEL_OUTCOMES`, `HISTORY_IMPORT_LIST_TYPES`, `HISTORY_IMPORT_CREATE_FIELDS`, `HISTORY_IMPORT_LABEL_FIELDS`, `HISTORY_IMPORT_LIST_ENTRY_FIELDS`, `HISTORY_IMPORT_CUSTOMER_PROFILE_FIELDS`, `HISTORY_IMPORT_TIMESTAMP_PATTERN`, `HISTORY_IMPORT_LIMITS`).
- Fraud: decision warnings. `FraudDecision::warnings()` returns `FraudDecisionWarning` objects (`code()` = `field_missing`, `field()`, `affects()`) naming request fields that were missing and the check family that is weaker without them; empty when nothing is missing. Informational only: a warning never changes the decision. New constants `Fraud\DecisionWarningValues::FRAUD_DECISION_WARNING_CODES`, `FRAUD_DECISION_WARNING_AFFECTS`. No new evaluate parameters.
- Fraud: card-present (physical POS) transactions. The decision request accepts an optional `pointOfSale` object (terminal id and location, store, register, cashier, time zone, payment instrument, entry mode, cardholder verification, offline approval, fallback, card type, domestic card, terminal software version, and `original` for a refund, void or pre-authorization close) with channel `card_present` and the operation kinds `pos_sale`, `pos_preauth`, `pos_preauth_close`, `pos_void`, `pos_refund`, `pos_unmatched_refund`. Only the `pointOfSale` key set is checked locally: an unknown key fails before the request (no field exists for a card number, track data, PIN or CVV; identify the card with `payment.cardFingerprint`), while a value outside a dictionary is left to the service, which drops it without stopping the decision. New card-present value lists include the 11 event ingest types for terminal, cashier and end-of-day events (`settlement_reported`) and the flat card-present event fields. `EvaluateRequest::withPointOfSale()`, `withChannel()`, `withOperationKind()`; values in `CardPresentValues`.

## 2.6.0 — 2026-12-08

- Fraud: named lists (`/api/v1/fraud/named-lists`), referenced in rule values as `@list:<slug>`; changes reach decisions within seconds without republishing the flow. `$client->fraud()->namedLists->list(bool $includeArchived)`, `create(array $list, string $actorId)`, `update(string $listId, array $changes, string $actorId)`, `archive(string $listId, string $actorId)`, `listItems(string $listId, array $filters)`, `addItems(string $listId, array $items, string $actorId, ?bool $dryRun)`, `removeItems(string $listId, array $selection, string $actorId)`. Needs the `fraud:manage_lists` permission. Writes send `$actorId` as `X-Actor-Id` (the person making the change, written to the audit log; 1-64 characters of letters, digits and `. _ @ + -`, checked before sending). `addItems` takes up to 5,000 values per call and returns a `verdict` per row (`new`, `already_listed`, `duplicate_in_request`, `invalid` with a `reason`); a dry run writes nothing. Unknown fields, a bad slug or value kind, a list id that is not a UUID and over-long texts are rejected before sending. New constants in `Fraud\NamedListValues` (`NAMED_LIST_VALUE_KINDS`, `NAMED_LIST_ITEM_VERDICTS`, `NAMED_LIST_LIMITS`, ...).
- Identity: agent verification without a browser. `$client->identity()->agents->verify(array $request)` (`POST /api/v1/identity/agents/verify`, API key only) forwards the agent's HTTP message signature exactly as it reached your server (`agentProof.httpSignature`) and returns evidence (`verificationId`, `snapshotId`, `agent`, `mandateConsumption`, `proof`, `replayed`), not a decision. An unverified agent is an answer (`verification_failed` / `none`), not an exception. Only HTTP message signatures are accepted; `agentProof.botTrust` is refused before sending. The idempotency key travels in the body (`idempotencyKey`, 8-128 characters); the same key returns the first answer and never debits a mandate twice. `proof.token` is returned only when `proof.verifiable` is true.
- Identity: agent mandates. `$client->identity()->agentMandates->create(array $request)`, `get(string $mandateId)`, `list(array $filters)` (`IdentityAgentMandatePage`, keyset: `limit` 1-100, `cursor`, `status`), `iterate(array $filters)`, `revoke(string $mandateId, array $options)` (`/api/v1/identity/agent-mandates`). Limits are minor-unit strings (`perTransactionMax` ≤ `totalMax`, compared exactly). A mandate that is not found (HTTP 404) throws `ApiException` with status 404 and code `identity.agent_mandate.not_found`. Fields are checked before sending; errors name the field, never its value. New `IdentityAgentValues` (`IDENTITY_AGENT_VERIFY_FIELDS`, `IDENTITY_AGENT_MANDATE_CREATE_FIELDS`, `IDENTITY_AGENT_SURFACES`, `IDENTITY_AGENT_PRODUCT_CONTEXTS`, `IDENTITY_AGENT_CLASSIFICATIONS`, `IDENTITY_AGENT_MANDATE_EVIDENCE_STATUSES`, `IDENTITY_AGENT_MANDATE_STATUSES`, `IDENTITY_AGENT_MANDATE_REASON_CODES`, `IDENTITY_AGENT_CONSUMPTION_SKIP_REASONS`) and `IdentityAgentErrorCode`.

## 2.5.0 — 2026-12-07

- Payments: mobile billing approved by SMS reply. `PaymentAction::smsApproval()` → `maskedTarget`, `expiresAt` on an `APP_APPROVAL` action of `MOBILE_BILLING`: the operator sent an approval message to the buyer's line and the buyer approves by replying to it. Nothing is confirmed; follow the result with `payments.get()` or the webhook.
- `PaymentAction::handoff()` returns `['url', 'expiresAt', 'status']` or `null`: continue on phone (QR). On `REDIRECT` payments that support it, draw a QR from `url` on computers, tablets and devices; on a phone send the buyer to `redirectUrl()`.

## 2.4.0 — 2026-12-04

- Bank accounts: provider choice and feature states. `BankConnectBank::providers()` → `BankConnectProvider` (`providerCode`, `displayName`, `kind`, `capabilities`/`supports`, `onboardingMode`, `recommended`; the recommended provider first, empty for a COMING_SOON bank); the bank's `capabilities()` keeps its meaning (the recommended provider's). `BankConnectConnection::providerCode()`, `providerDisplayName()` and `capabilityStatus()` → `BankConnectionCapabilityStatus` (`capability`, `status`, `isEnabled`, `reason`, `since`); `capabilities()` now lists only the ENABLED features. New constants `BankProviderKind` (`BANK_DIRECT`, `AGGREGATOR`, `SIMULATOR`), `BankOnboardingMode` (`MANUAL`, `API`), `BankCapabilityStatus` (`ENABLED`, `DISABLED`, `SETUP_REQUIRED`, `BANK_DENIED`, `UNAVAILABLE`) and `BankCapabilityStatusReason` (`merchant_disabled`, `credential_fields`, `signing_certificate`, `provider_denied`, `not_supported_by_provider`); unknown values pass through as sent. `POS_ACQUIRING` can now be turned off. New connection status reason `provider_migrated`. Choosing or changing the provider and turning features on or off happen in the Lunixi dashboard; there are no new methods on the clients.
- Bank accounts: webhook `bank_connection.provider_changed` (product BANK_CONNECT): `BankConnectionEvents::PROVIDER_CHANGED`, `ALL_EVENTS` (`bank_connection.*`); read it with `BankConnectionProviderChanged::fromEvent()` (`previousConnectionId`, `connectionId`, `bankEftCode`, `bankName`, `previousProviderCode`, `providerCode`, `providerDisplayName`, `status`, `accountLinks` → `BankConnectionAccountLink` (`fromAccountId`, `toAccountId`, `matchedBy`: `IBAN` or `ACCOUNT_NUMBER`), `changedAt`).
- Bank accounts: new error codes `409 bank_connect.capability.disabled` (`details.capability`; transfers, exchange and POS `requestSync` when the feature is turned off), `409 bank_connect.capability.in_use_by_collection` (`details.accountIds`) and `409 bank_connect.connection.provider_not_available`.

## 2.3.0 — 2026-12-03

- Wallet: merchant-vouched customer sessions. New `$client->wallet()->customerSessions` (`WalletCustomerSessions`, key permission `wallet:customer-session:create`): `start(array $request, string $idempotencyKey, ?string $endUserIp)` (`POST /api/v1/wallet/customer-sessions`; `programId`, `externalCustomerId`, `clientInstanceId`, `clientLabel`, `locale`, `password` only to sign an activated customer in again), `resend()` (`/resend`), `complete()` (`/complete`; `code`, `newPassword` on first activation) → bound tokens, `refresh(string $refreshToken)` (`/refresh`), `revoke(array $target, string $reason)` (`DELETE`, `USER_DELETED` | `WALLET_DETACHED` | `CREDENTIALS_CHANGED`). No channel parameter anywhere: the code goes to the contact pinned at end-user creation over the platform's channel policy (`deliveryChannel` is information only); identity, tenant and channel fields are refused before sending. `$endUserIp` is sent as `X-Lunixi-End-User-Ip` (signal only). These routes are never re-sent (no merchant re-auth on 401, no 5xx retry): a second send would burn a code attempt or replay a one-time refresh token.
- Wallet: `endUsers->create()` takes `customerContact: { email }` (requires `externalCustomerId` and `accountType` PERSONAL, checked before sending). The answer adds `customerContact` (masked) and `enrollment` (`status` CREATED | ALREADY_ENROLLED | LINKED_EXISTING, `identityStatus` PENDING_ACTIVATION | ACTIVE, `attachStatus`). With `LINKED_EXISTING` the phone's existing verified identity was linked: the e-mail sent is ignored, codes go to that identity's own address and signing in needs the customer's existing wallet password.
- Wallet portal (BFF): `Wallet\Portal\WalletPortalClient::forCustomer($lunixi, $customerKey, $store, $lock)` calls the customer's own `/api/portal/v1/wallet/me/*` routes (`WalletPortalRoutes`: account, balances, wallets, limits, KYC level, operations and receipts, card top-up, W2W transfer, step-up `me/operations/{id}/step-up[/verify]` with the wallet password + operation code, payment code, payment approval, QR pay, loyalty, cashback, tier, badges, fee quote) with `Authorization: Bearer at_cust_…` and the same key's Ed25519 signature. End-user, identity, tenant, program, channel and code-destination fields are refused before sending; amounts are minor-unit strings. A 401 for an expired token is refreshed and sent once more; a wrong password or code is never retried.
- Wallet portal sessions: `CustomerSessionTokens` (`fromIssued()`, `toArray()` / `fromArray()`), `CustomerTokenStoreInterface` (the integration stores tokens encrypted), `CustomerSessionLockInterface` (the integration supplies a per-customer lock) and `CustomerSessionKeeper`: single-flight refresh per customer — the pair is re-read under the lock, a request that finds the lock held waits for the other's pair and never refreshes in parallel (a reused refresh token ends the session). `InMemoryCustomerTokenStore` / `InMemoryCustomerSessionLock` for tests and workers.
- Typed errors, all still `ApiException` (codes as auth-service produces them, `WalletCustomerErrorCode`): `WalletCustomerCredentialException` (wrong password `AUTH_INVALID_CREDENTIALS`, code `AUTH_OTP_*`, `AUTH_ACCOUNT_LOCKED` / `_NOT_ACTIVE`, `AUTH_CREDENTIAL_BINDING_MISMATCH`, `AUTH_CUSTOMER_PASSWORD_REQUIRED` / `_EXPIRED`, `AUTH_MERCHANT_SESSION_PASSWORD_NOT_EXPECTED`, the password policy codes `AUTH_CUSTOMER_PASSWORD_*`; `isPasswordPolicy()` — the code is not used up — and `requiresNewChallenge()`), `WalletCustomerSessionNotIssuedException` (503 `WALLET_CUSTOMER_SESSION_NOT_ISSUED`), `WalletCustomerSessionBindingException` (`AUTH_SESSION_BINDING_MISMATCH` / `_REQUIRED`), `WalletCustomerSessionEndedException` (`AUTH_REFRESH_REUSED`, any other 401 of a refresh), `WalletCustomerContactException` (`WALLET_CUSTOMER_CONTACT_PINNED` / `_CONFLICT`, `WALLET_ENDUSER_ATTACH_MISMATCH`, `WALLET_ENDUSER_EXISTS`), `WalletCustomerAttachUnconfirmedException` (503, send again with the same Idempotency-Key), `WalletCustomerRevokeIncompleteException` (503 `WALLET_CUSTOMER_REVOKE_INCOMPLETE`, send the same revoke again), `WalletCustomerServiceException` (`AUTH_SERVICE_UNAVAILABLE`, `AUTH_MERCHANT_SESSION_UNAVAILABLE`, `AUTH_OTP_CHANNEL_UNAVAILABLE`, `WALLET_STORE_NAME_UNAVAILABLE`, `AUTH_CUSTOMER_PHONE_VERIFICATION_UNAVAILABLE` 503, `AUTH_UPSTREAM_ERROR` 502 — `isRetryable()` — and `AUTH_INTERNAL_ERROR` 500); `WalletCustomerSessionUnavailableException` (nothing stored, or a refresh busy elsewhere incl. 409 `AUTH_REFRESH_IN_PROGRESS`; the pair is kept). A key without `wallet:customer-session:create` + `wallet:enduser:read` gets 403 `auth.permission.forbidden` (also `endUsers->create()` with `customerContact`).
- Wallet portal phone verification (for the switch of codes to SMS): `WalletPortalClient::startPhoneVerification(?string $locale, ?string $requestKey)` (`me/phone-verification/start`, optional key 16–64 `[A-Za-z0-9_-]`; `phoneVerified: true` without a code when already verified; 503 `AUTH_OTP_CHANNEL_UNAVAILABLE` while SMS is off) and `completePhoneVerification(string $challengeId, string $code)`.
- Wallet portal e-mail change (the address codes go to): `WalletPortalClient::startEmailChange(string $newEmail, string $password, string $requestKey, ?string $locale)` (`POST /api/portal/v1/wallet/auth/email-change`, wallet password, required key 16–64 `[A-Za-z0-9_-]`; a code goes to the current address, `phase: CURRENT`), `verifyCurrentEmailChange(string $changeId, string $code)` (`/current`, then a code to the new address, `phase: NEW`), `completeEmailChange()` (`/complete`; `reauthRequired: true` ends the customer's sessions and the stored session is forgotten), `resendEmailChange()`, `getEmailChange()`.
- Payments: refund to the buyer's wallet. `PaymentClient::refundToWallet(string $intentId, array $request, string $idempotencyKey)` (`POST /api/v1/payments/{id}/refund-to-wallet`, permission `payment:refund-to-wallet`, step-up, Idempotency-Key required) and the read-only `refundToWalletEligibility(string $intentId, array $request)` (`/eligibility`) → `RefundToWalletEligibility` (`eligible()`, `matchStrength()` STRONG | WEAK | NONE, `matchedBy()`, `maskedTarget()`, `defaultDestination()` always CARD, `reason()`). Bodies take only `REFUND_TO_WALLET_FIELDS` (`amount` as a positive minor-unit string — omit it for the remaining amount —, `reason`, `programId`, `customerId`) and `REFUND_TO_WALLET_ELIGIBILITY_FIELDS` (`customerId`, `programId`); any other field is refused before sending. Send your own `customerId` for a strong match; LIVE payments only, marketplace/split payments excluded. A payment paid with the wallet is refunded with `refund()`/`refundRemaining()` and only in full (`PaymentClient::WALLET_PARTIAL_REFUND_UNSUPPORTED`, `payment.refund.wallet_partial_unsupported`).
- Wallet portal end-user IP: `new WalletPortalClient($api, $keeper, $customerKey, ?string $endUserIp)` and `WalletPortalClient::forCustomer(..., ?string $endUserIp)` send the customer's IP as `X-Lunixi-End-User-Ip` on every portal call (a signal only, as `WalletCustomerSessions` does for sign-in); an IP that is not IPv4/IPv6 is refused before sending, null or '' sends none.
- `ApiClient` request options: `bearer` (a token sent instead of the merchant token; a 401 is not answered with a merchant re-auth), `reauth: false`, `endUserIp`.

## 2.2.1 — 2026-12-03

- CodeIgniter example: `codeigniter4/framework` 4.7.6 (4.7.5 is withdrawn by a security advisory and no longer installs).
- Tests: the routing pin parity check with the Node SDK runs in the Lunixi monorepo only and is skipped in this repository.

## 2.2.0 — 2026-12-03

- Bank transfers: `$client->bankConnect()->transfers()->preview(array $request)` (`POST /api/v1/bank-connect/transfers/preview`) → `BankTransferPreview` (`rail()`, `arrival()`, `receiverBank()`, `receiverIbanMasked()`, `ownAccount()`, `fastStatus()`, `notes()`); stores nothing. `create()` takes exactly one receiver — `receiverIban`, `recipientId` (a saved recipient) or `receiverAccountId` (your own account on the same connection: internal transfer) —, `receiverName` is required only with `receiverIban`, and `saveRecipient` (`['nickname' => ?string]`) saves the receiver once the bank accepts the transfer; checked before sending. `BankTransfer::plannedRail()`, `railFallbackFrom()`, `recipientId()`, `receiverAccountId()`. Saved recipients on `$client->bankConnect()->transferRecipients()` (`BankTransferRecipientClient`): `list` / `iterate` (`q`, `limit`, `cursor`), `create(['iban', 'name', 'nickname'?])` (409 `bank_connect.transfer.recipient_exists`), `update(string $recipientId, array $changes)` (`'nickname' => ''` removes it), `delete(string $recipientId)` → `BankTransferRecipient`. New constants `BankTransferArrival`, `BankFastStatus`, `BankTransferPreviewNote`; `BankTransferRoutes` gains the same five routes as the Node SDK.
- Bank accounts: POS accounts on `$client->bankConnect()->posAccounts()` (`BankPosClient`) — the bank's merchant (POS) records on connections with the new capability `BankCapability::POS_ACQUIRING`: `listAccounts` / `iterateAccounts`, `getAccount`, `listTerminals` / `iterateTerminals`, `listTransactions` / `iterateTransactions` (`terminalId`, `from`, `to` at most 92 days apart, `type`, `cardBrand`, `minAmountMinor`, `maxAmountMinor`, `provisional`), `listStatement` / `iterateStatement` (value dates `YYYY-MM-DD`, both inclusive), `getDaySummary`, `requestSync` → `BankPosAccount`, `BankPosTerminal`, `BankPosTransaction`, `BankPosStatementLine`, `BankPosDaySummary`, `BankPosSyncRequest`. New constants `BankPosTransactionType`, `BankPosRecordStatus`; webhook event `BankPosEvents::DAY_CLOSED` (`bank_pos.day_closed`, `BankPosDayClosed::fromEvent()`).

## 2.1.0 — 2026-12-01

- Auth: request signing works on hosts without the sodium extension. WordPress and other hosts then use sodium_compat, whose `sodium_memzero()` throws; `Ed25519Signer` failed there with `SignatureException`. Memory wiping is now best-effort, and signing succeeds.
- Sanction: country risk and website screening. `ScreenNameRequest::withNationality()`, `withResidenceCountry()` (a person) and `withRegistrationCountry()` (an organization), ISO 3166-1 alpha-2, compared only with the country risk lists; `ScreenResult::jurisdictionRisk()` → `JurisdictionRisk` (`ruleVersion()`, `status()`, `subjectCountries()`, `matches()` → `JurisdictionRiskMatch`, `lists()` → `JurisdictionRiskList`, `effect()`, `decisionRaised()`), plus `decision()`, `decisionReasonCode()`, `coverageReasons()`; `isClear()` is also false when the decision is `review` or `block`. New `SanctionClient::screenWebsite(string $website, array $opts)` (`POST /api/v1/sanction/screening/website`, `sanction:view_results`) → `WebsiteScreenResult` / `WebsitePublicationHit`. Bulk rows and column mapping take the same three fields (`BatchMappingField::NATIONALITY`, `RESIDENCE_COUNTRY`, `REGISTRATION_COUNTRY`). New constants `JurisdictionListCode`, `JurisdictionRiskEffect`, `JurisdictionRiskStatus`, `WebsiteMatchType`, `CoverageReason`, `BatchReasonCode::REVIEW_HIGH_RISK_JURISDICTION`; webhook event `SanctionEvents::MONITORING_JURISDICTION_RISK_FOUND` (`sanction.monitoring.jurisdiction_risk_found`).
- Sanction: `screenName()`, `screenWallet()`, `screenWebsite()`, `screenAccount()`, `screenTransaction()` and `screenPublicProcurementBan()` take an optional trailing `?string $idempotencyKey`, sent as the `Idempotency-Key` header (8–120 printable ASCII characters, checked before sending; the gateway answers 400 `sanction.idempotency_key.invalid`); without it no header is sent. A row of `getBatchResultRow()` may carry `jurisdictionRisk` (`field`, `country`, `listCode`, `listName`, `effect`, `listDate`).

- Payments: routing pin. `withRouting(RoutingPin $pin)` on `DirectMethodPaymentRequest`, `CreateIntentRequest`, `DirectPaymentRequest` (marketplace), `InstallmentOptionsRequest`, `CreatePaymentLinkRequest` (sent as `checkout.routing`; `PaymentLinkClient::update()` takes it in `checkout`) and `Subscription\CreateSubscriptionRequest`; optional `RoutingPin $routing` on `SplitPaymentRequest::addCardLeg()` / `addMethodLeg()`; raw marketplace bodies are checked too. `RoutingPin` (`provider()`, `credential()`, `fromArray()`; at least one of `providerCode` / `credentialId`, `credentialId` a uuid, mode `RoutingPinMode::PREFER` | `STRICT`) is checked before sending; a non-card block's `providerCode` must equal the pin's, `BANK_TRANSFER` takes no pin. New `$client->payments()->connections()->list(?string $paymentMethod)` (`GET /api/v1/payments/connections`, signed) → `PaymentConnectionList` / `PaymentConnection` (`pin()`). New `SubscriptionClient::updateRouting(string $id, ?RoutingPin $routing, ?string $reason)` (`POST /api/v1/subscriptions/subscriptions/{id}/routing`; null removes the pin). Results: `MethodPaymentResult::routing()`, `PaymentIntent::routing()` and an installment answer's `data` (`RoutingPinResult::fromData()`; `outcome()` may be null); `Subscription::routing()` (`SubscriptionRouting`). New constants `RoutingPinMode`, `RoutingPinOutcome`, `RoutingPinReason`, `RoutingPinErrorCode` (with `PIN_VIOLATION`), `RoutingPinMismatch` (`details.mismatch`), `PaymentConnectionStatus` (with `DELETED`, in the event only), `PaymentConnectionEnvironment`, `CreatePaymentLinkRequest::CREATE_ONLY_FIELDS` (`environment`); webhook events `PaymentConnectionEvents::STATUS_CHANGED` (`payment.connection.status_changed`, `PaymentConnectionStatusChanged::fromEvent()` with `FIELDS`) and `SubscriptionEvents::ROUTING_PIN_BLOCKED` (`subscription.routing_pin_blocked`, `SubscriptionRoutingPinBlocked::fromEvent()`).
- Sanction: bulk screening (`/api/v1/sanction/batches`) on `$client->sanction()` — `listCatalog`, `createBatch(array $request, string $actorId, ?string $idempotencyKey)`, `appendBatchRows`, `createBatchUploadSession`, `completeBatchUpload`, `uploadBatchFile(string $batchId, string $path, string $actorId)` (sha256, part PUTs to the signed storage URLs without credentials, completion), `setBatchColumnMapping`, `getBatchValidation`, `getBatchEstimate`, `submitBatch(string $batchId, string $estimateAmountMinor, string $actorId)`, `cancelBatch`, `listBatches` / `iterateBatches`, `getBatch`, `listBatchResults` / `iterateBatchResults`, `getBatchResultRow`, `getBatchReportUrl(string $batchId, string $format, ?string $lang)`, `eraseBatch`, `getBatchErasureCertificate`. Writes send `$actorId` as `X-Actor-Id` (required with an API key) and are checked against `SanctionRoutes` before sending. New constants `BatchStatus`, `BatchDecision`, `BatchRowStatus`, `BatchTier`, `BatchReportFormat`, `BatchMappingField`, `BatchReasonCode`, `BatchFailureCode`, `BatchInvalidReason`, `BatchPricingSource`; webhook events `SanctionEvents::BATCH_SCREENING_COMPLETED`, `BATCH_SCREENING_FAILED`, `BATCH_SCREENING_ERASED`.
- Fraud: `$client->fraud()->ukClaims->open(array $claim, string $actorId)` records a UK APP reimbursement claim (`POST /api/v1/fraud/uk-claims`). `$actorId` is sent as `X-Actor-Id` (the analyst recording the claim, required with an API key); unknown fields, numeric amounts and non-GBP claims are rejected before sending. New constants in `Fraud\UkClaimValues`; webhook event `FraudEvents::UK_CLAIM_DEADLINE` (`fraud.uk_claim.deadline`).
- Card rewards: signed option and balance reads, approved string-minor selections on existing direct and split card payments, and original-sale allocation reporting. Availability follows the connected payment programme.

All notable changes to `lunixi/php-sdk`.

## 2.0.1 — 2026-11-20

- `Commerce\OrderSnapshot::withBasketItems()` builds its list while checking each item (static analysis clean). The CodeIgniter and Yii samples require `lunixi/php-sdk:^2.0`, the version with the order details.

## 2.0.0 — 2026-11-20

- **Breaking — order details required.** Every payment endpoint requires the buyer, the billing address and at least one basket item; a `PHYSICAL` item also requires the shipping address (payment providers do not start a payment without them). `createIntent()`, `createMarketplaceIntent()`, `directMethodPayment()`, `SplitPaymentRequest::toArray()`, marketplace `createCheckoutIntent()` / card charges and `storeCard()` (buyer and billing address only) throw `ConfigurationException` naming the missing paths before sending. New `Payment\OrderDetails` (`ORDER_DETAILS_REQUIRED_FIELDS`, `BUYER_REQUIRED_FIELDS`, `ADDRESS_REQUIRED_FIELDS`, `BASKET_ITEM_REQUIRED_FIELDS`, `missing()`, `assertComplete()`), `OrderFieldErrorCode` (`payment.order.field_required`, `payment.order.field_invalid`), `OrderFieldReason`. Checkout intents (`createIntent()`, `createMarketplaceIntent()`, `CheckoutService::start()`) may leave out `buyer.ip`: the Lunixi form takes it from the buyer's browser (`OrderDetails::CHECKOUT_INTENT_BUYER_OPTIONAL_FIELDS`). `Buyer` no longer requires `ip` itself; the endpoint check does.
- **Breaking — payment link buyer fields.** The link page always asks all five buyer fields: `CreatePaymentLinkRequest::BUYER_FIELD_HIDDEN` and `BUYER_FIELD_OPTIONAL` are removed and `withBuyerFields()` accepts only `BUYER_FIELD_REQUIRED` (the gateway answers any other value with 400).
- `SplitPaymentRequest`: `withBuyer()`, `withBillingAddress()`, `withShippingAddress()`, `withBasketItems()`; `FIELDS` includes them. `StoreCardRequest`: `withBuyer()`, `withBillingAddress()`.
- Commerce: `OrderSnapshot::withBuyer()`, `withBillingAddress()`, `withShippingAddress()`, `withBasketItems()` (each returns a new snapshot; not part of `fingerprint()`); `CheckoutService::start()` sends them with the intent and checks them before reserving the attempt. They are not part of the attempt's request hash either: the buyer may correct a profile field or reconnect from another network between retries without stranding the attempt.
- Wallet card top-up (`startCardTopup` route): `buyer` and `billingAddress` are required, `shippingAddress` optional; a missing field is 400 `payment.order.field_required` with the paths in `details.fields`.
- **Breaking — subscription customers.** `UpsertCustomerRequest` requires `name` (`withName()`), `surname` (`withSurname()`), `email`, `gsmNumber` (`withPhone()`, now sent as `gsmNumber`), `identityNumber` (`withIdentityNumber()`) and the billing address (`withBillingAddress()`); `withShippingAddress()` is optional. `withLocale()` and `withMetadata()` are removed: the gateway never accepted these fields. New `Subscription\SubscriptionCustomerErrorCode`.

- Request to Pay (Ödeme İste) under open banking: the `OPEN_BANKING` row of `listPaymentMethods()` may carry a provider with no `bankCode` field and the inputs `iban` (`MethodInputField::TYPE_IBAN`) and `fullName`; it is not in `banks`. `withMethodFields(PaymentMethod::OPEN_BANKING, $providerCode, ['iban' => …, 'fullName' => …])` sends it. The result carries an `APP_APPROVAL` action: `PaymentAction::appApproval()` returns `bankCode`, `bankName`, `maskedIban`, `expiresAt`; no confirm is sent. No refund; not a split payment leg.

## 1.6.0 — 2026-11-16

- Commerce (`CheckoutService::reconcile`): a signed event for another payment of the same order, such as a late bank transfer the platform accepted as a new captured payment, no longer fails with "Webhook payment does not match the persisted attempt" (which made deliveries retry until dead-lettered). The SDK verifies the payment with an authenticated GET (merchant, order, currency, amount). If money was captured, `$apply` receives a `review` decision with `reviewReason` `PaymentDecision::REVIEW_LINKED_PAYMENT` (`isLinkedPayment()`); it is never `paid`, the bound attempt stays unchanged and the merchant decides. Without money the event is consumed and nothing changes. `PaymentDecision::REVIEW_ORDER_CLOSED` is for adapters that receive money for an order the store no longer accepts.

## 1.5.0 — 2026-11-15

- Para Transferi (`BANK_TRANSFER`, havale / EFT / FAST): `withMethodFields(PaymentMethod::BANK_TRANSFER, null, ['bankCode' => '0062'])` sends the `bankTransfer` block (`PaymentMethod::BANK_TRANSFER_OTHER_BANKS_CODE` `'9999'` = other banks); a provider code throws `ConfigurationException`. The result carries a `DISPLAY` action: `PaymentAction::bankTransfer()` is the transfer instruction (bank, holder name, IBAN, amount, `paymentCode`, `expiresAt`, `otherBank`). Exceptions: `PaymentClient::listBankTransferExceptions($environment, $status, $limit)`, `acceptBankTransferException($id)`, `markBankTransferExceptionRefunded($id)` (signed; decisions need `payment:refund`); constants `BankTransferException` (kinds, statuses) and `Lunixi\Sdk\Payment\BankTransferEvents` (`payment.bank_transfer.*`, not Bank Connect's outgoing-transfer events).
- Payment methods: open banking (`OPEN_BANKING`) and shopping loan (`SHOPPING_LOAN`) on `directMethodPayment()`: `withMethodFields(PaymentMethod::OPEN_BANKING | SHOPPING_LOAN, $providerCode, ['bankCode' => '0062'])` sends the `openBanking` / `shoppingLoan` block (`bankCode`: the buyer's bank from the provider's `bankCode` options). The result carries a `REDIRECT` action (`redirectUrl()`). A shopping loan needs `withBasketItems()` with 1 to 100 items (`PaymentMethod::SHOPPING_LOAN_MAX_BASKET_ITEMS`); `toArray()` throws `ConfigurationException` otherwise.
- Bank permissions: `PaymentMethodInfo::banks()` / `bank($bankCode)` return `PaymentMethodBank` (`bankCode()`, `bankName()`, `providerCode()`) for `OPEN_BANKING` and `SHOPPING_LOAN`, the banks open in the merchant's agreement permissions. Send the chosen `bankCode`; `$providerCode` may be null and the platform then picks a connected provider that offers the bank. `CheckoutFormErrorCode::BANK_NOT_ENABLED` (`payment.method.bank_not_enabled`, 422, API and form); `payment.provider.disabled_in_form` may carry `details.bankCode` in the form.
- Meal card (`MEAL_CARD`): the `mealCard` block is now accepted by `withMethodFields()`.
- `PaymentMethod::METHOD_BLOCK_FIELDS` and `DIRECT_METHOD_PAYMENT_FIELDS` include `mealCard`, `openBanking` and `shoppingLoan` (same as the Node SDK).
- Split payments: `SplitPaymentRequest::LEG_BLOCK_FIELDS` (`mobileBilling`, `wallet`, `promissoryNote`) is the leg's own block list; meal card, open banking and shopping loan are refused as a leg before sending.
- Redirect wallets (`WALLET` with `COMPAY_PAYCELL_WALLET`, `COMPAY_FASTPAY`, `COMPAY_PASSO_WALLET`) need no SDK change; README documents the flow, the `payment.provider_pending` webhook (do not deliver the order) and which methods can be refunded.

## 1.4.0 — 2026-11-12

- Basket items: optional `productCategory`, the Lunixi product category (`ProductCategory`, 40 codes, e.g. `MOBILE_PHONE`). Used by payment methods with legal installment limits (e.g. shopping loan) and other platform features. Accepted on every endpoint that takes `basketItems` (checkout intent, direct 2D/3D, marketplace); an unknown value is answered with 400, without it nothing changes. `BasketItem` used to drop the key; it now sends it (a non-empty string; `null` = not sent).
- Payment links: `PaymentLinkItem::withProductCategory()` sends `productCategory` on a link item.

## 1.3.0 — 2026-11-04

- Installment limits for one payment: `CreateIntentRequest::withEnabledInstallments(int ...$counts)` sends `enabledInstallments`, the installment counts the hosted form may offer (`withEnabledInstallments(1)` = single payment only). It only narrows your panel settings, the card and the platform maximum; without it there is no restriction.
- `InstallmentOptionsRequest::withEnabledInstallments(int ...$counts)` limits the installment table (`POST /api/v1/bin/installments`) the same way; with an `intentId` the intent's list applies first.
- Payment links: `CreatePaymentLinkRequest::withCheckout()` takes a third argument, `$enabledInstallments` (`checkout.enabledInstallments`; empty = no restriction).
- The list is checked before sending (integers 1–36, no duplicates, 1 included; `ConfigurationException` otherwise) and sent in ascending order. Rules: `EnabledInstallments`.

## 1.2.0 — 2026-11-03

- Physical POS end-of-day webhooks: `PhysicalPosEvents::SETTLEMENT_COMPLETED`, `SETTLEMENT_FAILED`, `SETTLEMENT_OVERDUE`, `SETTLEMENT_SKIPPED` (also `SETTLEMENT_EVENTS`, and in `ALL`); `PhysicalPosWebhookEvent` reads them with category `settlement` (`CATEGORY_SETTLEMENT`, `isSettlementEvent()`); they carry no `historySeq`.
- Physical POS payment webhooks: `PhysicalPosWebhookEvent::cashier()` returns the optional `{cashierId, cashierCode}` of a payment started from a device cashier session (null otherwise; the key is absent then).
- Physical POS end-of-day on `PhysicalPosClient`: `startSettlement($deviceId, ?$idempotencyKey)` (`POST /devices/{deviceId}/settlement`, `physical_pos:payments`; empty JSON object, `Idempotency-Key` sent — generated when null; `PhysicalPosWriteResult` with the `run`, 202 new / 200 replay), `listSettlementRuns()` / `iterateSettlementRuns()` (`GET /settlement-runs`; filters `deviceId`, `source`, `runStatus`, `createdFrom`, `createdTo`, `includeTotal`) and `getSettlementRun($runId)`.
- Physical POS end-of-day policy on `PhysicalPosManagementClient`: `get…`, `set…` and `clear…SettlementPolicy()` for the account, a store and a device (`GET` / `PUT` / `DELETE …/settlement-policy`; `clear…` takes an optional `?int $expectedRowVersion`, sent as a query parameter) and `getEffectiveSettlementPolicy($deviceId)`.
- Physical POS terminal payment-provider rows on `PhysicalPosManagementClient`: `listTerminalProviders()` / `iterateTerminalProviders()`, `addTerminalProvider()` (`Idempotency-Key`; 201 / 200) and `updateTerminalProvider()` (`PATCH /terminal-providers/{terminalProviderId}`).
- `createPayment()` accepts `interaction` (`INSTRUMENT_READ` | `CODE_DISPLAY`) and `terminalProviderId` for provider-collected cards such as `instrument` `MEAL_CARD`.

## 1.1.0 — 2026-11-03

- Physical POS device identity on `PhysicalPosManagementClient`: `listDeviceKeys()` / `iterateDeviceKeys()` (`GET /devices/{deviceId}/keys`, `physical_pos:view`), `revokeDeviceKey()`, `revertDeviceEnrollment()` and `revokeActivationCode()` (`physical_pos:identity`; no `Idempotency-Key`). Key ids are `pdk_…`, not UUIDs. Activation codes are not issued with an API key (panel only).

## 1.0.1 — 2026-11-01

- Correct PHP 7.4-compatible money PHPDoc and validate stdClass monetary payloads with the same strict rules as arrays.
- Remove the unreachable null-refund branch without changing explicit-null rejection; update 1.0.1 installation guidance.

## 1.0.0 — 2026-11-01

- Physical POS payment/item/filter/report money uses canonical signed64 strings; raw numeric/null amounts are rejected before HTTP, malformed monetary 2xx payment replies retain UNKNOWN semantics, and signed webhooks are checked after signature verification.

- Breaking: monetary minor units are canonical integer strings in requests, responses and platform settlement records. Numeric money is rejected; counts, rates and quantities retain their existing types.
- Use explicit `captureRemaining` / `refundRemaining` SDK operations for full remaining funds; reject null monetary arguments and numeric values from non-strict PHP callers before transport. Native WooCommerce full-operation hooks call these helpers.
- Convert persisted decimal text with the currency exponent; retain exact values above the JavaScript safe-integer limit up to signed64 for fiat. Capture/refund omission retains its existing meaning; explicit zero is invalid.
- Align with PHP SDK 1.0.0 and preserve raw webhook signatures, merchant identity checks, operation keys and order-state ownership. See [MIGRATION-1.0.md](MIGRATION-1.0.md) before upgrading.

### Physical POS additions

### Added

- Physical POS (`/api/v1/physical-pos`, product PHYSICAL_POS):
  `$lunixi->physicalPos()` (`PhysicalPosClient`) starts payments on a device
  (`createPayment`: SALE, PREAUTH_OPEN, REFUND_UNMATCHED; target by
  `deviceId`, `vendorCode` + `serialNumber` or `externalRef`; optional sale
  items with a tax group), reverses them (`createReversal`: VOID, REFUND with
  amount or items, PREAUTH_CLOSE, PREAUTH_CANCEL), cancels them before they
  reach the device (`cancelPayment`), and reads payments, transaction trees
  with their timeline, ambiguous payments, sales and tax summaries and
  end-of-day lines (`list*` / `iterate*` follow `nextCursor`).
- `createPayment()` and `createReversal()` require an `Idempotency-Key`:
  create it with `PhysicalPosClient::newIdempotencyKey()`, store it with the
  order, then call; after an unknown outcome call again with the same key. A
  key is sent as given (never trimmed); an empty or blank key is refused.
  `cancelPayment()` and the management writes generate a key when you pass
  null.
- `PhysicalPosPaymentWriteResult`: `payment()`, `replayed()`, `statusCode()`
  (202 new payment or reversal, 200 replay or cancel) and the
  `idempotencyKey()` that was sent. A result is returned only for a 2xx with
  a readable payment.
- Payment writes run their own attempt loop (same key, same body). No HTTP
  answer, a 2xx without a readable payment or a 5xx other than the typed
  "nothing was written" codes (`physical_pos.presence.unavailable`,
  `signing.unavailable`, `service.busy`, `service.clock_skew`,
  `service.not_configured`) is uncertain; once an attempt was uncertain the
  call ends with `PhysicalPosOutcomeUnknownException` (key, attempts and the
  last error as previous), whatever the last answer was, a 429 included.
- `$lunixi->physicalPosManagement()` (`PhysicalPosManagementClient`):
  overview, catalog, stores, registers, logical terminals (bank rows, device
  link, links, audit) and devices (assignment, storage, lifecycle,
  retirement, assignments, audit); `requestFields()` lists the accepted body
  fields.
- Typed errors: `PhysicalPosCardDataRejectedException` (field path only; also
  thrown before sending for a card-data key, or a card number — 13–19 digits
  passing Luhn — in `merchantReference`, an item name or tax group, or the
  `merchantReference` / `q` filters), `PhysicalPosRateLimitException`
  (`getRetryAfter()` from `Retry-After`, else `details.retryAfterSeconds`) and
  `PhysicalPosOutcomeUnknownException`.
- Webhooks: `PhysicalPosEvents` and
  `PhysicalPosClient::parseWebhookEvent($rawBody, $headers, $secret)`, which
  verifies the signature with `WebhookVerifier` before reading the event
  (payload from `data` or `payloadJson`; webhook amounts are strings,
  `historySeq` orders the events of a payment). There is no way to read an
  unverified body.
- Value lists `PhysicalPosPaymentOperation`, `PhysicalPosPaymentStatus`,
  `PhysicalPosReversalStatus`.
- Empty values are never sent: an empty string on an optional field and null
  on a field that cannot be cleared are dropped. Report `dateFrom` / `dateTo`
  accept a `DateTimeInterface` (sent as its own calendar day). Ids `.` and
  `..` are refused. A missing amount reads as null, not 0.
- Sales made directly on the device: `PhysicalPosEvents::PAYMENT_DEVICE_SALE`
  (`physical_pos.payment.device_sale`, in `PAYMENT_EVENTS` and `ALL`).
  `PhysicalPosWebhookEvent::isDeviceSale()` and `original()` (the reversal's
  original payment `['paymentId', 'origin']`, null on a root; `origin` `API`
  or `DEVICE_DIRECT`).
- `PhysicalPosVoidAfterSettlementException` (409
  `physical_pos.payment.void_after_settlement`, `getAllowedOperation()`): a
  payment in a device end-of-day can no longer be voided; refund it instead.
- `PhysicalPosSettlementLine::settlementRef()`, `acquirerRefRaw()`,
  `acquirerName()` and `deviceName()`; `commandId()` returns null for an
  end-of-day started on the device. `getDevice()` documents `presence`
  (connection state, readiness for payment, `notReadyReason`). The acquirer
  catalog no longer lists `providerCode`.

### Changed

- `ApiException` keeps the response headers (`getResponseHeaders()`,
  `getResponseHeader()`, `getRetryAfter()`); its constructor takes them as an
  optional seventh argument, so existing code keeps working.
- `ApiClient::request()` accepts `retry: false` (send once, no network / 5xx
  retry) and adds `requestRaw()` and `maxRetries()`.

### Fixed

- `ApiClient` no longer sends an empty body when the request cannot be
  encoded as JSON (for example invalid UTF-8); it throws
  `ConfigurationException` before sending.

## 0.29.6

- Release cURL handles through local scope on both successful and failed requests. PHP 8.5 strict platform error handlers no longer interrupt payment response handling through the deprecated `curl_close()` no-op. PHP 7.4 compatibility, TLS checks, timeout/error handling and redirect refusal remain unchanged.
- Add real TLS transport regressions with `E_ALL` converted to exceptions for success, redirect and connection failure.

## 0.29.5

- Expose the authenticated backend's optional `paymentPageUrl` for redirect checkout; never derive it from the embedded form token. Validate the fixed HTTPS payment origin and opaque path to reject open redirects.
- Persist this token-bearing URL encrypted with the durable Commerce attempt and restore it unchanged on reuse. Missing legacy URLs keep embedded checkout available and fail closed for redirects without creating a new charge or rotating the attempt key.
- Merchant-site embedded checkout remains the default. The same Lunixi form owns payment methods, eligible alternatives, multi-card, installments and insurance in either presentation.

## 0.29.4

### Added

- Runnable CodeIgniter 4 and Yii 2 checkout examples with native authentication/CSRF, encrypted durable SQLite reservations, signed webhook inbox and atomic native order/outbox updates.
- Bounded stateless informational POST returns resume through authenticated GET without trusting submitted payment fields; exact replay windows and unknown failure holds remain enforced.
- English/Turkish framework guides and native HTTP/transaction/security regression suites. The shared Commerce runtime is unchanged from 0.29.3.

## 0.29.3

### Fixed

- Keep `FAILED` payments in review: the public payment read does not provide definitive provider outcome certainty. Never rotate a payment key from `FAILED` alone. The explicit reset requires an authenticated `VOIDED`/`EXPIRED` nonsplit intent with zero captured/refunded funds; compensated split history remains under review.

## 0.29.2

### Fixed

- Fence uncertain financial retries at 23 hours, before the gateway HTTP idempotency cache's 24-hour retention. Persist operation creation time; missing or future timestamps fail closed. Authenticated GET reconciliation and confirmed-operation reads remain available; expired attempts never rotate their key automatically.

## 0.29.1

### Fixed

- Acquire an exclusive MySQL/InnoDB reservation lock before reading an existing attempt. Concurrent webhook consumers no longer deadlock while upgrading duplicate-key shared locks. Includes a multi-process MariaDB regression and native-write rollback checks; the ledger API is unchanged.

## 0.29.0

### Added

- Shared `Commerce` checkout orchestration for native store adapters: exact decimal money conversion, immutable order snapshots, durable attempt/operation keys, authenticated payment and split-parent reconciliation, and signed webhook envelope binding.
- Atomic order update and webhook inbox contract (`LedgerStore`), with a MySQL/InnoDB and SQLite implementation (`PdoLedgerStore`). Reservations commit before network calls; unknown results never rotate financial operation keys.
- Authenticated encryption for stored credentials and checkout tokens, fixed-origin hosted checkout URLs, and script-safe browser configuration without rendering gateway HTML.
- Capture, refund and void operations with durable platform operation IDs. New checkout attempts require an authenticated terminal failure. See [COMMERCE.md](COMMERCE.md) for adapter responsibilities and installation.

## 0.28.1

### Fixed

- `SanctionClient::listMonitoringMatches()` / `listBlacklistEntries()` (and
  their `iterate…` forms): `nextCursor()` read the cursor only inside `data`,
  but these lists send `pageInfo` beside `data`, so it was `null` and
  iteration stopped after the first page. The cursor is now read from there
  too, in the same order as the Node SDK.

## 0.28.0

Insurance data on a basket item. Additive: no class, method or field was
removed. The gateway and the Checkout Form that prefills and prices it are live.

### Added

- `BasketItem` accepts `insuranceData` (it was dropped before): the root
  fields of the insurance type's quote body (`policyholder`, `insured`, one
  type object such as `tickets` or `device`). Checked before sending: an array
  keyed by root, known roots only (`BasketItem::INSURANCE_DATA_PERSON_ROOTS`,
  `INSURANCE_DATA_TYPE_ROOTS`), `insured` a list of 1–10 objects, the other
  roots one object, no `basketItemId` in a type object, no nested `null`, at
  most 16 KB as JSON (`INSURANCE_DATA_MAX_BYTES`); `insuranceCategory` is
  required with it. A `null` root, or an empty array, counts as not sent.
  Messages name the field path, never the value.
- `InsuranceProduct::prefill()`, `providedFields()` (`path`, `masked`),
  `quoteReady()` and `insuranceDataIssues()` (`basketItemId`, `field`,
  `reason`).
- Sample `samples/10-insurance/checkout-with-insurance-data.php`.

## 0.27.0

Split payments (one payment funded by stored cards and non-card methods) and
payment options (provider order, a provider turned off only in the checkout
form). Requires the gateway release with split payment legs of other methods;
do not publish this version before it is live.

### Added

- `PaymentClient::createSplitPayment(SplitPaymentRequest, $idempotencyKey)`
  (`POST /payments/split`) with the `SplitPaymentRequest` builder:
  `addCardLeg($cardToken, $amount, $force3D, $installment, $quoteToken)` and
  `addMethodLeg($method, $providerCode, $amount, $fields)` (the
  `direct/payment` block; `providerCode` required). Checked before sending, as
  in the Node SDK. Result `SplitPaymentResult` with `steps()`
  (`SplitPaymentStep`), `pendingStep()` (`SplitPaymentPendingStep`) and
  `expiresAt()`.
- Continuing a split payment after a step is the same call with the same
  request and key. While the payment runs the gateway answers HTTP 400 with the
  split status as `code`; `createSplitPayment()` returns that answer
  (`SplitPaymentStatus::IN_PROGRESS`). A failed split payment still throws
  `ApiException`.
- `getSplitPayment()` (`SplitPaymentDetail`, `SplitPaymentLeg`),
  `listSplitPayments()` (`SplitPaymentList`), `refundSplitPayment()`
  (`SplitRefundResult`).
- `list(['includeLegs' => true])`; `PaymentIntent::split()` (`PaymentSplitRef`).
- `PaymentMethodInfo::splitEligible()`, `splitBehavior()`;
  `PaymentMethodProvider::splitEligible()`, `splitBehavior()`.
- `SplitBehavior`, `SplitPaymentStatus`, `SplitPaymentEvents` (with
  `LEG_EVENTS_SUBSCRIPTION`), `SplitPayErrorCode`, `CheckoutFormErrorCode`.
- Sample `02-payments/split-payment.php`.
- 3D Secure display of the Checkout Form split payment (set in the panel, Form
  Settings → 3D Secure → 3D Secure display): `ThreeDsDisplay` (`INLINE`,
  `REDIRECT`). `SplitPaymentResult::threeDsDisplay()` and
  `SplitPaymentResult::completion()` read the form and continuation page
  answers; both are null on `POST /payments/split`.
- `SplitPaymentResult::paymentId()`: the main (checkout) payment's `paymentId`
  in the form answers (`form/split/init`, `form/split/status`) and the
  continuation page answers; null on `POST /payments/split`.
- `SplitCompletionOutcome` (`success`, `failure`, `pending`): the `status` of
  the signed POST your `callbackUrl` receives when a split payment concludes on
  the hosted continuation page.
- `SplitPayErrorCode`: `RESUME_UNAVAILABLE`, `RESUME_ALREADY_OPENED`,
  `RESUME_PROOF_INVALID`, `RESUME_NOT_CONFIGURED`,
  `THREE_DS_RESTART_EXHAUSTED`, `THREE_DS_RESTART_EXPIRED`
  (`split_pay.three_ds.restart_expired`, HTTP 410: the card's 3D Secure session
  is closed or has expired, the buyer is asked to enter the card again;
  `details.reason` `THREE_DS_CLOSED` or `THREE_DS_SESSION_EXPIRED`).
- `SplitPayErrorCode::INSURANCE_REQUIRES_CARD_LEG`
  (`split_pay.insurance.requires_card_leg`, HTTP 422): insurance is selected
  in the Checkout Form but the split payment has no card leg. The premium is
  collected from a card leg, and card legs of an insured split payment are
  single-payment (no installments).

### Changed

- Faturana Yansıt examples and the sample send the `providerCode` your buyer
  picked. `providerSelectionMode()` is documented as the API behaviour; in the
  Checkout Form the buyer always picks the provider.
- `listPaymentMethods()` documents the order (form settings) and that a
  provider turned off only in the checkout form stays in the list.
- README: parçalı ödeme örnekleri (split payment examples): multiple cards,
  multiple payment methods (several cards with a wallet and Faturana Yansıt),
  reading the steps, completing the pending step (action confirm) and handling
  `split_pay.*` errors, with links to the docs pages.

## 0.26.0

Additive: no public class, method or constant was removed.

### Added

- **Insurance leads** for the types sold by request only (no quote, premium,
  order or policy): `InsuranceClient::createLead($request, $idempotencyKey)`
  (HTTP 201, key required), `listLeads(['limit', 'cursor', 'insuranceType',
  'status'])` / `iterateLeads()`, `getLead($leadId)`, returning `InsuranceLead`
  (`leadId()`, `insuranceType()`, `schemaVersion()`, `status()`, `errorCode()`,
  `requestMasked()`, `submittedAt()`, `createdAt()`, `updatedAt()`).
  `InsuranceLeadStatus` (`PENDING`, `SUBMITTED`, `UNKNOWN`, `FAILED`);
  `InsuranceClient::LEAD_FIELDS`, `LEAD_NOTE_MAX_LENGTH`,
  `FILTERS['listLeads']`. The lead `note` is sent as given, at most 1000
  characters.
- `InsuranceEvents::LEAD_SUBMITTED` (`insurance.lead.submitted`) and the
  lists `ORDER_EVENTS` and `LEAD_EVENTS`; `InsuranceLeadWebhookData::fromEvent()`
  with `lead()` (`InsuranceWebhookLead`).
- `InsuranceClient::getPolicyReceipt()` and `getPolicyCertificate()`: the
  provider's receipt and certificate PDF of a policy, for products that issue
  them.
- `createQuote()` accepts the type objects `pet` (`PET_HEALTH`), `residence`
  (`FOREIGN_RESIDENT_HEALTH`) and `abroadStay` (`ABROAD_STAY_HEALTH`).

### Changed

- `InsuranceEvents::ALL` also lists `insurance.lead.submitted`.
  `InsuranceWebhookData::fromEvent()` reads the order events only
  (`ORDER_EVENTS`) and refuses a lead event; read that one with
  `InsuranceLeadWebhookData::fromEvent()`.

## 0.25.0

Additive: no public class, method or constant was removed.

### Added

- **Insurance sold without a basket item.** `InsuranceClient::listProducts()`
  without `paymentIntentId` lists the insurance types sold on their own
  (`basketItemIds()` empty), and `createQuote()` with neither `paymentIntentId`
  nor `context` prices one; the insured value is in the type object. Both
  basket sources together is still a `ConfigurationException`.
- **Insurance company of a quote option.** `InsuranceQuoteOption::underwriter()`
  (`InsuranceUnderwriter`: `code()`, `name()`, `logoUrl()`, `disclosureText()`),
  apart from `provider()`; `underwriterName()` stays.
  `InsuranceQuoteSet::excludedOptions()` (`InsuranceExcludedQuoteOption`:
  `underwriter()`, `provider()`, `errorCode()`, `errors()`) lists the companies
  the request could not be priced with. `InsuranceProduct::fields()` documents
  the `requiredAt` / `requiredBy` keys.
- `createQuote()` accepts every type object of the gateway: `stay`, `device`,
  `product`, `vehicle`, `trip`, `rental`, `instrument`, `event`, `accident`,
  `procedure` next to `tickets` (`InsuranceClient::QUOTE_FIELDS`). They were
  refused before sending until now.
- `InsuranceItemCategory`: `PET`, `MICROMOBILITY`, `MUSICAL_INSTRUMENT`,
  `SHIPMENT`, `EDUCATION` (accepted by `BasketItem`).
- `InsuranceReferenceKind`: `VEHICLE_USAGE`, `LIABILITY_LIMIT`, `OCCUPATION`,
  `PET_BREED` (`parentCode` `CAT` | `DOG`), `DWELLING_TYPE`, `DWELLING_FLOOR`,
  `BANK`, `BANK_BRANCH` (`parentCode` the bank), `FINANCE_INSTITUTION`,
  `MEDICAL_PROCEDURE_COVER`.

### Changed

- `listProducts()` requires only `currency`.

## 0.24.0

Additive: no public class, method or constant was removed. `ApiClient::request()`
now also takes a `stdClass` body (sent as a JSON object, `{}` when empty);
existing calls are unchanged.

### Added

- **Insurance** (`$lunixi->insurance()`, `Insurance\InsuranceClient`) —
  `/api/v1/insurance` (product INSURANCE_SERVICE). Every call is signed.
  - `listProducts(['currency', 'paymentIntentId'])` and
    `searchProducts(['currency', 'context' => ['items' => …]])` — insurance types
    offered for a payment's basket or for the items before the payment
    (`InsuranceProduct[]`; an empty list means not offered)
  - `listReferenceValues($kind, $filters)` / `iterateReferenceValues()` — Lunixi
    reference codes (`InsuranceReferenceKind`)
  - `createQuote($request, ?$idempotencyKey)` (HTTP 201, `InsuranceQuoteSet`),
    `getQuote($quoteId)` (`InsuranceQuoteOption`)
  - `createOrder($request, $idempotencyKey)` (HTTP 201), `listOrders()` /
    `iterateOrders()`, `getOrder($orderId)` — `InsuranceOrder`
  - `bindPayment($orderId, $paymentIntentId, ?$idempotencyKey)`,
    `confirmPayment($orderId, $payment, $idempotencyKey)`,
    `issuePolicy($orderId, $idempotencyKey)`,
    `cancelOrder($orderId, $idempotencyKey)`,
    `refundPremium($orderId, ['externalRefund' => …]|[], $idempotencyKey)`
  - `getPolicyDocument($policyId)` — the policy PDF (`InsurancePolicyDocument`)
  - `getReconciliationSummary($filters)`, `listReconciliationOrders($filters)` /
    `iterateReconciliationOrders()`, `exportReconciliation($filters)` — the CSV
    (`InsuranceReconciliationExport`) with `truncated()` / `nextCursor()` for
    files over 20000 orders and `aborted()` for an interrupted file
  - `InsuranceClient::consentFromQuote($option, $acceptedAt)` and
    `InsuranceClient::premiumBasketItem($order, $name, $category1)` — the order
    consent and the VIRTUAL premium basket item (`id` = orderId, `price` =
    premium) of an order whose premium you collect.
- Request fields and filters are checked before sending: an unknown field, a
  quote with both or neither of `paymentIntentId` and `context.items`, a
  missing or malformed `Idempotency-Key` where it is required (8–200 printable
  ASCII characters), a non-integer amount or an unknown reference kind is a
  `ConfigurationException`. The insurance type's own fields are sent as given;
  the gateway reports their errors (422 `insurance.validation.invalid`).
- Response objects with one accessor per gateway field: `InsuranceProduct`,
  `InsuranceReferenceValue`, `InsuranceQuoteSet`, `InsuranceQuoteOption`,
  `InsuranceTerms`, `InsuranceProvider`, `InsuranceOrder`,
  `InsuranceOrderPolicy`, `InsurancePage`, `InsuranceReconciliationSummary`,
  `InsuranceReconciliationGroup`, `InsuranceReconciliationTotals`,
  `InsuranceReconciliationOrder`, `InsuranceReconciliationPolicy`.
- Value sets `InsurancePremiumCollectedBy`, `InsuranceQuoteStatus`,
  `InsuranceOrderStatus`, `InsuranceCollectionStatus`, `InsurancePolicyStatus`,
  `InsuranceRefundStatus`, `InsuranceDocumentStatus`, `InsurancePaymentMode`,
  `InsuranceOrderSurface`, `InsuranceReferenceKind`.
- Webhook: `InsuranceEvents` (`insurance.*`) and
  `InsuranceWebhookData::fromEvent()` with `InsuranceWebhookPolicy`.
- Samples in `samples/10-insurance`.

## 0.23.0

Sanctions screening brought up to the gateway (`/api/v1/sanction/*`): list
publication evidence, coverage, merged matches, the wallet and procurement-ban
result shapes, and a route table shared with the Node SDK. Contains breaking
changes (0.x minor, as in 0.19.0): read "Changed" and "Removed" before
upgrading.

### Fixed

- The screening results read the gateway envelope's `data`. `ScreenResult`
  read `matches` at the response root, where the gateway never puts them, so
  every name screening came back empty and `isClear()` was `true` even with
  matches. `ScreenOutcome` read every field at the root as well.
- `registerMonitoring()` and `addBlacklist()` read their id from `data`.

### Added

- `ScreenNameRequest::withRiskDomains()` (`RiskDomain`; an unknown or empty
  list is refused before sending).
- `ScreenResult`: `screeningRequestId()`, `publicationId()`,
  `publicationRevision()`, `coverageStatus()`, `isCoverageComplete()`,
  `evidenceRef()`, `screenedRiskDomains()`, `uncoveredRiskDomains()`,
  `datasetFreshness()`, `success()`, `raw()`.
- `SanctionMatch`: `entityId()`, `riskDomains()`, `sourceListName()`,
  `lists()` (`SanctionMatchList`: datasetCode, displayName, datasetKind,
  datasetVersionId, subLists, programs, entityIds, listings).
- `WalletScreenResult` with `publicationHits()` (`WalletPublicationHit`:
  listed party, `listedAddress`, `listedChains`, `caseRule`, `lists`) kept
  apart from `hits()` (your own list and crypto intelligence).
- `ProcurementBanScreenResult` (`ProcurementBanHit`, `searchedLists()`,
  `uncoveredSources()`, coverage).
- Pages and new reads: `listScreeningHistory`, `listMonitoringAlerts`,
  `listMonitoredEntities`, `listMonitoringMatches`, `listBlacklistEntries`
  (`SanctionPage`, each with an `iterate…`), `getDatasetFreshness`,
  `searchEntities`, `getEntityProfile` (`screeningRequestId`),
  `getEntityGraph`, `getIndirectExposure`, `getOwnershipAggregation`
  (`entityIds` of a merged match). `registerMonitoring()` takes
  `frequency` / `riskDomainScope` in a fourth `$options` argument.
- `SanctionRoutes` (`ROUTES`, `NESTED_FIELDS`, `VALUE_SETS`), the same table
  as the Node SDK's `SANCTION_ROUTES`. Bodies and filters of these routes are
  checked before sending (unknown field, missing field, no party and no
  account, none of entityName/tckn/vkn, value outside its set →
  `ConfigurationException`).
- `RiskDomain`, `CoverageStatus`, `WalletScreenMode`, `HitType`.

### Changed

- `isClear()` is `true` only for a successful screening with no match and
  `coverageStatus` COMPLETE (`PARTIAL`, `DEGRADED` or no coverage is not
  clear). `ScreenOutcome::isClear()` applies the coverage rule when the answer
  reports coverage (transaction screening); account screening has none.
- `ScreenResult::requestId()` and `ScreenOutcome::requestId()` return the
  envelope's `requestId`, the HTTP request's id. The screening's id is
  `ScreenResult::screeningRequestId()`.
- `screenWallet()` returns `WalletScreenResult` (was `ScreenOutcome`); `$chain`
  is optional. `screenPublicProcurementBan()` returns
  `ProcurementBanScreenResult` (was the raw array).
- A screening answer whose envelope `status` is not `success` throws
  `ApiException` instead of being read.
- `screeningHistory()`, `monitoringAlerts()`, `monitoredEntities()` and
  `listBlacklist()` still return the rows of the first page; they accept
  `cursor` (and `includeTotal`) and refuse an unknown filter.
- `ScreenNameRequest::withThreshold()` refuses a value outside 0–100.

### Removed (breaking)

- `SanctionClient::syncProcurementBans()`. The gateway retired
  `POST /api/v1/sanction/intelligence/public-procurement-ban/sync` (it could
  write back a synthetic row); every call was a 404. Procurement-ban screening
  reads the active list publication; there is no replacement call.

## 0.22.0

Bank transfers and currency exchange (`/api/v1/bank-connect`, product
BANK_CONNECT, scope `bank-connect:transfer`). The API key must have an IP
allowlist; calls from an unlisted IP are refused by the gateway.

### Added

- `BankConnectClient::transfers()` (`BankTransferClient`): `listPurposes()`,
  `create(array $request, ?string $idempotencyKey = null)`, `list()` /
  `iterate()`, `get()`. A transfer created with an API key is `SUBMITTED` at
  once (no e-mail code) and queued for the bank.
- `BankConnectClient::fx()` (`BankFxClient`): `listRates()`, `createQuote()`,
  `createOrder(array $request, ?string $idempotencyKey = null)`,
  `listOrders()` / `iterateOrders()`, `getOrder()`.
- `Idempotency-Key`: a UUID v4 is generated when null; a key you pass is
  checked (8–200 printable ASCII). A network error or a 5xx is retried with
  the same key.
- Bodies and filters are checked before sending against
  `BankTransferRoutes::ROUTES` (the same table as the Node SDK's
  `BANK_TRANSFER_ROUTES`).
- Results `BankTransfer`, `BankTransferCreated`, `BankTransferPurpose`,
  `BankFxRates`, `BankFxRate`, `BankFxQuote`, `BankFxOrder`,
  `BankFxOrderCreated`; value sets `BankTransferStatus`, `BankTransferRail`,
  `BankTransferInitiatedVia`, `BankFxOrderStatus`, `BankFxRequestedSide`;
  webhooks `BankTransferEvents` + `BankTransferEvent::fromEvent()`.
- `BankCapability::OUTGOING_TRANSFER`, `BankCapability::FX_EXCHANGE`.
- `BankConnectConnection::capabilities()`, `supports()`;
  `BankConnectAccount::productCode()`, `displayName()`, `accountType()`;
  `BankConnectBalance::availableWithoutOverdraftMinor()`,
  `overdraftAvailableMinor()`; `BankConnectTransaction::isReversal()`,
  `reversalOfTransactionId()`, `counterpartyBankCode()`,
  `counterpartyBankName()`.

## 0.21.0

Senetle Ödeme (promissory-note payment, `paymentMethod: PROMISSORY_NOTE`).
Requires the gateway release that accepts the `promissoryNote` block; do not
publish this version before it is live.

### Added

- `DirectMethodPaymentRequest::withMethodFields(PaymentMethod::PROMISSORY_NOTE, …)`
  sends the `promissoryNote` block (debtor and guarantor fields from
  `inputFields`). The plan: `withPromissoryNoteSchedule($rows)` or
  `withPromissoryNoteCount($count)`, never both. Checked before sending:
  integer minor-unit amounts adding up to `amount`, `YYYY-MM-DD` calendar dates
  in ascending order, at most 24 rows, note count 1–24 (`PromissoryNotePlan`).
- `CreateIntentRequest::withPromissoryNoteSchedule($rows)`: the plan shown on
  the hosted form.
- `PaymentClient::getPromissoryNotes()`, `cancelPromissoryNotes()`,
  `downloadPromissoryNoteDocument()` (PDF); results `PromissoryNotes`,
  `PromissoryNote`, `PromissoryNoteDocument`.
- `LunixiClient::reference()` (`Reference\ReferenceClient`): `listProvinces()`,
  `listDistricts()`, `listNeighborhoods()`.
- `PromissoryNoteStatus`, `PromissoryNoteCancelResult` (with the Lunixi
  `errorCode` values `ERROR_NOT_CANCELLABLE`, `ERROR_PROVIDER_UNAVAILABLE`,
  `ERROR_CANCEL_REJECTED`), `PromissoryNoteEvents`,
  webhook reader `PromissoryNoteEvent::fromEvent()`.
- `MethodInputField::TYPE_VKN`, `TYPE_ADDRESS`, `TYPE_GROUP`; `requiredWhen()`,
  `itemFields()`, `minItems()`, `maxItems()`.
- `ApiClient::requestBinary()` option `accept`.

### Changed

- Method block and confirm `fields` values may be an associative array of
  scalars (ADDRESS, at most 16 fields) or a list of at most 10 associative
  arrays (GROUP), as the gateway accepts them. Field names `__proto__`,
  `constructor` and `prototype` are refused, as the gateway does.
- `PaymentMethod::METHOD_BLOCK_FIELDS` and `DIRECT_METHOD_PAYMENT_FIELDS`
  include `promissoryNote`.

## 0.20.0

### Added

- `Payment\ProviderSelectionMode` (`BUYER`, `PLATFORM`) and
  `PaymentMethodInfo::providerSelectionMode()` (null when the response does not
  carry the field). `BUYER`: the buyer picks the brand; with more than one
  provider `providerCode` is required. `PLATFORM`: do not ask the buyer and
  leave `providerCode` null; the platform picks a connected provider before any
  money moves.
- `PaymentClient::listPaymentMethods(?string $paymentMethod = null)` sends
  `GET /api/v1/payments/methods?paymentMethod=<code>` and lists that method only
  (empty when it is not open; `QR` is sent as `QR_CODE`). A code that is not
  upper case throws `ConfigurationException` before sending; an unknown code is
  a 400 `payment.method.unknown`. Without the argument the call is unchanged.
- 422 `payment.provider.none_eligible` (`ApiException`) on
  `directMethodPayment()`: a `PLATFORM` method without `providerCode` and no
  connected provider could take the payment; nothing was charged
  (`details.candidates[]`: `providerCode`, `outcome`, `reason`).

### Changed

- `ProviderSelection::OPTIONAL` also covers a `PLATFORM` method with more than
  one provider connected. The value set is unchanged and
  `requiresProviderCode()` still tells when `providerCode` must be sent.

## 0.19.0

### Removed (breaking)

The gateway no longer has the `POST /api/v1/payments/direct/2d` and
`/direct/3d` endpoints. A card is charged from the server only through
`POST /api/v1/payments/direct/payment` with `paymentMethod: CARD`
(`force3D: true` for 3D Secure).

- `PaymentClient::chargeCard()`, `chargeCard2d()` and `chargeCard3d()` were removed.
- `DirectPaymentRequest` stays: it is the base body of the marketplace split
  charge (`MarketplaceClient::chargeMarketplaceCard2d()` / `3d()`,
  `POST /api/v1/payments/marketplace/2d|3d`), which is unchanged.
- `createIntent()`, `createMarketplaceIntent()`, the marketplace client,
  `capture()`, `refund()` and `void()` are unchanged.

### Migration

```php
// before
$response = $lunixi->payments()->chargeCard3d(
    (new DirectPaymentRequest($amount, 'TRY', $orderId, $card, $buyer, $billingAddress, $basketItems))
        ->withInstallment(3, $quoteToken)
        ->withCallbackUrl($callbackUrl),
    $idempotencyKey
);

// after
$result = $lunixi->payments()->directMethodPayment(
    (new DirectMethodPaymentRequest($amount, 'TRY', $orderId))
        ->withCard($card)                 // new card, or cardUserKey + cardToken for a stored card
        ->withForce3D(true)               // leave out for chargeCard2d
        ->withInstallment(3, $quoteToken)
        ->withCallbackUrl($callbackUrl)
        ->withBuyer($buyer)
        ->withBillingAddress($billingAddress)
        ->withBasketItems($basketItems),
    $idempotencyKey
);
$redirectUrl = $result->action() !== null ? $result->action()->redirectUrl() : null;
```

- The result is a `MethodPaymentResult` (`paymentId()`, `status()`,
  `action()`), not the raw array. For 3D Secure the gateway answers HTTP 202
  with a `REDIRECT` action; send the buyer to `action()->redirectUrl()`. A
  declined payment is HTTP 400 and throws `ApiException`.
- `withPreauth`, `withDescription`, `withCustomerId`, `withPaymentChannel`,
  `withPaymentGroup`, `withMetadata` keep their names.
- A raw-array card body (`chargeCard(array …)`) has no replacement; build a
  `DirectMethodPaymentRequest`.
- Samples: `02-payments/direct-2d-payment.php` and `direct-3d-payment.php` were
  replaced by `direct-method-card-payment.php`; `03-cards/charge-stored-card-2d.php`
  uses `directMethodPayment()`.

## 0.18.0

### Breaking

The gateway has one amount field: `amount`. `price` and `paidPrice` were removed
from the intent, marketplace, direct 2D/3D and direct/payment bodies; a body that
still sends them is answered with 400 `payment.amount.field_removed`. Use this
version together with that gateway release: an older SDK sending `paidPrice` gets
the same 400.

- `Payment\DirectPaymentRequest::__construct(int $amount, …)`: the first argument
  is now sent as `amount` (was `paidPrice`). `withPrice()` was removed. The
  marketplace 2D/3D charge (`chargeMarketplaceCard2d()` / `3d()`) sends the same
  body.
- `Payment\DirectMethodPaymentRequest::__construct(int $amount, …)`: the first
  argument is now sent as `amount` (was `paidPrice`, with `price` copied from it).
  `withPrice()` was removed.
- `Payment\CreateIntentRequest`: `withPrice()`, `withPaidPrice()` and
  `withInstallment()` were removed. The intent has no installment field (the
  gateway answers it with 400); the buyer picks the installment on the hosted
  form.
- `Payment\PaymentMethod::DIRECT_METHOD_PAYMENT_FIELDS` lists `amount` instead of
  `price` and `paidPrice`.
- A raw array with `price` or `paidPrice` given to `PaymentClient::chargeCard()`,
  `PaymentClient::createMarketplaceIntent()` or
  `MarketplaceClient::chargeMarketplaceCard()` throws `ConfigurationException`
  before sending. A raw direct card array must carry `amount`.

### Added

- `PaymentClient::REMOVED_AMOUNT_FIELDS` (`['price', 'paidPrice']`).

### Fixed

- `MarketplaceClient::chargeMarketplaceCard()` documents the real body:
  `amount` and `sellers[]{ subDealerId, amountMinor, scenario? }`.

## 0.17.0

Additive: no public class, method or constant was removed or changed.

### Added

- **Payment methods** — payments with any payment method from the merchant
  server, besides the card endpoints:
  - `PaymentClient::directMethodPayment(DirectMethodPaymentRequest, $idempotencyKey)`
    — `POST /api/v1/payments/direct/payment`, Idempotency-Key required.
  - `PaymentClient::confirmPaymentAction($paymentId, $actionId, PaymentActionConfirmRequest)`
    and `resendPaymentAction($paymentId, $actionId)` — the action endpoint.
  - `PaymentClient::listPaymentMethods()` — `GET /api/v1/payments/methods`,
    returned as `PaymentMethodList` → `PaymentMethodInfo` →
    `PaymentMethodProvider` → `MethodInputField`.
  - `Payment\DirectMethodPaymentRequest`: `withMethodFields($method, $providerCode, $fields)`,
    `withCard()`, `withForce3D()`, `withInstallment()`, `withPreauth()`,
    `withCallbackUrl()` and the order fields of the direct 2D/3D body.
  - `Payment\PaymentActionConfirmRequest`: `otp()`, `fields()`, `consent()`,
    `withConsentAccepted()`.
  - `Payment\MethodPaymentResult` and `Payment\PaymentAction` (OTP target,
    consent, redirect URL, INPUT fields, buyer charge breakdown).
  - `Payment\PaymentMethod` (codes, block names, DTO field lists),
    `Payment\PaymentActionType`, `Payment\ProviderSelection`.
  - `PaymentIntent::paymentMethod()` and `PaymentIntent::action()`.
- Requests are checked before sending: card-only fields with another method, a
  malformed method block, a method the gateway has no block for yet and a
  missing Idempotency-Key throw `ConfigurationException`.
- Samples `02-payments/list-payment-methods.php`,
  `02-payments/mobile-billing-otp-payment.php`.

### Unchanged

- `chargeCard2d()`, `chargeCard3d()`, `createIntent()`, `capture()` and `void()`
  keep their endpoints and behaviour.

## 0.16.0

### Added

- **Pre-authorization as a typed field** — `withPreauth(bool $preauth)` on
  `Payment\CreateIntentRequest` (hosted checkout and the marketplace intent) and
  `Payment\DirectPaymentRequest` (direct 2D/3D and the marketplace 2D/3D charge).
  `true` holds the amount and the payment becomes `AUTHORIZED`; take it with
  `capture()` or release it with `void()`. The value goes into the body's
  `preauth` field.
- `MarketplaceClient::chargeMarketplaceCard2d()` / `chargeMarketplaceCard3d()` —
  build the marketplace direct charge from a `DirectPaymentRequest` and
  `MarketplaceSeller` legs, so `withPreauth()` reaches
  `POST /api/v1/payments/marketplace/2d|3d` as well. The raw-array
  `chargeMarketplaceCard()` stays.
- A raw direct payload (`chargeCard()`, `chargeMarketplaceCard()`) whose `preauth`
  is not a boolean is refused with `ConfigurationException` before anything is
  sent.

### Deprecated

- `CreateIntentRequest::withAutoCapture(bool $autoCapture)`. It still works and
  is now `withPreauth(!$autoCapture)`: it writes the typed `preauth` field and no
  longer writes `metadata.autoCapture`. Your other `metadata` keys are left as
  they are. Move to `withPreauth()`; the method will be removed in a later
  release.

### Upgrade note

- Pre-authorization through the request `metadata` is no longer supported by
  this SDK. If you build `metadata` with an `autoCapture` key yourself, replace
  it with `withPreauth()`: `autoCapture: false` → `withPreauth(true)`.

## 0.15.0

### Added

- **Basket item insurance fields**: `BasketItem` now copies `insuranceCategory`,
  `insuranceTypes`, `insuranceEligible`, `insuranceValueAmount` and
  `insuranceContext` (before this release it dropped them). They are optional
  and accepted by `createIntent` (Checkout Form) only; direct 2D/3D payments
  answer them with 400. They are checked before sending, the way the gateway
  checks them: a category outside `InsuranceItemCategory`, `insuranceTypes`
  that is not a list of at most 10 unique type codes, a non-boolean
  `insuranceEligible`, an `insuranceValueAmount` below 1 or not an integer, an
  `insuranceContext` that is not keyed by field name, or `insuranceTypes` /
  `insuranceValueAmount` / `insuranceContext` without `insuranceCategory` is a
  `ConfigurationException`. A null value or an empty `insuranceContext` is not
  sent. An item without insurance fields is sent exactly as before.
- `InsuranceItemCategory` constants (`TICKET`, `HOTEL`, `EVENT`, `DEVICE`,
  `ELECTRONICS`, `VEHICLE`, `TRAVEL`, `HOME`, `HEALTH`, `ALL`) and
  `BasketItem::ITEM_TYPES`, `BasketItem::INSURANCE_TYPE_PATTERN`,
  `BasketItem::MAX_INSURANCE_TYPES`.

### Changed

- `BasketItem` rejects an `itemType` other than `PHYSICAL` or `VIRTUAL` with a
  `ConfigurationException`. The gateway answers such a value with 400 on every
  endpoint, so the request could not succeed before either.

## 0.14.0

Additive: no public class, method or constant was removed or changed, so `^0.13`
constraints keep resolving and no integration needs a change.

### Added

- **Bank accounts** — `$lunixi->bankConnect()` (`BankConnect\BankConnectClient`)
  for `/api/v1/bank-connect` (product BANK_CONNECT): read your connected bank
  accounts, their balances and transactions.
  - `listBanks()` / `iterateBanks()` — the catalogue, with `availability` and
    `capabilities`.
  - `listConnections()` / `iterateConnections()`, `getConnection($id)`.
  - `listAccounts()` / `iterateAccounts()`, `getAccount($id)` — masked IBAN and
    account number, and `freshness()` (`lastSuccessfulSyncAt`,
    `nextSyncAvailableAt`, `minSyncIntervalSeconds`).
  - `listBalances()` / `iterateBalances()` — the latest balance of each account.
  - `listTransactions()` / `iterateTransactions()`, `getTransaction($id)` —
    newest recorded first (`receivedAt`); filters `accountId`, `bookedFrom` /
    `bookedTo` (at most 92 days apart), `direction`, `minAmountMinor` /
    `maxAmountMinor`, `canonicalType`.
  - `requestSync($accountId)` — asks for a fresh read (HTTP 202, `QUEUED` or
    `SCHEDULED`); `BankConnectClient::retryAfterSeconds()` reads the wait from
    a 429 `RATE_LIMITED`.
  - Every call is signed per request (Ed25519), reads included. Scopes:
    `bank-connect:view` (banks, connections, accounts, requestSync) and
    `bank-connect:transactions:view` (balances, transactions).
  - Filters are checked before anything is sent: an unknown filter, a value
    outside its set, a limit outside 1–100, more than 100 account ids, a
    negative or non-integer amount, `minAmountMinor` above `maxAmountMinor`,
    `bookedTo` without `bookedFrom` or a window over 92 days is a
    `ConfigurationException`.
  - Results: `BankConnectPage`, `BankConnectBank`, `BankConnectBankRef`,
    `BankConnectConnection`, `BankConnectAccount`, `BankConnectFreshness`,
    `BankConnectBalance`, `BankConnectTransaction`, `BankConnectSyncRequest`.
    A field the gateway leaves out reads as null; amounts are integers in
    minor units.
  - Constants: `BankConnectionStatus`, `BankAccountStatus`,
    `BankTransactionDirection`, `BankTransactionType`, `BankAvailability`,
    `BankCapability`, `BankSyncStatus`.
- **`bank_account.transaction.received`** webhook: `BankConnectEvents` and
  `BankAccountTransactionReceived::fromEvent($event)`.
- Samples in `samples/09-bank-accounts/`.

## 0.13.0

Additive: no public class, method or constant was removed or changed, so `^0.12`
constraints keep resolving and no integration needs a change.

### Added

- **Wallet** — `$lunixi->wallet()` (`Wallet\WalletClient`) for the closed-loop
  wallet's merchant surface, `/api/v1/wallet/*` (60 routes, the same table and
  method names as the Node SDK's `client.wallet`).
  - `ping()` and thirteen sub-clients as public properties: `programs`,
    `endUsers`, `wallets`, `deposits`, `corporate`, `fees`, `transfers`,
    `withdrawals`, `operations`, `topups`, `payments`, `qr`, `bulkPayouts` —
    e.g. `$lunixi->wallet()->transfers->completeW2W($operationId, $request, $idempotencyKey)`.
  - `Wallet\WalletRoutes` — every route's method, path, Idempotency-Key flag
    and accepted body/query fields, plus the nested row specs of employee
    import/offboard and bulk payout items. Requests are checked against it
    before anything is sent, because the gateway rejects unknown body keys
    (`forbidNonWhitelisted`): an unknown or missing field, an amount that is
    not a minor-unit digit string (`"12550"` = 125.50 TRY; a float is refused,
    a non-negative int is sent as its string), a missing or malformed
    Idempotency-Key (1–128 characters, trimmed) or an unknown filter is a
    `ConfigurationException`.
  - Every wallet call is signed per request (Ed25519 step-up), reads included:
    the routes sit behind SignatureGuard.
  - Two-step money movement: `initiate*` then `complete*` for W2W, W2IBAN and
    bank withdrawals; `complete*` fills `operationId` into the body from the
    path argument and refuses a different one.
  - Lists return `Wallet\WalletPage` (`items()`, `nextCursor()`, `hasMore()`,
    `raw()`), reading both `{items, nextCursor}` and `{operations, nextCursor}`;
    `endUsers`, `corporate`, `operations` and `qr` have `iterate()`.
  - `qr->image()` returns `Wallet\WalletQrImage` (SVG or PNG bytes).
  - Constants: `WalletAccountType`, `WalletEndUserStatus`, `WalletKycLevel`,
    `WalletOtpChannel`, `WalletQrType`, `WalletQrImageFormat`,
    `WalletBulkTargetType`, `WalletCorporateAccountStatus`.
  - The key needs the `WALLET_SERVICE` product and the wallet scopes listed on
    `WalletClient` (403 `WALLET_INSUFFICIENT_SCOPE` otherwise); bulk payouts
    are four-eyes (`wallet:bulk:create` creates; `wallet:bulk:approve`
    submits, approves, processes and retries; the approving key must differ
    from the key that created and submitted the batch).
- Samples in `samples/08-wallet/`.

## 0.12.0

Additive: no public class, method or constant was removed or changed, so `^0.11`
constraints keep resolving and no integration needs a change.

### Added

- **Fraud event ingest** — `$lunixi->fraud()->events` (`Fraud\FraudEventsClient`).
  The Node SDK had this surface and PHP did not, so a PHP integration could ask
  for a decision but could not feed the history that counting rules read.
  - `record(array $event, ?string $idempotencyKey = null): FraudEventResult`
    → `POST /api/v1/fraud/events/transactions`
  - `recordBatch(array $events, ?string $idempotencyKey = null): FraudEventBatchResult`
    → `POST /api/v1/fraud/events/transactions/batch`
  - Both routes are signed **per request** (Ed25519 step-up), not bearer-only
    like the decision surface: the signature is what binds the event to the
    account, and `merchantId` is stamped from the key, never read from the body.
  - `FraudEventResult::deduplicated()` — retrying with the same `eventId` is
    safe; the second call is deduplicated and writes nothing.
  - `FraudEventBatchResult::failures()` — a batch answers `200` and keeps writing
    the remaining events when one fails validation, so `failed()` and
    `failures()` are the fields to check rather than the HTTP status.
  - The batch limit (500) is enforced locally as well, because the gateway
    rejects the WHOLE batch above it.
- **`fraud.report.ready`** event type (`FraudEvents::REPORT_READY`). The platform
  catalogue publishes seven `FRAUD_SERVICE` event types and this class carried
  six. The event carries NO download link.

## 0.11.1

Additive: no public class, method or constant was removed or changed, so
`^0.11` constraints (the WordPress plugin's included) take this release.

### Added

- **Payment links** — `$lunixi->paymentLinks()` (`Payment\PaymentLinkClient`) for
  `/api/v1/payments/links`:
  - `create(CreatePaymentLinkRequest, $idempotencyKey)` — the key is required
    (8–200 printable ASCII characters). The same key with the same body returns
    the stored link; `PaymentLink::wasReplayed()` tells you so. The same key
    with a different body is 409 `payment_link.idempotency.conflict`.
  - `list($filters)` / `iterate($filters)` — cursor pages, newest first.
    `PaymentLinkList` reads `pageInfo` beside `data` (`hasMore()`,
    `nextCursor()`, `totalCount()`).
  - `get()`, `update($id, $expectedRowVersion, $changes)` — only the keys you
    pass change, `null` clears a field; `usage`, `amountMode` and `currency`
    are fixed at creation and refused locally.
  - `pause()` / `resume()` / `deactivate()`, `send()` (e-mail or SMS; the
    Idempotency-Key is required so a retry cannot message twice), `qr()`
    (`PaymentLinkQrCode` with the SVG/PNG bytes), `listAttempts()` /
    `listPayments()` (+ `iterate…`).
  - Link images: `uploadImage($fileName, $contentType, $bytes)` uploads a
    PNG, JPEG or WebP image (`IMAGE_PNG`, `IMAGE_JPEG`, `IMAGE_WEBP`) and
    returns the published image, whose `assetId` is what `withImageAssetId()`
    takes. The steps are available one by one too: `createImageUpload()`
    (`POST /images`, the presigned upload URL) and
    `confirmImageUpload($assetId)` (`POST /images/{assetId}/confirm`), which
    returns only a published image.
- Builders `CreatePaymentLinkRequest` (`fixed()`, `open()`, `itemized()`),
  `PaymentLinkItem`, `PaymentLinkCustomField`; read model `PaymentLink`; value
  sets `PaymentLinkUsage`, `PaymentLinkAmountMode`, `PaymentLinkState`,
  `PaymentLinkAttemptState`. Closed value sets and the keys of `buyerFields`,
  `recipient` and `prefill` are checked locally, so a typo fails with its name
  instead of as a 400.
- `ApiClient::requestBinary()` for endpoints that answer with bytes.
- Samples under `samples/07-payment-links/`.

### Fixed

- **Signed request bodies containing U+2028 / U+2029 failed with
  `INVALID_DIGEST`.** The gateway recomputes the `Digest` over
  `JSON.stringify` of the parsed body, which leaves these two characters
  unescaped; PHP's `json_encode` escaped them, so the hashes differed. Bodies are
  now encoded with `JSON_UNESCAPED_LINE_TERMINATORS`. This affected every
  step-up call carrying free text (descriptions, addresses) pasted from a
  source that uses those separators.
- **Signed request bodies with integer-like object keys failed with
  `INVALID_DIGEST`.** When the gateway re-serialises the parsed body, keys such
  as `"2024"` or `"10"` come first, in ascending order (JavaScript object key
  order); PHP kept them where they were inserted, so a body like
  `metadata: {"crmId": …, "2024": …}` hashed differently on each side. Request
  bodies are now sent in the gateway's key order. Bodies without such keys are
  sent byte for byte as before.

### Notes

- Payment-link routes accept the API-key signature only: every call, reads
  included, is sent step-up (signed). The key needs the `payment-link:*`
  scopes; keys created before payment links do not have them.
- The key decides the environment: a TEST key creates and sees only TEST links.
- The image upload's PUT goes straight to the storage host behind the
  presigned URL over the SDK's HTTP transport (the one `LunixiClient` was given,
  e.g. the WordPress adapter), not through `ApiClient`: it carries only the
  upload headers, never the access token or the request signature. Both image
  routes need the `payment-link:create` scope. SVG is not accepted, and an
  image declared over 2 MiB is refused before anything is uploaded.

## 0.11.0

### Fixed

- **🔴 `Fraud\FraudClient` never reached the gateway.** The base path was `/fraud`,
  but the gateway serves the fraud surface under `/api/v1/fraud` — every fraud
  call returned **404**. Measured against the live gateway:

  ```
  POST /fraud/decisions/evaluate         → 404
  POST /api/v1/fraud/decisions/evaluate  → 401   (route exists, needs auth)
  ```

  Every other client in this package already used `/api/v1/…`; only fraud had
  drifted. If you integrated fraud through this SDK, it has not been working —
  upgrade and the same calls will start reaching the service.

  The tests did not catch it because they asserted `endsWith('/fraud/…')`, which
  a missing prefix still satisfies. They now assert the full path.

### BREAKING

- **`Fraud\FraudClient::blacklists()` and `Fraud\BlacklistClient` removed.**
  They called a panel-only route that is not part of the customer API surface —
  the same reason the intelligence methods were removed in 0.10.0. Lists are
  managed in the fraud console.

  These calls returned 404 in every released version, so no working integration
  is affected.

### Migration

```php
// before — 404 in every released version
$fraud->blacklists()->create(BlacklistClient::TYPE_EMAIL, 'bad@x.com');

// after — manage lists in the fraud console; no API equivalent today
```

If you need list management from your own systems, ask us: it needs a customer
endpoint that does not exist yet, and we size that work on request.

## 0.10.0

### BREAKING

- **`Fraud\FraudEvents` constants replaced.** `DECISION_COMPLETED`,
  `SHADOW_REQUESTED` and `SHADOW_COMPLETED` are removed. Those three values
  (`fraud.decision.completed`, `fraud.shadow.requested`, `fraud.shadow.completed`)
  were internal event-bus topic names, not webhook event types — no merchant
  endpoint could ever receive them, so subscribing to them silently never fired.

  The class now carries the six fraud webhook event types a merchant endpoint can
  actually subscribe to: `FLOW_ASYNC_COMPLETED`, `FLOW_ACTION_TRIGGERED`,
  `QUOTA_THRESHOLD_REACHED`, `ALERT_TRIGGERED`, `SERVICE_DEGRADED`,
  `SERVICE_RECOVERED`. `FraudEvents::all()` returns them in catalogue order.

- **`Fraud\FraudClient` intelligence methods removed:** `deviceProfiles()`,
  `ipProfiles()` and `identityProfiles()`. These call panel-only routes that are
  not part of the customer API surface; they are read in the fraud panel instead.

### Fixed

- **`Fraud\FraudClient::decisionLogs()` now supports `cursor`.** The endpoint is
  cursor-paginated; the client previously sent only `limit`, so no caller could
  reach the second page.
- **`Fraud\FraudDecisionList` now exposes paging.** `hasMore()`, `nextCursor()`
  and `totalCount()` read `pageInfo`, which is a **sibling** of `data` in the
  gateway envelope, not nested inside it. The object previously discarded it.

### Migration

```php
// before — never delivered
if ($event->type() === FraudEvents::DECISION_COMPLETED) { … }

// after — subscribe to the async flow result instead
if ($event->type() === FraudEvents::FLOW_ASYNC_COMPLETED) { … }
```

```php
// paging through decision logs
$cursor = null;
do {
    $page = $lunixi->fraud()->decisionLogs(array_filter([
        'limit'  => 100,
        'cursor' => $cursor,
    ]));
    foreach ($page->items() as $decision) { … }
    $cursor = $page->nextCursor();
} while ($page->hasMore());
```

## 0.9.0

### BREAKING

- `Fraud\EvaluateRequest::withIntegrationMode()` removed — the standalone decision
  endpoint accepts only `standalone`, and any other value is rejected with 400.
