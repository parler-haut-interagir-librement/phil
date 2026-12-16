<?php

declare(strict_types=1);

namespace Phil\CommerceReportsBundle\Tests\Functional\App;

use DateTimeImmutable;
use Override;
use Phil\CommerceReportsBundle\Application\Contract\AddedProducts;
use Phil\CommerceReportsBundle\Domain\ValueObject\AddedProduct;
use Phil\CommerceReportsBundle\Infrastructure\Memory\InMemoryAddedProducts;
use Phil\ReportingBundle\Domain\ValueObject\Period;

/**
 * The catalogue of the test application: a book created in October, then three products in November, on its first,
 * fifteenth and last days.
 */
final readonly class Catalogue implements AddedProducts
{
    #[Override]
    public function between(Period $period): iterable
    {
        return new InMemoryAddedProducts([
            new AddedProduct('BOOK-1', 'First book', 'books', new DateTimeImmutable('2026-10-20T09:00:00Z')),
            new AddedProduct('BOOK-2', 'Second book', 'books', new DateTimeImmutable('2026-11-01T00:00:00Z')),
            new AddedProduct('GAME-1', 'A game', 'games', new DateTimeImmutable('2026-11-15T14:00:00Z')),
            new AddedProduct('GIFT-1', 'A gift card', null, new DateTimeImmutable('2026-11-30T23:59:59Z')),
        ])->between($period);
    }
}
