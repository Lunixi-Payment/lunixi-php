<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Sanction;

/**
 * One of the subject's countries on a country risk list.
 */
final class JurisdictionRiskMatch
{
    /** @var array<string,mixed> */
    private array $data;

    /** @param array<string,mixed> $data */
    public function __construct(array $data)
    {
        $this->data = $data;
    }

    /** The request field that named the country: country | nationality | residenceCountry | registrationCountry. */
    public function field(): string
    {
        return SanctionValues::string($this->data, 'field');
    }

    /** ISO 3166-1 alpha-2. */
    public function country(): string
    {
        return SanctionValues::string($this->data, 'country');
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

    /** {@see JurisdictionRiskEffect}: REVIEW or INFO. */
    public function effect(): string
    {
        return SanctionValues::string($this->data, 'effect');
    }

    /** @return string[] */
    public function subLists(): array
    {
        return SanctionValues::stringList($this->data, 'subLists');
    }

    public function listVersionId(): string
    {
        return SanctionValues::string($this->data, 'listVersionId');
    }

    /** The list's own date (FATF statement, EU consolidation), ISO date. */
    public function listDate(): string
    {
        return SanctionValues::string($this->data, 'listDate');
    }

    /** @return array<string,mixed> */
    public function raw(): array
    {
        return $this->data;
    }
}
