<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Sanction;

/**
 * A listed party of the active list publication whose website is the
 * screened one. A party on several lists is one hit, with all its lists in
 * {@see lists()}.
 */
final class WebsitePublicationHit
{
    /** @var array<string,mixed> */
    private array $data;

    /** @param array<string,mixed> $data */
    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public function hitId(): string
    {
        return SanctionValues::string($this->data, 'hitId');
    }

    public function entityId(): string
    {
        return SanctionValues::string($this->data, 'entityId');
    }

    public function entityName(): string
    {
        return SanctionValues::string($this->data, 'entityName');
    }

    /** PERSON | ORGANIZATION | VESSEL | AIRCRAFT | OTHER */
    public function entityType(): string
    {
        return SanctionValues::string($this->data, 'entityType');
    }

    public function hitType(): string
    {
        return SanctionValues::string($this->data, 'hitType');
    }

    /** {@see WebsiteMatchType}: EXACT_HOST or PARENT_DOMAIN. */
    public function matchType(): string
    {
        return SanctionValues::string($this->data, 'matchType');
    }

    /** 100 for EXACT_HOST, 80 for PARENT_DOMAIN. */
    public function score(): float
    {
        return (float) ($this->data['score'] ?? 0);
    }

    /** The party's strictest risk domain. */
    public function riskCategory(): string
    {
        return SanctionValues::string($this->data, 'riskCategory');
    }

    /** @return string[] */
    public function riskDomains(): array
    {
        return SanctionValues::stringList($this->data, 'riskDomains');
    }

    /** @return SanctionMatchList[] */
    public function lists(): array
    {
        return SanctionValues::matchLists($this->data);
    }

    /** @return string[] */
    public function entityIds(): array
    {
        return SanctionValues::stringList($this->data, 'entityIds');
    }

    public function sourceListName(): string
    {
        return SanctionValues::string($this->data, 'sourceListName');
    }

    /** The listed host the screened one matched. */
    public function listedDomain(): string
    {
        return SanctionValues::string($this->data, 'listedDomain');
    }

    /** @return array<string,mixed> */
    public function raw(): array
    {
        return $this->data;
    }
}
