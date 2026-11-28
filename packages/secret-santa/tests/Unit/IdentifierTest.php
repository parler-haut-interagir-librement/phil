<?php

declare(strict_types=1);

namespace Phil\SecretSanta\Tests\Unit;

use Phil\SecretSanta\Exception\InvalidInput;
use Phil\SecretSanta\Identifier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Identifier::class)]
final class IdentifierTest extends TestCase
{
    public function testAcceptsUpTo255BytesOfUtf8(): void
    {
        self::assertSame('a', Identifier::check('a'));
        self::assertSame(str_repeat('é', 127).'a', Identifier::check(str_repeat('é', 127).'a'));
        self::assertSame('Zoé #2', Identifier::check('Zoé #2'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedIdentifiers(): iterable
    {
        yield 'empty' => [''];
        yield '256 bytes' => [str_repeat('a', 256)];
        yield '256 bytes of multibyte' => [str_repeat('é', 128)];
        yield 'a line feed' => ["a\nb"];
        yield 'a null byte' => ["a\0"];
        yield 'unit separator' => ["a\x1F"];
        yield 'delete' => ["a\x7F"];
        yield 'invalid UTF-8' => ["a\xC3"];
    }

    #[DataProvider('refusedIdentifiers')]
    public function testRefuses(string $id): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains('A participant identifier is 1 to 255 bytes of UTF-8 without control characters.');

        Identifier::check($id);
    }

    public function testAListIsCheckedDeduplicatedAndSortedInByteOrder(): void
    {
        self::assertSame(['B', 'a', 'b', 'é'], Identifier::checkList(['é', 'b', 'B', 'a'], 2, 4));
        self::assertSame(['10', '9'], Identifier::checkList([3 => '9', 7 => '10'], 2, 2));
    }

    public function testAListHasItsBounds(): void
    {
        self::assertCount(2, Identifier::checkList(['a', 'b'], 2, 3));
        self::assertCount(3, Identifier::checkList(['a', 'b', 'c'], 2, 3));

        foreach ([['a'], ['a', 'b', 'c', 'd']] as $ids) {
            try {
                Identifier::checkList($ids, 2, 3);
                self::fail('The list is out of its bounds.');
            } catch (InvalidInput $invalidInput) {
                self::assertSame('Give from 2 to 3 participants.', $invalidInput->getMessage());
            }
        }
    }

    public function testAListRefusesDuplicates(): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains('A participant is listed twice.');

        Identifier::checkList(['a', 'b', 'a'], 2, 5);
    }

    public function testAListRefusesWhatIsNotAString(): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains('A participant identifier is a string.');

        Identifier::checkList(['a', 7], 2, 5);
    }

    public function testAListChecksEachIdentifier(): void
    {
        $this->expectException(InvalidInput::class);

        Identifier::checkList(['a', ''], 2, 5);
    }
}
