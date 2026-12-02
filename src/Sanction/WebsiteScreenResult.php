<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Sanction;

use Lunixi\Sdk\Http\Envelope;

/**
 * A website-screening result (`POST /api/v1/sanction/screening/website`).
 *
 * The host is compared in canonical form (lower case, punycode, no `www.`,
 * port or path) with the websites of the active list publication: a hit is the
 * listed host itself or a subdomain of it ({@see WebsiteMatchType}). The
 * decision is `review` or `allow`; a website never blocks.
 */
final class WebsiteScreenResult
{
    use ScreeningEvidence;

    private string $status;

    /** @param array<string,mixed> $response The full response envelope. */
    public function __construct(array $response)
    {
        $this->data = Envelope::data($response);
        $this->status = SanctionValues::string($response, 'status');
    }

    public function success(): bool
    {
        return $this->status === 'success';
    }

    /** The screening's id. Null on an answer that does not carry one. */
    public function screeningRequestId(): ?string
    {
        return SanctionValues::nullableString($this->data, 'screeningRequestId');
    }

    /** The website as sent. */
    public function website(): string
    {
        return SanctionValues::string($this->data, 'website');
    }

    /** The compared host, in canonical form. */
    public function domain(): string
    {
        return SanctionValues::string($this->data, 'domain');
    }

    public function matched(): bool
    {
        return ($this->data['matched'] ?? false) === true;
    }

    public function riskScore(): int
    {
        return (int) ($this->data['riskScore'] ?? 0);
    }

    /** `review` or `allow`. */
    public function decision(): string
    {
        return SanctionValues::string($this->data, 'decision');
    }

    public function latencyMs(): int
    {
        return (int) ($this->data['latencyMs'] ?? 0);
    }

    /** @return WebsitePublicationHit[] */
    public function hits(): array
    {
        return array_map(
            static fn (array $row): WebsitePublicationHit => new WebsitePublicationHit($row),
            SanctionValues::rows($this->data, 'hits')
        );
    }

    public function isHit(): bool
    {
        return $this->matched() || $this->hits() !== [] || strtolower($this->decision()) === 'review';
    }

    /** Nothing found and complete coverage. */
    public function isClear(): bool
    {
        return $this->success() && !$this->isHit() && $this->isCoverageComplete();
    }
}
