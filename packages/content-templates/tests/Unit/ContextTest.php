<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Tests\Unit;

use DateTimeZone;
use Phil\ContentTemplates\Context;
use Phil\ContentTemplates\Exception\InvalidFill;
use Phil\ContentTemplates\Values;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Stringable;

#[CoversClass(Context::class)]
#[CoversClass(Values::class)]
#[CoversClass(InvalidFill::class)]
final class ContextTest extends TestCase
{
    public function testTheValuesAreTexts(): void
    {
        $name = new class implements Stringable {
            public function __toString(): string
            {
                return 'Ana';
            }
        };

        $context = Context::of(['author.name' => $name, 'count' => 3, 'ratio' => 1.5, 'none' => null, 'lines' => "a\r\nb\rc\td"]);

        self::assertSame(['author.name' => 'Ana', 'count' => '3', 'ratio' => '1.5', 'none' => '', 'lines' => "a\nb\nc\td"], $context->values);
        self::assertSame('UTC', $context->timezone->getName());
        self::assertSame('America/Toronto', Context::of([], new DateTimeZone('America/Toronto'))->timezone->getName());
        self::assertSame([], Context::of()->values);
    }

    public function testTheLongestValue(): void
    {
        self::assertSame(str_repeat('é', 10_000), Values::text(str_repeat('é', 10_000), 'x'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refused(): iterable
    {
        yield 'too long' => [str_repeat('é', 10_001)];
        yield 'not UTF-8' => ["\xFF"];
        yield 'nul' => ["a\x00"];
        yield 'backspace' => ["a\x08"];
        yield 'vertical tab' => ["a\x0B"];
        yield 'unit separator' => ["a\x1F"];
        yield 'delete' => ["a\x7F"];
    }

    #[DataProvider('refused')]
    public function testARefusedValueThrows(string $value): void
    {
        $this->expectException(InvalidFill::class);
        $this->expectExceptionMessageIsOrContains('The variable "x" is not UTF-8, is longer than 10 000 characters or holds a control character.');

        Context::of(['x' => $value]);
    }

    public function testAValueThatIsNoTextThrows(): void
    {
        $this->expectException(InvalidFill::class);
        $this->expectExceptionMessageIsOrContains('The variable "x" is not a text.');

        Context::of(['x' => new stdClass()]); // @phpstan-ignore argument.type
    }

    public function testAnArrayIsNoText(): void
    {
        $this->expectException(InvalidFill::class);
        $this->expectExceptionMessageIsOrContains('The field is not a text.');

        Values::text([], 'the field');
    }

    public function testABooleanIsNoText(): void
    {
        $this->expectException(InvalidFill::class);

        Values::text(true, 'the field');
    }
}
