<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Exception;

/**
 * 503 `WALLET_CUSTOMER_SESSION_NOT_ISSUED`: the code was used but no session
 * was opened. The code cannot be replayed: start a new challenge.
 */
final class WalletCustomerSessionNotIssuedException extends WalletCustomerSessionException
{
}
