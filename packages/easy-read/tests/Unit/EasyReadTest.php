<?php

declare(strict_types=1);

namespace Phil\EasyRead\Tests\Unit;

use DateTimeImmutable;
use Phil\EasyRead\Audience;
use Phil\EasyRead\Checker;
use Phil\EasyRead\ContentRef;
use Phil\EasyRead\EasyRead;
use Phil\EasyRead\Event\VersionDrafted;
use Phil\EasyRead\Event\VersionValidated;
use Phil\EasyRead\Event\VersionWithdrawn;
use Phil\EasyRead\Exception\ChecksNotPassed;
use Phil\EasyRead\Exception\InvalidVersion;
use Phil\EasyRead\Exception\NotAllowed;
use Phil\EasyRead\Exception\VersionNotFound;
use Phil\EasyRead\Exception\WrongStatus;
use Phil\EasyRead\InMemoryEasyReadStore;
use Phil\EasyRead\Level;
use Phil\EasyRead\Review;
use Phil\EasyRead\ReviewerRole;
use Phil\EasyRead\Rule\SentenceLength;
use Phil\EasyRead\Status;
use Phil\EasyRead\Tests\Unit\Fixture\RecordingDispatcher;
use Phil\EasyRead\Version;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(EasyRead::class)]
#[CoversClass(ChecksNotPassed::class)]
#[CoversClass(NotAllowed::class)]
#[CoversClass(VersionNotFound::class)]
#[CoversClass(WrongStatus::class)]
#[CoversClass(VersionDrafted::class)]
#[CoversClass(VersionValidated::class)]
#[CoversClass(VersionWithdrawn::class)]
final class EasyReadTest extends TestCase
{
    private const string PLAIN = "Vous recevez une lettre.\nLisez-la.";

    private const string UNCLEAR = 'La CNESST vous écrit.';

    private MockClock $clock;

    private InMemoryEasyReadStore $store;

    private RecordingDispatcher $events;

    private EasyRead $easyRead;

    private ContentRef $page;

