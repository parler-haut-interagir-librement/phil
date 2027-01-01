<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Unit\Application;

use Phil\IdeasBundle\Application\IdeaBox;
use Phil\IdeasBundle\Application\Supports;
use Phil\IdeasBundle\Domain\Enum\IdeaStatus;
use Phil\IdeasBundle\Domain\Event\IdeaSupported;
use Phil\IdeasBundle\Domain\Event\ResponseThresholdReached;
use Phil\IdeasBundle\Domain\Event\SupportWithdrawn;
use Phil\IdeasBundle\Domain\Exception\ActionNotAllowed;
use Phil\IdeasBundle\Domain\Exception\IdeaNotFound;
use Phil\IdeasBundle\Domain\Exception\InvalidIdea;
use Phil\IdeasBundle\Domain\Exception\SupportRefused;
use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\IdeasBundle\Domain\Model\Support;
use Phil\IdeasBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\IdeasBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Supports::class)]
#[CoversClass(IdeaBox::class)]
final class SupportsTest extends TestCase
{
    use AssertsThrown;

    public function testASupportIsCountedAndTheIdeaTouched(): void
    {
        $world = new World();
        $idea = $world->idea();
        $world->clock->modify('+1 hour');
        $world->events->clear();

        $supported = $world->supports->support('bob', $idea->id());

        self::assertSame(1, $supported->supports());
        self::assertSame(1, $world->fresh($idea)->supports());
        self::assertEquals($world->clock->now(), $world->fresh($idea)->lastActivityAt());
        self::assertGreaterThan($idea->hotKey(), $world->fresh($idea)->hotKey());
        self::assertTrue($world->active($idea, 'bob'));
        self::assertEquals([new IdeaSupported($idea->id(), 'bob')], $world->events->all());
    }

    public function testSupportingTwiceChangesNothing(): void
    {
        $world = new World();
        $idea = $world->idea();
        $world->supports->support('bob', $idea->id());
        $world->events->clear();
        $world->store->calls();

        self::assertSame(1, $world->supports->support('bob', $idea->id())->supports());
        self::assertSame([], $world->events->all());
        self::assertSame(['find', 'support'], $world->store->calls());
    }

    public function testNoSupportForOnesOwnIdeaNorByTheMuted(): void
    {
        $world = new World();
        $idea = $world->idea();

        self::assertThrown(SupportRefused::class, 'A member supports the ideas of others.', static fn (): Idea => $world->supports->support('ana', $idea->id()));
        self::assertThrown(ActionNotAllowed::class, 'You may not support.', static fn (): Idea => $world->supports->support('muted', $idea->id()));
        self::assertSame(0, $world->fresh($idea)->supports());
    }

    public function testAnIdeaNoLongerConsideredTakesNoSupport(): void
    {
        $world = new World();
        $idea = $world->idea();
        $world->supports->support('bob', $idea->id());
        $world->statuses->change('mod', $idea->id(), IdeaStatus::Done);

        self::assertThrown(SupportRefused::class, 'A done idea takes no more supports.', static fn (): Idea => $world->supports->support('cy', $idea->id()));
        self::assertSame(1, $world->supports->support('bob', $idea->id())->supports());
    }

    public function testAMergedIdeaTakesNoSupport(): void
    {
        $world = new World();
        $idea = $world->idea();
        $world->merges->merge('mod', $idea->id(), $world->idea('bob')->id());

        self::assertThrown(ActionNotAllowed::class, 'The idea was merged into another.', static fn (): Idea => $world->supports->support('cy', $idea->id()));
        self::assertThrown(ActionNotAllowed::class, 'The idea was merged into another.', static fn (): Idea => $world->supports->withdraw('cy', $idea->id()));
    }

    public function testTheBudgetCountsActiveSupportsOnly(): void
    {
        $world = new World(budget: 2);
        $first = $world->idea();
        $second = $world->idea();
        $third = $world->idea();

        self::assertSame(2, $world->supports->remaining('bob', 'product'));
        $world->supports->support('bob', $first->id());
        $world->supports->support('bob', $second->id());
        self::assertSame(0, $world->supports->remaining('bob', 'product'));

        $world->store->calls();
        self::assertThrown(SupportRefused::class, 'A member has 2 supports at a time on this board: withdraw one first.', static fn (): Idea => $world->supports->support('bob', $third->id()));
        self::assertNotContains('saveSupport', $world->store->calls(), 'a spent budget is refused before any write');

        $world->statuses->change('mod', $first->id(), IdeaStatus::Done);
        self::assertSame(1, $world->supports->remaining('bob', 'product'));
        self::assertSame(1, $world->fresh($first)->supports());
        $world->supports->support('bob', $third->id());
        self::assertSame(0, $world->supports->remaining('bob', 'product'));

        $world->supports->withdraw('bob', $second->id());
        self::assertSame(1, $world->supports->remaining('bob', 'product'));
    }

