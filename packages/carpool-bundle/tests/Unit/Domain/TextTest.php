<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\CarpoolBundle\Domain\Enum\Refusal;
use Phil\CarpoolBundle\Domain\Exception\InputRefused;
use Phil\CarpoolBundle\Domain\Exception\NotFound;
use Phil\CarpoolBundle\Domain\Text;
use Phil\CarpoolBundle\Tests\Unit\Fixture\AssertsRefusal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Text::class)]
#[CoversClass(InputRefused::class)]
#[CoversClass(NotFound::class)]
final class TextTest extends TestCase
{
    use AssertsRefusal;

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function lines(): iterable
    {
        yield 'one character' => ['é', 'é'];
        yield 'the longest' => [str_repeat('é', 5), str_repeat('é', 5)];
        yield 'trimmed before it is measured' => ["  abcde \n", 'abcde'];
        yield 'control characters' => ["a\0\x07b", 'a b'];
        yield 'line and paragraph separators' => ["a\u{2028}\u{2029}b", 'a b'];
        yield 'a direction override' => ["a\u{202E}b", 'a b'];
        yield 'a direction isolate' => ["a\u{2066}b", 'a b'];
    }

    #[DataProvider('lines')]
    public function testALineIsTrimmedAndCleaned(string $typed, string $line): void
    {
        self::assertSame($line, Text::line($typed, 5));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedLines(): iterable
    {
        yield 'nothing' => [''];
        yield 'spaces' => ["  \t"];
        yield 'one too many' => [str_repeat('é', 6)];
        yield 'not UTF-8' => ["a\xFF"];
    }

    #[DataProvider('refusedLines')]
    public function testALineIsRefused(string $typed): void
    {
        self::assertRefused(Refusal::Line, static fn (): string => Text::line($typed, 5), ['%max%' => 5]);
    }

    public function testATextKeepsItsLinesAndItsTabs(): void
    {
        self::assertSame("a\nb\nc\td", Text::text(" a\r\nb\rc\td\0\u{202E}\u{2069}\n", 7));
        self::assertSame(str_repeat('é', 7), Text::text(str_repeat('é', 7), 7));
    }

    public function testATextIsRefused(): void
    {
        foreach (['', " \n ", "a\xFF", str_repeat('é', 8)] as $typed) {
            self::assertRefused(Refusal::Text, static fn (): string => Text::text($typed, 7), ['%max%' => 7]);
        }
    }

    public function testAnIdentifier(): void
    {
        foreach (['a', '7', 'Spring_2027.a-b', str_repeat('a', 64)] as $identifier) {
            self::assertSame($identifier, Text::identifier($identifier));
        }

        foreach (['', '-a', '.a', 'a b', "a\n", 'é', 'a/b', str_repeat('a', 65)] as $refused) {
            self::assertRefused(Refusal::Identifier, static fn (): string => Text::identifier($refused));
        }
    }

    public function testAMember(): void
    {
        foreach (['1', 'À', ' ada ', 'ada@example.org', str_repeat('a', 191), str_repeat('é', 95)] as $member) {
            self::assertSame($member, Text::member($member));
        }

        foreach (['', '  ', str_repeat('a', 192), str_repeat('é', 96), "a\0", "a\n", "a\u{202E}", "a\xFF"] as $refused) {
            self::assertRefused(Refusal::Identifier, static fn (): string => Text::member($refused));
        }
    }

    public function testTheKeyOfAMemberTellsTheCaseApart(): void
    {
        self::assertSame(hash('sha256', 'ada'), Text::memberKey('ada'));
        self::assertNotSame(Text::memberKey('ada'), Text::memberKey('Ada'));
    }

    public function testAUuid(): void
    {
        self::assertSame('01963a1e-0000-7000-8000-00000000abcd', Text::uuid('01963A1E-0000-7000-8000-00000000ABCD'));
        self::assertRefused(Refusal::Identifier, static fn (): string => Text::uuid('ada'));
    }

    public function testATimezone(): void
    {
        self::assertSame('America/Toronto', Text::timezone('America/Toronto')->getName());

        foreach (['', 'Mars/Olympus', "UTC\0", str_repeat('a', 65)] as $refused) {
            self::assertRefused(Refusal::Timezone, static fn (): object => Text::timezone($refused));
        }
    }

    public function testAnInstantIsKeptInUtcToTheSecond(): void
    {
        self::assertSame('2027-04-10 10:30:15.000000 UTC', Text::utc(new DateTimeImmutable('2027-04-10 06:30:15.75 America/Toronto'))->format('Y-m-d H:i:s.u e'));
    }

    public function testTheMessagesNeverRepeatWhatWasTyped(): void
    {
        self::assertSame('Refused: line.', InputRefused::because(Refusal::Line)->getMessage());
        self::assertSame('No such ride.', NotFound::of('ride')->getMessage());
    }
}
