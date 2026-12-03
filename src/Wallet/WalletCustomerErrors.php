<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\WalletCustomerAttachUnconfirmedException;
use Lunixi\Sdk\Exception\WalletCustomerContactException;
use Lunixi\Sdk\Exception\WalletCustomerCredentialException;
use Lunixi\Sdk\Exception\WalletCustomerErrorCode;
use Lunixi\Sdk\Exception\WalletCustomerRevokeIncompleteException;
use Lunixi\Sdk\Exception\WalletCustomerServiceException;
use Lunixi\Sdk\Exception\WalletCustomerSessionBindingException;
use Lunixi\Sdk\Exception\WalletCustomerSessionEndedException;
use Lunixi\Sdk\Exception\WalletCustomerSessionException;
use Lunixi\Sdk\Exception\WalletCustomerSessionNotIssuedException;

/**
 * Turns a gateway answer of the customer-session, end-user and portal calls
 * into the matching typed exception. An answer without a known code is
 * returned unchanged.
 *
 * @internal
 */
final class WalletCustomerErrors
{
    public static function map(ApiException $error): ApiException
    {
        if ($error instanceof WalletCustomerSessionException) {
            return $error;
        }
        $code = WalletCustomerErrorCode::of($error);
        if ($code === null) {
            return $error;
        }
        if (in_array($code, WalletCustomerErrorCode::BINDING_CODES, true)) {
            return WalletCustomerSessionBindingException::from($error);
        }
        if ($code === WalletCustomerErrorCode::REFRESH_REUSED) {
            return WalletCustomerSessionEndedException::from($error);
        }
        if ($code === WalletCustomerErrorCode::SESSION_NOT_ISSUED) {
            return WalletCustomerSessionNotIssuedException::from($error);
        }
        if ($code === WalletCustomerErrorCode::ATTACH_UNCONFIRMED) {
            return WalletCustomerAttachUnconfirmedException::from($error);
        }
        if (in_array($code, WalletCustomerErrorCode::CONTACT_CODES, true)) {
            return WalletCustomerContactException::from($error);
        }
        if ($code === WalletCustomerErrorCode::REVOKE_INCOMPLETE) {
            return WalletCustomerRevokeIncompleteException::from($error);
        }
        if (in_array($code, WalletCustomerErrorCode::CREDENTIAL_CODES, true) || WalletCustomerErrorCode::isPasswordPolicy($code)) {
            return WalletCustomerCredentialException::from($error);
        }
        if (in_array($code, WalletCustomerErrorCode::SERVICE_CODES, true)) {
            return WalletCustomerServiceException::from($error);
        }

        return $error;
    }

    private function __construct()
    {
    }
}
