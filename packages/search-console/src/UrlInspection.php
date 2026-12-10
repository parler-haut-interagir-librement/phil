<?php

declare(strict_types=1);

namespace Phil\SearchConsole;

use DateTimeImmutable;

/**
 * What Google knows of one address of a property, from the index: its verdict, its coverage, whether robots.txt lets
 * Google crawl it and the page lets Google index it, when and as whom it was last crawled, the canonical addresses the
 * page declares and Google chose, the sitemaps and pages that link to it, and the link to the same inspection in Search
 * Console. The states are kept as Google names them (`PASS`, `DISALLOWED`, `BLOCKED_BY_META_TAG`…); `blockedBy()` says
 * which rule keeps the page out, in words an administrator reads.
 *
 * Inspections are counted by Google — about 2,000 a day for a property — and meant one address at a time, from an
 * administration page; the package offers no bulk inspection.
 */
final readonly class UrlInspection
{
    /**
     * @param list<string> $sitemaps      the sitemaps that list the address
     * @param list<string> $referringUrls pages that link to it
     */
    public function __construct(
        public string $inspectedUrl,
        public string $verdict,
        public ?string $coverageState = null,
        public ?string $robotsTxtState = null,
        public ?string $indexingState = null,
        public ?string $pageFetchState = null,
        public ?DateTimeImmutable $lastCrawlTime = null,
        public ?string $crawledAs = null,
        public ?string $googleCanonical = null,
        public ?string $userCanonical = null,
        public array $sitemaps = [],
        public array $referringUrls = [],
        public ?string $resultLink = null,
    ) {
    }

    public static function read(Answer $answer, string $inspectedUrl): self
    {
        $result = $answer->object('inspectionResult');
        $status = $result->object('indexStatusResult');

        return new self(
            $inspectedUrl,
            $status->optionalString('verdict') ?? 'VERDICT_UNSPECIFIED',
            $status->optionalString('coverageState'),
            $status->optionalString('robotsTxtState'),
            $status->optionalString('indexingState'),
            $status->optionalString('pageFetchState'),
            $status->optionalInstant('lastCrawlTime'),
            $status->optionalString('crawledAs'),
            $status->optionalString('googleCanonical'),
            $status->optionalString('userCanonical'),
            $status->strings('sitemap'),
            $status->strings('referringUrls'),
            $result->optionalString('inspectionResultLink'),
        );
    }

    /**
     * Whether the address is in Google's index: the verdict passes.
     */
    public function isIndexed(): bool
    {
        return 'PASS' === $this->verdict;
    }

    /**
     * The rule that keeps the page out, robots.txt first since it hides the others, or null when none does.
     */
    public function blockedBy(): ?CrawlBlock
    {
        return match (true) {
            'DISALLOWED' === $this->robotsTxtState, 'BLOCKED_BY_ROBOTS_TXT' === $this->indexingState => CrawlBlock::RobotsTxt,
            'BLOCKED_BY_META_TAG' === $this->indexingState => CrawlBlock::MetaTag,
            'BLOCKED_BY_HTTP_HEADER' === $this->indexingState => CrawlBlock::HttpHeader,
            default => null,
        };
    }

    /**
     * Whether Google chose another canonical address than the one the page declares.
     */
    public function canonicalDiffers(): bool
    {
        return null !== $this->googleCanonical && null !== $this->userCanonical && $this->googleCanonical !== $this->userCanonical;
    }
}
