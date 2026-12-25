<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Unit\Application;

use DateInterval;
use Phil\ClassifiedsBundle\Application\AdRules;
use Phil\ClassifiedsBundle\Domain\AdDetails;
use Phil\ClassifiedsBundle\Domain\DeclineReason;
use Phil\ClassifiedsBundle\Domain\Event\AdAwaitsReview;
use Phil\ClassifiedsBundle\Domain\Event\AdClosed;
use Phil\ClassifiedsBundle\Domain\Event\AdPublished;
use Phil\ClassifiedsBundle\Domain\Event\AdRejected;
use Phil\ClassifiedsBundle\Domain\Event\ResponseDeclined;
use Phil\ClassifiedsBundle\Domain\Exception\AdProblem;
use Phil\ClassifiedsBundle\Domain\Exception\ConcurrentChange;
use Phil\ClassifiedsBundle\Domain\Exception\UnknownAd;
use Phil\ClassifiedsBundle\Domain\Model\Ad;
use Phil\ClassifiedsBundle\Domain\Outcome;
use Phil\ClassifiedsBundle\Domain\Photo;
use Phil\ClassifiedsBundle\Domain\Price;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\AssertsRefusal;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\World;
use Phil\Listings\Criteria;
use Phil\Listings\Criterion;
use Phil\Listings\ListingStatus;
use Phil\Listings\Location;
use Phil\Listings\Moderation;
use Phil\Listings\ModerationReason;
use Phil\Listings\ResponseId;
use Phil\Listings\ResponseStatus;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;

#[CoversNamespace('Phil\ClassifiedsBundle')]
final class AdsTest extends TestCase
{
    use AssertsRefusal;

    public function testADraftIsPublishedForThirtyDays(): void
    {
        $world = new World();
        $draft = $world->draft();

        self::assertSame([ListingStatus::Draft, false, 1], [$draft->status(), $draft->isVisibleAt($world->clock->now()), $draft->revision()]);
        self::assertSame([], $world->dispatcher->flush());

        $world->travel('+2 hours');
        $published = $world->ads->submit(World::id('ad-1'), World::member('ada'));

        self::assertEquals([new AdPublished(World::id('ad-1'), World::member('ada'))], $world->dispatcher->flush());
        self::assertSame(ListingStatus::Published, $published->status());
        self::assertEquals($world->clock->now()->add(new DateInterval('P30D')), $world->stored()->listing()->expiresAt);
        self::assertSame('2027-03-20 12:00:00', $world->stored()->createdAt->format('Y-m-d H:i:s'));
    }

    public function testEverythingTheAuthorWroteComesBack(): void
    {
        $world = new World();
        $world->draft(content: World::content(
            title: 'Le jeu',
            description: "Complet.\n\nJoué deux fois.",
            price: Price::amount(World::dollars('1234.56', 'USD')),
            location: Location::area('Montréal', '12 Example Street'),
            fields: ['players' => 4, 'condition' => ['new'], 'complete' => false, 'languages' => ['fr', '38']],
            event: 'spring',
            hours: [World::hours('2027-04-10 10:00', '2027-04-10 11:00')],
            minimumAge: 12,
            places: ['library', 'station'],
        ));
        $ad = $world->stored();
        $listing = $ad->listing();
        $details = $ad->details();

        self::assertSame(['ad-1', 'classifieds', 'ada', 'Le jeu', 'Montréal', '12 Example Street', 12], [$ad->id, $ad->kind, $ad->author, $ad->title(), $listing->location->area, $listing->location->exact, $listing->minimumAge]);
        self::assertSame("Complet.\n\nJoué deux fois.", $details->description->value);
        self::assertEquals(World::dollars('1234.56', 'USD'), $details->price->amount);
        self::assertSame(['complete' => false, 'condition' => ['new'], 'languages' => ['fr', '38'], 'players' => 4], $details->fields);
        self::assertSame(['spring', 'Spring Fair'], [$details->handover?->eventId, $details->handover?->eventName]);
        self::assertSame(['station', 'library'], $details->places);
        self::assertEquals($details->criteria(), $listing->criteria);
        self::assertEquals(Criteria::of([
            Criterion::choice('category', ['games']),
            Criterion::choice('price', ['amount']),
            Criterion::range('amount.usd', 123_456, 123_456),
            Criterion::choice('event', ['spring']),
            Criterion::flag('field.complete', false),
            Criterion::choice('field.condition', ['new']),
            Criterion::choice('field.languages', ['fr', '38']),
            Criterion::range('field.players', 4, 4),
        ]), $listing->criteria);
    }

