<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Domain\Authentication;

/**
 * One result of an `Authentication-Results` field: the method, its result, and the domain it speaks for — the DKIM
 * signing domain, the SPF envelope sender's domain or the DMARC author domain —, null when the field names none.
 */
final readonly class MethodResult
{
    public function __construct(
        public string $method,
        public string $result,
        public ?string $domain = null,
    ) {
    }

    public function passed(): bool
    {
        return 'pass' === $this->result;
    }

    /**
     * Whether the result speaks for the author's domain. With the public suffix list, as DMARC's relaxed alignment
     * reads it: both domains under the same organizational domain, a public suffix aligning with nothing. Without it:
     * the same domain, or a parent of it — a domain controls its subdomains, never the reverse, so a child domain or a
     * sibling never aligns.
     */
    public function alignsWith(string $authorDomain, ?PublicSuffixList $suffixes = null): bool
    {
        if (null === $this->domain || !str_contains($this->domain, '.')) {
            return false;
        }

        if ($suffixes instanceof PublicSuffixList) {
            $organization = $suffixes->organizationalDomain($this->domain);

            return null !== $organization && $organization === $suffixes->organizationalDomain($authorDomain);
        }

        return $this->domain === $authorDomain || str_ends_with($authorDomain, '.'.$this->domain);
    }
}
