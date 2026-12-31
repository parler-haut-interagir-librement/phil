<?php

declare(strict_types=1);

namespace Phil\ReviewsBundle\Tests\Unit\Infrastructure\Http;

use Phil\ReviewsBundle\Domain\Status\ReviewOrder;
use Phil\ReviewsBundle\Infrastructure\Http\ReviewsQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The order and the page a query string asks for, the page kept within 1 and `ReviewsQuery::MAX_PAGE`.
 */
#[CoversClass(ReviewsQuery::class)]
final class ReviewsQueryTest extends TestCase
{
    /**
     * @return iterable<string, array{int|string, int}>
     */
    public static function pages(): iterable
    {
        yield 'below the first' => [-3, 1];
        yield 'zero' => [0, 1];
        yield 'the first' => [1, 1];
        yield 'the second' => [2, 2];
        yield 'the last but one' => [ReviewsQuery::MAX_PAGE - 1, ReviewsQuery::MAX_PAGE - 1];
        yield 'the last' => [ReviewsQuery::MAX_PAGE, ReviewsQuery::MAX_PAGE];
        yield 'past the last' => [ReviewsQuery::MAX_PAGE + 1, ReviewsQuery::MAX_PAGE];
        yield 'the largest integer' => [\PHP_INT_MAX, ReviewsQuery::MAX_PAGE];
        yield 'digits' => ['2', 2];
        yield 'digits past the largest integer' => ['99999999999999999999', ReviewsQuery::MAX_PAGE];
        yield 'a word' => ['abc', 1];
        yield 'digits and a word' => ['2abc', 1];
        yield 'nothing' => ['', 1];
    }

    #[DataProvider('pages')]
    public function testAPageIsKeptWithinItsBounds(int|string $asked, int $read): void
    {
        self::assertSame($read, new ReviewsQuery(page: $asked)->page);
    }

    public function testTheMostHelpfulFirstOnTheFirstPageByDefault(): void
    {
        $query = new ReviewsQuery();
        self::assertSame([ReviewOrder::Helpful, 1], [$query->order, $query->page]);
        self::assertSame(ReviewOrder::Lowest, new ReviewsQuery(ReviewOrder::Lowest)->order);
    }
}