    public function testEachKindOfPriceComesBack(): void
    {
        $world = new World();

        foreach (['free' => Price::free(), 'swap' => Price::swap(), 'unstated' => Price::unstated()] as $id => $price) {
            $world->draft($id, content: World::content(price: $price));
            self::assertEquals($price, $world->stored($id)->details()->price);
        }
    }

    public function testAnIdentifierIsTakenOnce(): void
    {
        $world = new World();
        $world->draft();
        $world->entityManager->clear();

        $this->expectException(ConcurrentChange::class);
        $world->draft(author: 'bob');
    }

    public function testWhatTheSiteRefuses(): void
    {
        $world = new World();
        $hours = [World::hours('2027-04-10 10:00', '2027-04-10 11:00')];

        foreach ([
            [AdProblem::CurrencyRefused, World::content(price: Price::amount(World::dollars('1.00', 'EUR')))],
            [AdProblem::UnknownCategory, World::content(category: 'cars')],
            [AdProblem::InvalidMeetingPlace, World::content(places: ['gone'])],
            [AdProblem::UnknownEvent, World::content(hours: $hours)],
            [AdProblem::UnknownEvent, World::content(event: 'autumn', hours: $hours)],
            [AdProblem::UnknownEvent, World::content(event: 'not an identifier', hours: $hours)],
            [AdProblem::InvalidHours, World::content(event: 'spring')],
        ] as [$problem, $content]) {
            self::assertProblem($problem, static fn (): Ad => $world->draft(content: $content));
        }

        self::assertProblem(AdProblem::MissingField, static fn (): Ad => $world->draft(content: World::content(fields: [])), 'condition');
        self::assertSame([0, 0], $world->rows());
    }

    public function testAnEventThatIsOverIsRefused(): void
    {
        $world = new World();
        $morning = World::content(event: 'spring', hours: [World::hours('2027-04-10 09:00', '2027-04-10 10:00')]);
        $evening = World::content(event: 'spring', hours: [World::hours('2027-04-10 16:00', '2027-04-10 17:00')]);

        $world->travel('2027-04-10 13:59:59 UTC');
        $world->draft('morning', content: $morning);
        $world->travel('2027-04-10 14:00:00 UTC');
        self::assertProblem(AdProblem::InvalidHours, static fn (): Ad => $world->draft('late', content: $morning));

        $world->travel('2027-04-10 20:59:59 UTC');
        $world->draft('evening', content: $evening);
        $world->travel('2027-04-10 21:00:00 UTC');
        self::assertProblem(AdProblem::UnknownEvent, static fn (): Ad => $world->draft('too-late', content: $evening));
    }

    public function testASiteWithoutEventsNamesNone(): void
    {
        $world = new World();
        $rules = new AdRules($world->categories, ['CAD'], $world->places);

        self::assertNull($rules->details(World::content(), $world->clock->now())->handover);
        self::assertProblem(AdProblem::UnknownEvent, static fn (): AdDetails => $rules->details(World::content(event: 'spring', hours: [World::hours('2027-04-10 10:00', '2027-04-10 11:00')]), $world->clock->now()));
    }

    public function testTheOlderMinimumAgeHolds(): void
    {
        $world = new World();

        self::assertSame(
            [null, 12, 18, 18, 21],
            array_map($world->rules->minimumAge(...), [
                World::content(), World::content(minimumAge: 12), World::content(category: 'knives'), World::content(category: 'knives', minimumAge: 12), World::content(category: 'knives', minimumAge: 21),
            ]),
        );
        $world->draft(content: World::content(category: 'knives'));
        self::assertSame(18, $world->stored()->listing()->minimumAge);
    }

