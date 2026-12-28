<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit;

use Phil\ContentExpiry\Contract\ContentFacts;
use Phil\ContentExpiry\Event\ContentVerified;
use Phil\ContentExpiry\Exception\AccessDenied;
use Phil\ContentExpiry\Exception\ContentChanged;
use Phil\ContentExpiry\Exception\ContentGone;
use Phil\ContentExpiry\Exception\InvalidExpiry;
use Phil\ContentExpiry\PersonalData;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\ContentExpiry\Record\ReminderStage;
use Phil\ContentExpiry\Reviews;
use Phil\ContentExpiry\Rule\ExpiryRule;
use Phil\ContentExpiry\Tests\Unit\Fixture\World;
use Phil\ContentExpiry\VerificationReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Reviews::class)]
#[CoversClass(VerificationReport::class)]
#[CoversClass(ContentChanged::class)]
#[CoversClass(PersonalData::class)]
final class ReviewsTest extends TestCase
{
    public function testAVerificationHoldsFromNow(): void
    {
        $world = new World(new ExpiryRule('page', reviewEveryDays: 10, remindDaysBefore: 2));
        $page = $world->online(version: 3);
        $world->store->save(new ExpiryRecord($page, World::at('2027-01-01'), nextReviewAt: World::at('2027-01-11'), reminded: ReminderStage::Overdue));

        $record = $world->reviews->verify('ada', $page, 3);

        self::assertEquals($record, $world->record());
        self::assertEquals(World::at('2027-03-01 12:00:00'), $record->verifiedAt);
        self::assertSame(['ada', 3, ReminderStage::None], [$record->verifiedBy, $record->verifiedVersion, $record->reminded]);
        self::assertSame(['2027-01-01 00:00:00', '2027-03-09 12:00:00', '2027-03-11 12:00:00'], $world->delays());
        self::assertEquals([new ContentVerified($page, 'ada', 3)], $world->announced->events);
    }

    public function testAContentNeverFollowedIsVerifiedFromNow(): void
    {
        $world = new World(new ExpiryRule('page', reviewEveryDays: 10));
        $world->reviews->verify('ada', $world->online(), 1);

        self::assertSame([null, '2027-03-02 12:00:00', '2027-03-11 12:00:00'], $world->delays());
    }

    public function testTheReviewerVerifiesWhatTheyAnswerFor(): void
    {
        $world = new World();
        $world->online('fr');
        $world->reviews->assign('ada', $world->online(), 'bob');
        self::assertSame('bob', $world->reviews->verify('bob', World::page(), 1)->verifiedBy);

        $this->expectExceptionObject(AccessDenied::to('verify', 'page:1@fr'));
        $world->reviews->verify('bob', World::page('fr'), 1);
    }

    #[TestWith([2, 'page:1@en was read at version 1, and version 2 is online.'])]
    #[TestWith([null, 'page:1@en was read at version 1, and version none is online.'])]
    public function testOnlyTheVersionReadIsAttested(?int $live, string $message): void
    {
        $world = new World();
        $world->site->put(World::page(), new ContentFacts($live, null));

        try {
            $world->reviews->verify('ada', World::page(), 1);
            self::fail('Another version is online.');
        } catch (ContentChanged $contentChanged) {
            self::assertSame($message, $contentChanged->getMessage());
            self::assertNull($world->record());
        }
    }

    public function testARecordChangedMeanwhileIsNotOverwritten(): void
    {
        $world = new World();
        $page = $world->online();
        $record = $world->store->save(new ExpiryRecord($page));
        $world->site->meanwhile = static fn (): ExpiryRecord => $world->store->save($record->reviewedBy('bob', null));

        try {
            $world->reviews->verify('ada', $page, 1);
            self::fail('The record changed.');
        } catch (ContentChanged) {
            self::assertNull($world->record()?->verifiedBy);
            self::assertSame([], $world->announced->events);
        }
    }

