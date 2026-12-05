<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits\Tests\Unit;

use Phil\SuggestedEdits\Exception\InvalidSuggestion;
use Phil\SuggestedEdits\Identifier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Identifier::class)]
#[CoversClass(InvalidSuggestion::class)]
final class IdentifierTest extends TestCase
{
    public function testAMemberIsKeptUnchanged(): void
    {
        self::assertSame('member-1', Identifier::member('member-1'));
        self::assertSame('Élise', Identifier::member('Élise'));
        self::assertSame(str_repeat('a', 191), Identifier::member(str_repeat('a', 191)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedMembers(): iterable
    {
        yield 'empty' => [''];
        yield 'spaces' => ['  '];
        yield 'too long' => [str_repeat('a', 192)];
        yield 'email' => ['a@example.org'];
        yield 'control' => ["a\x00"];
        yield 'not UTF-8' => ["\xFF"];
    }

    #[DataProvider('refusedMembers')]
    public function testARefusedMemberThrows(string $member): void
    {
        $this->expectException(InvalidSuggestion::class);
        $this->expectExceptionMessageIsOrContains('A member is a stable identifier of 1 to 191 bytes of printable UTF-8, never an email address.');

        Identifier::member($member);
    }

    public function testASummaryReadsItsLineEndsAsNewLines(): void
    {
        self::assertSame("Typo\nand a link", Identifier::summary("Typo\r\nand a link"));
        self::assertSame("Typo\nfixed", Identifier::summary("Typo\rfixed"));
        self::assertSame('Fixed a typo', Identifier::summary('Fixed a typo'));
        self::assertSame('Prix en € et en Ā', Identifier::summary('Prix en € et en Ā'));
        self::assertSame(str_repeat('é', 500), Identifier::summary(str_repeat('é', 500)));
        self::assertSame(str_repeat('a', 499)."\n", Identifier::summary(str_repeat('a', 499)."\r\n"));
    }

    public function testAReasonIsCheckedLikeASummary(): void
    {
        self::assertSame("Not sourced\nsee the talk page", Identifier::reason("Not sourced\r\nsee the talk page"));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedNotes(): iterable
    {
        yield 'empty' => [''];
        yield 'spaces' => [" \n "];
        yield 'too long' => [str_repeat('a', 501)];
        yield 'tab' => ["a\tb"];
        yield 'nul' => ["a\x00"];
        yield 'not UTF-8' => ["a\xFF"];
    }

    #[DataProvider('refusedNotes')]
    public function testARefusedSummaryThrows(string $summary): void
    {
        $this->expectException(InvalidSuggestion::class);
        $this->expectExceptionMessageIsOrContains('A summary is 1 to 500 printable characters, not only spaces.');

        Identifier::summary($summary);
    }

    #[DataProvider('refusedNotes')]
    public function testARefusedReasonThrows(string $reason): void
    {
        $this->expectException(InvalidSuggestion::class);
        $this->expectExceptionMessageIsOrContains('A reason is 1 to 500 printable characters, not only spaces.');

        Identifier::reason($reason);
    }
}
