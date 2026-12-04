<?php

declare(strict_types=1);

namespace Lunixi\Sdk\BankConnect;

/**
 * One provider of a bank (BankConnectBank::providers()): a way the bank can be
 * connected. The provider is chosen or changed in the Lunixi dashboard.
 */
final class BankConnectProvider extends BankConnectResource
{
    public function providerCode(): string
    {
        return $this->str('providerCode');
    }

    /** Name to show. */
    public function displayName(): string
    {
        return $this->str('displayName');
    }

    /** One of the BankProviderKind constants (unknown values pass through); null when left out. */
    public function kind(): ?string
    {
        return $this->strOrNull('kind');
    }

    /**
     * What a connection through this provider can offer (BankCapability constants).
     *
     * @return string[]
     */
    public function capabilities(): array
    {
        $values = $this->data['capabilities'] ?? [];
        return is_array($values) ? array_values(array_filter($values, 'is_string')) : [];
    }

    public function supports(string $capability): bool
    {
        return in_array($capability, $this->capabilities(), true);
    }

    /** One of the BankOnboardingMode constants (unknown values pass through); null when left out. */
    public function onboardingMode(): ?string
    {
        return $this->strOrNull('onboardingMode');
    }

    /** Whether Lunixi recommends this provider for the bank. */
    public function recommended(): bool
    {
        return $this->bool('recommended');
    }
}
