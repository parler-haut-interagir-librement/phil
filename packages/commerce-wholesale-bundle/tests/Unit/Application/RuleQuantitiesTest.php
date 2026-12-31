<?php

declare(strict_types=1);

namespace Phil\CommerceWholesaleBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\ValueObject\PricingContext;
use Phil\CommerceBundle\Domain\ValueObject\QuantityRange;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceWholesaleBundle\Application\QuantityRules;
use Phil\CommerceWholesaleBundle\Application\RuleQuantities;
use Phil\CommerceWholesaleBundle\Domain\Model\QuantityRule;
use Phil\CommerceWholesaleBundle\Domain\Quantity\QuantityBreach;
use Phil\CommerceWholesaleBundle\Tests\Unit\Support\InMemoryQuantityRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RuleQuantities::class)]
final class RuleQuantitiesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, ?string, ?QuantityRange}>
     */
    public static function sellables(): iterable
    {
        yield 'the rule of every group' => ['product', 'DICE', null, QuantityRange::of(4)];
        yield 'the rule of the group' => ['product', 'DICE', 'wholesale', QuantityRange::of(6, 60, 3)];
        yield 'a product without a rule' => ['product', 'MAP', null, null];
        yield 'what is not a product' => ['offer', 'DICE', null, null];
    }

    #[DataProvider('sellables')]
    public function testItTellsTheTermsOfTheRuleAProductFollows(string $type, string $id, ?string $group, ?QuantityRange $expected): void
    {
        $quantities = new RuleQuantities(new QuantityRules(new InMemoryQuantityRules(
            QuantityRule::of('DICE', 'wholesale', 6, 60, 3),
            QuantityRule::of('DICE', null, 4),
        )));

        self::assertEquals($expected, $quantities->allowedFor(SellableReference::of($type, $id), PricingContext::of(1, new DateTimeImmutable('2026-12-30 10:00'), $group)));
    }

    /**
     * What the preview says and what the guard refuses must agree.
     */
    public function testTheRangeAllowsWhatTheRuleAllows(): void
    {
        $rule = QuantityRule::of('DICE', null, 4, 24, 6);
        $range = new RuleQuantities(new QuantityRules(new InMemoryQuantityRules($rule)))->allowedFor(SellableReference::of('product', 'DICE'), PricingContext::of(1, new DateTimeImmutable('2026-12-30 10:00')));

        foreach (range(1, 30) as $quantity) {
            self::assertSame(!$rule->breachOf($quantity) instanceof QuantityBreach, $range?->allows($quantity), $quantity.' units');
        }
    }
}
