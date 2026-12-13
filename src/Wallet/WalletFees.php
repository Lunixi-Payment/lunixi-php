<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Http\Envelope;

/**
 * Fee quotes (`$lunixi->wallet()->fees`).
 */
final class WalletFees
{
    private WalletInvoker $invoker;

    public function __construct(WalletInvoker $invoker)
    {
        $this->invoker = $invoker;
    }

    /**
     * The fee, tax and total charge an operation would cost, and why: the fee
     * rule applied (appliedRuleKey, appliedRuleName), resultKind
     * ({@see WalletFeeResultKind}), the default fee without the rule (tariffFee)
     * and the customer's remaining free allowance (allowance). With endUserId the
     * answer carries a signed feeQuoteToken to send back when starting the
     * operation.
     *
     * Card spending (operationType CARD_AUTH): the optional merchantCode (4
     * digits), spendRegion and cardEntryMode give the fee a real card spend
     * would be charged; a field left out counts as not provided with the spend.
     * With another operationType the gateway refuses them (400
     * WALLET_VALIDATION).
     *
     * Card top-up (TOPUP_CARD): amountTooLow is true when fee + tax is not less
     * than the amount; starting that top-up is refused (422
     * {@see WalletFeeErrorCode::TOPUP_AMOUNT_TOO_LOW}, the card is not charged).
     *
     * @param array<string,mixed> $request programId, operationType ({@see WalletFeeOperationType}), currency,
     *   amount (minor units); optional at, endUserId, rail ({@see WalletFeeRail}),
     *   recipientType ({@see WalletFeeRecipientType}), merchantEndUserId; card spending only: merchantCode,
     *   spendRegion ({@see WalletFeeSpendRegion}), cardEntryMode ({@see WalletFeeCardEntryMode}).
     * @return array<string,mixed>
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function quote(array $request): array
    {
        return Envelope::data($this->invoker->call('quoteFees', [], $request));
    }
}