    public function testTheAuthorEditsForTwentyFourHours(): void
    {
        $world = new World();
        $world->ad();
        $world->dispatcher->flush();
        $world->travel('+24 hours -1 second');

        self::assertTrue($world->ads->isEditable($world->stored()));
        $edited = $world->ads->edit(World::id('ad-1'), World::member('ada'), World::content(title: 'New title', category: 'knives'));
        self::assertSame(['New title', 'knives', 18, 2, ListingStatus::Published], [$edited->title(), $edited->details()->category, $edited->listing()->minimumAge, $edited->revision(), $edited->status()]);
        self::assertSame(['New title', 2], [$world->stored()->title(), $world->stored()->revision()]);
        self::assertSame([], $world->dispatcher->flush());

        $world->travel('+1 second');
        self::assertFalse($world->ads->isEditable($world->stored()));
        self::assertForbidden(static fn (): Ad => $world->ads->edit(World::id('ad-1'), World::member('ada'), World::content(title: 'Too late')));
        self::assertSame('New title', $world->stored()->title());
    }

    public function testTheEditorKeepsWorkingAfterARefusal(): void
    {
        $world = new World();
        $ad = $world->ad();
        $world->travel('+2 days');
        self::assertForbidden(static fn (): Ad => $world->ads->edit(World::id('ad-1'), World::member('ada'), World::content(title: 'Too late')));

        self::assertTrue($world->entityManager->isOpen());
        self::assertFalse($world->entityManager->getConnection()->isTransactionActive());
        self::assertSame('Cooperative board game', $ad->title());
        self::assertSame(ListingStatus::Published, $world->ads->extend(World::id('ad-1'), World::member('ada'))->status());
    }

    public function testASiteMayGiveNoLimitToEdits(): void
    {
        $world = new World(editHours: null);
        $world->ad();
        $world->travel('+29 days');

        self::assertSame('Later', $world->ads->edit(World::id('ad-1'), World::member('ada'), World::content(title: 'Later'))->title());
    }

    public function testARelaunchOpensTheAdToEditsAgain(): void
    {
        $world = new World();
        $world->ad();
        $world->travel('+10 days');
        $world->dispatcher->flush();

        $ad = $world->ads->relaunch(World::id('ad-1'), World::member('ada'));

        self::assertEquals([new AdPublished(World::id('ad-1'), World::member('ada'))], $world->dispatcher->flush());
        self::assertEquals([$world->clock->now(), $world->clock->now()->add(new DateInterval('P30D')), 1], [$ad->listing()->publishedAt, $ad->listing()->expiresAt, $ad->listing()->extensions]);
        self::assertTrue($world->ads->isEditable($ad));
    }

    public function testAnExpiredAdIsRelaunched(): void
    {
        $world = new World();
        $world->ad();
        $world->travel('+31 days');

        self::assertSame(ListingStatus::Published, $world->ads->relaunch(World::id('ad-1'), World::member('ada'))->status());
        self::assertTrue($world->stored()->isVisibleAt($world->clock->now()));
    }

    public function testAnAdIsExtendedThreeTimes(): void
    {
        $world = new World();
        $world->ad();
        $world->dispatcher->flush();

        foreach ([60, 90, 120] as $days) {
            $ad = $world->ads->extend(World::id('ad-1'), World::member('ada'));
            self::assertEquals($world->clock->now()->add(new DateInterval('P'.$days.'D')), $ad->listing()->expiresAt);
        }

        self::assertSame([], $world->dispatcher->flush());
        self::assertForbidden(static fn (): Ad => $world->ads->extend(World::id('ad-1'), World::member('ada')));
        self::assertForbidden(static fn (): Ad => $world->ads->relaunch(World::id('ad-1'), World::member('ada')));
    }

    public function testAnExpiredAdExtendedIsPublishedAgain(): void
    {
        $world = new World();
        $world->ad();
        $world->travel('+30 days');
        $world->dispatcher->flush();

        // Not swept yet: the ad is still stored as published, and is expired all the same.
        self::assertSame(ListingStatus::Published, $world->ads->extend(World::id('ad-1'), World::member('ada'))->status());
        self::assertEquals([new AdPublished(World::id('ad-1'), World::member('ada'))], $world->dispatcher->flush());
        self::assertTrue($world->stored()->isVisibleAt($world->clock->now()));
    }

