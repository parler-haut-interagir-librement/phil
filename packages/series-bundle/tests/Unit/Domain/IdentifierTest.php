<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Tests\Unit\Domain;

use Phil\SeriesBundle\Domain\Exception\InvalidSeries;
use Phil\SeriesBundle\Domain\Identifier;
use Phil\SeriesBundle\Domain\ValueObject\Target;
use Phil\SeriesBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Identifier::class)]
#[CoversClass(Target::class)]
#[CoversClass(InvalidSeries::class)]
final class IdentifierTest extends TestCase
{
    use AssertsThrown;

    public function testAMember(): void
    {
        self::assertSame('member-1', Identifier::member('member-1'));
        self::assertSame('ā-ʀ', Identifier::member('ā-ʀ'));
        self::assertSame(str_repeat('é', 95).'a', Identifier::member(str_repeat('é', 95).'a'));

        foreach (['', '  ', 'ana@example.org', "ana\n", "\u{200B}ana", str_repeat('a', 192), "\xFF"] as $member) {
            self::assertThrown(InvalidSeries::class, 'A member is a stable identifier of 1 to 191 bytes', static fn (): string => Identifier::member($member));
        }
    }

    public function testAnIdentifier(): void
    {
        self::assertSame('01JKB00000000000000000000A', Identifier::id('01JKB00000000000000000000A', 'entry'));

        foreach (['', '01JKB00000000000000000000', '01JKB00000000000000000000AA', '01jkb00000000000000000000a', '01JKB0000000000000000000IL', "01JKB00000000000000000000A\n"] as $id) {
            self::assertThrown(InvalidSeries::class, 'The entry identifier is a ULID of 26 characters', static fn (): string => Identifier::id($id, 'entry'));
        }

        self::assertThrown(InvalidSeries::class, '; "a'.str_repeat('é', 39).'" is not', static fn (): string => Identifier::id('a'.str_repeat('é', 50), 'entry'));
    }

    public function testATypeAndATarget(): void
    {
        self::assertSame('a', Identifier::type('a'));
        self::assertSame('forum.thread_2-b', Identifier::type('forum.thread_2-b'));
        self::assertSame(str_repeat('a', 64), Identifier::type(str_repeat('a', 64)));

        foreach (['', 'Lesson', '1lesson', 'les:son', str_repeat('a', 65), "lesson\n", '.lesson'] as $type) {
            self::assertThrown(InvalidSeries::class, 'A target type is 1 to 64 lowercase ASCII letters', static fn (): string => Identifier::type($type));
        }

        self::assertSame('x', Identifier::targetId('x'));
        self::assertSame('ā/ʀ', Identifier::targetId('ā/ʀ'));
        self::assertSame(str_repeat('é', 95).'a', Identifier::targetId(str_repeat('é', 95).'a'));

        foreach (['', 'a b', "a\tb", "a\u{00A0}b", str_repeat('a', 192), "\xFF", "a\u{200B}"] as $id) {
            self::assertThrown(InvalidSeries::class, 'A target identifier is 1 to 191 bytes', static fn (): string => Identifier::targetId($id));
        }

        $target = new Target('lesson', 'algebra/1');
        self::assertSame('lesson', $target->type);
        self::assertSame('algebra/1', $target->id);
        self::assertSame('lesson:algebra/1', $target->key());
        self::assertThrown(InvalidSeries::class, 'target type', static fn (): Target => new Target('Lesson', '1'));
        self::assertThrown(InvalidSeries::class, 'target identifier', static fn (): Target => new Target('lesson', ''));
    }

    public function testATitle(): void
    {
        self::assertSame('Vectors', Identifier::title("  Vectors \t"));
        self::assertSame('Vecteurs : ā et ʀ', Identifier::title('Vecteurs : ā et ʀ'));
        self::assertSame(str_repeat('é', 191), Identifier::title(str_repeat('é', 191)));

        foreach (['', '   ', "Line\nbreak", str_repeat('a', 192), "\xFF", "a\u{200B}"] as $title) {
            self::assertThrown(InvalidSeries::class, 'A title is 1 to 191 characters of printable UTF-8 on one line.', static fn (): string => Identifier::title($title));
        }
    }

    public function testADuration(): void
    {
        foreach (['PT1H', 'PT60M', 'PT3600S', 'P1D', 'P1W', 'P2W3D', 'P1M', 'P12M', 'P1Y', 'P366D', 'P1DT12H', 'PT8784H'] as $duration) {
            self::assertSame($duration, Identifier::duration($duration, 'cadence'));
        }

        foreach (['', 'P', 'PT', 'P1', '1D', 'P1.5D', 'P-1D', 'p1d', 'P1DT', 'PT1D', 'P1H', ' P1D', "P1D\n", 'P10000D', 'PT1000000H'] as $duration) {
            self::assertThrown(InvalidSeries::class, 'A cadence is an ISO 8601 duration of whole numbers', static fn (): string => Identifier::duration($duration, 'cadence'));
        }

        foreach (['PT59M59S', 'PT3599S', 'P367D', 'P13M', 'P1Y1D', 'PT8785H', 'P0D'] as $duration) {
            self::assertThrown(InvalidSeries::class, 'A drip interval lasts from one hour to 366 days.', static fn (): string => Identifier::duration($duration, 'drip interval'));
        }
    }
}
