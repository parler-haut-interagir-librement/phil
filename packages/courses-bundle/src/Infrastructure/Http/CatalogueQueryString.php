<?php

declare(strict_types=1);

namespace Phil\CoursesBundle\Infrastructure\Http;

use Phil\CoursesBundle\Application\Catalogue\CatalogueQuery;
use Phil\CoursesBundle\Domain\Catalogue\CatalogueSort;
use Phil\CoursesBundle\Domain\Catalogue\PriceFilter;

/**
 * The query string of a catalogue page, read by `#[MapQueryString]` with `skip_invalid_attributes`: `q`, `tag`,
 * `price` (`any`, `free` or `paid`), `sort` (`placed`, `title`, `newest` or `price`) and `page`. A value of the wrong
 * type or not one of these reads as the default, so that an address typed by hand lists the catalogue all the same;
 * `CatalogueQuery::of()` then bounds the words, the tag and the page.
 */
final readonly class CatalogueQueryString
{
    public int $page;

    public function __construct(
        public ?string $q = null,
        public ?string $tag = null,
        public PriceFilter $price = PriceFilter::Any,
        public CatalogueSort $sort = CatalogueSort::Placed,
        int|string $page = 1,
    ) {
        // The Serializer refuses a string of digits past PHP_INT_MAX as an integer: it is read here, and bounded later.
        $this->page = ctype_digit((string) $page) ? (int) $page : 1;
    }

    /**
     * The query of the catalogue this query string asks for, in the learner's language.
     */
    public function query(?string $language = null): CatalogueQuery
    {
        return CatalogueQuery::of($this->q, $this->tag, $this->price, $this->sort, $language, $this->page);
    }
}