    public function testAModeratorReadsFirst(): void
    {
        $world = new World(moderation: Moderation::BeforePublication);
        $ad = $world->ad();

        self::assertSame(ListingStatus::PendingReview, $ad->status());
        self::assertEquals([new AdAwaitsReview(World::id('ad-1'), World::member('ada'), false)], $world->dispatcher->flush());

        $approved = $world->ads->approve(World::id('ad-1'), 1);
        self::assertSame(ListingStatus::Published, $approved->status());
        self::assertEquals([new AdPublished(World::id('ad-1'), World::member('ada'))], $world->dispatcher->flush());

        $world->ads->edit(World::id('ad-1'), World::member('ada'), World::content(title: 'Changed'));
        self::assertSame(ListingStatus::PendingReview, $world->stored()->status());
        self::assertEquals([new AdAwaitsReview(World::id('ad-1'), World::member('ada'), false)], $world->dispatcher->flush());
    }

    public function testAModeratorApprovesWhatTheyRead(): void
    {
        $world = new World(moderation: Moderation::BeforePublication);
        $read = $world->ad()->revision();
        $world->ads->edit(World::id('ad-1'), World::member('ada'), World::content(title: 'Changed since'));

        try {
            $world->ads->approve(World::id('ad-1'), $read);
            self::fail('A text no one read was published.');
        } catch (ConcurrentChange) {
            self::assertSame(ListingStatus::PendingReview, $world->stored()->status());
        }

        self::assertSame(ListingStatus::Published, $world->ads->approve(World::id('ad-1'), $read + 1)->status());
    }

    /**
     * The text of an expired ad goes back to the moderators once rewritten: neither an extension nor a relaunch shows
     * it unread.
     */
    public function testAnExpiredAdRewrittenGoesBackToTheModerators(): void
    {
        $world = new World(moderation: Moderation::BeforePublication, editHours: null);
        $world->ad();
        $world->ads->approve(World::id('ad-1'), 1);
        $world->travel('+31 days');
        $world->upkeep->sweep(10);
        $world->dispatcher->flush();

        self::assertTrue($world->ads->isEditable($world->stored()));
        $world->ads->edit(World::id('ad-1'), World::member('ada'), World::content(title: 'Never read'));

        self::assertSame(ListingStatus::PendingReview, $world->stored()->status());
        self::assertEquals([new AdAwaitsReview(World::id('ad-1'), World::member('ada'), false)], $world->dispatcher->flush());
        self::assertForbidden(static fn (): Ad => $world->ads->extend(World::id('ad-1'), World::member('ada')));
        self::assertForbidden(static fn (): Ad => $world->ads->relaunch(World::id('ad-1'), World::member('ada')));
        self::assertTrue($world->ads->approve(World::id('ad-1'), 2)->isVisibleAt($world->clock->now()));
    }

    public function testARejectedAdIsCorrectedAndSubmittedAgain(): void
    {
        $world = new World(moderation: Moderation::BeforePublication);
        $world->ad();
        $world->dispatcher->flush();

        $reason = ModerationReason::of('not_allowed');
        $rejected = $world->ads->reject(World::id('ad-1'), $reason);

        self::assertSame([ListingStatus::Rejected, 'not_allowed'], [$rejected->status(), $world->stored()->listing()->moderationReason?->value]);
        self::assertEquals([new AdRejected(World::id('ad-1'), World::member('ada'), $reason, false)], $world->dispatcher->flush());

        $world->ads->edit(World::id('ad-1'), World::member('ada'), World::content(title: 'Corrected'));
        self::assertSame(ListingStatus::PendingReview, $world->ads->submit(World::id('ad-1'), World::member('ada'))->status());
    }

    public function testTheTeamEditsWhateverTheAgeOfTheAd(): void
    {
        $world = new World(moderation: Moderation::BeforePublication);
        $world->ad();
        $world->ads->approve(World::id('ad-1'), 1);
        $world->travel('+20 days');
        $world->dispatcher->flush();

        $edited = $world->ads->editByTeam(World::id('ad-1'), World::content(title: 'By the team', category: 'knives'));

        self::assertSame(['By the team', 'knives', 18, 2, ListingStatus::PendingReview], [$edited->title(), $edited->details()->category, $edited->listing()->minimumAge, $edited->revision(), $edited->status()]);
        self::assertEquals([new AdAwaitsReview(World::id('ad-1'), World::member('ada'), false)], $world->dispatcher->flush());
        self::assertSame('By the team', $world->stored()->title());
    }