    public function testASupportGivenMeanwhileByTheSameMemberChangesNothing(): void
    {
        $world = new World();
        $idea = $world->idea();
        $world->store->beforeSaveSupport = static fn (Support $support): bool => $world->repository->saveSupport(new Support($support->ideaId(), $support->board(), $support->member(), $support->createdAt()->modify('-1 second')));
        $world->events->clear();

        $world->supports->support('bob', $idea->id());

        self::assertSame([], $world->events->all(), 'the other request announces its support, this one nothing');
        self::assertEquals($world->clock->now()->modify('-1 second'), $world->repository->support($idea->id(), 'bob')?->createdAt(), 'the support of the other request is kept');
        self::assertSame(1, $world->repository->countSupports($idea->id()));
    }

    public function testTwoSupportsThatSpendTheLastOneAtOnceAreTakenBack(): void
    {
        $world = new World(budget: 1);
        $first = $world->idea();
        $second = $world->idea();
        $world->store->beforeSaveSupport = static function (Support $support) use ($world, $first): void {
            $world->store->beforeSaveSupport = null;
            $world->repository->saveSupport(new Support($first->id(), 'product', $support->member(), $support->createdAt()));
        };
        $world->events->clear();

        self::assertThrown(SupportRefused::class, 'A member has 1 supports at a time on this board: withdraw one first.', static fn (): Idea => $world->supports->support('bob', $second->id()));

        self::assertNull($world->repository->support($second->id(), 'bob'), 'the support past the budget is taken back');
        self::assertSame(1, $world->repository->countActiveSupportsBy('bob', 'product'));
        self::assertSame(0, $world->fresh($second)->supports());
        self::assertSame([], $world->events->all());
    }

    public function testASupportPastTheBudgetAlreadyTakenBackIsStillRefused(): void
    {
        $world = new World(budget: 1);
        $first = $world->idea();
        $second = $world->idea();
        $third = $world->idea();
        $world->store->afterSaveSupport = static function (Support $support) use ($world, $first, $third): void {
            $world->repository->removeSupport($support);
            $world->repository->saveSupport(new Support($first->id(), 'product', $support->member(), $support->createdAt()));
            $world->repository->saveSupport(new Support($third->id(), 'product', $support->member(), $support->createdAt()));
        };

        self::assertThrown(SupportRefused::class, 'A member has 1 supports at a time on this board: withdraw one first.', static fn (): Idea => $world->supports->support('bob', $second->id()));
        self::assertNull($world->repository->support($second->id(), 'bob'));
        self::assertSame(2, $world->repository->countActiveSupportsBy('bob', 'product'));
    }

    public function testSupportsCountedAgainPastTheBudgetLeaveNoneToSpend(): void
    {
        $world = new World(budget: 1);
        $first = $world->idea();
        $second = $world->idea();

        $world->supports->support('bob', $first->id());
        $world->statuses->change('mod', $first->id(), IdeaStatus::Done);
        $world->supports->support('bob', $second->id());
        $world->statuses->change('mod', $first->id(), IdeaStatus::Planned);

        self::assertSame(2, $world->repository->countActiveSupportsBy('bob', 'product'));
        self::assertSame(0, $world->supports->remaining('bob', 'product'));
    }

    public function testABoardWithoutBudget(): void
    {
        $world = new World(budget: 1);

        self::assertNull($world->supports->remaining('bob', 'other'));

        for ($n = 0; $n < 3; ++$n) {
            $world->supports->support('bob', $world->idea(board: 'other')->id());
        }

        self::assertSame(3, $world->repository->countActiveSupportsBy('bob', 'other'));
    }

