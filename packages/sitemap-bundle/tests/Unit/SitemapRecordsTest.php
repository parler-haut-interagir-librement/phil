<?php

declare(strict_types=1);

namespace Phil\SitemapBundle\Tests\Unit;

use Phil\IndexingConsent\Contract\HasIndexingConsent;
use Phil\IndexingConsent\Indexing;
use Phil\Sitemap\Sitemap;
use Phil\Sitemap\Url;
use Phil\SitemapBundle\Contract\ExcludableFromSitemap;
use Phil\SitemapBundle\Infrastructure\PopulateSitemap;
use Phil\SitemapBundle\Infrastructure\SitemapRecords;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(SitemapRecords::class)]
#[CoversClass(PopulateSitemap::class)]
final class SitemapRecordsTest extends TestCase
{
    /**
     * @return iterable<string, array{Indexing, bool}>
     */
    public static function choices(): iterable
    {
        yield 'listed' => [Indexing::Listed, true];
        yield 'not indexed' => [Indexing::NotIndexed, false];
        yield 'unlisted' => [Indexing::Unlisted, false];
    }

    #[DataProvider('choices')]
    public function testOnlyAListedRecordGivesItsPage(Indexing $indexing, bool $added): void
    {
        $sitemap = new Sitemap();

        self::assertSame($added, SitemapRecords::add($sitemap, $this->record($indexing), new Url('https://example.com/members/ada'), 'members'));
        self::assertSame($added ? ['https://example.com/members/ada'] : [], $this->locations($sitemap));
    }

    public function testARecordThatDecidesNothingIsListed(): void
    {
        $sitemap = new Sitemap();

        self::assertTrue(SitemapRecords::add($sitemap, new stdClass(), new Url('https://example.com/news/1'), 'news'));
        self::assertSame(['https://example.com/news/1'], $this->locations($sitemap));
        self::assertSame(['news'], array_keys($sitemap->sections()));
    }

    /**
     * A campaign page left out of the sitemap by an editor stays out, whatever its consent; one not excluded is listed.
     */
    public function testAnEditorLeavesAPublishedPageOutOfTheSitemap(): void
    {
        $sitemap = new Sitemap();

        self::assertFalse(SitemapRecords::add($sitemap, $this->campaign(true), new Url('https://example.com/campaign/winter'), 'pages'));
        self::assertFalse(new PopulateSitemap($sitemap, null)->addRecord($this->campaign(true), new Url('https://example.com/campaign/spring'), 'pages'));
        self::assertTrue(SitemapRecords::add($sitemap, $this->campaign(false), new Url('https://example.com/campaign/summer'), 'pages'));
        self::assertSame(['https://example.com/campaign/summer'], $this->locations($sitemap));
    }

    #[DataProvider('choices')]
    public function testAListenerAddsARecordThroughTheEvent(Indexing $indexing, bool $added): void
    {
        $sitemap = new Sitemap('members');
        $event = new PopulateSitemap($sitemap, 'members');

        self::assertSame($added, $event->addRecord($this->record($indexing), new Url('https://example.com/members/ada'), 'members'));
        self::assertSame($added ? ['https://example.com/members/ada'] : [], $this->locations($sitemap));
    }

    private function campaign(bool $excluded): ExcludableFromSitemap
    {
        return new readonly class($excluded) implements ExcludableFromSitemap {
            public function __construct(private bool $excluded)
            {
            }

            public function isExcludedFromSitemap(): bool
            {
                return $this->excluded;
            }
        };
    }

    private function record(Indexing $indexing): HasIndexingConsent
    {
        return new readonly class($indexing) implements HasIndexingConsent {
            public function __construct(private Indexing $indexing)
            {
            }

            public function indexing(): Indexing
            {
                return $this->indexing;
            }
        };
    }

    /**
     * @return list<string>
     */
    private function locations(Sitemap $sitemap): array
    {
        $locations = [];

        foreach ($sitemap->sections() as $urls) {
            foreach ($urls as $url) {
                $locations[] = $url->loc;
            }
        }

        return $locations;
    }
}