    public function testAContentThatIsGoneIsNeitherVerifiedNorAssigned(): void
    {
        $world = new World();

        foreach ([static fn (): ExpiryRecord => $world->reviews->verify('ada', World::page(), 1), static fn (): ExpiryRecord => $world->reviews->assign('ada', World::page(), null)] as $act) {
            try {
                $act();
                self::fail('The content is gone.');
            } catch (ContentGone $contentGone) {
                self::assertSame('Content deleted: page:1@en no longer exists.', $contentGone->getMessage());
            }
        }

        $this->expectExceptionObject(ContentGone::named('page:1'));
        $world->reviews->verifyLanguages('ada', World::page()->reference, []);
    }

    public function testNamingAReviewerDatesTheVerification(): void
    {
        $world = new World(new ExpiryRule('page', reviewEveryDays: 10, remindDaysBefore: 2));
        $page = $world->online();

        $record = $world->reviews->assign('ada', $page, 'bob', 30);
        self::assertEquals($record, $world->record());
        self::assertSame(['bob', 30], [$record->reviewer, $record->reviewEveryDays]);
        self::assertSame([null, '2027-03-29 12:00:00', '2027-03-31 12:00:00'], $world->delays());

        // The same delay keeps its reminders; another one starts them over.
        $world->store->save($record->remindedOf(ReminderStage::Soon));
        $world->clock->modify('+1 day');
        self::assertSame(ReminderStage::Soon, $world->reviews->assign('ada', $page, 'eve', 30)->reminded);
        self::assertSame('2027-03-31 12:00:00', $world->delays()[2]);
        self::assertSame(ReminderStage::None, $world->reviews->assign('ada', $page, null)->reminded);
        self::assertSame('2027-03-12 12:00:00', $world->delays()[2]);
        self::assertNull($world->record()?->reviewer);
    }

    public function testNobodyIsAskedToVerifyWhatIsNotRead(): void
    {
        $world = new World(new ExpiryRule('page', reviewEveryDays: 10));
        $page = $world->draft();
        $world->store->save(new ExpiryRecord($page, remindAt: World::at('2027-01-01'), nextReviewAt: World::at('2027-01-02')));
        $world->reviews->assign('ada', $page, 'bob', 5);
        self::assertSame([null, null, null], $world->delays());

        // Online but expired, its delay left out.
        $record = $world->store->save(new ExpiryRecord($world->online('fr'), expiredAt: World::at('2027-02-01')));
        self::assertNull($world->reviews->assign('ada', $record->publication, 'bob', 5)->nextReviewAt);

        // Expired, but still read and verified.
        $record = $world->store->save(new ExpiryRecord($world->online('fr_CA'), remindAt: World::at('2027-03-01'), nextReviewAt: World::at('2027-03-02'), expiredAt: World::at('2027-02-01')));
        self::assertEquals(World::at('2027-03-06 12:00:00'), $world->reviews->assign('ada', $record->publication, 'bob', 5)->nextReviewAt);
    }

    public function testNamingAReviewerIsForWhoPlans(): void
    {
        $world = new World();
        $page = $world->online();

        foreach ([['bob@example.org', null, 'A person is'], ['bob', 0, 'A verification is 1 to 36,500 days.'], ['bob', 36501, 'A verification is 1 to 36,500 days.']] as [$reviewer, $days, $reason]) {
            try {
                $world->reviews->assign('ada', $page, $reviewer, $days);
                self::fail('Accepted: '.$reviewer);
            } catch (InvalidExpiry $invalidExpiry) {
                self::assertStringStartsWith($reason, $invalidExpiry->getMessage());
            }
        }

        self::assertNull($world->record());
        $this->expectExceptionObject(AccessDenied::to('assign', 'page:1@en'));
        $world->reviews->assign('eve', $page, 'eve');
    }