    public function testTheTeamEditsAnAdThatExpiredWithoutPublishingIt(): void
    {
        $world = new World();
        $world->ad();
        $world->travel('+31 days');
        $world->dispatcher->flush();

        self::assertSame(ListingStatus::Expired, $world->ads->editByTeam(World::id('ad-1'), World::content(title: 'By the team'))->status());
        self::assertSame([], $world->dispatcher->flush());
    }

    public function testThreeReportsHideAnAd(): void
    {
        $world = new World();
        $world->ad();
        $world->dispatcher->flush();

        $id = World::id('ad-1');

        foreach (['bob', 'bob', 'eve'] as $reporter) {
            self::assertSame(ListingStatus::Published, $world->ads->report($id, World::member($reporter))->status());
        }

        self::assertSame([], $world->dispatcher->flush());
        self::assertSame([true, true, false], [$world->stored()->isReportedBy('bob'), $world->stored()->isReportedBy('eve'), $world->stored()->isReportedBy('ev')]);
        self::assertSame(ListingStatus::Hidden, $world->ads->report($id, World::member('dan'))->status());
        self::assertEquals([new AdAwaitsReview($id, World::member('ada'), true)], $world->dispatcher->flush());
        self::assertThrows(UnknownAd::class, static fn (): Ad => $world->ads->report($id, World::member('zoe')));

        self::assertSame(ListingStatus::Published, $world->ads->approve($id, 1)->status());
        self::assertFalse($world->stored()->isReportedBy('bob'));
    }

    public function testNoOneReportsTheirOwnAdNorOneTheyDoNotSee(): void
    {
        $world = new World();
        $world->ad();
        $world->draft('draft');

        self::assertForbidden(static fn (): Ad => $world->ads->report(World::id('ad-1'), World::member('ada')));
        self::assertThrows(UnknownAd::class, static fn (): Ad => $world->ads->report(World::id('draft'), World::member('bob')));
    }

    public function testClosingAnAdDeclinesWhoWaits(): void
    {
        $world = new World();
        $world->ad();
        $world->accepted('eve');
        $world->respond('bob');
        $world->travel('+1 hour');
        $world->respond('dan');
        $world->dispatcher->flush();

        $id = World::id('ad-1');

        self::assertSame(2, $world->ads->waiting($id, World::member('ada')));
        $closed = $world->ads->close($id, World::member('ada'), Outcome::Sold);

        self::assertSame([ListingStatus::Closed, Outcome::Sold], [$closed->status(), $closed->outcome()]);
        self::assertEquals([
            new AdClosed($id, World::member('ada'), Outcome::Sold),
            new ResponseDeclined($id, ResponseId::of('bob-ad-1'), World::member('bob'), DeclineReason::AdClosed),
            new ResponseDeclined($id, ResponseId::of('dan-ad-1'), World::member('dan'), DeclineReason::AdClosed),
        ], $world->dispatcher->flush());
        $world->entityManager->clear();
        $bob = $world->answers->get(ResponseId::of('bob-ad-1'));
        self::assertSame([ResponseStatus::Declined, DeclineReason::AdClosed], [$bob?->status(), $bob?->declineReason()]);
        self::assertEquals($world->clock->now(), $bob?->decidedAt());
        self::assertSame(ResponseStatus::Accepted, $world->answers->get(ResponseId::of('eve-ad-1'))?->status());
        self::assertSame(0, $world->ads->waiting($id, World::member('ada')));
    }

    public function testThePageOfAnAdSoldStaysSevenDays(): void
    {
        $world = new World();
        $now = $world->clock->now();

        foreach ([Outcome::Sold, Outcome::Given, Outcome::Swapped] as $outcome) {
            $world->ad($outcome->value);
            $world->ads->close(World::id($outcome->value), World::member('ada'), $outcome);
            $ad = $world->stored($outcome->value);
            self::assertSame([false, true, true, false], [$ad->isVisibleAt($now), $ad->isShownAt($now), $ad->isShownAt($now->add(new DateInterval('P6DT23H59M59S'))), $ad->isShownAt($now->add(new DateInterval('P7D')))]);
        }

        $world->ad('withdrawn');
        $world->ads->close(World::id('withdrawn'), World::member('ada'), Outcome::Withdrawn);
        self::assertFalse($world->stored('withdrawn')->isShownAt($now));

        $world->draft('draft');
        $world->ads->close(World::id('draft'), World::member('ada'), Outcome::Sold);
        self::assertFalse($world->stored('draft')->isShownAt($now));

        $world->ad('expired');
        $world->travel('+30 days');
        $world->ads->close(World::id('expired'), World::member('ada'), Outcome::Sold);
        self::assertFalse($world->stored('expired')->isShownAt($world->clock->now()));
    }

