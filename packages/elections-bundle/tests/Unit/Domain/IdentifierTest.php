<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Tests\Unit\Domain;

use Phil\ElectionsBundle\Domain\Exception\InvalidElection;
use Phil\ElectionsBundle\Domain\Identifier;
use Phil\ElectionsBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Identifier::class)]
#[CoversClass(InvalidElection::class)]
final class IdentifierTest extends TestCase
{
    use AssertsThrown;

    public function testAMember(): void
    {
        self::assertSame('member-1', Identifier::member('member-1'));
        self::assertSame(str_repeat('m', 191), Identifier::member(str_repeat('m', 191)));
        self::assertSame('é', Identifier::member('é'));
        self::assertSame('€uro', Identifier::member('€uro'));

        foreach (['', ' ', str_repeat('m', 192), "a\nb", 'a@b.c', "\xff"] as $member) {
            self::assertThrown(InvalidElection::class, 'A member is a stable identifier of 1 to 191 bytes of printable UTF-8, never an email address.', static fn (): string => Identifier::member($member));
        }
    }

    public function testTheStandInOfACandidate(): void
    {
        $id = '01JDRZ0000000000000000001A';

        self::assertSame('ghost-'.$id, Identifier::candidateStandIn('ghost', $id));
        self::assertSame(str_repeat('g', 164).'-'.$id, Identifier::candidateStandIn(str_repeat('g', 165), $id));
        self::assertSame(str_repeat('€', 54).'-'.$id, Identifier::candidateStandIn(str_repeat('€', 63), $id));
        self::assertSame(191, \strlen(Identifier::candidateStandIn(str_repeat('g', 191), $id)));
        self::assertThrown(InvalidElection::class, null, static fn (): string => Identifier::candidateStandIn(str_repeat('g', 192), $id));
    }

    public function testAnIdentifier(): void
    {
        self::assertSame('01JDRZ0000000000000000000A', Identifier::id('01JDRZ0000000000000000000A', 'election'));

        self::assertThrown(InvalidElection::class, 'The candidacy identifier is a ULID of 26 characters; "01jdrz0000000000000000000a" is not.', static fn (): string => Identifier::id('01jdrz0000000000000000000a', 'candidacy'));
        self::assertThrown(InvalidElection::class, 'The election identifier is a ULID of 26 characters; "'.str_repeat('0', 40).'" is not.', static fn (): string => Identifier::id(str_repeat('0', 41), 'election'));
        self::assertThrown(InvalidElection::class, 'The election identifier is a ULID of 26 characters; "'.str_repeat('€', 40).'" is not.', static fn (): string => Identifier::id(str_repeat('€', 41), 'election'));
        self::assertThrown(InvalidElection::class, 'The election identifier is a ULID of 26 characters; "?" is not.', static fn (): string => Identifier::id("\xff", 'election'));
        self::assertThrown(InvalidElection::class, null, static fn (): string => Identifier::id('01JDRZ0000000000000000000U', 'election'));
        self::assertThrown(InvalidElection::class, null, static fn (): string => Identifier::id("01JDRZ0000000000000000000A\n", 'election'));
    }

    public function testAScope(): void
    {
        self::assertSame('forum:general/help-1.2_x', Identifier::scope('forum:general/help-1.2_x'));
        self::assertSame(str_repeat('s', 191), Identifier::scope(str_repeat('s', 191)));

        foreach (['', '-forum', 'a b', str_repeat('s', 192), "forum\n"] as $scope) {
            self::assertThrown(InvalidElection::class, 'A scope is 1 to 191 letters, digits, ".", "_", ":", "/" or "-", starting with a letter or a digit.', static fn (): string => Identifier::scope($scope));
        }
    }

