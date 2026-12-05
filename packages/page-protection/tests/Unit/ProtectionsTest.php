<?php

declare(strict_types=1);

namespace Phil\PageProtection\Tests\Unit;

use DateTimeImmutable;
use Phil\ContentAccess\Exception\ReservedFact;
use Phil\ContentAccess\Viewer;
use Phil\PageProtection\Event\PageProtected;
use Phil\PageProtection\Event\ProtectionExpired;
use Phil\PageProtection\Event\ProtectionLifted;
use Phil\PageProtection\Exception\InvalidProtection;
use Phil\PageProtection\Exception\ProtectionRefused;
use Phil\PageProtection\Exception\UnknownProtection;
use Phil\PageProtection\Gesture;
use Phil\PageProtection\InMemoryJournal;
use Phil\PageProtection\JournalAction;
use Phil\PageProtection\JournalEntry;
use Phil\PageProtection\Protection;
use Phil\PageProtection\Protections;
use Phil\PageProtection\Tests\Unit\Fixture\Catalogue;
use Phil\PageProtection\Tests\Unit\Fixture\CountingStore;
use Phil\PageProtection\Tests\Unit\Fixture\RecordingDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Protections::class)]
#[CoversClass(PageProtected::class)]
#[CoversClass(ProtectionLifted::class)]
#[CoversClass(ProtectionExpired::class)]
#[CoversClass(ProtectionRefused::class)]
#[CoversClass(UnknownProtection::class)]
final class ProtectionsTest extends TestCase
{
    private CountingStore $store;

    private InMemoryJournal $journal;

    private RecordingDispatcher $events;

    private MockClock $clock;

    protected function setUp(): void
    {
        $this->store = new CountingStore();
        $this->journal = new InMemoryJournal();
        $this->events = new RecordingDispatcher();
        $this->clock = new MockClock(new DateTimeImmutable('2026-12-03 12:00:00'));
    }

    public function testAnAdministratorProtectsAPage(): void
    {
        $until = new DateTimeImmutable('2026-12-10 12:00:00');
        $protection = $this->protections()->protect('page:1', Gesture::Edit, 'autoconfirmed', ' Edit war ', $this->admin(), $until, true);

        self::assertEquals(new Protection('page:1', Gesture::Edit, 'autoconfirmed', 'Edit war', 'root', new DateTimeImmutable('2026-12-03 12:00:00'), $until, true), $protection);
        self::assertSame($protection, $this->store->find('page:1', Gesture::Edit));
        self::assertEquals(
            [new JournalEntry('page:1', Gesture::Edit, JournalAction::Protected, new DateTimeImmutable('2026-12-03 12:00:00'), 'Edit war', 'root', 'autoconfirmed', $until, true)],
            $this->journal->of('page:1'),
        );
        self::assertEquals([new PageProtected('page:1', Gesture::Edit, 'autoconfirmed', 'root', false)], $this->events->events);
    }

    public function testProtectingAgainChangesTheProtection(): void
    {
        $protections = $this->protections();
        $protections->protect('page:1', Gesture::Move, 'autoconfirmed', 'Vandalism', $this->admin());

        $this->clock->modify('+1 hour');
        $changed = $protections->protect('page:1', Gesture::Move, 'sysop', 'Vandalism again', $this->admin());

        self::assertSame($changed, $this->store->find('page:1', Gesture::Move));
        self::assertSame([JournalAction::Protected, JournalAction::Changed], array_map(static fn (JournalEntry $entry): JournalAction => $entry->action, $protections->journalOf('page:1')));
        self::assertSame('Vandalism again', $protections->journalOf('page:1')[1]->reason);
        self::assertEquals(new PageProtected('page:1', Gesture::Move, 'sysop', 'root', true), $this->events->events[1]);
    }

    public function testWithoutDispatcherNothingIsDispatched(): void
    {
        $protections = new Protections($this->store, $this->journal, Catalogue::levels(), Catalogue::entitlements(), $this->clock);
        $protections->protect('page:1', Gesture::Edit, 'sysop', 'Edit war', $this->admin(), new DateTimeImmutable('2026-12-04 12:00:00'));
        $protections->lift('page:1', Gesture::Edit, 'Calm', $this->admin());
        $protections->protect('page:1', Gesture::Edit, 'sysop', 'Edit war', $this->admin(), new DateTimeImmutable('2026-12-04 12:00:00'));

        $this->clock->modify('2026-12-05');

        self::assertSame(1, $protections->purgeExpired());
        self::assertCount(4, $protections->journalOf('page:1'));
    }

