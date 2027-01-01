<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Functional\Tenants;

use Phil\ContentBundle\Domain\Dimension\Stage;
use Phil\ContentBundle\Infrastructure\Search\ContentDocumentProvider;
use Phil\ContentBundle\Infrastructure\Tenancy\EveryTenant;
use Phil\ContentBundle\Infrastructure\Tenancy\ScopedKinds;
use Phil\ContentBundle\Tests\Functional\App\Tenants\Entity\SitePage;
use Phil\ContentBundle\Tests\Functional\App\Tenants\Entity\SitePageDimension;
use Phil\SearchBundle\Application\Search;
use Phil\SearchBundle\Domain\ValueObject\SearchQuery;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Two sites on one index: a search shows the contents of the site at work and the shared ones.
 */
#[CoversClass(ContentDocumentProvider::class)]
#[CoversClass(ScopedKinds::class)]
#[CoversClass(EveryTenant::class)]
final class SiteSearchTest extends SitesTestCase
{
    public function testASearchShowsTheContentsOfTheSiteAtWork(): void
    {
        $acme = $this->publish('acme', 'un', 'Des lutins chez Acme.');
        $globex = $this->publish('globex', 'un', 'Des lutins chez Globex.');
        $shared = $this->publish('globex', 'deux', 'Des lutins partout.', 'shared_page');

        $shown = 'shared_page-'.$shared->resourceId.'-fr';
        self::assertEqualsCanonicalizing([$shown, self::digest('acme').'site_page-'.$acme->resourceId.'-fr'], $this->on('acme', $this->find(...)));
        self::assertEqualsCanonicalizing([$shown, self::digest('globex').'site_page-'.$globex->resourceId.'-fr'], $this->on('globex', $this->find(...)));
        self::assertSame([$shown], $this->find(), 'Outside any site.');
        self::assertCount(1, $this->on('acme', fn (): array => $this->find(['tenant' => 'acme'])));
    }

    /**
     * A command that rebuilds the index works for no site, and the filter of the tenants hides every row then.
     */
    public function testTheIndexIsRebuiltForEverySite(): void
    {
        $this->publish('acme', 'un', 'Des lutins chez Acme.');
        $this->publish('globex', 'un', 'Des lutins chez Globex.');
        $this->entityManager()->clear();

        self::assertSame(2, $this->service(Search::class)->reindex('content'));
        self::assertCount(1, $this->on('acme', $this->find(...)));
        self::assertCount(1, $this->on('globex', $this->find(...)));
        self::assertNull($this->entityManager()->getRepository(SitePage::class)->findOneBy([]), 'The filter is back.');
    }

    /**
     * The worker that feeds the index has no site, and reads the content of the row then.
     */
    public function testADocumentNamesTheTenantOfItsContent(): void
    {
        $page = $this->publish('acme', 'un', 'Des lutins chez Acme.');
        $this->entityManager()->clear();
        $provider = $this->service(ContentDocumentProvider::class);

        $document = $provider->document($this->liveRow());

        self::assertNotNull($document);
        self::assertSame(['kind' => 'site_page', 'locale' => 'fr', 'reference' => $page->toString(), 'tenant' => 'acme'], $document->filters);
        self::assertSame(self::digest('acme').'site_page-'.$page->resourceId.'-fr', $document->id);
    }

    public function testADeletedContentLeavesTheIndex(): void
    {
        $page = $this->publish('acme', 'un', 'Des lutins chez Acme.');

        $this->on('acme', fn () => $this->contents()->delete($page));

        self::assertEquals(0, $this->entityManager()->getConnection()->fetchOne('SELECT COUNT(*) FROM phil_search_document'));
    }

    public function testTheContentOfNobodyHasNoDocument(): void
    {
        $this->publish('acme', 'un', 'Des lutins chez Acme.');
        $this->entityManager()->getConnection()->executeStatement('UPDATE test_site_page SET site = NULL');
        $this->entityManager()->clear();

        self::assertNull($this->service(ContentDocumentProvider::class)->document($this->liveRow()));
    }

    public function testADocumentOfAnotherProviderIsKept(): void
    {
        $ids = ['T-page-1', 'listing-4', self::digest('acme').'site_page-1-fr', self::digest('globex').'site_page-1-fr'];

        self::assertSame(\array_slice($ids, 0, 3), $this->on('acme', fn (): array => $this->service(ContentDocumentProvider::class)->visible($ids)));
    }

    private static function digest(string $site): string
    {
        return 'T-'.substr(hash('sha256', $site), 0, 32).'-';
    }

    private function liveRow(): SitePageDimension
    {
        foreach ($this->entityManager()->getRepository(SitePageDimension::class)->findAll() as $row) {
            if (Stage::Live === $row->dimension()->stage && $row->dimension()->isLocalized()) {
                return $row;
            }
        }

        self::fail('No live row.');
    }

    /**
     * @param array<string, scalar> $filters
     *
     * @return list<string>
     */
    private function find(array $filters = []): array
    {
        return $this->service(Search::class)->search('content', SearchQuery::of('lutins', $filters))->ids;
    }
}
