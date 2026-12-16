<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Tests\Unit;

use DateTimeImmutable;
use Phil\ExternalEntitlements\Entitlement;
use Phil\ExternalEntitlements\Exception\InvalidEntitlement;
use Phil\ExternalEntitlements\Internal\Name;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Entitlement::class)]
#[CoversClass(Name::class)]
#[CoversClass(InvalidEntitlement::class)]
final class EntitlementTest extends TestCase
{
    public function testItKeepsItsMomentsInUtc(): void
    {
        $entitlement = Entitlement::of('patreon', 'member-1', 'early-access', new DateTimeImmutable('2026-12-01T08:00:00-05:00'), new DateTimeImmutable('2027-01-01T08:00:00-05:00'));

        self::assertSame('patreon', $entitlement->source);
        self::assertSame('member-1', $entitlement->memberId);
        self::assertSame('early-access', $entitlement->feature);
        self::assertSame('2026-12-01T13:00:00+00:00', $entitlement->start->format(\DATE_ATOM));
        self::assertSame('2027-01-01T13:00:00+00:00', $entitlement->end?->format(\DATE_ATOM));
    }

    public function testItHoldsFromItsStartUntilJustBeforeItsEnd(): void
    {
        $entitlement = Entitlement::of('patreon', 'm', 'f', new DateTimeImmutable('2026-12-01T00:00:00Z'), new DateTimeImmutable('2027-01-01T00:00:00Z'));

        self::assertFalse($entitlement->isActiveAt(new DateTimeImmutable('2026-11-30T23:59:59Z')));
        self::assertTrue($entitlement->isActiveAt(new DateTimeImmutable('2026-12-01T00:00:00Z')));
        self::assertTrue($entitlement->isActiveAt(new DateTimeImmutable('2026-12-31T23:59:59Z')));
        self::assertFalse($entitlement->isActiveAt(new DateTimeImmutable('2027-01-01T00:00:00Z')));
    }

    public function testWithoutAnEndItHoldsForever(): void
    {
        $entitlement = Entitlement::of('patreon', 'm', 'f', new DateTimeImmutable('2026-12-01T00:00:00Z'));

        self::assertNull($entitlement->end);
        self::assertTrue($entitlement->isActiveAt(new DateTimeImmutable('2126-12-01T00:00:00Z')));
    }

    public function testAnEndAtTheStartHoldsNever(): void
    {
        $moment = new DateTimeImmutable('2026-12-01T00:00:00Z');

        self::assertFalse(Entitlement::of('patreon', 'm', 'f', $moment, $moment)->isActiveAt($moment));
    }

    public function testAnEndBeforeTheStartIsRefused(): void
    {
        $this->expectExceptionObject(InvalidEntitlement::because('the end comes before the start'));

        Entitlement::of('patreon', 'm', 'f', new DateTimeImmutable('2026-12-01T00:00:00Z'), new DateTimeImmutable('2026-11-30T23:59:59Z'));
    }

    public function testEndingAtKeepsTheRestAndCanRemoveTheEnd(): void
    {
        $entitlement = Entitlement::of('patreon', 'm', 'f', new DateTimeImmutable('2026-12-01T00:00:00Z'));
        $ended = $entitlement->endingAt(new DateTimeImmutable('2026-12-05T00:00:00-05:00'));

        self::assertSame('2026-12-05T05:00:00+00:00', $ended->end?->format(\DATE_ATOM));
        self::assertEquals($entitlement->start, $ended->start);
        self::assertSame(['patreon', 'm', 'f'], [$ended->source, $ended->memberId, $ended->feature]);
        self::assertNull($ended->endingAt(null)->end);
    }

    public function testEndingBeforeTheStartIsRefused(): void
    {
        $this->expectException(InvalidEntitlement::class);

        Entitlement::of('patreon', 'm', 'f', new DateTimeImmutable('2026-12-01T00:00:00Z'))->endingAt(new DateTimeImmutable('2026-01-01T00:00:00Z'));
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function invalidNames(): iterable
    {
        yield 'uppercase source' => ['Patreon', 'm', 'f', 'source'];
        yield 'empty source' => ['', 'm', 'f', 'source'];
        yield 'source starting with a dash' => ['-patreon', 'm', 'f', 'source'];
        yield 'source of 65 characters' => [str_repeat('a', 65), 'm', 'f', 'source'];
        yield 'source with a trailing line feed' => ["patreon\n", 'm', 'f', 'source'];
        yield 'member with a space' => ['patreon', 'a b', 'f', 'member id'];
        yield 'empty member' => ['patreon', '', 'f', 'member id'];
        yield 'member starting with a dot' => ['patreon', '.m', 'f', 'member id'];
        yield 'member of 192 characters' => ['patreon', str_repeat('a', 192), 'f', 'member id'];
        yield 'member with a trailing line feed' => ['patreon', "m\n", 'f', 'member id'];
        yield 'member starting with an equals sign' => ['patreon', '=m', 'f', 'member id'];
        yield 'member with a slash' => ['patreon', 'a/b', 'f', 'member id'];
        yield 'uppercase feature' => ['patreon', 'm', 'Early', 'feature'];
        yield 'feature starting with a digit' => ['patreon', 'm', '1-early', 'feature'];
    }

    #[DataProvider('invalidNames')]
    public function testANameOutsideItsShapeIsRefused(string $source, string $member, string $feature, string $name): void
    {
        $this->expectExceptionMessageMatches('/^The entitlement is invalid: the '.$name.' is not an? (?:key|id) of .+, (?:64|191) at most\.$/');

        Entitlement::of($source, $member, $feature, new DateTimeImmutable('2026-12-01T00:00:00Z'));
    }

    public function testTheLongestNamesAreTaken(): void
    {
        $entitlement = Entitlement::of(str_repeat('a', 64), 'M'.str_repeat('a', 190), 'x:y.z_w-1', new DateTimeImmutable('2026-12-01T00:00:00Z'));

        self::assertSame(191, \strlen($entitlement->memberId));
        self::assertSame(64, \strlen($entitlement->source));
        self::assertSame('a@b:c', Entitlement::of('p', 'a@b:c', 'f', new DateTimeImmutable())->memberId);
        self::assertSame('MDEyOlNwb25zb3JzVGllcjE=', Entitlement::of('p', 'MDEyOlNwb25zb3JzVGllcjE=', 'f', new DateTimeImmutable())->memberId);
    }
}
