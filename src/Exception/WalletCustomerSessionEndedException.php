<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Exception;

/**
 * The customer session is over and cannot be refreshed: the refresh token was
 * reused (401 `AUTH_REFRESH_REUSED`, which ends the session on the platform),
 * expired or revoked. Forget the stored tokens and sign the customer in again.
 */
final class WalletCustomerSessionEndedException extends WalletCustomerSessionException
{
}
