<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\IdeasBundle\Domain\Contract\IdeaRepositoryInterface;
use Phil\IdeasBundle\Domain\Enum\ConsultationBallot;
use Phil\IdeasBundle\Domain\Enum\IdeaSort;
use Phil\IdeasBundle\Domain\Enum\IdeaStatus;
use Phil\IdeasBundle\Domain\Model\Consultation;
use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\IdeasBundle\Domain\Model\IdeaUpdate;
use Phil\IdeasBundle\Domain\Model\Support;
use Phil\IdeasBundle\Domain\ValueObject\ConsultationResult;
use PHPUnit\Framework\TestCase;

/**
 * What every repository does, whatever keeps the rows.
 */
abstract class RepositoryContract extends TestCase
{
    protected const string I1 = '01JKA00000000000000000000A';

    protected const string I2 = '01JKA00000000000000000000B';

    protected const string I3 = '01JKA00000000000000000000C';

    protected const string I4 = '01JKA00000000000000000000D';

    protected const string U1 = '01JKE00000000000000000000A';

    protected const string U2 = '01JKE00000000000000000000B';

    protected const string C1 = '01JKC00000000000000000000A';

    protected const string C2 = '01JKC00000000000000000000B';

    protected const string C3 = '01JKC00000000000000000000C';

    abstract protected function store(): IdeaRepositoryInterface;

    /** Forgets the objects loaded, so that the next reads come from the store. */
    abstract protected function refresh(): void;

