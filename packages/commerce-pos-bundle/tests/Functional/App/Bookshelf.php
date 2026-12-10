<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Tests\Functional\App;

use Override;
use Phil\CommerceBundle\Application\Port\SellableResolver;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * The books the tests ring up, `BOOK` and `BOOK-…`, at 4.99 CAD: the core's review places a line only when a resolver
 * still sells it.
 */
final class Bookshelf implements SellableResolver
{
    #[Override]
    public function supports(string $type): bool
    {
        return 'product' === $type;
    }

    #[Override]
    public function resolve(SellableReference $reference): ?Sellable
    {
        return 'BOOK' === $reference->id || str_starts_with($reference->id, 'BOOK-') ? Sellable::of($reference, 'Book', Money::of(499, Currency::of('CAD')), 'standard') : null;
    }
}
