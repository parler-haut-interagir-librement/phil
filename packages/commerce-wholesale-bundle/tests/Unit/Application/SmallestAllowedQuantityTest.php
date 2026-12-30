<?php

declare(strict_types=1);

namespace Phil\CommerceWholesaleBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\ValueObject\PricingContext;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceWholesaleBundle\Application\QuantityRules;
use Phil\CommerceWholesaleBundle\Application\SmallestAllowedQuantity;
use Phil\CommerceWholesaleBundle\Domain\Model\QuantityRule;
use Phil\CommerceWholesaleBundle\Tests\Unit\Support\InMemoryQuantityRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(SmallestAllowedQuantity::class)]
final class SmallestAllowedQuantityTest extends TestCase
{
    #[TestWith(['product', 'DICE', null, 4])]
    #[TestWith(['product', 'DICE', 'wholesale', 6])]
    #[TestWith(['product', 'DICE', 'schools', 4])]
    #[TestWith(['product', 'MAP', null, null])]
    #[TestWith(['offer', 'DICE', null, null])]
    public function testItIsTheMinimumOfTheRuleAProductFollows(string $type, string $id, ?string $group, ?int $expected): void
    {
        $quantities = new SmallestAllowedQuantity(new QuantityRules(new InMemoryQuantityRules(
            QuantityRule::of('DICE', 'wholesale', 6, 60, 6),
            QuantityRule::of('DICE', null, 4),
        )));

        self::assertSame($expected, $quantities->smallestOf(SellableReference::of($type, $id), PricingContext::of(1, new DateTimeImmutable('2026-12-30 10:00'), $group)));
    }
}
