<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Exception;

/**
 * 409 while preparing a customer's wallet with `customerContact`:
 * `WALLET_CUSTOMER_CONTACT_PINNED` (the end user's contact was pinned to
 * another address), `WALLET_CUSTOMER_CONTACT_CONFLICT` (the details belong to
 * another customer identity), `WALLET_ENDUSER_ATTACH_MISMATCH`, or
 * `WALLET_ENDUSER_EXISTS` (the phone already has an end user in the program).
 * The gateway does not say which detail matched, and neither should you.
 */
final class WalletCustomerContactException extends WalletCustomerSessionException
{
}
