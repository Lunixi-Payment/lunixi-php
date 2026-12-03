<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Exception;

/**
 * 503 `WALLET_CUSTOMER_REVOKE_INCOMPLETE`: the revocation was recorded but
 * closing the access did not finish. Send the same revoke again (it is
 * idempotent), or queue it.
 */
final class WalletCustomerRevokeIncompleteException extends WalletCustomerSessionException
{
}