    public function testASiteMayKeepNoPageOfAnAdSold(): void
    {
        $world = new World(closedDays: 0);
        $world->ad();
        $world->ads->close(World::id('ad-1'), World::member('ada'), Outcome::Sold);

        self::assertFalse($world->stored()->isShownAt($world->clock->now()));
    }

    public function testAModeratorRemovesAnAdForGood(): void
    {
        $world = new World();
        $world->ad();
        $world->respond('bob');
        $world->respond('dan');
        $world->dispatcher->flush();

        $reason = ModerationReason::of('stolen');
        $removed = $world->ads->remove(World::id('ad-1'), $reason);

        self::assertSame(ListingStatus::Removed, $removed->status());
        self::assertFalse($world->stored()->isShownAt($world->clock->now()));
        self::assertEquals([
            new AdRejected(World::id('ad-1'), World::member('ada'), $reason, true),
            new ResponseDeclined(World::id('ad-1'), ResponseId::of('bob-ad-1'), World::member('bob'), DeclineReason::AdClosed),
            new ResponseDeclined(World::id('ad-1'), ResponseId::of('dan-ad-1'), World::member('dan'), DeclineReason::AdClosed),
        ], $world->dispatcher->flush());
        self::assertForbidden(static fn (): Ad => $world->ads->edit(World::id('ad-1'), World::member('ada'), World::content()));
    }

    public function testTheAdOfSomeoneElseIsUnknown(): void
    {
        $world = new World();
        $world->ad();
        $world->respond('eve');
        $world->dispatcher->flush();

        $id = World::id('ad-1');
        $bob = World::member('bob');

        foreach ([
            static fn (): Ad => $world->ads->submit($id, $bob),
            static fn (): Ad => $world->ads->edit($id, $bob, World::content()),
            static fn (): Ad => $world->ads->extend($id, $bob),
            static fn (): Ad => $world->ads->relaunch($id, $bob),
            static fn (): Ad => $world->ads->close($id, $bob, Outcome::Sold),
            static fn (): int => $world->ads->waiting($id, $bob),
            static fn (): int => $world->ads->waiting(World::id('none'), $bob),
            static fn (): Ad => $world->ads->submit(World::id('none'), $bob),
        ] as $act) {
            self::assertThrows(UnknownAd::class, $act);
        }

        self::assertSame([], $world->dispatcher->flush());
    }

    public function testAnotherKindOfListingIsLeftAlone(): void
    {
        $jobs = new World(kind: 'jobs');
        $jobs->draft();

        $world = new World($jobs->entityManager->getConnection(), create: false);

        self::assertThrows(UnknownAd::class, static fn (): Ad => $world->ads->submit(World::id('ad-1'), World::member('ada')));
    }

    public function testNothingIsToldBeforeItIsWritten(): void
    {
        $world = new World();
        $active = null;
        $world->dispatcher->on(AdPublished::class, static function () use ($world, &$active): void {
            $active = $world->entityManager->getConnection()->isTransactionActive();
        });
        $world->ad();

        self::assertFalse($active);
    }

    public function testAnApplicationWithoutDispatcherIsServed(): void
    {
        self::assertSame(ListingStatus::Published, new World(told: false)->ad()->status());
    }

    public function testAnAdOutlivesItsCategory(): void
    {
        $world = new World();
        $ad = $world->ad();
        $ad->addPhoto(Photo::of('p1', 'The box'), 1);

        $connection = $world->entityManager->getConnection();
        $connection->executeStatement("UPDATE phil_classifieds_ad SET category = 'gone', fields = '{\"colour\": 3}'");

        self::assertSame(['gone', ['colour' => 3]], [$world->stored()->details()->category, $world->stored()->details()->fields]);
        self::assertSame(ListingStatus::Published, $world->ads->extend(World::id('ad-1'), World::member('ada'))->status());
    }
}
