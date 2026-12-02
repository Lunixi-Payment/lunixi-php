<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Sanction;

/**
 * A country risk list a name screening read.
 */
final class JurisdictionRiskList
{
    /** @var array<string,mixed> */
    private array $data;

    /** @param array<string,mixed> $data */
    public function __construct(array $data)
    {
        $this->data = $data;
    }

    /** {@see JurisdictionListCode} value. */
    public function listCode(): string
    {
        return SanctionValues::string($this->data, 'listCode');
    }

    public function listName(): string
    {
        return SanctionValues::string($this->data, 'listName');
    }

    public function authorityName(): string
    {
        return SanctionValues::string($this->data, 'authorityName');
    }

    /** {@see JurisdictionRiskEffect}: REVIEW or INFO. */
    public function effect(): string
    {
        return SanctionValues::string($this->data, 'effect');
    }

    /** Empty when the list had no served version: nothing was compared with it. */
    public function listVersionId(): string
    {
        return SanctionValues::string($this->data, 'listVersionId');
    }

    public function listDate(): string
    {
        return SanctionValues::string($this->data, 'listDate');
    }

    public function validatedAt(): string
    {
        return SanctionValues::string($this->data, 'validatedAt');
    }

    public function countryCount(): int
    {
        return (int) ($this->data['countryCount'] ?? 0);
    }

    /** @return array<string,mixed> */
    public function raw(): array
    {
        return $this->data;
    }
}
