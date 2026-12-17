<?php

declare(strict_types=1);

namespace Phil\Ddd\Tests\Unit\PHPStan;

use Override;
use Phil\Ddd\PHPStan\IntegrationEventRule;
use Phil\Ddd\Tests\Unit\PHPStan\Fixture\Mutable;
use Phil\Ddd\Tests\Unit\PHPStan\Fixture\Product;
use Phil\Ddd\Tests\Unit\PHPStan\Fixture\ProductAbstracted;
use Phil\Ddd\Tests\Unit\PHPStan\Fixture\ProductLeaked;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

/**
 * @extends RuleTestCase<IntegrationEventRule>
 *
 * @internal
 */
#[CoversClass(IntegrationEventRule::class)]
final class IntegrationEventRuleTest extends RuleTestCase
{
    private const string TIP = 'Carry the identifier of an entity, never the entity, an object of the domain or a personal value.';

    #[Test]
    public function identifiersScalarsDatesAndTheirArraysAreCarried(): void
    {
        $this->analyse([$this->fixture('ProductPublished.php')], []);
    }

    #[Test]
    public function theInheritedPropertiesOfAFinalReadonlyEventAreCarried(): void
    {
        $this->analyse([$this->fixture('ProductRenamed.php')], []);
    }

    #[Test]
    public function aClassWithoutTheAttributeIsNotChecked(): void
    {
        $this->analyse([$this->fixture('ProductForgotten.php')], []);
    }

    #[Test]
    public function anObjectOfTheDomainAMutableDateAndAnUntypedArrayAreRefused(): void
    {
        $property = static fn (string $name, string $type): array => [
            \sprintf('Property %s::$%s of an integration event is %s: an integration event carries identifiers, scalars and DateTimeImmutable only, or arrays of them.', ProductLeaked::class, $name, $type),
            11,
            self::TIP,
        ];

        $this->analyse([$this->fixture('ProductLeaked.php')], [
            [\sprintf('Integration event %s is not final readonly: it is a past fact that travels, and changes nowhere.', ProductLeaked::class), 11],
            $property('occurredAt', 'DateTime'),
            $property('product', Product::class),
            $property('either', 'Phil\Ddd\Tests\Unit\Identifier\Fixture\ExampleId|Phil\Ddd\Tests\Unit\PHPStan\Fixture\Product'),
            $property('products', 'list<Phil\Ddd\Tests\Unit\PHPStan\Fixture\Product>'),
            $property('extra', 'array<mixed>'),
            [\sprintf('Integration event %s has no eventId property typed with an Identifier: the inbox of its listener needs it to handle the event once.', ProductLeaked::class), 11],
            [\sprintf('Integration event %s has no occurredAt property typed DateTimeImmutable.', ProductLeaked::class), 11],
        ]);
    }

    #[Test]
    public function aReadonlyEventThatIsNotFinalIsRefused(): void
    {
        $this->analyse([$this->fixture('ProductAbstracted.php')], [
            [\sprintf('Integration event %s is not final readonly: it is a past fact that travels, and changes nowhere.', ProductAbstracted::class), 11],
        ]);
    }

    #[Test]
    public function anEventWithoutPropertiesLacksItsIdentifierAndItsTime(): void
    {
        $this->analyse([$this->fixture('Mutable.php')], [
            [\sprintf('Integration event %s is not final readonly: it is a past fact that travels, and changes nowhere.', Mutable::class), 13],
            [\sprintf('Integration event %s has no eventId property typed with an Identifier: the inbox of its listener needs it to handle the event once.', Mutable::class), 13],
            [\sprintf('Integration event %s has no occurredAt property typed DateTimeImmutable.', Mutable::class), 13],
        ]);
    }

    #[Override]
    protected function getRule(): Rule
    {
        return new IntegrationEventRule();
    }

    private function fixture(string $file): string
    {
        return __DIR__.'/Fixture/'.$file;
    }
}
