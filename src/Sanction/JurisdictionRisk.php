<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Sanction;

/**
 * The country risk assessment of a name screening (`jurisdictionRisk`,
 * rule `jurisdiction-risk/1`). The FATF call-for-action list turns an allow
 * into a review ({@see decisionRaised()}); the FATF increased-monitoring list
 * and the EU high-risk third countries are information only. A country never
 * blocks on its own.
 */
final class JurisdictionRisk
{
    /** @var array<string,mixed> */
    private array $data;

    /** @param array<string,mixed> $data */
    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public function ruleVersion(): string
    {
        return SanctionValues::string($this->data, 'ruleVersion');
    }

    /** {@see JurisdictionRiskStatus} value. */
    public function status(): string
    {
        return SanctionValues::string($this->data, 'status');
    }

    /**
     * The subject's countries compared with the lists.
     *
     * @return array<int,array{field:string,country:string}> field: country | nationality |
     *   residenceCountry | registrationCountry; country: ISO 3166-1 alpha-2.
     */
    public function subjectCountries(): array
    {
        return array_map(
            static fn (array $row): array => [
                'field' => SanctionValues::string($row, 'field'),
                'country' => SanctionValues::string($row, 'country'),
            ],
            SanctionValues::rows($this->data, 'subjectCountries')
        );
    }

    /** @return JurisdictionRiskMatch[] One per (field, country, list): the same country in two fields is two matches. */
    public function matches(): array
    {
        return array_map(
            static fn (array $row): JurisdictionRiskMatch => new JurisdictionRiskMatch($row),
            SanctionValues::rows($this->data, 'matches')
        );
    }

    /** @return JurisdictionRiskList[] The lists the screening read. */
    public function lists(): array
    {
        return array_map(
            static fn (array $row): JurisdictionRiskList => new JurisdictionRiskList($row),
            SanctionValues::rows($this->data, 'lists')
        );
    }

    /** The strongest match's {@see JurisdictionRiskEffect} (NONE without a match). */
    public function effect(): string
    {
        return SanctionValues::string($this->data, 'effect');
    }

    /** True when the country turned an allow into a review (REVIEW_HIGH_RISK_JURISDICTION). */
    public function decisionRaised(): bool
    {
        return ($this->data['decisionRaised'] ?? false) === true;
    }

    /** @return array<string,mixed> */
    public function raw(): array
    {
        return $this->data;
    }
}