    public function testOnlyTheStrictestLevelProtectsByDefault(): void
    {
        $this->expectException(ProtectionRefused::class);
        $this->expectExceptionMessageIsOrContains('The member does not pass the level "sysop".');

        $this->protections()->protect('page:1', Gesture::Edit, 'autoconfirmed', 'Edit war', Viewer::member('patron'));
    }

    public function testTheRefusalNamesTheLevel(): void
    {
        try {
            $this->protections()->protect('page:1', Gesture::Edit, 'autoconfirmed', 'Edit war', Viewer::member('patron'));
            self::fail('Protecting was not refused.');
        } catch (ProtectionRefused $protectionRefused) {
            self::assertSame('sysop', $protectionRefused->level);
        }

        self::assertNull($this->store->find('page:1', Gesture::Edit));
        self::assertSame([], $this->journal->of('page:1'));
        self::assertSame([], $this->events->events);
    }

    public function testANamedLevelProtects(): void
    {
        $protections = $this->protections('autoconfirmed');
        $protection = $protections->protect('page:1', Gesture::Edit, 'autoconfirmed', 'Edit war', Viewer::member('trusted'));

        self::assertSame('trusted', $protection->protectedBy);
    }

    public function testNobodyProtectsAtALevelTheyDoNotPass(): void
    {
        try {
            $this->protections('autoconfirmed')->protect('page:1', Gesture::Edit, 'supporter', 'Edit war', Viewer::member('trusted'));
            self::fail('Protecting was not refused.');
        } catch (ProtectionRefused $protectionRefused) {
            self::assertSame('supporter', $protectionRefused->level);
        }

        self::assertNull($this->store->find('page:1', Gesture::Edit));
    }

    public function testNobodyChangesAProtectionWhoseLevelTheyDoNotPass(): void
    {
        $this->protections()->protect('page:1', Gesture::Edit, 'supporter', 'Supporters only', $this->admin());

        try {
            $this->protections('autoconfirmed')->protect('page:1', Gesture::Edit, 'autoconfirmed', 'Open it', Viewer::member('trusted'));
            self::fail('Changing was not refused.');
        } catch (ProtectionRefused $protectionRefused) {
            self::assertSame('supporter', $protectionRefused->level);
        }

        self::assertSame('supporter', $this->store->find('page:1', Gesture::Edit)?->level);
    }

    public function testAProtectionAtARetiredLevelIsChangedOnlyByTheStrictestLevel(): void
    {
        $this->store->save(new Protection('page:1', Gesture::Edit, 'retired', 'Old level', 'admin', new DateTimeImmutable('2026-12-01')));

        try {
            $this->protections('autoconfirmed')->protect('page:1', Gesture::Edit, 'autoconfirmed', 'Open it', Viewer::member('trusted'));
            self::fail('Changing was not refused.');
        } catch (ProtectionRefused $protectionRefused) {
            self::assertSame('sysop', $protectionRefused->level);
        }

        $changed = $this->protections('autoconfirmed')->protect('page:1', Gesture::Edit, 'autoconfirmed', 'Open it', $this->admin());

        self::assertSame('autoconfirmed', $changed->level);
    }

    public function testAProtectionAtARetiredLevelIsLiftedOnlyByTheStrictestLevel(): void
    {
        $this->store->save(new Protection('page:1', Gesture::Edit, 'retired', 'Old level', 'admin', new DateTimeImmutable('2026-12-01')));

        try {
            $this->protections('autoconfirmed')->lift('page:1', Gesture::Edit, 'Open it', Viewer::member('trusted'));
            self::fail('Lifting was not refused.');
        } catch (ProtectionRefused $protectionRefused) {
            self::assertSame('sysop', $protectionRefused->level);
        }

        $this->protections('autoconfirmed')->lift('page:1', Gesture::Edit, 'Open it', $this->admin());

        self::assertNull($this->store->find('page:1', Gesture::Edit));
    }

    public function testAVisitorWhoIsNotSignedInNeverProtects(): void
    {
        $this->expectException(ProtectionRefused::class);
        $this->expectExceptionMessageIsOrContains('Only a signed-in member protects a page.');

        $this->protections()->protect('page:1', Gesture::Edit, 'sysop', 'Edit war', Viewer::anonymous());
    }

    public function testAVisitorWhoIsNotSignedInNeverLifts(): void
    {
        $this->protections()->protect('page:1', Gesture::Edit, 'sysop', 'Edit war', $this->admin());

        try {
            $this->protections()->lift('page:1', Gesture::Edit, 'Open', Viewer::anonymous());
            self::fail('Lifting was not refused.');
        } catch (ProtectionRefused $protectionRefused) {
            self::assertSame('', $protectionRefused->level);
        }

        self::assertNotNull($this->store->find('page:1', Gesture::Edit));
    }

