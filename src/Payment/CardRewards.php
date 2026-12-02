<?php
declare(strict_types=1);
namespace Lunixi\Sdk\Payment;

use Lunixi\Sdk\Commerce\Money;
use Lunixi\Sdk\Exception\ConfigurationException;

/** Card-bound reward query and approved selection values. No payment is created by a query. */
final class CardRewards
{
    /** @param mixed $amountMinor @return array{selectionId:string,amountMinor:string} */
    public static function selection(string $selectionId, $amountMinor): array
    {
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $selectionId)) {
            throw new ConfigurationException('selectionId must be a reward selection UUID.');
        }
        $amount = Money::positive($amountMinor, 'cardRewardSelection.amountMinor');
        return ['selectionId' => $selectionId, 'amountMinor' => $amount];
    }

    /** @param array<string,mixed> $body */
    public static function assertSelection(array $body): void
    {
        if (!array_key_exists('cardRewardSelection', $body)) return;
        $value = $body['cardRewardSelection'];
        if (!is_array($value) || !is_string($value['selectionId'] ?? null)
            || array_diff(array_keys($value), ['selectionId', 'amountMinor'])) {
            throw new ConfigurationException('cardRewardSelection requires selectionId and amountMinor.');
        }
        self::selection($value['selectionId'], $value['amountMinor'] ?? null);
        $card = $body['card'] ?? [];
        if (($body['paymentMethod'] ?? 'CARD') !== 'CARD' || ($body['force3D'] ?? false) || ($body['preauth'] ?? false)
            || !is_array($card) || empty($card['cardNumber']) || !empty($body['cardToken'])) {
            throw new ConfigurationException('Reward selection requires a new card and a 2D sale.');
        }
        foreach (['cardToken', 'cardUserKey', 'consumerToken', 'secureCardToken', 'publicCardStorageToken', 'cardSave'] as $key) {
            if (!empty($card[$key])) throw new ConfigurationException('Reward selection cannot use or store a saved card.');
        }
    }

    /** @param array<string,mixed> $body @return array<string,mixed> */
    public static function request(array $body, bool $query = false): array
    {
        $allowed = ['orderId', 'amount', 'currency', 'installment', 'installmentQuoteToken'];
        if ($query) $allowed = array_merge($allowed, ['optionId', 'card', 'emailAddress', 'ipAddress']);
        if (array_diff(array_keys($body), $allowed) || !is_string($body['orderId'] ?? null)
            || trim($body['orderId']) === '' || strlen($body['orderId']) > 128) throw new ConfigurationException('Invalid reward request.');
        Money::positive($body['amount'] ?? null);
        if (!Currency::isSupported($body['currency'] ?? '')) throw new ConfigurationException('A supported currency is required.');
        if (isset($body['installment']) && (!is_int($body['installment']) || $body['installment'] < 1 || $body['installment'] > 36))
            throw new ConfigurationException('installment must be between 1 and 36.');
        if (($body['installment'] ?? 1) > 1 && empty($body['installmentQuoteToken'])) throw new ConfigurationException('An installment quote token is required.');
        if ($query && (!preg_match('/^opt1_[A-Za-z0-9_-]{43}$/D', $body['optionId'] ?? '') || empty($body['card']['cardNumber'])
            || empty($body['card']['expireMonth']) || empty($body['card']['expireYear']) || empty($body['emailAddress']) || empty($body['ipAddress'])))
            throw new ConfigurationException('Reward query requires an option, new card, emailAddress and ipAddress.');
        return $body;
    }
}
