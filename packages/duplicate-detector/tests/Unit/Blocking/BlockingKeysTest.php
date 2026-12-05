<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Tests\Unit\Blocking;

use Phil\DuplicateDetector\Blocking\FieldPrefix;
use Phil\DuplicateDetector\Blocking\FieldValue;
use Phil\DuplicateDetector\Exception\InvalidConfiguration;
use Phil\DuplicateDetector\Normalizer\Casefold;
use Phil\DuplicateDetector\Normalizer\StripAccents;
use Phil\DuplicateDetector\Record;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(FieldValue::class)]
#[CoversClass(FieldPrefix::class)]
#[CoversClass(InvalidConfiguration::class)]
final class BlockingKeysTest extends TestCase
{
    public function testTheValueIsTheKeyOnceNormalized(): void
    {
        $key = new FieldValue('postal', [new Casefold()]);

        self::assertSame('postal', $key->field);
        self::assertSame(['h3z 2y7'], $key->keys(new Record('a', ['postal' => ' H3Z  2Y7'])));
        self::assertSame(['H3Z 2Y7'], new FieldValue('postal')->keys(new Record('a', ['postal' => 'H3Z 2Y7'])));
    }

    public function testNoValueNoKey(): void
    {
        $key = new FieldValue('postal', [new Casefold()]);

        self::assertSame([], $key->keys(new Record('a', [])));
        self::assertSame([], $key->keys(new Record('a', ['postal' => null])));
        self::assertSame([], $key->keys(new Record('a', ['postal' => '   '])));
        self::assertSame([], new FieldValue('postal')->keys(new Record('a', ['postal' => ' '])));
    }

    public function testThePrefixIsTheFirstCharacters(): void
    {
        $key = new FieldPrefix('family', 3, [new Casefold(), new StripAccents()]);

        self::assertSame('family', $key->field);
        self::assertSame(3, $key->length);
        self::assertSame(['eme'], $key->keys(new Record('a', ['family' => 'Émery'])));
        self::assertSame(['li'], $key->keys(new Record('a', ['family' => 'Li'])));
        self::assertSame([], $key->keys(new Record('a', [])));
        self::assertSame(['É'], new FieldPrefix('family', 1)->keys(new Record('a', ['family' => 'Émery'])));
    }

    public function testThirtyTwoCharactersIsTheLongestPrefix(): void
    {
        self::assertSame([str_repeat('a', 32)], new FieldPrefix('f', 32)->keys(new Record('a', ['f' => str_repeat('a', 40)])));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function refusedLengths(): iterable
    {
        yield 'zero' => [0];
        yield 'thirty-three' => [33];
    }

    #[DataProvider('refusedLengths')]
    public function testAPrefixOutOfItsBoundsIsRefused(int $length): void
    {
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('A blocking prefix is 1 to 32 characters; got %d.', $length));

        new FieldPrefix('family', $length);
    }

    public function testAFieldNameOutOfItsBoundsIsRefused(): void
    {
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessageIsOrContains('A blocking key names a field of 1 to 64 ASCII letters, digits, "_", "." or "-", starting with a letter; got "2".');

        new FieldPrefix('2', 3);
    }
}