    protected function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time.' UTC');
    }

    protected function idea(string $id, string $at, string $board = 'product', string $author = 'ana'): Idea
    {
        $idea = new Idea($id, $board, $author, 'An idea of '.$at, 'Its text.', $this->at($at));
        $this->store()->save($idea);

        return $idea;
    }

    protected function support(string $ideaId, string $member, string $at = '2026-12-03 12:00', bool $active = true, string $board = 'product'): Support
    {
        $support = new Support($ideaId, $board, $member, $this->at($at), $active);
        $this->store()->saveSupport($support);

        return $support;
    }

    protected function consultation(string $id, string $at, ?string $closesAt = null, string $board = 'product', string $openedBy = 'mod'): Consultation
    {
        $consultation = new Consultation($id, $board, 'poll-'.$id, 'Which first?', [self::I1, self::I2], ConsultationBallot::Single, $openedBy, $this->at($at), null === $closesAt ? null : $this->at($closesAt));
        $this->store()->saveConsultation($consultation);

        return $consultation;
    }

    /**
     * Keeps many supports at once.
     *
     * @param list<Support> $supports
     */
    protected function keepAll(array $supports): void
    {
        foreach ($supports as $support) {
            $this->store()->saveSupport($support);
        }
    }

    /**
     * @param list<Idea|Consultation> $rows
     *
     * @return list<string>
     */
    protected static function ids(array $rows): array
    {
        return array_map(static fn (Idea|Consultation $row): string => $row->id(), $rows);
    }

    public function testAnIdeaIsKeptWholeAndRemovedWithWhatIsHis(): void
    {
        $idea = $this->idea(self::I1, '2026-12-03 10:00');
        $idea->respond('Seen.', 'mod', $this->at('2026-12-03 11:00'));
        $idea->moveTo(IdeaStatus::Planned, $this->at('2026-12-03 11:30'));
        $idea->countSupports(3);
        $idea->reachThreshold(2, $this->at('2026-12-03 11:15'));
        $idea->rekey(1.5, $this->at('2026-12-03 11:30'), $this->at('2026-12-05 11:30'));
        $this->store()->save($idea);
        $this->support(self::I1, 'bob');
        $this->store()->saveUpdate(new IdeaUpdate(self::U1, self::I1, 'mod', IdeaStatus::Open, IdeaStatus::Planned, 'Next.', $this->at('2026-12-03 11:30')));
        $this->idea(self::I2, '2026-12-03 10:00');
        $this->support(self::I2, 'bob');
        $this->refresh();

        $found = $this->store()->find(self::I1);
        self::assertNotNull($found);
        self::assertSame(['product', 'ana', IdeaStatus::Planned, 3, 'Seen.', 'mod', 1.5], [$found->board(), $found->author(), $found->status(), $found->supports(), $found->response(), $found->respondedBy(), $found->hotKey()]);
        self::assertEquals($this->at('2026-12-03 11:15'), $found->thresholdReachedAt());
        self::assertEquals($this->at('2026-12-05 11:30'), $found->keyRefreshUntil());

        $this->store()->remove($found);
        $this->refresh();

        self::assertNull($this->store()->find(self::I1));
        self::assertSame(0, $this->store()->countSupports(self::I1));
        self::assertSame([], $this->store()->updatesOf(self::I1, 10, 0));
        self::assertSame(1, $this->store()->countSupports(self::I2));
    }

    public function testAnIdeaIsChangedAsTheStoreHoldsIt(): void
    {
        $this->store()->save($this->idea(self::I1, '2026-12-01 10:00'));
        $this->refresh();

        $changed = $this->store()->change(self::I1, static function (Idea $idea): void {
            $idea->countSupports(7);
        });
        $this->refresh();

        self::assertSame([7, 7], [$changed?->supports(), $this->store()->find(self::I1)?->supports()]);
        self::assertNull($this->store()->change(self::I2, static function (): void {
            self::fail('An idea that is gone is not changed.');
        }));
    }

    public function testTheSortsOfABoard(): void
    {
        $old = $this->idea(self::I1, '2026-12-01 10:00');
        $popular = $this->idea(self::I2, '2026-12-02 10:00');
        $fresh = $this->idea(self::I3, '2026-12-03 10:00');
        $this->idea(self::I4, '2026-12-04 10:00', 'other');
        $old->rekey(3.0, $this->at('2026-12-03 10:00'), $this->at('2026-12-03 10:00'));
        $old->touch($this->at('2026-12-03 12:00'));

        $popular->countSupports(5);
        $popular->rekey(2.0, $this->at('2026-12-03 10:00'), $this->at('2026-12-03 10:00'));

        $fresh->countSupports(1);
        $this->store()->save($old);
        $this->store()->save($popular);
        $this->store()->save($fresh);
        $this->refresh();

        self::assertSame([self::I1, self::I2, self::I3], self::ids($this->store()->list('product', IdeaSort::Hot, null, 10, 0)));
        self::assertSame([self::I2, self::I3, self::I1], self::ids($this->store()->list('product', IdeaSort::Top, null, 10, 0)));
        self::assertSame([self::I3, self::I2, self::I1], self::ids($this->store()->list('product', IdeaSort::New, null, 10, 0)));
        self::assertSame([self::I1, self::I3, self::I2], self::ids($this->store()->list('product', IdeaSort::Active, null, 10, 0)));
        self::assertSame([self::I3], self::ids($this->store()->list('product', IdeaSort::Top, null, 1, 1)));
        self::assertSame([self::I4], self::ids($this->store()->list('other', IdeaSort::Hot, null, 10, 0)));
    }

    public function testTiesAreTheNewestFirst(): void
    {
        $this->idea(self::I1, '2026-12-01 10:00');
        $this->idea(self::I2, '2026-12-01 10:00');
        $this->idea(self::I3, '2026-12-02 10:00');
        $this->refresh();

        foreach (IdeaSort::cases() as $sort) {
            self::assertSame([self::I3, self::I2, self::I1], self::ids($this->store()->list('product', $sort, null, 10, 0)), $sort->value);
        }
    }

    public function testStatusesAreFilteredAndMergedIdeasHidden(): void
    {
        $planned = $this->idea(self::I1, '2026-12-01 10:00');
        $planned->moveTo(IdeaStatus::Planned, $this->at('2026-12-02 10:00'));

        $started = $this->idea(self::I2, '2026-12-01 11:00');
        $started->moveTo(IdeaStatus::InProgress, $this->at('2026-12-02 10:00'));

        $merged = $this->idea(self::I3, '2026-12-01 12:00');
        $merged->mergeInto(self::I1, $this->at('2026-12-02 10:00'));
        $this->idea(self::I4, '2026-12-01 13:00');
        $this->store()->save($planned);
        $this->store()->save($started);
        $this->store()->save($merged);
        $this->refresh();

        self::assertSame([self::I2, self::I1], self::ids($this->store()->list('product', IdeaSort::New, IdeaStatus::roadmap(), 10, 0)));
        self::assertSame([self::I4, self::I2, self::I1], self::ids($this->store()->list('product', IdeaSort::New, null, 10, 0)));
        self::assertSame([], self::ids($this->store()->list('product', IdeaSort::New, [IdeaStatus::Merged], 10, 0)));
        self::assertSame([], self::ids($this->store()->list('product', IdeaSort::New, [], 10, 0)));
        self::assertSame(1, $this->store()->countMergedInto(self::I1));
        self::assertSame(0, $this->store()->countMergedInto(self::I3));
    }

    public function testTheIdeasAwaitingAResponse(): void
    {
        $between = $this->idea(self::I1, '2026-12-01 10:00');
        $between->countSupports(5);
        $between->reachThreshold(5, $this->at('2026-12-02 12:00'));

        $early = $this->idea(self::I2, '2026-12-01 11:00');
        $early->countSupports(5);
        $early->reachThreshold(5, $this->at('2026-12-02 10:00'));

        $answered = $this->idea(self::I3, '2026-12-01 12:00');
        $answered->countSupports(5);
        $answered->reachThreshold(5, $this->at('2026-12-02 10:00'));
        $answered->respond('Done.', 'mod', $this->at('2026-12-02 11:00'));

        $merged = $this->idea(self::I4, '2026-12-01 13:00');
        $merged->countSupports(5);
        $merged->reachThreshold(5, $this->at('2026-12-01 14:00'));
        $merged->mergeInto(self::I1, $this->at('2026-12-02 10:00'));

        $late = $this->idea('01JKA00000000000000000000F', '2026-12-01 15:00');
        $late->countSupports(5);
        $late->reachThreshold(5, $this->at('2026-12-03 10:00'));

        foreach ([$between, $early, $answered, $merged, $late] as $idea) {
            $this->store()->save($idea);
        }

        $this->idea('01JKA00000000000000000000E', '2026-12-01 10:00');
        $this->refresh();

        self::assertSame([self::I2, self::I1, '01JKA00000000000000000000F'], self::ids($this->store()->awaitingResponse('product', 10, 0)));
        self::assertSame([self::I1], self::ids($this->store()->awaitingResponse('product', 1, 1)));
        self::assertSame([], $this->store()->awaitingResponse('other', 10, 0));
    }

    public function testTheKeysStillDecaying(): void
    {
        $settled = $this->idea(self::I1, '2026-12-01 10:00');
        $settled->rekey(0.0, $this->at('2026-12-05 10:00'), $this->at('2026-12-04 10:00'));

        $late = $this->idea(self::I2, '2026-12-01 11:00');
        $late->rekey(1.0, $this->at('2026-12-02 10:00'), $this->at('2026-12-04 10:00'));

        $early = $this->idea(self::I3, '2026-12-01 12:00');
        $early->rekey(1.0, $this->at('2026-12-01 12:00'), $this->at('2026-12-04 10:00'));

        $latest = $this->idea(self::I4, '2026-12-01 13:00');
        $latest->rekey(1.0, $this->at('2026-12-03 10:00'), $this->at('2026-12-04 10:00'));

        $justSettled = $this->idea('01JKA00000000000000000000E', '2026-12-01 14:00');
        $justSettled->rekey(0.0, $this->at('2026-12-04 10:00'), $this->at('2026-12-04 10:00'));

        foreach ([$settled, $late, $early, $latest, $justSettled] as $idea) {
            $this->store()->save($idea);
        }

        $this->refresh();

        self::assertSame([self::I3, self::I2, self::I4], self::ids($this->store()->staleKeys(10)));
        self::assertSame([self::I3], self::ids($this->store()->staleKeys(1)));
    }

    public function testRetargetingPointsTheDuplicatesElsewhere(): void
    {
        $this->idea(self::I1, '2026-12-01 10:00');
        $this->idea(self::I2, '2026-12-01 10:00');

        foreach ([self::I3, self::I4] as $id) {
            $duplicate = $this->idea($id, '2026-12-01 11:00');
            $duplicate->mergeInto(self::I2, $this->at('2026-12-02 10:00'));
            $this->store()->save($duplicate);
        }

        $loaded = $this->store()->find(self::I3);

        self::assertSame(2, $this->store()->retarget(self::I2, self::I1));
        self::assertSame(self::I1, $loaded?->mergedInto());
        $this->refresh();
        self::assertSame(self::I1, $this->store()->find(self::I4)?->mergedInto());
        self::assertSame(2, $this->store()->countMergedInto(self::I1));
        self::assertSame(0, $this->store()->retarget(self::I2, self::I1));
    }

    public function testASupportIsAddedOncePerMemberAndIdea(): void
    {
        self::assertTrue($this->store()->saveSupport(new Support(self::I1, 'product', 'bob', $this->at('2026-12-03 12:00'))));
        self::assertTrue($this->store()->saveSupport(new Support(self::I2, 'product', 'bob', $this->at('2026-12-03 12:00'))));
        self::assertFalse($this->store()->saveSupport(new Support(self::I1, 'product', 'bob', $this->at('2026-12-03 13:00'), false)));
        $this->refresh();

        self::assertEquals($this->at('2026-12-03 12:00'), $this->store()->support(self::I1, 'bob')?->createdAt(), 'the first support is kept as it was');
        self::assertTrue($this->store()->support(self::I1, 'bob')?->isActive());
        self::assertSame(1, $this->store()->countSupports(self::I1));
        self::assertSame(2, $this->store()->countActiveSupportsBy('bob', 'product'));
    }

    public function testSupportsAreCountedByIdeaAndByBudget(): void
    {
        $this->support(self::I1, 'bob');
        $this->support(self::I2, 'bob', active: false);
        $this->support(self::I3, 'bob', board: 'other');
        $this->support(self::I1, 'cy');
        $this->refresh();

        self::assertTrue($this->store()->support(self::I1, 'bob')?->isActive());
        self::assertFalse($this->store()->support(self::I2, 'bob')?->isActive());
        self::assertNull($this->store()->support(self::I2, 'cy'));
        self::assertSame(2, $this->store()->countSupports(self::I1));
        self::assertSame(1, $this->store()->countSupports(self::I2));
        self::assertSame(1, $this->store()->countActiveSupportsBy('bob', 'product'));
        self::assertSame(1, $this->store()->countActiveSupportsBy('bob', 'other'));
        self::assertSame(0, $this->store()->countActiveSupportsBy('dee', 'product'));

        $support = $this->store()->support(self::I1, 'cy');
        self::assertNotNull($support);
        $this->store()->removeSupport($support);
        $this->refresh();
        self::assertSame(1, $this->store()->countSupports(self::I1));
    }

    public function testSupportsChangeSidesTogether(): void
    {
        $this->support(self::I1, 'bob');
        $this->support(self::I1, 'cy', active: false);
        $this->support(self::I2, 'bob');
        $loaded = $this->store()->support(self::I1, 'bob');

        self::assertSame(1, $this->store()->activateSupports(self::I1, false));
        self::assertFalse($loaded?->isActive());
        $this->refresh();
        self::assertSame(1, $this->store()->countActiveSupportsBy('bob', 'product'));
        self::assertSame(0, $this->store()->activateSupports(self::I1, false));
        self::assertSame(2, $this->store()->activateSupports(self::I1, true));
        $this->refresh();
        self::assertTrue($this->store()->support(self::I1, 'cy')?->isActive());
        self::assertSame(2, $this->store()->countActiveSupportsBy('bob', 'product'));
    }

    public function testSupportsMoveOncePerMember(): void
    {
        $this->support(self::I2, 'bob', '2026-12-03 09:00');
        $this->support(self::I2, 'cy', '2026-12-03 09:30');
        $this->support(self::I2, 'ana');
        $this->support(self::I2, 'dee', active: false);
        $this->support(self::I1, 'cy');
        $this->support(self::I3, 'bob');
        $loaded = $this->store()->support(self::I2, 'bob');

        self::assertNotNull($loaded);
        self::assertSame(2, $this->store()->moveSupports(self::I2, self::I1, 'ana', false));
        self::assertNull($this->store()->support(self::I2, 'bob'));
        $this->refresh();

        self::assertSame(0, $this->store()->countSupports(self::I2));
        self::assertSame(3, $this->store()->countSupports(self::I1));
        self::assertNull($this->store()->support(self::I1, 'ana'));
        self::assertFalse($this->store()->support(self::I1, 'bob')?->isActive());
        self::assertFalse($this->store()->support(self::I1, 'dee')?->isActive());
        self::assertTrue($this->store()->support(self::I1, 'cy')?->isActive());
        self::assertEquals($this->at('2026-12-03 09:00'), $this->store()->support(self::I1, 'bob')?->createdAt());
        self::assertSame(1, $this->store()->countSupports(self::I3));
        self::assertSame(0, $this->store()->moveSupports(self::I2, self::I1, 'ana', true));

        $this->support(self::I4, 'eve', active: false);
        self::assertSame(1, $this->store()->moveSupports(self::I4, self::I1, 'ana', true));
        $this->refresh();
        self::assertTrue($this->store()->support(self::I1, 'eve')?->isActive());
    }

    public function testManySupportsMove(): void
    {
        $supports = [new Support(self::I2, 'product', 'last', $this->at('2026-12-03 12:00'))];

        foreach (range(1, 250) as $n) {
            $supports[] = new Support(self::I1, 'product', 'm'.$n, $this->at('2026-12-03 12:00'));
            $supports[] = new Support(self::I2, 'product', 'm'.$n, $this->at('2026-12-03 12:00'));
        }

        $this->keepAll($supports);

        self::assertSame(1, $this->store()->moveSupports(self::I2, self::I1, 'ana', true));
        $this->refresh();
        self::assertSame(251, $this->store()->countSupports(self::I1));
        self::assertSame(0, $this->store()->countSupports(self::I2));
    }

    public function testWhatAMemberSupports(): void
    {
        $this->support(self::I3, 'bob', '2026-12-03 10:00');
        $this->support(self::I1, 'bob', '2026-12-03 11:00');
        $this->support(self::I2, 'bob', '2026-12-03 10:00');
        $this->support(self::I2, 'cy');
        $this->refresh();

        self::assertSame([self::I1, self::I3], $this->store()->supportedAmong('bob', [self::I1, self::I4, self::I3]));
        self::assertSame([self::I3, self::I1], $this->store()->supportedAmong('bob', [self::I3, self::I1]));
        self::assertSame([], $this->store()->supportedAmong('bob', []));
        self::assertSame([self::I2, self::I3, self::I1], array_map(static fn (Support $support): string => $support->ideaId(), $this->store()->supportsBy('bob', 10)));
        self::assertCount(2, $this->store()->supportsBy('bob', 2));

        $ideas = static fn (array $supports): array => array_map(static fn (Support $support): string => $support->ideaId(), $supports);
        self::assertSame([self::I1, self::I2], $ideas($this->store()->supportsAfter('bob', 2)));
        self::assertSame([self::I3], $ideas($this->store()->supportsAfter('bob', 2, self::I2)));
        self::assertSame([], $this->store()->supportsAfter('bob', 2, self::I3));

        $this->store()->removeSupports($this->store()->supportsBy('bob', 2));
        $this->refresh();
        self::assertSame([self::I1], array_map(static fn (Support $support): string => $support->ideaId(), $this->store()->supportsBy('bob', 10)));
        self::assertSame(1, $this->store()->countSupports(self::I2));
    }

    public function testTheIdeasOfAnAuthor(): void
    {
        $this->idea(self::I3, '2026-12-03 10:00');
        $this->idea(self::I1, '2026-12-03 11:00', 'website');
        $this->idea(self::I2, '2026-12-03 10:00', author: 'bob');
        $this->refresh();

        $ids = static fn (array $ideas): array => array_map(static fn (Idea $idea): string => $idea->id(), $ideas);
        self::assertSame([self::I1, self::I3], $ids($this->store()->ideasBy('ana', 2)));
        self::assertSame([self::I1], $ids($this->store()->ideasBy('ana', 1)));
        self::assertSame([self::I3], $ids($this->store()->ideasBy('ana', 2, self::I1)));
    }

    public function testWhatAModeratorWrote(): void
    {
        $at = $this->at('2026-12-03 12:00');
        $third = '01JKE00000000000000000000C';
        $this->store()->saveUpdate(new IdeaUpdate($third, self::I1, 'mod', null, null, 'Latest.', $at));
        $this->store()->saveUpdate(new IdeaUpdate(self::U1, self::I2, 'mod', IdeaStatus::Open, IdeaStatus::Planned, null, $at));
        $this->store()->saveUpdate(new IdeaUpdate(self::U2, self::I1, 'lead', null, null, 'Later.', $at));

        foreach ([self::C3 => 'mod', self::C1 => 'lead', self::C2 => 'lead'] as $id => $openedBy) {
            $this->store()->saveConsultation(new Consultation($id, 'product', 'poll-'.$id, 'Which first?', [self::I1, self::I2], ConsultationBallot::Single, $openedBy, $at));
        }

        $this->store()->closeConsultation(self::C1, new ConsultationResult(0, []), 'mod', $this->at('2026-12-04 12:00'));
        $this->refresh();

        $ids = static fn (array $rows): array => array_map(static fn (IdeaUpdate|Consultation $row): string => $row->id(), $rows);
        self::assertSame([self::U1, $third], $ids($this->store()->updatesBy('mod', 2)));
        self::assertSame([self::U1], $ids($this->store()->updatesBy('mod', 1)));
        self::assertSame([$third], $ids($this->store()->updatesBy('mod', 2, self::U1)));
        self::assertSame([self::C1, self::C3], $ids($this->store()->consultationsBy('mod', 2)));
        self::assertSame([self::C1], $ids($this->store()->consultationsBy('mod', 1)));
        self::assertSame([self::C3], $ids($this->store()->consultationsBy('mod', 2, self::C1)));
        self::assertSame([[], []], [$this->store()->updatesBy('bob', 2), $this->store()->consultationsBy('bob', 2)]);
    }

    public function testTheHistoryOfAnIdea(): void
    {
        $this->store()->saveUpdate(new IdeaUpdate(self::U2, self::I1, 'mod', null, null, 'Later.', $this->at('2026-12-03 12:00')));
        $this->store()->saveUpdate(new IdeaUpdate(self::U1, self::I1, 'lead', IdeaStatus::Open, IdeaStatus::Planned, null, $this->at('2026-12-03 11:00')));
        $this->store()->saveUpdate(new IdeaUpdate('01JKE00000000000000000000C', self::I2, 'mod', null, null, 'Other.', $this->at('2026-12-03 10:00')));
        $this->store()->saveUpdate(new IdeaUpdate('01JKE00000000000000000000D', self::I1, 'mod', null, null, 'Latest.', $this->at('2026-12-03 12:30')));
        $this->refresh();

        $history = $this->store()->updatesOf(self::I1, 10, 0);
        self::assertSame([self::U1, self::U2, '01JKE00000000000000000000D'], array_map(static fn (IdeaUpdate $update): string => $update->id(), $history));
        self::assertSame(['lead', IdeaStatus::Open, IdeaStatus::Planned, null], [$history[0]->author(), $history[0]->from(), $history[0]->to(), $history[0]->text()]);
        self::assertSame('Later.', $history[1]->text());
        self::assertSame([self::U2], array_map(static fn (IdeaUpdate $update): string => $update->id(), $this->store()->updatesOf(self::I1, 1, 1)));
    }

    public function testAConsultationClosesOnce(): void
    {
        $this->consultation(self::C1, '2026-12-03 10:00', '2026-12-10 10:00');
        $loaded = $this->store()->findConsultation(self::C1);
        $result = new ConsultationResult(3, [self::I2 => ['score' => 2, 'place' => 1], self::I1 => ['score' => 1, 'place' => 2]]);

        self::assertTrue($this->store()->closeConsultation(self::C1, $result, 'mod', $this->at('2026-12-04 10:00')));
        self::assertFalse($loaded?->isOpen());
        self::assertFalse($this->store()->closeConsultation(self::C1, new ConsultationResult(9, []), 'lead', $this->at('2026-12-05 10:00')));
        self::assertFalse($this->store()->closeConsultation(self::C2, $result, null, $this->at('2026-12-05 10:00')));
        $this->refresh();

        $closed = $this->store()->findConsultation(self::C1);
        self::assertNotNull($closed);
        self::assertSame('mod', $closed->closedBy());
        self::assertEquals($this->at('2026-12-04 10:00'), $closed->closedAt());
        self::assertEquals($result, $closed->result());
        self::assertSame([self::I1, self::I2], $closed->ideaIds());
        self::assertSame('poll-'.self::C1, $closed->pollId());
        self::assertEquals($this->at('2026-12-10 10:00'), $closed->closesAt());
    }

    public function testAConsultationClosedAtItsTimeHasNoCloser(): void
    {
        $this->consultation(self::C1, '2026-12-03 10:00', '2026-12-04 10:00');

        self::assertTrue($this->store()->closeConsultation(self::C1, new ConsultationResult(0, []), null, $this->at('2026-12-04 10:00')));
        $this->refresh();
        self::assertNull($this->store()->findConsultation(self::C1)?->closedBy());
        self::assertSame([], $this->store()->findConsultation(self::C1)?->result()?->winners());
    }

    public function testTheOpenAndDueConsultations(): void
    {
        $this->consultation(self::C2, '2026-12-03 11:00', '2026-12-04 10:00');
        $this->consultation(self::C1, '2026-12-03 10:00', '2026-12-05 10:00');
        $this->consultation(self::C3, '2026-12-03 09:00');
        $this->consultation('01JKC00000000000000000000D', '2026-12-03 09:00', '2026-12-03 12:00', 'other');
        $closed = $this->consultation('01JKC00000000000000000000E', '2026-12-03 08:00', '2026-12-03 09:00');
        $this->store()->closeConsultation($closed->id(), new ConsultationResult(0, []), null, $this->at('2026-12-03 09:00'));
        $this->refresh();

        self::assertSame([self::C3, self::C1, self::C2], self::ids($this->store()->openConsultations('product', 10)));
        self::assertSame([self::C3], self::ids($this->store()->openConsultations('product', 1)));
        self::assertSame(['01JKC00000000000000000000D', self::C2], self::ids($this->store()->dueConsultations($this->at('2026-12-04 10:00'), 10)));
        self::assertSame(['01JKC00000000000000000000D'], self::ids($this->store()->dueConsultations($this->at('2026-12-04 10:00'), 1)));
        self::assertSame([], self::ids($this->store()->dueConsultations($this->at('2026-12-03 11:59'), 10)));
        self::assertSame(['01JKC00000000000000000000D', self::C2, self::C1], self::ids($this->store()->dueConsultations($this->at('2026-12-06 10:00'), 10)));
    }

    public function testAnErasedMemberIsReplaced(): void
    {
        $idea = $this->idea(self::I1, '2026-12-01 10:00', author: 'bob');
        $idea->respond('Mine.', 'bob', $this->at('2026-12-01 11:00'));
        $this->store()->save($idea);
        $this->idea(self::I2, '2026-12-01 10:00', author: 'ana');
        $this->idea(self::I3, '2026-12-01 12:00', author: 'bob');
        $this->store()->saveUpdate(new IdeaUpdate(self::U1, self::I1, 'bob', null, null, 'Mine.', $this->at('2026-12-01 11:00')));
        $this->store()->saveUpdate(new IdeaUpdate(self::U2, self::I1, 'bob', null, null, 'Mine again.', $this->at('2026-12-01 12:00')));
        $this->consultation(self::C1, '2026-12-03 10:00', openedBy: 'bob');
        $this->store()->closeConsultation(self::C1, new ConsultationResult(0, []), 'bob', $this->at('2026-12-04 10:00'));
        $this->consultation(self::C2, '2026-12-03 10:00', openedBy: 'bob');
        $this->refresh();

        self::assertSame(8, $this->store()->reassign('bob', 'ghost'));
        $this->refresh();

        self::assertSame(['ghost', 'ghost'], [$this->store()->find(self::I1)?->author(), $this->store()->find(self::I1)?->respondedBy()]);
        self::assertSame('ana', $this->store()->find(self::I2)?->author());
        self::assertSame('ghost', $this->store()->find(self::I3)?->author());
        self::assertSame(['ghost', 'ghost'], array_map(static fn (IdeaUpdate $update): string => $update->author(), $this->store()->updatesOf(self::I1, 10, 0)));
        self::assertSame(['ghost', 'ghost'], [$this->store()->findConsultation(self::C1)?->openedBy(), $this->store()->findConsultation(self::C1)?->closedBy()]);
        self::assertSame('ghost', $this->store()->findConsultation(self::C2)?->openedBy());
        self::assertSame(0, $this->store()->reassign('bob', 'ghost'));
    }
}
