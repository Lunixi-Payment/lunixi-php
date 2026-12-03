<?php

declare(strict_types=1);

namespace Lunixi\Sdk\BankConnect;

/**
 * A saved transfer recipient (BankTransferRecipientClient). The full IBAN is
 * never returned; send money to it with
 * `transfers()->create(['recipientId' => $recipient->recipientId(), ...])`.
 */
final class BankTransferRecipient extends BankConnectResource
{
    public function recipientId(): string
    {
        return $this->str('recipientId');
    }

    /** `test` or `live`. */
    public function environment(): string
    {
        return $this->str('environment');
    }

    public function ibanMasked(): string
    {
        return $this->str('ibanMasked');
    }

    /** The name you saved (not masked: it is your own record). */
    public function name(): string
    {
        return $this->str('name');
    }

    public function nickname(): ?string
    {
        return $this->strOrNull('nickname');
    }

    /** The receiving bank's EFT code. */
    public function bankCode(): ?string
    {
        return $this->strOrNull('bankCode');
    }

    public function bankName(): ?string
    {
        return $this->strOrNull('bankName');
    }

    public function bankLogoUrl(): ?string
    {
        return $this->strOrNull('bankLogoUrl');
    }

    /** When a transfer to this recipient was last accepted by the bank. */
    public function lastUsedAt(): ?string
    {
        return $this->strOrNull('lastUsedAt');
    }

    public function useCount(): int
    {
        return $this->int('useCount');
    }

    public function createdAt(): ?string
    {
        return $this->strOrNull('createdAt');
    }

    public function updatedAt(): ?string
    {
        return $this->strOrNull('updatedAt');
    }
}
