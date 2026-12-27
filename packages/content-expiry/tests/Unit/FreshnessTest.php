<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit;

use Phil\ContentExpiry\Exception\ContentGone;
use Phil\ContentExpiry\Freshness;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\ContentExpiry\Rule\ExpiryRule;
use Phil\ContentExpiry\State\ExpiryState;
use Phil\ContentExpiry\State\ExpiryStatus;
use Phil\ContentExpiry\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Freshness::class)]
#[CoversClass(ExpiryState::class)]
#[CoversClass(ExpiryStatus::class)]
final class FreshnessTest extends TestCase
{
    /**
     * Each state from its very second, and the most pressing one when several hold.
     *
     * @param array<string, string> $dates
     */
    #[DataProvider('states')]
    public function testTheMostPressingStateIsTold(array $dates, ExpiryStatus $status, bool $warns): void
    {
        $world = new World();
        $world->store->save(new ExpiryRecord($world->online(), ...array_map(World::at(...), $dates)));

        $state = $world->freshness->of(World::page());

        self::assertSame($status, $state->status);
        self::assertSame($warns, $state->warnsReaders());
        self::assertSame('status.'.$status->value, $status->translationKey());
        self::assertEquals($world->record(), $state->record);
    }

    /**
     * @return iterable<string, array{array<string, string>, ExpiryStatus, bool}>
     */
    public static function states(): iterable
    {
        $now = '2027-03-01 12:00:00';
        $later = '2027-03-01 12:00:01';

        yield 'nothing' => [[], ExpiryStatus::Current, false];

        yield 'a second before each date' => [['visibleFrom' => $now, 'expiresAt' => $later, 'nextReviewAt' => $later, 'remindAt' => $later], ExpiryStatus::Current, false];

        yield 'a reminder' => [['expiresAt' => $later, 'nextReviewAt' => $later, 'remindAt' => $now], ExpiryStatus::ReviewDue, false];

        yield 'a verification' => [['expiresAt' => $later, 'nextReviewAt' => $now, 'remindAt' => $now], ExpiryStatus::Unverified, true];

        yield 'an expiry' => [['expiresAt' => $now, 'nextReviewAt' => $now, 'remindAt' => $now], ExpiryStatus::Expired, true];

        yield 'an embargo' => [['visibleFrom' => $later, 'expiresAt' => $now, 'nextReviewAt' => $now, 'remindAt' => $now], ExpiryStatus::Embargoed, false];
    }

    public function testAnOldContentIsDatedFromItsPublication(): void
    {
        $world = new World(new ExpiryRule('page', datedAfterDays: 60));
        $page = $world->online(version: 3, publishedAt: '2027-01-01 00:00:00');

        $young = $world->freshness->of($page, World::at('2027-03-01 23:59:59'));
        $old = $world->freshness->of($page, World::at('2027-03-02 00:00:00'));

        self::assertSame([ExpiryStatus::Current, false, false], [$young->status, $young->isDated, $young->warnsReaders()]);
        self::assertSame([ExpiryStatus::Dated, true, true], [$old->status, $old->isDated, $old->warnsReaders()]);
        self::assertSame([true, 3, 'month', 2], [$old->isOnline, $old->liveVersion, $old->age?->unit, $old->age?->count]);
        self::assertEquals(World::at('2027-01-01'), $old->publishedAt);
        self::assertSame($page, $old->publication);
        self::assertNull($old->record);
        self::assertFalse($old->changedSinceVerification);
    }

    public function testAVerificationMakesAnOldContentYoungAgain(): void
    {
        $world = new World(new ExpiryRule('page', datedAfterDays: 30));
        $page = $world->online(version: 2);
        $world->store->save(new ExpiryRecord($page)->verified(World::at('2027-02-01'), 'ada', 2));

        self::assertFalse($world->freshness->of($page)->isDated);
        self::assertTrue($world->freshness->of($page, World::at('2027-03-03'))->isDated);

        // Published again after its verification: the newer of the two counts, and the version is another one.
        $world->online(version: 3, publishedAt: '2027-02-20 00:00:00');
        $state = $world->freshness->of($page, World::at('2027-03-03'));
        self::assertFalse($state->isDated);
        self::assertTrue($state->changedSinceVerification);
    }

    public function testAContentOfflineHasNoAge(): void
    {
        $world = new World(new ExpiryRule('page', datedAfterDays: 1));
        $state = $world->freshness->of($world->draft());

        self::assertSame([ExpiryStatus::Current, false, null, null, null, false], [$state->status, $state->isOnline, $state->liveVersion, $state->publishedAt, $state->age, $state->isDated]);
    }

    public function testEachLanguageHasItsOwnState(): void
    {
        $world = new World();
        $world->online('en');
        $world->online('fr');
        $world->store->save(new ExpiryRecord(World::page('fr'), nextReviewAt: World::at('2027-01-01')));

        self::assertSame(['en' => ExpiryStatus::Current, 'fr' => ExpiryStatus::Unverified], array_column(array_map(static fn (ExpiryState $state): array => [$state->publication->locale->value, $state->status], $world->freshness->ofLanguages(World::page()->reference)), 1, 0));
    }

    public function testAContentThatIsGoneIsSaidGone(): void
    {
        $world = new World();

        try {
            $world->freshness->ofLanguages(World::page()->reference);
            self::fail('The content is gone.');
        } catch (ContentGone $contentGone) {
            self::assertSame('Content deleted: page:1 no longer exists.', $contentGone->getMessage());
        }

        $this->expectExceptionObject(ContentGone::named('page:1@en'));
        $world->freshness->of(World::page());
    }
}