    public function testALevelOutsideTheCatalogueIsNeverSet(): void
    {
        $this->expectException(InvalidProtection::class);
        $this->expectExceptionMessageIsOrContains('The level "retired" is not in the catalogue.');

        $this->protections()->protect('page:1', Gesture::Edit, 'retired', 'Edit war', $this->admin());
    }

    public function testTheEndMustBeAfterNow(): void
    {
        $this->expectException(InvalidProtection::class);
        $this->expectExceptionMessageIsOrContains('The end of a protection must be after now.');

        $this->protections()->protect('page:1', Gesture::Edit, 'sysop', 'Edit war', $this->admin(), new DateTimeImmutable('2026-12-03 12:00:00'));
    }

    public function testAnEndOneSecondAheadIsAccepted(): void
    {
        $protection = $this->protections()->protect('page:1', Gesture::Edit, 'sysop', 'Edit war', $this->admin(), new DateTimeImmutable('2026-12-03 12:00:01'));

        self::assertEquals(new DateTimeImmutable('2026-12-03 12:00:01'), $protection->until);
    }

    public function testOnlyEditingCascades(): void
    {
        $this->expectException(InvalidProtection::class);

        $this->protections()->protect('page:1', Gesture::Delete, 'sysop', 'Edit war', $this->admin(), cascade: true);
    }

    public function testAnEmptyReasonIsRefusedBeforeAnything(): void
    {
        try {
            $this->protections()->protect('page:1', Gesture::Edit, 'sysop', '  ', Viewer::member('patron'));
            self::fail('An empty reason was accepted.');
        } catch (InvalidProtection) {
        }

        self::assertSame([], $this->journal->of('page:1'));
    }

    public function testTheProtectorLevelMustBeInTheCatalogue(): void
    {
        $this->expectException(InvalidProtection::class);
        $this->expectExceptionMessageIsOrContains('The level "retired" of the people who protect is not in the catalogue.');

        $this->protections('retired');
    }

    public function testTheFactsReachTheLevels(): void
    {
        $this->expectException(ReservedFact::class);

        $this->protections()->protect('page:1', Gesture::Edit, 'sysop', 'Edit war', $this->admin(), facts: ['now' => 'tomorrow']);
    }

    public function testLiftingRemovesTheProtectionWithItsLine(): void
    {
        $protections = $this->protections();
        $protections->protect('page:1', Gesture::Edit, 'autoconfirmed', 'Edit war', $this->admin());

        $this->clock->modify('+1 day');
        $protections->lift('page:1', Gesture::Edit, ' Calm again ', $this->admin());

        self::assertNull($this->store->find('page:1', Gesture::Edit));
        self::assertEquals(
            new JournalEntry('page:1', Gesture::Edit, JournalAction::Lifted, new DateTimeImmutable('2026-12-04 12:00:00'), 'Calm again', 'root', 'autoconfirmed'),
            $protections->journalOf('page:1')[1],
        );
        self::assertEquals(new ProtectionLifted('page:1', Gesture::Edit, 'root'), $this->events->events[1]);
    }

    public function testLiftingWhatIsNotProtectedThrows(): void
    {
        $this->expectException(UnknownProtection::class);
        $this->expectExceptionMessageIsOrContains('No protection guards the gesture "move" on this subject.');

        $this->protections()->lift('page:1', Gesture::Move, 'Calm', $this->admin());
    }

    public function testLiftingAsksThePeopleWhoProtect(): void
    {
        $this->protections()->protect('page:1', Gesture::Edit, 'autoconfirmed', 'Edit war', $this->admin());

        try {
            $this->protections()->lift('page:1', Gesture::Edit, 'Calm', Viewer::member('trusted'));
            self::fail('Lifting was not refused.');
        } catch (ProtectionRefused $protectionRefused) {
            self::assertSame('sysop', $protectionRefused->level);
        }

        self::assertCount(1, $this->journal->of('page:1'));
    }

    public function testLiftingAsksTheLevelInPlace(): void
    {
        $this->protections()->protect('page:1', Gesture::Edit, 'supporter', 'Supporters', $this->admin());

        $this->expectException(ProtectionRefused::class);
        $this->expectExceptionMessageIsOrContains('"supporter"');

        $this->protections('autoconfirmed')->lift('page:1', Gesture::Edit, 'Calm', Viewer::member('trusted'));
    }

