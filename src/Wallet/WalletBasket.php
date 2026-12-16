<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

use Lunixi\Sdk\Commerce\Money;
use Lunixi\Sdk\Exception\ConfigurationException;

/**
 * Checks `basketItems` and `orderDescription` of a wallet payment body the way
 * the gateway does, before anything is sent: the QR type rule (a basket only on
 * a `MERCHANT_DYNAMIC` QR, where it is required), a non-empty list of at most
 * 200 items ({@see WalletBasketItem}), the `orderDescription` length and that
 * the item prices add up to `amount`. Used by {@see WalletInvoker}.
 *
 * @internal
 */
final class WalletBasket
{
    private function __construct()
    {
    }

    /**
     * @param array<string,mixed> $body Body fields, nulls already dropped, `amount` already checked.
     * @return array<string,mixed> The body with the items as arrays.
     * @throws ConfigurationException
     */
    public static function check(string $routeName, array $body): array
    {
        $hasItems = array_key_exists('basketItems', $body);
        $hasDescription = array_key_exists('orderDescription', $body);
        if ($routeName === 'createQr') {
            $takesBasket = ($body['qrType'] ?? null) === WalletQrType::MERCHANT_DYNAMIC;
            if (!$takesBasket && ($hasItems || $hasDescription)) {
                throw new ConfigurationException(
                    'createQr takes basketItems and orderDescription only with qrType ' . WalletQrType::MERCHANT_DYNAMIC . '.'
                );
            }
            if ($takesBasket && !$hasItems) {
                throw new ConfigurationException('createQr requires basketItems with qrType ' . WalletQrType::MERCHANT_DYNAMIC . '.');
            }
        }
        if (!$hasItems) {
            if ($hasDescription) {
                throw new ConfigurationException("{$routeName}.orderDescription is sent with basketItems only.");
            }

            return $body;
        }

        $items = $body['basketItems'];
        if (!is_array($items) || $items === [] || array_values($items) !== $items) {
            throw new ConfigurationException("{$routeName}.basketItems must be a non-empty list.");
        }
        if (count($items) > WalletBasketItem::MAX_ITEMS) {
            throw new ConfigurationException("{$routeName}.basketItems takes at most " . WalletBasketItem::MAX_ITEMS . ' items.');
        }
        $checked = [];
        $total = '0';
        foreach ($items as $index => $item) {
            $row = WalletBasketItem::fromValue($item, "{$routeName}.basketItems[{$index}]");
            $total = Money::add($total, $row['price']);
            $checked[] = $row;
        }

        if ($hasDescription) {
            $text = $body['orderDescription'];
            $max = WalletBasketItem::ORDER_DESCRIPTION_MAX;
            if (!is_string($text) || trim($text) !== $text || preg_match('/^.{1,' . $max . '}$/us', $text) !== 1) {
                throw new ConfigurationException(
                    "{$routeName}.orderDescription must be 1-{$max} characters without leading or trailing spaces."
                );
            }
        }
        if (isset($body['amount']) && is_string($body['amount']) && Money::compare($total, $body['amount']) !== 0) {
            throw new ConfigurationException(sprintf(
                '%s: the basket item prices add up to %s, not to amount %s; they must be equal.',
                $routeName,
                $total,
                $body['amount']
            ));
        }
        $body['basketItems'] = $checked;

        return $body;
    }
}
