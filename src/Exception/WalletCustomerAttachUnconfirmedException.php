<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Exception;

/**
 * 503 `WALLET_CUSTOMER_ATTACH_UNCONFIRMED`: the end user may exist but its link
 * to the customer identity was not confirmed. Send the same request again with
 * the SAME Idempotency-Key.
 */
final class WalletCustomerAttachUnconfirmedException extends WalletCustomerSessionException
{
}
