<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Exception;

/**
 * 401 `AUTH_SESSION_BINDING_MISMATCH` (the session belongs to another key or
 * tenant than the one that signed) or `AUTH_SESSION_BINDING_REQUIRED` (a bound
 * session was used without the signature, or on the portal's own refresh).
 * The session is not ended on the platform, but this key cannot use it: sign
 * the customer in again with the key your installation uses now.
 */
final class WalletCustomerSessionBindingException extends WalletCustomerSessionException
{
}
