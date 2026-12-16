<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet;

use Lunixi\Sdk\Commerce\Money;
use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Payment\BasketItem;

/**
 * One line of a wallet basket (`basketItems` of `payments->request()`,
 * `payments->collect()` and a `MERCHANT_DYNAMIC` `qr->create()`).
 *
 * The card basket item ({@see BasketItem}: `id`, `name`, `price`, `category1`,
 * `itemType`, optional `category2`, `productCategory`; checked by that class)
 * plus optional wallet fields: `quantity` (decimal string, at most 3 fraction
 * digits; "1" when left out), `unit` ({@see WalletBasketUnit}; PIECE when left
 * out), `unitPrice`, `discountAmount`, `vatRate` (percentage string, 0-100),
 * `vatAmount`, `sku`, `barcode`, `description`, `imageUrl`, `productUrl`
 * (https). Insurance fields are not accepted.
 *
 * `price` is the line total in minor units; with `unitPrice` it equals
 * `unitPrice` × `quantity` − `discountAmount`. The prices of a basket add up to
 * `amount`; shipping is an item too. Do not put personal data in the free-text
 * fields. The gateway also checks barcode check digits, https links and the
 * 128 KB basket size.
 */
final class WalletBasketItem
{
    public const REQUIRED_FIELDS = ['id', 'name', 'price', 'category1', 'itemType'];

    public const OPTIONAL_FIELDS = [
        'category2',
        'productCategory',
        'quantity',
        'unit',
        'unitPrice',
        'discountAmount',
        'vatRate',
        'vatAmount',
        'sku',
        'barcode',
        'description',
        'imageUrl',
        'productUrl',
    ];

    /** Minor-unit amount fields of an item (canonical non-negative digit strings). */
    public const AMOUNT_FIELDS = ['price', 'unitPrice', 'discountAmount', 'vatAmount'];

    /** Items of one basket. */
    public const MAX_ITEMS = 200;

    /** `orderDescription`: the order title on the buyer's approval screen, receipt and operation lists. */
    public const ORDER_DESCRIPTION_MAX = 140;

    public const QUANTITY_PATTERN = '/^(0|[1-9][0-9]{0,6})(\.[0-9]{1,3})?$/D';

    public const VAT_RATE_PATTERN = '/^(0|[1-9][0-9]?|100)(\.[0-9]{1,2})?$/D';

    /**
     * Basket fields of a payment or operation detail (`payments->get()`,
     * `operations->get()`); all four are null without a basket. Lists carry
     * `orderDescription` and `basketItemCount` only.
     */
    public const DETAIL_FIELDS = ['basketItems', 'orderDescription', 'basketItemCount', 'basketDigest'];

    /** The card basket item's fields, checked by {@see BasketItem}. */
    private const CARD_FIELDS = ['id', 'price', 'name', 'category1', 'itemType', 'category2', 'productCategory'];

    /** Free-text wallet fields (strings). */
    private const TEXT_FIELDS = ['sku', 'barcode', 'description', 'imageUrl', 'productUrl'];

    /** @var array<string,mixed> */
    private array $data;

    /**
     * @param array<string,mixed> $data See the class description; a null value counts as not sent.
     * @throws ConfigurationException
     */
    public function __construct(array $data)
    {
        $this->data = self::normalize($data, 'WalletBasketItem');
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return $this->data;
    }

    /**
     * Checks one item of a request body: an array, a WalletBasketItem or a card
     * BasketItem (without insurance fields).
     *
     * @internal
     * @param mixed $value
     * @return array<string,mixed>
     * @throws ConfigurationException
     */
    public static function fromValue($value, string $label): array
    {
        if ($value instanceof self) {
            return $value->toArray();
        }
        if ($value instanceof BasketItem) {
            $value = $value->toArray();
        }
        if (!is_array($value) || ($value !== [] && array_values($value) === $value)) {
            throw new ConfigurationException("{$label} must be an object.");
        }

        return self::normalize($value, $label);
    }

    /**
     * @param array<int|string,mixed> $data
     * @return array<string,mixed>
     * @throws ConfigurationException
     */
    private static function normalize(array $data, string $label): array
    {
        $plain = array_filter($data, static fn ($value): bool => $value !== null);
        $allowed = array_merge(self::REQUIRED_FIELDS, self::OPTIONAL_FIELDS);
        $unknown = [];
        foreach (array_keys($plain) as $key) {
            if (!in_array((string) $key, $allowed, true)) {
                $unknown[] = (string) $key;
            }
        }
        if ($unknown !== []) {
            throw new ConfigurationException(
                "{$label} does not accept " . implode(', ', $unknown) . ' (the gateway rejects unknown fields).'
            );
        }
        $missing = array_values(array_filter(
            self::REQUIRED_FIELDS,
            static fn (string $key): bool => !array_key_exists($key, $plain) || $plain[$key] === ''
        ));
        if ($missing !== []) {
            throw new ConfigurationException("{$label} requires " . implode(', ', $missing) . '.');
        }
        foreach (self::AMOUNT_FIELDS as $field) {
            if (array_key_exists($field, $plain)) {
                Money::nonnegative($plain[$field], "{$label}.{$field}");
            }
        }

        try {
            $item = (new BasketItem(array_intersect_key($plain, array_flip(self::CARD_FIELDS))))->toArray();
        } catch (ConfigurationException $error) {
            throw new ConfigurationException("{$label}: " . $error->getMessage(), 0, $error);
        }

        if (array_key_exists('quantity', $plain)) {
            $quantity = $plain['quantity'];
            if (!is_string($quantity) || preg_match(self::QUANTITY_PATTERN, $quantity) !== 1
                || preg_match('/[1-9]/', $quantity) !== 1) {
                throw new ConfigurationException(
                    "{$label}.quantity must be a positive decimal string with at most 3 fraction digits (e.g. \"2\", \"0.75\")."
                );
            }
        }
        if (array_key_exists('unit', $plain) && !in_array($plain['unit'], WalletBasketUnit::ALL, true)) {
            throw new ConfigurationException("{$label}.unit must be one of " . implode(', ', WalletBasketUnit::ALL) . '.');
        }
        if (array_key_exists('vatRate', $plain)) {
            $rate = $plain['vatRate'];
            if (!is_string($rate) || preg_match(self::VAT_RATE_PATTERN, $rate) !== 1 || (float) $rate > 100.0) {
                throw new ConfigurationException("{$label}.vatRate must be a percentage string between 0 and 100 (e.g. \"20\", \"8.5\").");
            }
        }
        foreach (self::TEXT_FIELDS as $field) {
            if (array_key_exists($field, $plain) && !is_string($plain[$field])) {
                throw new ConfigurationException("{$label}.{$field} must be a string.");
            }
        }

        foreach (self::OPTIONAL_FIELDS as $field) {
            if (!in_array($field, self::CARD_FIELDS, true) && array_key_exists($field, $plain)) {
                $item[$field] = $plain[$field];
            }
        }

        return $item;
    }
}
