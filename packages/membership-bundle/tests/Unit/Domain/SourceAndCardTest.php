<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Tests\Unit\Domain;

use Phil\MembershipBundle\Domain\Exception\MembershipRefused;
use Phil\MembershipBundle\Domain\Membership\CardCode;
use Phil\MembershipBundle\Domain\Membership\MembershipStatus;
use Phil\MembershipBundle\Domain\Membership\Quota;
use Phil\MembershipBundle\Domain\Membership\Source;
use Phil\MembershipBundle\Domain\Membership\SourceKind;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Source::class)]
#[CoversClass(CardCode::class)]
#[CoversClass(MembershipStatus::class)]
#[CoversClass(Quota::class)]
#[CoversClass(MembershipRefused::class)]
final class SourceAndCardTest extends TestCase
{
    public function testASourceNamesItsKindAndReference(): void
    {
        self::assertSame([SourceKind::Subscription, 'sub-1'], [Source::subscription('sub-1')->kind, Source::subscription('sub-1')->reference]);
        self::assertSame([SourceKind::Purchase, 'A-100'], [Source::purchase('A-100')->kind, Source::purchase('A-100')->reference]);
        self::assertSame([SourceKind::Manual, null], [Source::manual()->kind, Source::manual()->reference]);
        self::assertSame('board', Source::manual('board')->reference);
        self::assertSame(255, \strlen((string) Source::of(SourceKind::Import, str_repeat('i', 255))->reference));
    }

    public function testSourcesAreEqualByKindAndReference(): void
    {
        self::assertTrue(Source::subscription('a')->equals(Source::subscription('a')));
        self::assertFalse(Source::subscription('a')->equals(Source::subscription('b')));
        self::assertFalse(Source::subscription('a')->equals(Source::purchase('a')));
    }

    /**
     * @return iterable<string, array{SourceKind, string|null}>
     */
    public static function invalidSources(): iterable
    {
        yield 'a subscription without reference' => [SourceKind::Subscription, null];
        yield 'an empty reference' => [SourceKind::Manual, ''];
        yield 'a reference too long' => [SourceKind::Import, str_repeat('i', 256)];
    }

    #[DataProvider('invalidSources')]
    public function testAnInvalidSourceIsRefused(SourceKind $kind, ?string $reference): void
    {
        $this->expectException(MembershipRefused::class);
        $this->expectExceptionMessageIsOrContains("The reference of a membership's source is 1 to 255 characters, and only a manual grant has none.");

        Source::of($kind, $reference);
    }

    public function testACardCodeIsRandomAndRead(): void
    {
        $code = CardCode::generate()->value;

        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $code);
        self::assertNotSame($code, CardCode::generate()->value);
        self::assertSame($code, CardCode::read($code)?->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notCodes(): iterable
    {
        yield 'empty' => [''];
        yield 'short' => [str_repeat('a', 31)];
        yield 'long' => [str_repeat('a', 33)];
        yield 'capitals' => [str_repeat('A', 32)];
        yield 'a trailing line' => [str_repeat('a', 32)."\n"];
        yield 'a leading space' => [' '.str_repeat('a', 31)];
        yield 'not hexadecimal' => [str_repeat('g', 32)];
    }

    #[DataProvider('notCodes')]
    public function testAnythingElseIsNoCode(string $value): void
    {
        self::assertNull(CardCode::read($value));
    }

    public function testTheStatusesInGoodStandingAndTheirRank(): void
    {
        $inGoodStanding = array_map(static fn (MembershipStatus $status): bool => $status->inGoodStanding(), MembershipStatus::cases());
        $ranks = array_map(static fn (MembershipStatus $status): int => $status->rank(), MembershipStatus::cases());

        self::assertSame([false, true, true, true, false, false], $inGoodStanding);
        self::assertSame([2, 4, 5, 3, 1, 0], $ranks);
    }

    public function testAQuotaTellsWhereItComesFrom(): void
    {
        self::assertFalse(new Quota('guest-tickets', 0)->fromMembership());
        self::assertTrue(new Quota('guest-tickets', 2, 'family', 'm-1')->fromMembership());
    }
}
