<?php

declare(strict_types=1);

namespace Phil\ReadingProgress\Tests\Unit;

use Phil\ReadingProgress\Block;
use Phil\ReadingProgress\Document;
use Phil\ReadingProgress\Exception\InvalidDocument;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Block::class)]
#[CoversClass(InvalidDocument::class)]
final class BlockTest extends TestCase
{
    public function testItCountsCharactersRatherThanBytes(): void
    {
        $block = new Block('intro', 'Déjà lu 📖');

        self::assertSame('intro', $block->id);
        self::assertSame('Déjà lu 📖', $block->text);
        self::assertSame(9, $block->length);
        self::assertSame(0, new Block('figure')->length);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function acceptedIdentifiers(): iterable
    {
        yield 'one letter' => ['a'];
        yield 'digits' => ['0123'];
        yield 'underscore first' => ['_b'];
        yield 'separators inside' => ['ch-1.sec:2_a'];
        yield '128 characters' => [str_repeat('a', 128)];
    }

    #[DataProvider('acceptedIdentifiers')]
    public function testAcceptedIdentifiers(string $id): void
    {
        self::assertSame($id, new Block($id)->id);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedIdentifiers(): iterable
    {
        yield 'empty' => [''];
        yield '129 characters' => [str_repeat('a', 129)];
        yield 'starting with a dash' => ['-a'];
        yield 'starting with a dot' => ['.a'];
        yield 'starting with a colon' => [':a'];
        yield 'a space' => ['a b'];
        yield 'a slash' => ['a/b'];
        yield 'a trailing new line' => ["a\n"];
        yield 'a leading new line' => ["\na"];
        yield 'an accent' => ['é'];
    }

    #[DataProvider('refusedIdentifiers')]
    public function testRefusedIdentifiers(string $id): void
    {
        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessageIsOrContains('A block identifier is 1 to 128 letters, digits, "_", ".", ":" or "-", not starting with ".", ":" or "-".');

        new Block($id);
    }

    public function testATextOfTheMostBytesIsAccepted(): void
    {
        self::assertSame(Block::MAX_BYTES, new Block('a', str_repeat('a', Block::MAX_BYTES))->length);
        self::assertSame(16_000_000, Block::MAX_BYTES);
    }

    public function testATextOfMoreBytesIsRefused(): void
    {
        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessageIsOrContains('The text of a block is at most 16000000 bytes long.');

        new Block('a', str_repeat('a', Block::MAX_BYTES + 1));
    }

    public function testATextThatIsNotUtf8IsRefused(): void
    {
        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessageIsOrContains('The text of the block "b" is not UTF-8.');

        new Block('b', "caf\xE9");
    }

    public function testTheMostBytesFollowTheDocumentLength(): void
    {
        self::assertSame(4 * Document::MAX_LENGTH, Block::MAX_BYTES);
    }
}
