<?php

declare(strict_types=1);

namespace Phil\SearchBundle\Tests\Unit\Application;

use Override;
use Phil\SearchBundle\Application\Contract\VisibleDocuments;
use Phil\SearchBundle\Application\Search;
use Phil\SearchBundle\Application\SearchIndex;
use Phil\SearchBundle\Domain\ValueObject\Document;
use Phil\SearchBundle\Domain\ValueObject\SearchQuery;
use Phil\SearchBundle\Domain\ValueObject\SearchResult;
use Phil\SearchBundle\Tests\Unit\Fixtures\Article;
use Phil\SearchBundle\Tests\Unit\Fixtures\Articles;
use Phil\SearchBundle\Tests\Unit\Fixtures\VisibleArticles;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * What the index holds may be older than the resources: a search shows only what the providers still let the person
 * asking see, and says where a resource must no longer be found.
 */
#[CoversClass(Search::class)]
#[CoversClass(SearchResult::class)]
final class SearchVisibilityTest extends TestCase
{
    public function testADocumentTurnedPrivateAfterItsIndexingIsNotShown(): void
    {
        $members = new VisibleArticles(['b', 'd']);
        $search = new Search($this->found(['a', 'b', 'c', 'd'], 9, ['tags' => ['jeux' => 4, 'secret' => 1]]), [$members]);

        $result = $search->search('articles', SearchQuery::of('jeux'));

        self::assertSame(['a', 'c'], $result->ids, 'in the order the index found them');
        self::assertSame(7, $result->total);
        self::assertSame([['a', 'b', 'c', 'd']], $members->asked, 'one question for the page');
        self::assertCount(2, $result->facet('tags'), 'the counts stay those of the index');
    }

    public function testEveryProviderOfTheIndexIsAskedAndTheOthersAreNot(): void
    {
        $first = new VisibleArticles(['a']);
        $second = new VisibleArticles(['c']);
        $news = new VisibleArticles(['b'], 'news');
        $search = new Search($this->found(['a', 'b', 'c'], 3), [$first, new Articles(), $news, $second]);

        self::assertSame(['b'], $search->search('articles', SearchQuery::of('x'))->ids);
        self::assertSame([['a', 'b', 'c']], $first->asked);
        self::assertSame([['b', 'c']], $second->asked, 'what one provider hides is not asked of the next');
        self::assertSame([], $news->asked, 'a provider of another index');
    }

    public function testNothingIsAskedOfAnEmptyPage(): void
    {
        $first = new VisibleArticles(['a']);
        $second = new VisibleArticles([]);
        $search = new Search($this->found(['a'], 1), [$first, $second]);

        self::assertSame([], $search->search('articles', SearchQuery::of('x'))->ids);
        self::assertSame([], $second->asked, 'nothing left to check');

        $empty = new VisibleArticles([]);
        self::assertSame(0, new Search($this->found([], 0), [$empty])->search('articles', SearchQuery::of('x'))->total);
        self::assertSame([], $empty->asked);
    }

    public function testAnIdentifierAProviderInventsIsNotShown(): void
    {
        $search = new Search($this->found(['a'], 1), [new class extends Articles implements VisibleDocuments {
            #[Override]
            public function visible(array $ids): array
            {
                return ['z', 'a'];
            }
        }]);

        self::assertSame(['a'], $search->search('articles', SearchQuery::of('x'))->ids);
    }

    public function testAPageKeepsSomeOfItsDocuments(): void
    {
        $result = new SearchResult(['a', 'b', 'c'], 10, ['tags' => ['x' => 2]]);

        $kept = $result->keeping(['c', 'a', 'z']);
        self::assertSame([['a', 'c'], 9], [$kept->ids, $kept->total]);
        self::assertEquals($result->facets, $kept->facets);
        self::assertSame([['a', 'b', 'c'], 10], [$result->ids, $result->total], 'the page itself is unchanged');
        self::assertSame(0, new SearchResult(['a', 'b'], 1)->keeping([])->total, 'never fewer than none');
    }

    public function testWhereAResourceMustNoLongerBeFound(): void
    {
        $search = new Search($this->found([], 0), [new Articles(), new class extends Articles {
            #[Override]
            public function index(): string
            {
                return 'news';
            }

            #[Override]
            public function document(object $resource): Document
            {
                Assert::assertInstanceOf(Article::class, $resource);

                return Document::of('news', $resource->id, ['title' => $resource->title]);
            }
        }]);

        self::assertSame([['articles', 'd']], $search->hiddenAt(new Article('d', 'Brouillon', published: false)));
        self::assertSame([['articles', 'd'], ['articles', 'd']], new Search($this->found([], 0), [new Articles(), new Articles()])->hiddenAt(new Article('d', 'Brouillon', published: false)), 'every provider that hides it');
        self::assertSame([], $search->hiddenAt(new Article('p', 'Publié')));
        self::assertSame([], $search->hiddenAt(new stdClass()));
    }

    /**
     * @param list<string>                         $ids
     * @param array<string, array<array-key, int>> $facets
     */
    private function found(array $ids, int $total, array $facets = []): SearchIndex
    {
        return new readonly class(new SearchResult($ids, $total, $facets)) implements SearchIndex {
            public function __construct(
                private SearchResult $result,
            ) {
            }

            #[Override]
            public function index(Document ...$documents): void
            {
            }

            #[Override]
            public function remove(string $index, array $ids): void
            {
            }

            #[Override]
            public function clear(string $index): void
            {
            }

            #[Override]
            public function rebuild(string $index, iterable $batches): void
            {
            }

            #[Override]
            public function search(string $index, SearchQuery $query): SearchResult
            {
                return $this->result;
            }
        };
    }
}
