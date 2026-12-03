<?php

declare(strict_types=1);

namespace Lunixi\Sdk\BankConnect;

/**
 * A route preview (BankTransferClient::preview()). Nothing is stored or sent
 * to the bank; creating the transfer applies the same rule
 * (BankTransfer::plannedRail()).
 */
final class BankTransferPreview extends BankConnectResource
{
    /** One of the BankTransferRail constants; UNKNOWN when the bank offers no preview (the transfer can still be sent). */
    public function rail(): string
    {
        return $this->strOrNull('rail') ?? BankTransferRail::UNKNOWN;
    }

    /** One of the BankTransferArrival constants. */
    public function arrival(): string
    {
        return $this->strOrNull('arrival') ?? BankTransferArrival::UNKNOWN;
    }

    /** @return array{code:string,name:string,logoUrl:?string}|null The receiving bank, or null when unknown. */
    public function receiverBank(): ?array
    {
        $bank = $this->object('receiverBank');
        if ($bank === []) {
            return null;
        }

        return [
            'code' => is_string($bank['code'] ?? null) ? $bank['code'] : '',
            'name' => is_string($bank['name'] ?? null) ? $bank['name'] : '',
            'logoUrl' => is_string($bank['logoUrl'] ?? null) ? $bank['logoUrl'] : null,
        ];
    }

    public function receiverIbanMasked(): ?string
    {
        return $this->strOrNull('receiverIbanMasked');
    }

    /** @return array{accountId:string,maskedIban:string,label:string}|null Set when the receiver IBAN is one of your active accounts. */
    public function ownAccount(): ?array
    {
        $account = $this->object('ownAccount');
        if ($account === []) {
            return null;
        }

        return [
            'accountId' => is_string($account['accountId'] ?? null) ? $account['accountId'] : '',
            'maskedIban' => is_string($account['maskedIban'] ?? null) ? $account['maskedIban'] : '',
            'label' => is_string($account['label'] ?? null) ? $account['label'] : '',
        ];
    }

    /** One of the BankFastStatus constants. */
    public function fastStatus(): string
    {
        return $this->strOrNull('fastStatus') ?? BankFastStatus::UNKNOWN;
    }

    /** @return string[] BankTransferPreviewNote codes (unknown codes are passed through). */
    public function notes(): array
    {
        $notes = $this->data['notes'] ?? [];

        return is_array($notes) ? array_values(array_filter($notes, 'is_string')) : [];
    }
}