    public function testATitleANameAndAQuestion(): void
    {
        self::assertSame('Mod', Identifier::title('  Mod  '));
        self::assertSame(str_repeat('é', 150), Identifier::title(str_repeat('é', 150)));
        self::assertSame('A', Identifier::name('A'));
        self::assertSame('€', Identifier::name('€'));
        self::assertSame(str_repeat('é', 100), Identifier::name(str_repeat('é', 100)));
        self::assertSame('Why', Identifier::question('Why'));
        self::assertSame(str_repeat('é', 500), Identifier::question(str_repeat('é', 500)));

        self::assertThrown(InvalidElection::class, 'An election title is 3 to 150 characters of printable UTF-8 on one line.', static fn (): string => Identifier::title('Mo'));
        self::assertThrown(InvalidElection::class, null, static fn (): string => Identifier::title('éé'));
        self::assertThrown(InvalidElection::class, null, static fn (): string => Identifier::title(str_repeat('é', 151)));
        self::assertThrown(InvalidElection::class, null, static fn (): string => Identifier::title("Mod\nerators"));
        self::assertThrown(InvalidElection::class, null, static fn (): string => Identifier::title("Mod\xff"));
        self::assertThrown(InvalidElection::class, 'The name of a candidate is 1 to 100 characters of printable UTF-8 on one line.', static fn (): string => Identifier::name(' '));
        self::assertThrown(InvalidElection::class, null, static fn (): string => Identifier::name(str_repeat('é', 101)));
        self::assertThrown(InvalidElection::class, 'A question is 3 to 500 characters of printable UTF-8 on one line.', static fn (): string => Identifier::question('Wh'));
        self::assertThrown(InvalidElection::class, null, static fn (): string => Identifier::question(str_repeat('é', 501)));
    }

    public function testTheQuestions(): void
    {
        self::assertSame([], Identifier::questions([]));
        self::assertSame(['Why?', 'When?'], Identifier::questions([' Why? ', 'When?']));
        self::assertCount(10, Identifier::questions(array_map(static fn (int $i): string => 'Question '.$i, range(1, 10))));

        self::assertThrown(InvalidElection::class, 'An election asks its candidates a list of at most 10 questions.', static fn (): array => Identifier::questions(array_map(static fn (int $i): string => 'Question '.$i, range(1, 11))));
        self::assertThrown(InvalidElection::class, 'An election asks its candidates a list of at most 10 questions.', static fn (): array => Identifier::questions([1 => 'Why?']));
        self::assertThrown(InvalidElection::class, 'A question is a text.', static fn (): array => Identifier::questions([12]));
        self::assertThrown(InvalidElection::class, 'An election asks each question once.', static fn (): array => Identifier::questions(['Why?', ' Why?']));
    }

    public function testTheSeats(): void
    {
        self::assertSame(1, Identifier::seats(1));
        self::assertSame(20, Identifier::seats(20));

        self::assertThrown(InvalidElection::class, 'An election fills 1 to 20 seats, not 0.', static fn (): int => Identifier::seats(0));
        self::assertThrown(InvalidElection::class, 'An election fills 1 to 20 seats, not 21.', static fn (): int => Identifier::seats(21));
    }

    public function testAText(): void
    {
        self::assertSame("Line one\n\tLine two", Identifier::text("  Line one\r\n\tLine two \n", 'A statement'));
        self::assertSame(str_repeat('é', 5000), Identifier::text(str_repeat('é', 5000), 'A statement'));
        self::assertNull(Identifier::optionalText(null, 'A statement'));
        self::assertNull(Identifier::optionalText(" \n ", 'A statement'));
        self::assertSame('Yes.', Identifier::optionalText(' Yes. ', 'A statement'));
        self::assertSame('Five €.', Identifier::text('Five €.', 'A statement'));

        foreach (['', " \n ", str_repeat('é', 5001), "Bell\x07", "Bad\xff"] as $text) {
            self::assertThrown(InvalidElection::class, 'A statement is 1 to 5000 characters of UTF-8, without control characters but line breaks and tabs.', static fn (): string => Identifier::text($text, 'A statement'));
        }

        self::assertThrown(InvalidElection::class, null, static fn (): ?string => Identifier::optionalText("Bell\x07", 'A statement'));
    }

    public function testTheBoundsOfAPage(): void
    {
        $this->expectNotToPerformAssertions();

        Identifier::page(1, 0);
        Identifier::page(200, 10);
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function pages(): iterable
    {
        yield 'none' => [0, 0];
        yield 'too many' => [201, 0];
        yield 'a negative offset' => [20, -1];
    }

    #[DataProvider('pages')]
    public function testAPageOutOfBounds(int $limit, int $offset): void
    {
        self::assertThrown(InvalidElection::class, 'A listing returns 1 to 200 rows from an offset of 0 or more.', static fn () => Identifier::page($limit, $offset));
    }
}
