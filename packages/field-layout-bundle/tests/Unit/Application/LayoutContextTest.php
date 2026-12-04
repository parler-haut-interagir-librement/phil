<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Tests\Unit\Application;

use ArrayObject;
use Phil\FieldLayout\ArrayLayoutReader;
use Phil\FieldLayout\FieldLayout;
use Phil\FieldLayoutBundle\Application\Contract\ContextProviderInterface;
use Phil\FieldLayoutBundle\Application\Exception\InvalidContext;
use Phil\FieldLayoutBundle\Application\LayoutContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(LayoutContext::class)]
#[CoversClass(InvalidContext::class)]
final class LayoutContextTest extends TestCase
{
    public function testTheGivenValuesComeFirstThenTheProvidersThenNull(): void
    {
        /** @var ArrayObject<int, list<string>> $asked */
        $asked = new ArrayObject();
        $context = new LayoutContext([
            self::provider(['is_staff' => true, 'plan' => 'pro', 'undeclared' => 1], $asked),
            self::provider(['region' => 'QC'], $asked),
        ]);

        self::assertSame(
            ['is_staff' => false, 'plan' => 'pro', 'region' => 'QC', 'locale' => null],
            $context->values(self::layout(['is_staff', 'plan', 'region', 'locale']), ['is_staff' => false, 'other' => 'ignored']),
        );
        self::assertSame([['plan', 'region', 'locale'], ['plan', 'region', 'locale']], $asked->getArrayCopy());
    }

    public function testTheProvidersAreNotAskedWhenEverythingIsGiven(): void
    {
        /** @var ArrayObject<int, list<string>> $asked */
        $asked = new ArrayObject();
        $context = new LayoutContext([self::provider(['plan' => 'pro'], $asked)]);

        self::assertSame(['plan' => null], $context->values(self::layout(['plan']), ['plan' => null]));
        self::assertSame([], $asked->getArrayCopy());
        self::assertSame([], new LayoutContext()->values(self::layout([])));
    }

    public function testTwoProvidersOfOneVariableAreRefused(): void
    {
        /** @var ArrayObject<int, list<string>> $asked */
        $asked = new ArrayObject();
        $context = new LayoutContext([self::provider(['plan' => 'pro'], $asked), self::provider(['plan' => null], $asked)]);

        $this->expectExceptionObject(InvalidContext::providedTwice('plan'));
        $context->values(self::layout(['plan']));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function readable(): iterable
    {
        yield 'null' => [null];
        yield 'a boolean' => [false];
        yield 'an integer' => [3];
        yield 'a float' => [1.5];
        yield 'a text' => ['pro'];
        yield 'a list' => [['a', 1, null, true]];
        yield 'an empty list' => [[]];
    }

    #[DataProvider('readable')]
    public function testAReadableValue(mixed $value): void
    {
        self::assertSame(['plan' => $value], new LayoutContext()->values(self::layout(['plan']), ['plan' => $value]));
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function unreadable(): iterable
    {
        yield 'an object' => [new stdClass(), 'stdClass'];
        yield 'a map' => [['a' => 1], 'array'];
        yield 'a list of lists' => [[[1]], 'array'];
        yield 'a list of objects' => [[1, new stdClass()], 'array'];
    }

    #[DataProvider('unreadable')]
    public function testAnUnreadableValueIsRefused(mixed $value, string $type): void
    {
        $this->expectException(InvalidContext::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The context variable "plan" is a scalar, null or a list of them, not %s.', $type));

        new LayoutContext()->values(self::layout(['plan']), ['plan' => $value]);
    }

    public function testAnUnreadableProvidedValueIsRefused(): void
    {
        /** @var ArrayObject<int, list<string>> $asked */
        $asked = new ArrayObject();

        $this->expectException(InvalidContext::class);
        new LayoutContext([self::provider(['plan' => ['a' => 'b']], $asked)])->values(self::layout(['plan']));
    }

    public function testTheMessageOfAVariableProvidedTwice(): void
    {
        self::assertSame('Two providers give the context variable "plan": a variable belongs to one provider only.', InvalidContext::providedTwice('plan')->getMessage());
    }

    /**
     * @param list<string> $context
     */
    private static function layout(array $context): FieldLayout
    {
        return new ArrayLayoutReader()->read(['context' => $context, 'tabs' => [['name' => 'one', 'label' => 'One', 'fields' => [['field' => 'title']]]]]);
    }

    /**
     * @param array<string, mixed>           $values
     * @param ArrayObject<int, list<string>> $asked
     */
    private static function provider(array $values, ArrayObject $asked): ContextProviderInterface
    {
        return new readonly class($values, $asked) implements ContextProviderInterface {
            /**
             * @param array<string, mixed>           $values
             * @param ArrayObject<int, list<string>> $asked
             */
            public function __construct(private array $values, private ArrayObject $asked)
            {
            }

            public function values(array $names): array
            {
                $this->asked->append($names);

                return $this->values;
            }
        };
    }
}
