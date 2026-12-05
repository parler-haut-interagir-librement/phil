<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits\Tests\Unit;

use Phil\SuggestedEdits\Exception\InvalidSuggestion;
use Phil\SuggestedEdits\Target;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Target::class)]
#[CoversClass(InvalidSuggestion::class)]
final class TargetTest extends TestCase
{
    public function testATargetKeepsItsSubjectAndBlock(): void
    {
        $target = Target::of('answer:42', 'intro_2');

        self::assertSame('answer:42', $target->subject);
        self::assertSame('intro_2', $target->block);
        self::assertSame('answer:42#intro_2', $target->key());
        self::assertSame('wiki/page.7', Target::of('wiki/page.7')->key());
        self::assertNull(Target::of('wiki/page.7')->block);
    }

    public function testTheBoundsAreAccepted(): void
    {
        self::assertSame(str_repeat('a', 191), Target::of(str_repeat('a', 191))->subject);
        self::assertSame('9', Target::of('9')->subject);
        self::assertSame(str_repeat('b', 64), Target::of('a', str_repeat('b', 64))->block);
        self::assertSame('A-z_0', Target::of('a', 'A-z_0')->block);
    }

    public function testTargetsAreComparedBySubjectAndBlock(): void
    {
        self::assertTrue(Target::of('a:1')->equals(Target::of('a:1')));
        self::assertTrue(Target::of('a:1', 'b')->equals(Target::of('a:1', 'b')));
        self::assertFalse(Target::of('a:1')->equals(Target::of('a:1', 'b')));
        self::assertFalse(Target::of('a:1', 'b')->equals(Target::of('a:1', 'c')));
        self::assertFalse(Target::of('a:1', 'b')->equals(Target::of('a:2', 'b')));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedSubjects(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('a', 192)];
        yield 'starts with a dot' => ['.a'];
        yield 'space' => ['a b'];
        yield 'hash' => ['a#b'];
        yield 'new line at the end' => ["a\n"];
    }

    #[DataProvider('refusedSubjects')]
    public function testARefusedSubjectThrows(string $subject): void
    {
        $this->expectException(InvalidSuggestion::class);
        $this->expectExceptionMessageIsOrContains('A subject is 1 to 191 letters, digits, ".", "_", ":", "/" or "-", starting with a letter or a digit.');

        Target::of($subject);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedBlocks(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('a', 65)];
        yield 'colon' => ['a:b'];
        yield 'new line at the end' => ["a\n"];
    }

    #[DataProvider('refusedBlocks')]
    public function testARefusedBlockThrows(string $block): void
    {
        $this->expectException(InvalidSuggestion::class);
        $this->expectExceptionMessageIsOrContains('A block is 1 to 64 letters, digits, "_" or "-".');

        Target::of('a:1', $block);
    }
}