    public function testLiftingChecksTheSubjectAndTheReason(): void
    {
        try {
            $this->protections()->lift('', Gesture::Edit, 'Calm', $this->admin());
            self::fail('An empty subject was accepted.');
        } catch (InvalidProtection) {
        }

        $this->protections()->protect('page:1', Gesture::Edit, 'sysop', 'Edit war', $this->admin());

        $this->expectException(InvalidProtection::class);

        $this->protections()->lift('page:1', Gesture::Edit, '', $this->admin());
    }

    public function testThePurgeRemovesTheEndedProtectionsWithTheirLines(): void
    {
        $protections = $this->protections();
        $until = new DateTimeImmutable('2026-12-04 12:00:00');
        $protections->protect('page:1', Gesture::Edit, 'sysop', 'Edit war', $this->admin(), $until, true);
        $protections->protect('page:2', Gesture::Move, 'sysop', 'Vandalism', $this->admin(), new DateTimeImmutable('2026-12-05 12:00:00'));
        $protections->protect('page:3', Gesture::Edit, 'sysop', 'Forever', $this->admin());

        $this->events->events = [];
        $this->clock->modify('2026-12-04 12:00:00');

        self::assertSame(1, $protections->purgeExpired());
        self::assertNull($this->store->find('page:1', Gesture::Edit));
        self::assertNotNull($this->store->find('page:2', Gesture::Move));
        self::assertEquals(
            new JournalEntry('page:1', Gesture::Edit, JournalAction::Expired, new DateTimeImmutable('2026-12-04 12:00:00'), 'Edit war', null, 'sysop', $until, true),
            $protections->journalOf('page:1')[1],
        );
        self::assertEquals([new ProtectionExpired('page:1', Gesture::Edit)], $this->events->events);
        self::assertSame([500], $this->store->limits);
        self::assertSame(0, $protections->purgeExpired(1));
    }

    public function testThePurgeWorksInBatches(): void
    {
        $protections = $this->protections();

        foreach (['page:1', 'page:2', 'page:3'] as $page) {
            $protections->protect($page, Gesture::Edit, 'sysop', 'Edit war', $this->admin(), new DateTimeImmutable('2026-12-04 12:00:00'));
        }

        $this->clock->modify('2026-12-05');

        self::assertSame(2, $protections->purgeExpired(2));
        self::assertSame(1, $protections->purgeExpired(1000));
        self::assertSame([2, 1000], $this->store->limits);
    }

    public function testABatchOfNothingThrows(): void
    {
        $this->expectException(InvalidProtection::class);
        $this->expectExceptionMessageIsOrContains('A purge removes between 1 and 1000 protections.');

        $this->protections()->purgeExpired(0);
    }

    public function testABatchOverAThousandThrows(): void
    {
        $this->expectException(InvalidProtection::class);

        $this->protections()->purgeExpired(1001);
    }

    public function testAnErasedMemberIsReplacedAndTheProtectionsStay(): void
    {
        $protections = $this->protections();
        $protections->protect('page:1', Gesture::Edit, 'sysop', 'Edit war', $this->admin());
        $protections->protect('page:1', Gesture::Move, 'sysop', 'Edit war', $this->admin());
        $protections->lift('page:1', Gesture::Move, 'Calm', $this->admin());

        self::assertSame(4, $protections->forgetMember('root', 'erased-1'));
        self::assertSame('erased-1', $this->store->find('page:1', Gesture::Edit)?->protectedBy);
        self::assertSame(['erased-1'], array_values(array_unique(array_map(static fn (JournalEntry $entry): ?string => $entry->actor, $protections->journalOf('page:1')))));
    }

    public function testErasingChecksBothIdentifiers(): void
    {
        try {
            $this->protections()->forgetMember('', 'erased-1');
            self::fail('An empty member was accepted.');
        } catch (InvalidProtection) {
        }

        $this->expectException(InvalidProtection::class);

        $this->protections()->forgetMember('root', '');
    }

    public function testTheJournalOfASubjectThatIsNotAnIdentifierThrows(): void
    {
        $this->expectException(InvalidProtection::class);

        $this->protections()->journalOf('');
    }

    private function protections(?string $protectors = null): Protections
    {
        return new Protections($this->store, $this->journal, Catalogue::levels(), Catalogue::entitlements(), $this->clock, $this->events, $protectors);
    }

    /**
     * The person who passes every level: the role of administrator, the trust level and the membership.
     */
    private function admin(): Viewer
    {
        return Viewer::member('root', ['admin']);
    }
}