    /**
     * Only the languages the content has are read from the request, each under its own right and its own version.
     */
    public function testLanguagesAreVerifiedOneByOne(): void
    {
        $world = new World(new ExpiryRule('page', reviewEveryDays: 10));
        $locales = ['en', 'es', 'fr', 'fr_CA', 'it', 'pt'];

        foreach ($locales as $locale) {
            $world->online($locale, 7);
        }

        $world->rights->refused = ['es'];
        $before = $world->planner->track(World::page('it'));
        $report = $world->reviews->verifyLanguages('ada', World::page()->reference, ['en' => '7', 'es' => '7', 'fr' => 7, 'fr_CA' => '6', 'pt' => '7', 'de' => '7', 'xx' => ['7']]);

        self::assertSame(['en', 'fr', 'pt'], array_keys($report->verified));
        self::assertEquals($world->record(World::page('fr')), $report->verified['fr']);
        self::assertSame(['es' => AccessDenied::class, 'fr_CA' => ContentChanged::class], array_map(get_class(...), $report->refused));
        self::assertSame(['it'], $report->pending);
        self::assertEquals($before, $world->record(World::page('it')));
        self::assertNull($world->record(World::page('de')));
        self::assertSame(['verify en', 'verify es', 'verify fr', 'verify fr_CA', 'verify pt'], $world->rights->asked);
    }

    #[DataProvider('versionsThatAreNone')]
    public function testAVersionIsAWholeNumber(mixed $version): void
    {
        $world = new World();
        $world->online(version: 7);
        $world->online('fr', 7);

        $report = $world->reviews->verifyLanguages('ada', World::page()->reference, ['en' => $version, 'fr' => '7']);

        self::assertEquals(InvalidExpiry::because('A version is a whole number from 1.'), $report->refused['en'] ?? null);
        self::assertSame(['fr'], array_keys($report->verified));
        self::assertSame([], $report->pending);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function versionsThatAreNone(): iterable
    {
        yield 'zero' => ['0'];

        yield 'a leading zero' => ['07'];

        yield 'a decimal' => [7.0];

        yield 'an array' => [['7']];

        yield 'a text' => ['seven'];

        yield 'true' => [true];

        yield 'a number past the integers' => ['9999999999999999999'];
    }

    public function testAtMostAHundredLanguagesAreSent(): void
    {
        $world = new World();
        $world->online();

        $versions = array_fill_keys(range(1, 99), '1') + ['en' => '1'];

        self::assertCount(1, $world->reviews->verifyLanguages('ada', World::page()->reference, $versions)->verified);
        $this->expectExceptionObject(InvalidExpiry::because('At most 100 languages are verified at once.'));
        $world->reviews->verifyLanguages('ada', World::page()->reference, [...$versions, 'fr' => '1']);
    }

    /**
     * An import may know who verified a content, and not when.
     */
    public function testAVerificationWithoutADateIsExported(): void
    {
        $world = new World();
        $world->store->save(new ExpiryRecord(World::page(), verifiedBy: 'ada'));

        self::assertSame([['content' => 'page:1', 'locale' => 'en', 'reviews' => false, 'verified_at' => null]], new PersonalData($world->store)->export('ada'));
    }

    public function testAPersonReadsAndErasesWhatIsKeptOfThem(): void
    {
        $world = new World();
        $world->store->save(new ExpiryRecord(World::page('en'), reviewer: 'ada', verifiedAt: World::at('2027-01-01 10:00:00'), verifiedBy: 'bob'));
        $world->store->save(new ExpiryRecord(World::page('fr'), reviewer: 'bob', verifiedAt: World::at('2027-01-02 10:00:00'), verifiedBy: 'ada'));

        $data = new PersonalData($world->store);

        self::assertSame([
            ['content' => 'page:1', 'locale' => 'en', 'reviews' => true, 'verified_at' => null],
            ['content' => 'page:1', 'locale' => 'fr', 'reviews' => false, 'verified_at' => '2027-01-02T10:00:00+00:00'],
        ], $data->export('ada'));

        $data->forget('ada');

        self::assertSame([], $data->export('ada'));
        self::assertCount(2, $data->export('bob'));

        foreach ([$data->export(...), $data->forget(...)] as $act) {
            try {
                $act('ada@example.org');
                self::fail('An email address is no identifier.');
            } catch (InvalidExpiry) {
                self::assertCount(2, $data->export('bob'));
            }
        }
    }
}
