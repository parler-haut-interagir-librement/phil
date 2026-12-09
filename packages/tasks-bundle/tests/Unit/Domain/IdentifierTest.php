<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Phil\TasksBundle\Domain\Exception\InvalidTask;
use Phil\TasksBundle\Domain\Identifier;
use Phil\TasksBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Identifier::class)]
#[CoversClass(InvalidTask::class)]
final class IdentifierTest extends TestCase
{
    use AssertsThrown;

    public function testAMember(): void
    {
        self::assertSame('ana', Identifier::member('ana'));
        self::assertSame('Zoé 7', Identifier::member('Zoé 7'));
        self::assertSame(str_repeat('a', 191), Identifier::member(str_repeat('a', 191)));
        self::assertSame('Zoë €à', Identifier::member('Zoë €à'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidMembers(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['  '];
        yield 'too long' => [str_repeat('a', 192)];
        yield 'not UTF-8' => ["\xFF"];
        yield 'a control' => ["a\nb"];
        yield 'an email address' => ['ana@example.org'];
    }

    #[DataProvider('invalidMembers')]
    public function testAnInvalidMember(string $member): void
    {
        self::assertThrown(InvalidTask::class, 'A member is a stable identifier of 1 to 191 bytes of printable UTF-8, never an email address.', static fn (): string => Identifier::member($member));
    }

    public function testATeam(): void
    {
        self::assertSame('crew', Identifier::team('crew'));
        self::assertSame('club@42', Identifier::team('club@42'));
        self::assertSame(str_repeat('t', 191), Identifier::team(str_repeat('t', 191)));
        self::assertSame('équipe-à€', Identifier::team('équipe-à€'));

        foreach (['', str_repeat('t', 192), "\xFF", 'a b', "a\tb", "a\u{00A0}b"] as $team) {
            self::assertThrown(InvalidTask::class, 'A team is 1 to 191 bytes of printable UTF-8, without spaces.', static fn (): string => Identifier::team($team));
        }
    }

    public function testAnIdentifier(): void
    {
        self::assertSame('01JKB00000000000000000000A', Identifier::id('01JKB00000000000000000000A', 'task'));

        self::assertThrown(InvalidTask::class, 'The task identifier is a ULID of 26 characters; "01jkb00000000000000000000a" is not.', static fn (): string => Identifier::id('01jkb00000000000000000000a', 'task'));
        self::assertThrown(InvalidTask::class, 'The board identifier is a ULID of 26 characters; "01JKB00000000000000000000A'."\n".'" is not.', static fn (): string => Identifier::id("01JKB00000000000000000000A\n", 'board'));
        self::assertThrown(InvalidTask::class, '"'.str_repeat('Z', 40).'" is not.', static fn (): string => Identifier::id(str_repeat('Z', 41), 'task'));
        self::assertThrown(InvalidTask::class, '"?" is not.', static fn (): string => Identifier::id("\xFF", 'task'));
        self::assertThrown(InvalidTask::class, '"'.str_repeat('é', 40).'" is not.', static fn (): string => Identifier::id(str_repeat('é', 41), 'task'));
    }

    public function testATypeAndATargetIdentifier(): void
    {
        self::assertSame('room', Identifier::type('room'));
        self::assertSame('a'.str_repeat('b', 63), Identifier::type('a'.str_repeat('b', 63)));
        self::assertSame('event.session_2-b', Identifier::type('event.session_2-b'));
        self::assertSame('42', Identifier::targetId('42'));
        self::assertSame(str_repeat('é', 95), Identifier::targetId(str_repeat('é', 95)));
        self::assertSame(str_repeat('a', 191), Identifier::targetId(str_repeat('a', 191)));
        self::assertSame('salle-à€', Identifier::targetId('salle-à€'));

        foreach (['', 'Room', '2room', 'a'.str_repeat('b', 64), 'room:1', "room\n"] as $type) {
            self::assertThrown(InvalidTask::class, 'A target type is 1 to 64 lowercase ASCII letters, digits, ".", "_" or "-", starting with a letter.', static fn (): string => Identifier::type($type));
        }

        foreach (['', str_repeat('a', 192), "\xFF", 'a b', "a\u{2028}b"] as $id) {
            self::assertThrown(InvalidTask::class, 'A target identifier is 1 to 191 bytes of printable UTF-8, without spaces.', static fn (): string => Identifier::targetId($id));
        }
    }

    public function testALine(): void
    {
        self::assertSame('Hall', Identifier::line('  Hall ', 4, 'title'));
        self::assertSame('ééé', Identifier::line('ééé', 3, 'title'));
        self::assertSame('à€', Identifier::line('à€', 2, 'title'));

        foreach (['', '   ', 'Hallo', "\xFF", "Ha\nl"] as $line) {
            self::assertThrown(InvalidTask::class, 'A column name is 1 to 4 characters of printable UTF-8 on one line.', static fn (): string => Identifier::line($line, 4, 'column name'));
        }
    }

    public function testALabel(): void
    {
        self::assertSame('Main hall', Identifier::label(' Main hall '));
        self::assertSame(str_repeat('é', 191), Identifier::label(str_repeat('é', 200)));
        self::assertSame(str_repeat('a', 191), Identifier::label(' '.str_repeat('a', 191).'b'));

        foreach (['', "\xFF", "a\nb"] as $label) {
            self::assertThrown(InvalidTask::class, 'label', static fn (): string => Identifier::label($label));
        }
    }

    public function testADescription(): void
    {
        self::assertSame('', Identifier::description('  '));
        self::assertSame("Two\nlines\tand a tab", Identifier::description(" Two\r\nlines\tand a tab\n"));
        self::assertSame(str_repeat('é', 10_000), Identifier::description(str_repeat('é', 10_000)));
        self::assertSame('à€', Identifier::description('à€'));

        foreach ([str_repeat('a', 10_001), "\xFF", "a\u{0007}b", "a\rb"] as $description) {
            self::assertThrown(InvalidTask::class, 'A description is at most 10000 characters of printable UTF-8, line breaks allowed.', static fn (): string => Identifier::description($description));
        }
    }

    public function testATimeZone(): void
    {
        self::assertSame('America/Toronto', Identifier::timezone('America/Toronto'));
        self::assertSame('UTC', Identifier::timezone('UTC'));
        self::assertSame('US/Eastern', Identifier::timezone('US/Eastern'));

        self::assertThrown(InvalidTask::class, 'A time zone is an IANA name such as "America/Toronto"; "Mars/Olympus" is not one.', static fn (): string => Identifier::timezone('Mars/Olympus'));
        self::assertThrown(InvalidTask::class, '"'.str_repeat('z', 40).'" is not one.', static fn (): string => Identifier::timezone(str_repeat('z', 41)));
        self::assertThrown(InvalidTask::class, '"?" is not one.', static fn (): string => Identifier::timezone("\xFF"));
        self::assertThrown(InvalidTask::class, '"'.str_repeat('é', 40).'" is not one.', static fn (): string => Identifier::timezone(str_repeat('é', 41)));
        self::assertThrown(InvalidTask::class, 'is not one', static fn (): string => Identifier::timezone('+05:00'));
    }

    public function testAWorkInProgressLimit(): void
    {
        self::assertNull(Identifier::wip(null));
        self::assertSame(1, Identifier::wip(1));
        self::assertSame(999, Identifier::wip(999));

        foreach ([0, 1_000] as $limit) {
            self::assertThrown(InvalidTask::class, 'A work-in-progress limit is 1 to 999 tasks, or none.', static fn (): ?int => Identifier::wip($limit));
        }
    }

    public function testAnInstantIsKeptInUtcToTheSecond(): void
    {
        $instant = Identifier::instant(new DateTimeImmutable('2026-12-07 10:30:15.75', new DateTimeZone('America/Toronto')));

        self::assertSame('2026-12-07 15:30:15.000000 UTC', $instant->format('Y-m-d H:i:s.u e'));
    }

    public function testAPage(): void
    {
        Identifier::page(1, 0);
        Identifier::page(200, 10);

        Identifier::limit(1);
        Identifier::limit(200);

        foreach ([[0, 0], [201, 0], [1, -1]] as [$limit, $offset]) {
            self::assertThrown(InvalidTask::class, 'A listing returns 1 to 200 rows from an offset of 0 or more.', static fn () => Identifier::page($limit, $offset));
        }

        foreach ([0, 201] as $limit) {
            self::assertThrown(InvalidTask::class, 'A listing returns 1 to 200 rows from an offset of 0 or more.', static fn () => Identifier::limit($limit));
        }
    }
}