    private Audience $audience;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-05 10:00:00', 'UTC');
        $this->store = new InMemoryEasyReadStore();
        $this->events = new RecordingDispatcher();
        $this->easyRead = new EasyRead($this->store, $this->clock, $this->events);
        $this->page = new ContentRef('page', '42');
        $this->audience = new Audience('Parents of a new pupil', ['Long sentences']);
    }

    public function testAFingerprintIsTheHashOfTheSource(): void
    {
        self::assertSame('sha256:'.hash('sha256', 'Source'), EasyRead::fingerprint('Source'));
        self::assertSame('sha256:e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855', EasyRead::fingerprint(''));
    }

    public function testADraftStartsFromItsAudience(): void
    {
        $version = $this->easyRead->draft('ana', $this->page, 'r1', Level::EasyRead, 'fr-CA', $this->audience, " Vous recevez une lettre.\r\nLisez-la. ");

        self::assertMatchesRegularExpression('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $version->id);
        self::assertTrue($version->content->equals($this->page));
        self::assertSame(Level::EasyRead, $version->level);
        self::assertSame('fr-CA', $version->locale);
        self::assertSame($this->audience, $version->audience);
        self::assertSame(self::PLAIN, $version->text);
        self::assertSame('r1', $version->sourceFingerprint);
        self::assertSame('ana', $version->author);
        self::assertNull($version->disclosure);
        self::assertFalse($version->isAssisted());
        self::assertSame(Status::Draft, $version->status);
        self::assertEquals(new DateTimeImmutable('2026-12-05 10:00:00 UTC'), $version->createdAt);
        self::assertEquals($version->createdAt, $version->updatedAt);
        self::assertSame($version, $this->easyRead->version($version->id));
        self::assertEquals([new VersionDrafted($version->id, 'page:42', 'easy-read', 'fr-CA')], $this->events->events);
    }

    public function testADraftByAToolNamesItsDeclaration(): void
    {
        $version = $this->easyRead->draft('ana', $this->page, 'r1', Level::PlainLanguage, 'fr', $this->audience, self::PLAIN, ' disclosure:7 ');

        self::assertSame('disclosure:7', $version->disclosure);
        self::assertTrue($version->isAssisted());
    }

    /**
     * @return iterable<string, array{string, string, string, string, ?string}>
     */
    public static function invalidDrafts(): iterable
    {
        yield 'author' => ['ana@example.org', 'r1', 'fr', self::PLAIN, null];
        yield 'fingerprint' => ['ana', 'r 1', 'fr', self::PLAIN, null];
        yield 'locale' => ['ana', 'r1', 'FR', self::PLAIN, null];
        yield 'text' => ['ana', 'r1', 'fr', ' ', null];
        yield 'disclosure' => ['ana', 'r1', 'fr', self::PLAIN, ''];
    }

    #[DataProvider('invalidDrafts')]
    public function testAnInvalidDraftIsRefused(string $author, string $fingerprint, string $locale, string $text, ?string $disclosure): void
    {
        try {
            $this->easyRead->draft($author, $this->page, $fingerprint, Level::PlainLanguage, $locale, $this->audience, $text, $disclosure);
            self::fail('The draft was kept.');
        } catch (InvalidVersion) {
            self::assertSame([], $this->easyRead->versionsOf($this->page));
            self::assertSame([], $this->events->events);
        }
    }

    public function testADraftIsRevised(): void
    {
        $version = $this->easyRead->draft('ana', $this->page, 'r1', Level::PlainLanguage, 'fr', $this->audience, self::UNCLEAR, 'disclosure:7');
        $this->clock->sleep(60);
        $revised = $this->easyRead->revise('bo', $version->id, self::PLAIN);

        self::assertSame(self::PLAIN, $revised->text);
        self::assertNull($revised->disclosure);
        self::assertSame('ana', $revised->author);
        self::assertSame('bo', $revised->revisedBy);
        self::assertSame(Status::Draft, $revised->status);
        self::assertEquals(new DateTimeImmutable('2026-12-05 10:01:00 UTC'), $revised->updatedAt);
        self::assertEquals($version->createdAt, $revised->createdAt);
        self::assertSame($revised, $this->easyRead->version($version->id));
        self::assertSame('disclosure:8', $this->easyRead->revise('bo', $version->id, self::PLAIN, 'disclosure:8')->disclosure);
    }

    public function testARevisionUnderReviewGoesBackToDraft(): void
    {
        $version = $this->submitted(Level::EasyRead);
        $this->easyRead->review('ed', $version->id, ReviewerRole::Editor, true);
        $revised = $this->easyRead->revise('ana', $version->id, self::UNCLEAR);

        self::assertSame(Status::Draft, $revised->status);
        self::assertSame([], $revised->reviews);
        self::assertSame([], $revised->justifications);
    }

    public function testARevisionClearsTheJustifications(): void
    {
        $version = $this->easyRead->draft('ana', $this->page, 'r1', Level::PlainLanguage, 'fr', $this->audience, self::UNCLEAR);
        $this->easyRead->submit($version->id, ['capitals' => 'The name of the board.']);

        self::assertSame([], $this->easyRead->revise('ana', $version->id, self::UNCLEAR)->justifications);
    }

    /**
     * @return iterable<string, array{string, string, string, ?string}>
     */
    public static function invalidRevisions(): iterable
    {
        yield 'member' => ['ana@example.org', '01JEXAMPKE0000000000000000', self::PLAIN, null];
        yield 'version' => ['ana', 'nope', self::PLAIN, null];
        yield 'text' => ['ana', '', '', null];
        yield 'disclosure' => ['ana', '', self::PLAIN, "a\nb"];
    }

    #[DataProvider('invalidRevisions')]
    public function testAnInvalidRevisionIsRefused(string $member, string $id, string $text, ?string $disclosure): void
    {
        $version = $this->easyRead->draft('ana', $this->page, 'r1', Level::PlainLanguage, 'fr', $this->audience, self::UNCLEAR);

        try {
            $this->easyRead->revise($member, '' === $id ? $version->id : $id, $text, $disclosure);
            self::fail('The revision was kept.');
        } catch (InvalidVersion) {
            self::assertSame($version, $this->easyRead->version($version->id));
        }
    }

    public function testAMissingVersionIsNotFound(): void
    {
        $this->expectExceptionObject(VersionNotFound::for('01JEXAMPKE0000000000000000'));

        $this->easyRead->revise('ana', '01JEXAMPKE0000000000000000', self::PLAIN);
    }

    public function testAValidatedVersionIsNotRevised(): void
    {
        $version = $this->validated(Level::PlainLanguage);

        $this->expectExceptionObject(WrongStatus::for('revised', 'validated'));

        $this->easyRead->revise('ana', $version->id, self::PLAIN);
    }

    public function testAWithdrawnVersionIsNotRevised(): void
    {
        $version = $this->easyRead->draft('ana', $this->page, 'r1', Level::PlainLanguage, 'fr', $this->audience, self::PLAIN);
        $this->easyRead->withdraw('ana', $version->id, 'Not needed.');

        $this->expectExceptionObject(WrongStatus::for('revised', 'withdrawn'));

        $this->easyRead->revise('ana', $version->id, self::PLAIN);
    }

    public function testAVersionIsCheckedAtItsLevelForItsLocale(): void
    {
        $version = $this->easyRead->draft('ana', $this->page, 'r1', Level::EasyRead, 'en', $this->audience, 'The form is sent in two days.');
        $report = $this->easyRead->check($version->id);

        self::assertSame(['passive-voice', 'numbers-as-words'], $report->rules());
        self::assertSame(Level::EasyRead, $report->level);
        self::assertSame('en', $report->locale);
    }

    public function testACleanDraftIsSubmitted(): void
    {
        $version = $this->easyRead->draft('ana', $this->page, 'r1', Level::EasyRead, 'fr', $this->audience, self::PLAIN);
        $this->clock->sleep(60);
        $submitted = $this->easyRead->submit($version->id, ['capitals' => 'Not needed.']);

        self::assertSame(Status::InReview, $submitted->status);
        self::assertSame([], $submitted->justifications);
        self::assertEquals(new DateTimeImmutable('2026-12-05 10:01:00 UTC'), $submitted->updatedAt);
        self::assertSame($submitted, $this->easyRead->version($version->id));
    }

    public function testADraftIsSubmittedWithAJustificationForEachRuleThatStillFindsSomething(): void
    {
        $version = $this->easyRead->draft('ana', $this->page, 'r1', Level::EasyRead, 'fr', $this->audience, 'La CNESST vous écrit dans deux jours.');
        $submitted = $this->easyRead->submit($version->id, ['numbers-as-words' => ' Kept as in the law. ', 'capitals' => 'The name of the board.', 'long-words' => 'Not needed.']);

        self::assertSame(['capitals' => 'The name of the board.', 'numbers-as-words' => 'Kept as in the law.'], $submitted->justifications);
    }

    public function testADraftIsNotSubmittedWhileARuleFindsSomethingWithoutAJustification(): void
    {
        $version = $this->easyRead->draft('ana', $this->page, 'r1', Level::EasyRead, 'fr', $this->audience, 'La CNESST vous écrit dans deux jours.');

        try {
            $this->easyRead->submit($version->id, ['capitals' => 'The name of the board.']);
            self::fail('The draft was submitted.');
        } catch (ChecksNotPassed $checksNotPassed) {
            self::assertSame(['numbers-as-words'], $checksNotPassed->rules);
            self::assertSame('The checks still find something under numbers-as-words: revise the text or justify keeping it.', $checksNotPassed->getMessage());
            self::assertSame(Status::Draft, $this->easyRead->version($version->id)->status);
        }

        try {
            $this->easyRead->submit($version->id);
            self::fail('The draft was submitted.');
        } catch (ChecksNotPassed $checksNotPassed) {
            self::assertSame(['capitals', 'numbers-as-words'], $checksNotPassed->rules);
            self::assertSame('The checks still find something under capitals, numbers-as-words: revise the text or justify keeping it.', $checksNotPassed->getMessage());
        }
    }

    public function testAJustificationNamesARuleOfTheChecker(): void
    {
        $version = $this->easyRead->draft('ana', $this->page, 'r1', Level::EasyRead, 'fr', $this->audience, self::PLAIN);

        $this->expectExceptionObject(InvalidVersion::because('A justification names a rule of the checker.'));

        $this->easyRead->submit($version->id, ['capitals' => 'Fine.', 'house-style' => 'Fine.']);
    }

    public function testAJustificationIsOneLine(): void
    {
        $version = $this->easyRead->draft('ana', $this->page, 'r1', Level::EasyRead, 'fr', $this->audience, self::PLAIN);

        $this->expectExceptionObject(InvalidVersion::because('A justification is one line of 1 to 500 printable characters.'));

        $this->easyRead->submit($version->id, ['capitals' => '']);
    }

    public function testTheCheckerOfTheServiceDecides(): void
    {
        $easyRead = new EasyRead($this->store, $this->clock, null, new Checker([new SentenceLength()]));
        $version = $easyRead->draft('ana', $this->page, 'r1', Level::EasyRead, 'fr', $this->audience, self::UNCLEAR);

        self::assertSame(Status::InReview, $easyRead->submit($version->id)->status);
    }

    public function testAVersionUnderReviewIsNotSubmittedAgain(): void
    {
        $version = $this->submitted(Level::PlainLanguage);

        $this->expectExceptionObject(WrongStatus::for('submitted', 'in-review'));

        $this->easyRead->submit($version->id);
    }

    public function testAnEditorValidatesAPlainLanguageVersion(): void
    {
        $version = $this->submitted(Level::PlainLanguage);
        $this->clock->sleep(60);
        $validated = $this->easyRead->review('ed', $version->id, ReviewerRole::Editor, true, ' Clear. ');

        self::assertSame(Status::Validated, $validated->status);
        self::assertCount(1, $validated->reviews);
        self::assertSame('ed', $validated->reviews[0]->reviewer);
        self::assertSame(ReviewerRole::Editor, $validated->reviews[0]->role);
        self::assertTrue($validated->reviews[0]->approved);
        self::assertSame('Clear.', $validated->reviews[0]->comment);
        self::assertEquals(new DateTimeImmutable('2026-12-05 10:01:00 UTC'), $validated->reviews[0]->at);
        self::assertEquals(new DateTimeImmutable('2026-12-05 10:01:00 UTC'), $validated->updatedAt);
        self::assertFalse($validated->mayCarryEasyReadLogo());
        self::assertSame($validated, $this->easyRead->version($version->id));
        self::assertSame($validated, $this->easyRead->current($this->page, Level::PlainLanguage, 'fr'));
        self::assertEquals(new VersionValidated($version->id, 'page:42', 'plain-language', 'fr'), end($this->events->events));
    }

    public function testAPanelApprovalAloneDoesNotValidateAPlainLanguageVersion(): void
    {
        $version = $this->submitted(Level::PlainLanguage);

        self::assertSame(Status::InReview, $this->easyRead->review('reader', $version->id, ReviewerRole::Panel, true)->status);
        self::assertNull($this->easyRead->current($this->page, Level::PlainLanguage, 'fr'));
    }

    public function testAnEasyReadVersionNeedsAnEditorAndItsReaders(): void
    {
        $version = $this->submitted(Level::EasyRead);
        $afterEditor = $this->easyRead->review('ed', $version->id, ReviewerRole::Editor, true);

        self::assertSame(Status::InReview, $afterEditor->status);
        self::assertSame($afterEditor, $this->store->find($version->id));

        $validated = $this->easyRead->review('reader', $version->id, ReviewerRole::Panel, true);

        self::assertSame(Status::Validated, $validated->status);
        self::assertTrue($validated->mayCarryEasyReadLogo());
        self::assertSame(1, $validated->approvals(ReviewerRole::Editor));
        self::assertSame(1, $validated->approvals(ReviewerRole::Panel));
    }

    public function testReadersFirstThenAnEditorValidates(): void
    {
        $version = $this->submitted(Level::EasyRead);
        $this->easyRead->review('reader', $version->id, ReviewerRole::Panel, true);

        self::assertSame(Status::Validated, $this->easyRead->review('ed', $version->id, ReviewerRole::Editor, true)->status);
    }

    public function testTheApplicationAsksForMoreReaders(): void
    {
        $easyRead = new EasyRead($this->store, $this->clock, null, null, 2);
        $version = $this->submitted(Level::EasyRead);
        $easyRead->review('ed', $version->id, ReviewerRole::Editor, true);

        self::assertSame(Status::InReview, $easyRead->review('reader-1', $version->id, ReviewerRole::Panel, true)->status);
        self::assertSame(Status::InReview, $easyRead->review('reader-1', $version->id, ReviewerRole::Panel, true)->status);
        self::assertSame(Status::Validated, $easyRead->review('reader-2', $version->id, ReviewerRole::Panel, true)->status);
    }

    public function testTwentyReadersAreTheMost(): void
    {
        self::assertInstanceOf(EasyRead::class, new EasyRead($this->store, $this->clock, null, null, 20));

        $this->expectExceptionObject(InvalidVersion::because('An easy-read version needs 1 to 20 approvals of its readers.'));

        new EasyRead($this->store, $this->clock, null, null, 21);
    }

    public function testAtLeastOneReaderIsAsked(): void
    {
        $this->expectExceptionObject(InvalidVersion::because('An easy-read version needs 1 to 20 approvals of its readers.'));

        new EasyRead($this->store, $this->clock, null, null, 0);
    }

    public function testARejectionSendsTheVersionBackToDraft(): void
    {
        $version = $this->submitted(Level::EasyRead);
        $this->easyRead->review('ed', $version->id, ReviewerRole::Editor, true);
        $rejected = $this->easyRead->review('reader', $version->id, ReviewerRole::Panel, false, 'I do not understand "écrit".');

        self::assertSame(Status::Draft, $rejected->status);
        self::assertCount(2, $rejected->reviews);
        self::assertFalse($rejected->reviews[1]->approved);
        self::assertSame('I do not understand "écrit".', $rejected->reviews[1]->comment);
        self::assertSame($rejected, $this->easyRead->version($version->id));
        self::assertNull($this->easyRead->current($this->page, Level::EasyRead, 'fr'));
    }

    public function testASecondReviewReplacesTheFirst(): void
    {
        $version = $this->submitted(Level::EasyRead);
        $this->easyRead->review('reader', $version->id, ReviewerRole::Panel, true);
        $this->easyRead->review('other', $version->id, ReviewerRole::Panel, true);

        $again = $this->easyRead->review('reader', $version->id, ReviewerRole::Panel, true, 'Still clear.');

        self::assertCount(2, $again->reviews);
        self::assertSame(['other', 'reader'], array_map(static fn (Review $review): ?string => $review->reviewer, $again->reviews));
        self::assertSame('Still clear.', $again->reviews[1]->comment);
    }

    public function testARejectionSaysWhatToChange(): void
    {
        $version = $this->submitted(Level::PlainLanguage);

        $this->expectExceptionObject(InvalidVersion::because('A rejection says what to change.'));

        $this->easyRead->review('ed', $version->id, ReviewerRole::Editor, false);
    }

    public function testACommentIsOneLine(): void
    {
        $version = $this->submitted(Level::PlainLanguage);

        $this->expectExceptionObject(InvalidVersion::because('A comment is one line of 1 to 500 printable characters.'));

        $this->easyRead->review('ed', $version->id, ReviewerRole::Editor, false, '');
    }

    public function testTheAuthorDoesNotReviewTheirVersion(): void
    {
        $version = $this->submitted(Level::PlainLanguage);

        $this->expectExceptionObject(NotAllowed::ownVersion());

        $this->easyRead->review('ana', $version->id, ReviewerRole::Editor, true);
    }

    public function testTheReviserDoesNotReviewTheVersion(): void
    {
        $version = $this->easyRead->draft('ana', $this->page, 'r1', Level::PlainLanguage, 'fr', $this->audience, self::UNCLEAR);
        $this->easyRead->revise('ed', $version->id, self::PLAIN);
        $this->easyRead->submit($version->id);

        $this->expectExceptionObject(NotAllowed::ownVersion());

        $this->easyRead->review('ed', $version->id, ReviewerRole::Editor, true);
    }

    public function testADraftIsNotReviewed(): void
    {
        $version = $this->easyRead->draft('ana', $this->page, 'r1', Level::PlainLanguage, 'fr', $this->audience, self::PLAIN);

        $this->expectExceptionObject(WrongStatus::for('reviewed', 'draft'));

        $this->easyRead->review('ed', $version->id, ReviewerRole::Editor, true);
    }

    public function testAReviewerIsAMember(): void
    {
        $version = $this->submitted(Level::PlainLanguage);

        $this->expectException(InvalidVersion::class);

        $this->easyRead->review('ed@example.org', $version->id, ReviewerRole::Editor, true);
    }

    public function testANewValidatedVersionSupersedesThePrevious(): void
    {
        $first = $this->validated(Level::PlainLanguage);
        $this->clock->sleep(60);
        $second = $this->validated(Level::PlainLanguage, 'r2');

        self::assertSame(Status::Superseded, $this->easyRead->version($first->id)->status);
        self::assertEquals(new DateTimeImmutable('2026-12-05 10:01:00 UTC'), $this->easyRead->version($first->id)->updatedAt);
        self::assertSame($second, $this->easyRead->current($this->page, Level::PlainLanguage, 'fr'));
        self::assertEquals(new VersionValidated($second->id, 'page:42', 'plain-language', 'fr', $first->id), end($this->events->events));
    }

    public function testVersionsOfOtherLevelsAndLocalesStand(): void
    {
        $plain = $this->validated(Level::PlainLanguage);
        $easy = $this->validated(Level::EasyRead);
        $english = $this->validated(Level::PlainLanguage, 'r1', 'en');

        self::assertSame($plain, $this->easyRead->current($this->page, Level::PlainLanguage, 'fr'));
        self::assertSame($easy, $this->easyRead->current($this->page, Level::EasyRead, 'fr'));
        self::assertSame($english, $this->easyRead->current($this->page, Level::PlainLanguage, 'en'));
    }

    public function testAVersionWrittenFromAnOlderSourceIsNotCurrent(): void
    {
        $version = $this->validated(Level::PlainLanguage);

        self::assertSame($version, $this->easyRead->current($this->page, Level::PlainLanguage, 'fr', 'r1'));
        self::assertNull($this->easyRead->current($this->page, Level::PlainLanguage, 'fr', 'r2'));
        self::assertNull($this->easyRead->current($this->page, Level::EasyRead, 'fr', 'r1'));
        self::assertTrue($version->isWrittenFrom('r1'));
        self::assertFalse($version->isWrittenFrom('r2'));
    }

    public function testTheCurrentVersionChecksItsArguments(): void
    {
        $this->validated(Level::PlainLanguage);

        try {
            $this->easyRead->current($this->page, Level::PlainLanguage, 'FR');
            self::fail('The locale was taken.');
        } catch (InvalidVersion) {
        }

        $this->expectException(InvalidVersion::class);

        $this->easyRead->current($this->page, Level::PlainLanguage, 'fr', 'r 2');
    }

    public function testAVersionIsWithdrawn(): void
    {
        $version = $this->validated(Level::PlainLanguage);
        $this->clock->sleep(60);
        $withdrawn = $this->easyRead->withdraw('ed', $version->id, ' The page is gone. ');

        self::assertSame(Status::Withdrawn, $withdrawn->status);
        self::assertSame('ed', $withdrawn->withdrawnBy);
        self::assertSame('The page is gone.', $withdrawn->withdrawalReason);
        self::assertEquals(new DateTimeImmutable('2026-12-05 10:01:00 UTC'), $withdrawn->updatedAt);
        self::assertSame($withdrawn, $this->easyRead->version($version->id));
        self::assertNull($this->easyRead->current($this->page, Level::PlainLanguage, 'fr'));
        self::assertEquals(new VersionWithdrawn($version->id, 'page:42'), end($this->events->events));
    }

    public function testAWithdrawnVersionIsNotWithdrawnAgain(): void
    {
        $version = $this->easyRead->draft('ana', $this->page, 'r1', Level::PlainLanguage, 'fr', $this->audience, self::PLAIN);
        $this->easyRead->withdraw('ana', $version->id, 'Not needed.');

        $this->expectExceptionObject(WrongStatus::for('withdrawn', 'withdrawn'));

        $this->easyRead->withdraw('ana', $version->id, 'Not needed.');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidWithdrawals(): iterable
    {
        yield 'member' => ['ana@example.org', 'Not needed.'];
        yield 'reason' => ['ana', ''];
    }

    #[DataProvider('invalidWithdrawals')]
    public function testAnInvalidWithdrawalIsRefused(string $member, string $reason): void
    {
        $version = $this->easyRead->draft('ana', $this->page, 'r1', Level::PlainLanguage, 'fr', $this->audience, self::PLAIN);

        try {
            $this->easyRead->withdraw($member, $version->id, $reason);
            self::fail('The withdrawal was kept.');
        } catch (InvalidVersion) {
            self::assertSame(Status::Draft, $this->easyRead->version($version->id)->status);
        }
    }

    public function testTheVersionsOfAContentItemAreReadByPage(): void
    {
        $first = $this->easyRead->draft('ana', $this->page, 'r1', Level::PlainLanguage, 'fr', $this->audience, self::PLAIN);
        $second = $this->easyRead->draft('ana', $this->page, 'r1', Level::EasyRead, 'fr', $this->audience, self::PLAIN);
        $this->easyRead->draft('ana', new ContentRef('page', '43'), 'r1', Level::EasyRead, 'fr', $this->audience, self::PLAIN);

        self::assertSame([$first, $second], $this->easyRead->versionsOf($this->page));
        self::assertSame([$second], $this->easyRead->versionsOf($this->page, 1, 1));
        self::assertSame([$first], $this->easyRead->versionsOf($this->page, 1));
        self::assertSame([$first, $second], $this->easyRead->versionsOf($this->page, 1000, 0));
    }

    public function testAReadGivesAHundredVersionsByDefault(): void
    {
        for ($i = 0; $i < 101; ++$i) {
            $this->easyRead->draft('ana', $this->page, 'r1', Level::PlainLanguage, 'fr', $this->audience, self::PLAIN);
        }

        self::assertCount(100, $this->easyRead->versionsOf($this->page));
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function invalidPages(): iterable
    {
        yield 'no version' => [0, 0];
        yield 'too many' => [1001, 0];
        yield 'negative offset' => [10, -1];
    }

    #[DataProvider('invalidPages')]
    public function testAPageIsBounded(int $limit, int $offset): void
    {
        $this->expectExceptionObject(InvalidVersion::because('A read gives 1 to 1000 versions, from an offset of 0 or more.'));

        $this->easyRead->versionsOf($this->page, $limit, $offset);
    }

    public function testAMembersVersionsAreExported(): void
    {
        $written = $this->easyRead->draft('ana', $this->page, 'r1', Level::PlainLanguage, 'fr', $this->audience, self::PLAIN);
        $reviewed = $this->easyRead->draft('bo', $this->page, 'r1', Level::EasyRead, 'fr', $this->audience, self::PLAIN);
        $this->easyRead->submit($reviewed->id);
        $this->easyRead->review('ana', $reviewed->id, ReviewerRole::Panel, true);
        $this->easyRead->draft('bo', $this->page, 'r1', Level::EasyRead, 'en', $this->audience, self::PLAIN);

        self::assertSame([$written->id, $reviewed->id], array_map(static fn (Version $version): string => $version->id, $this->easyRead->exportOf('ana')));
    }

    public function testAnExportNamesAMember(): void
    {
        $this->expectException(InvalidVersion::class);

        $this->easyRead->exportOf('ana@example.org');
    }

    public function testAForgottenMemberLeavesTheVersions(): void
    {
        $version = $this->validated(Level::PlainLanguage);
        $this->easyRead->forgetMember('ed');
        $kept = $this->easyRead->version($version->id);

        self::assertSame('ana', $kept->author);
        self::assertNull($kept->reviews[0]->reviewer);
        self::assertSame([], $this->easyRead->exportOf('ed'));
    }

    public function testAForgottenMemberIsAMember(): void
    {
        $this->expectException(InvalidVersion::class);

        $this->easyRead->forgetMember('ed@example.org');
    }

    public function testAForgottenContentItemLosesItsVersions(): void
    {
        $this->validated(Level::PlainLanguage);
        $other = $this->easyRead->draft('ana', new ContentRef('page', '43'), 'r1', Level::EasyRead, 'fr', $this->audience, self::PLAIN);
        $this->easyRead->forgetContent($this->page);

        self::assertSame([], $this->easyRead->versionsOf($this->page));
        self::assertNull($this->easyRead->current($this->page, Level::PlainLanguage, 'fr'));
        self::assertSame($other, $this->easyRead->version($other->id));
    }

    public function testTheServiceWorksWithoutADispatcher(): void
    {
        $easyRead = new EasyRead($this->store, $this->clock);
        $version = $easyRead->draft('ana', $this->page, 'r1', Level::PlainLanguage, 'fr', $this->audience, self::PLAIN);
        $easyRead->submit($version->id);
        $easyRead->review('ed', $version->id, ReviewerRole::Editor, true);
        $easyRead->withdraw('ed', $version->id, 'Gone.');

        self::assertSame(Status::Withdrawn, $easyRead->version($version->id)->status);
        self::assertSame([], $this->events->events);
    }

    private function submitted(Level $level, string $fingerprint = 'r1', string $locale = 'fr'): Version
    {
        $version = $this->easyRead->draft('ana', $this->page, $fingerprint, $level, $locale, $this->audience, self::PLAIN);

        return $this->easyRead->submit($version->id);
    }

    private function validated(Level $level, string $fingerprint = 'r1', string $locale = 'fr'): Version
    {
        $version = $this->submitted($level, $fingerprint, $locale);
        $this->easyRead->review('ed', $version->id, ReviewerRole::Editor, true);

        return $level->requiresPanel() ? $this->easyRead->review('reader', $version->id, ReviewerRole::Panel, true) : $this->easyRead->version($version->id);
    }
}
