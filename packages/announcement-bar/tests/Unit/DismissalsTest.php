<?php

declare(strict_types=1);

namespace Phil\AnnouncementBar\Tests\Unit;

use Phil\AnnouncementBar\Announcement;
use Phil\AnnouncementBar\Dismissals;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Dismissals::class)]
final class DismissalsTest extends TestCase
{
    public function testNone(): void
    {
        $none = Dismissals::none();

        self::assertCount(0, $none);
        self::assertSame([], $none->keys());
        self::assertSame('', $none->toString());
        self::assertFalse($none->has(new Announcement('sale', 'Sale')));
    }

    public function testClosingAnAnnouncement(): void
    {
        $sale = new Announcement('sale', 'Sale');
        $edited = new Announcement('sale', 'Sale ends tonight');
        $dismissals = Dismissals::none()->with($sale);

        self::assertTrue($dismissals->has($sale));
        self::assertFalse($dismissals->has($edited), 'an edited announcement shows again');
        self::assertSame([$sale->dismissalKey()], $dismissals->keys());
        self::assertSame($sale->dismissalKey(), $dismissals->toString());

        $again = $dismissals->with($edited);

        self::assertCount(1, $again);
        self::assertTrue($again->has($edited));
        self::assertFalse($again->has($sale));
        self::assertCount(1, $dismissals, 'dismissals are immutable');
    }

    public function testClosingAgainMovesTheKeyToTheEnd(): void
    {
        $a = new Announcement('a', 'A');
        $b = new Announcement('b', 'B');

        self::assertSame([$b->dismissalKey(), $a->dismissalKey()], Dismissals::none()->with($a)->with($b)->with($a)->keys());
    }

    public function testTheOldestIsDroppedPastTheLimit(): void
    {
        $dismissals = Dismissals::none();
        $first = new Announcement('a0', 'A');

        $dismissals = $dismissals->with($first);

        for ($i = 1; $i < Dismissals::MAX_KEYS; ++$i) {
            $dismissals = $dismissals->with(new Announcement('a'.$i, 'A'));
        }

        self::assertCount(Dismissals::MAX_KEYS, $dismissals);
        self::assertTrue($dismissals->has($first));

        $dismissals = $dismissals->with(new Announcement('last', 'A'));

        self::assertCount(Dismissals::MAX_KEYS, $dismissals);
        self::assertFalse($dismissals->has($first));
        self::assertTrue($dismissals->has(new Announcement('a1', 'A')));
        self::assertTrue($dismissals->has(new Announcement('last', 'A')));
    }

    public function testWithout(): void
    {
        $a = new Announcement('a', 'A');
        $b = new Announcement('b', 'B');
        $dismissals = Dismissals::none()->with($a)->with($b);

        self::assertSame([$b->dismissalKey()], $dismissals->without('a')->keys());
        self::assertSame($dismissals->keys(), $dismissals->without('c')->keys());
        self::assertCount(2, $dismissals);
    }

    public function testPrunedToThePublishedVersions(): void
    {
        $kept = new Announcement('kept', 'Kept');
        $edited = new Announcement('edited', 'Before');
        $removed = new Announcement('removed', 'Removed');
        $dismissals = Dismissals::none()->with($kept)->with($edited)->with($removed);

        $pruned = $dismissals->prunedTo([new Announcement('edited', 'After'), $kept, new Announcement('new', 'New')]);

        self::assertSame([$kept->dismissalKey()], $pruned->keys());
        self::assertCount(3, $dismissals);
    }

    public function testStoredTextRoundTrips(): void
    {
        $a = new Announcement('a', 'A');
        $b = new Announcement('123', 'B');
        $stored = Dismissals::none()->with($a)->with($b)->toString();

        self::assertSame($a->dismissalKey().'~'.$b->dismissalKey(), $stored);

        $read = Dismissals::fromString($stored);

        self::assertTrue($read->has($a));
        self::assertTrue($read->has($b));
        self::assertSame($stored, $read->toString());
        self::assertSame([$b->dismissalKey()], $read->prunedTo([$b])->keys());
        self::assertSame([$a->dismissalKey()], $read->without('123')->keys());
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideStoredTexts(): iterable
    {
        yield 'empty' => ['', []];
        yield 'one key' => ['sale.0123456789abcdef', ['sale.0123456789abcdef']];
        yield 'two keys' => ['a.0123456789abcdef~b.fedcba9876543210', ['a.0123456789abcdef', 'b.fedcba9876543210']];
        yield 'an identifier twice, the later wins' => ['a.0123456789abcdef~b.fedcba9876543210~a.1111111111111111', ['b.fedcba9876543210', 'a.1111111111111111']];
        yield 'garbage dropped' => ['nope~~a.0123456789abcdef~.0123456789abcdef~A.0123456789abcdef', ['a.0123456789abcdef']];
        yield 'a short fingerprint' => ['a.0123456789abcde', []];
        yield 'a long fingerprint' => ['a.0123456789abcdef0', []];
        yield 'an uppercase fingerprint' => ['a.0123456789ABCDEF', []];
        yield 'a fingerprint with a line after' => ["a.0123456789abcdef\n", []];
        yield 'an identifier with a dot' => ['a.b.0123456789abcdef', []];
        yield 'no dot' => ['a0123456789abcdef', []];
        yield 'the longest identifier' => [str_repeat('a', 64).'.0123456789abcdef', [str_repeat('a', 64).'.0123456789abcdef']];
        yield 'an identifier too long' => [str_repeat('a', 65).'.0123456789abcdef', []];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('provideStoredTexts')]
    public function testFromString(string $stored, array $expected): void
    {
        self::assertSame($expected, Dismissals::fromString($stored)->keys());
    }

    public function testFromStringKeepsTheLatestKeysWithinTheLimit(): void
    {
        $keys = array_map(static fn (int $i): string => \sprintf('a%d.%016x', $i, $i), range(1, Dismissals::MAX_KEYS + 5));
        $read = Dismissals::fromString(implode('~', $keys));

        self::assertSame(\array_slice($keys, 5), $read->keys());
    }

    public function testAStoredTextAtTheLengthLimitIsRead(): void
    {
        $keys = array_map(static fn (int $i): string => \sprintf('%064d.%016x', $i, $i), range(1, Dismissals::MAX_KEYS));
        $stored = implode('~', $keys).'~';

        self::assertSame(Dismissals::MAX_STORED_LENGTH, \strlen($stored));
        self::assertSame($keys, Dismissals::fromString($stored)->keys());
        self::assertSame(Dismissals::MAX_STORED_LENGTH - 1, \strlen(Dismissals::fromString($stored)->toString()));
        self::assertSame([], Dismissals::fromString($stored.'~')->keys());
    }
}