    public function testTheThresholdIsReachedOnce(): void
    {
        $world = new World(threshold: 2);
        $idea = $world->idea();
        $world->supports->support('bob', $idea->id());
        self::assertNull($world->fresh($idea)->thresholdReachedAt());
        $world->events->clear();

        $world->supports->support('cy', $idea->id());

        self::assertEquals($world->clock->now(), $world->fresh($idea)->thresholdReachedAt());
        self::assertEquals([new ResponseThresholdReached($idea->id(), 'product'), new IdeaSupported($idea->id(), 'cy')], $world->events->all());
        $world->events->clear();

        $world->supports->withdraw('cy', $idea->id());
        $world->clock->modify('+1 day');
        $world->supports->support('dee', $idea->id());

        self::assertSame(['SupportWithdrawn', 'IdeaSupported'], $world->eventNames());
        self::assertEquals($world->clock->now()->modify('-1 day'), $world->fresh($idea)->thresholdReachedAt());
    }

    public function testTheThresholdReachedByAnotherRequestIsNotAnnouncedAgain(): void
    {
        $world = new World(threshold: 1);
        $idea = $world->idea();
        $world->events->clear();
        $world->store->afterSaveSupport = static function () use ($world, $idea): void {
            $world->store->afterSaveSupport = null;
            $world->supports->support('dee', $idea->id());
        };

        self::assertSame(2, $world->supports->support('bob', $idea->id())->supports());

        self::assertEquals([new ResponseThresholdReached($idea->id(), 'product'), new IdeaSupported($idea->id(), 'dee'), new IdeaSupported($idea->id(), 'bob')], $world->events->all());
        self::assertSame(2, $world->fresh($idea)->supports());
    }

    public function testASupportOfAnIdeaDeletedMeanwhileIsTakenBack(): void
    {
        $world = new World();
        $idea = $world->idea();
        $world->store->beforeSaveSupport = static fn () => $world->repository->remove($idea);
        $world->events->clear();

        self::assertThrown(IdeaNotFound::class, $idea->id(), static fn (): Idea => $world->supports->support('bob', $idea->id()));
        self::assertNull($world->repository->support($idea->id(), 'bob'));
        self::assertSame([], $world->events->all());
    }

    public function testAWithdrawalFromAnIdeaDeletedMeanwhileIsNotAnnounced(): void
    {
        $world = new World();
        $idea = $world->idea();
        $world->supports->support('bob', $idea->id());
        $world->store->beforeChange = static fn () => $world->repository->remove($idea);
        $world->events->clear();

        self::assertThrown(IdeaNotFound::class, $idea->id(), static fn (): Idea => $world->supports->withdraw('bob', $idea->id()));
        self::assertSame([], $world->events->all());
    }

    public function testAWithdrawalIsCounted(): void
    {
        $world = new World();
        $idea = $world->idea();
        $world->supports->support('bob', $idea->id());
        $world->supports->support('cy', $idea->id());

        $supportedAt = $world->clock->now();
        $world->clock->modify('+1 hour');
        $world->events->clear();

        self::assertSame(1, $world->supports->withdraw('bob', $idea->id())->supports());
        self::assertEquals($supportedAt, $world->fresh($idea)->lastActivityAt(), 'a withdrawal is no activity');
        self::assertSame(1, $world->fresh($idea)->supports());
        self::assertNull($world->repository->support($idea->id(), 'bob'));
        self::assertEquals([new SupportWithdrawn($idea->id(), 'bob')], $world->events->all());

        $world->events->clear();
        $world->store->calls();
        self::assertSame(1, $world->supports->withdraw('bob', $idea->id())->supports());
        self::assertSame([], $world->events->all());
        self::assertSame(['find', 'support'], $world->store->calls());
    }

    public function testSupportedAmongIsOneQuery(): void
    {
        $world = new World();
        $first = $world->idea();
        $second = $world->idea();
        $third = $world->idea();
        $world->supports->support('bob', $third->id());
        $world->supports->support('bob', $first->id());
        $world->store->calls();

        self::assertSame([$first->id(), $third->id()], $world->supports->supportedAmong('bob', [$first->id(), $second->id(), $third->id(), $first->id()]));
        self::assertSame(['supportedAmong'], $world->store->calls());
        self::assertSame([], $world->supports->supportedAmong('bob', []));
        self::assertThrown(InvalidIdea::class, 'At most 200 ideas at a time.', static fn (): array => $world->supports->supportedAmong('bob', array_fill(0, 201, $first->id())));
        self::assertCount(1, $world->supports->supportedAmong('bob', array_fill(0, 200, $first->id())));
        self::assertThrown(InvalidIdea::class, 'The idea identifier', static fn (): array => $world->supports->supportedAmong('bob', ['nope']));
    }
}
