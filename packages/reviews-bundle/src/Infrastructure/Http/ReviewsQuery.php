<?php

declare(strict_types=1);

namespace Phil\ReviewsBundle\Infrastructure\Http;

use Phil\ReviewsBundle\Domain\Status\ReviewOrder;

/**
 * The order and the page of a subject's reviews the query string asks for, read by `#[MapQueryString]` with
 * `skip_invalid_attributes`: an order that is not one of `ReviewOrder` reads as the most helpful first, a page missing
 * or not a whole number as the first, a page below 1 as the first, and a page above `MAX_PAGE` as `MAX_PAGE`. The page
 * then shows the last page for a page past it.
 */
final readonly class ReviewsQuery
{
    public const int MAX_PAGE = 100_000;

    /**
     * @var int<1, self::MAX_PAGE>
     */
    public int $page;

    public function __construct(
        public ReviewOrder $order = ReviewOrder::Helpful,
        int|string $page = 1,
    ) {
        // The Serializer refuses a string of digits past PHP_INT_MAX as an integer: it is read here, and bounded.
        $this->page = ctype_digit((string) $page) ? max(1, min((int) $page, self::MAX_PAGE)) : 1;
    }
}
