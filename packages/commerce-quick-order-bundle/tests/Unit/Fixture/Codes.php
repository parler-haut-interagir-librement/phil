<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Tests\Unit\Fixture;

use Override;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceQuickOrderBundle\Application\Port\CodeLookup;

/**
 * Codes answered from a table: each code the products it names; an unlisted code names its own product.
 */
final class Codes implements CodeLookup
{
    /** @var array<string, list<SellableReference>> */
    private array $codes = [];

    public function answer(string $code, SellableReference ...$references): void
    {
        $this->codes[$code] = array_values($references);
    }

    #[Override]
    public function candidatesFor(string $code, Order $cart): array
    {
        return $this->codes[$code] ?? [Catalogue::product($code)];
    }
}
