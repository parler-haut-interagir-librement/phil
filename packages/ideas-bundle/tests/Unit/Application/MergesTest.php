<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Unit\Application;

use Phil\IdeasBundle\Application\IdeaBox;
use Phil\IdeasBundle\Application\Merges;
use Phil\IdeasBundle\Domain\Enum\IdeaStatus;
use Phil\IdeasBundle\Domain\Event\IdeaMerged;
use Phil\IdeasBundle\Domain\Event\ResponseThresholdReached;
use Phil\IdeasBundle\Domain\Exception\ActionNotAllowed;
use Phil\IdeasBundle\Domain\Exception\IdeaNotFound;
use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\IdeasBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\IdeasBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Merges::class)]
#[CoversClass(IdeaBox::class)]
final class MergesTest extends TestCase
{
    use AssertsThrown;

    public function testTheSupportsMoveOncePerMember(): void
    {
        $world = new World(threshold: 3);
        $into = $world->idea('ana');
        $duplicate = $world->idea('bob');
        $world->supports->support('cy', $into->id());
        $world->supports->support('cy', $duplicate->id());
        $world->supports->support('dee', $duplicate->id());
        $world->supports->support('ana', $duplicate->id());
        $world->clock->modify('+1 hour');
        $world->events->clear();

        $merged = $world->merges->merge('mod', $duplicate->id(), $into->id());

        self::assertSame(2, $merged->supports());
        self::assertSame(2, $world->fresh($into)->supports());
        self::assertNotNull($world->repository->support($into->id(), 'cy'));
        self::assertNotNull($world->repository->support($into->id(), 'dee'));
        self::assertNull($world->repository->support($into->id(), 'ana'));
        self::assertSame(0, $world->repository->countSupports($duplicate->id()));
        self::assertEquals($world->clock->now(), $world->fresh($into)->lastActivityAt());

        $gone = $world->fresh($duplicate);
        self::assertSame($into->id(), $gone->mergedInto());
        self::assertSame(IdeaStatus::Merged, $gone->status());
        self::assertSame(0, $gone->supports());
        self::assertEquals([new IdeaMerged($duplicate->id(), $into->id())], $world->events->all());

        $history = $world->statuses->history($duplicate->id());
        self::assertSame(['mod', IdeaStatus::Open, IdeaStatus::Merged], [$history[0]->author(), $history[0]->from(), $history[0]->to()]);
    }

    public function testAMergeCanReachTheThreshold(): void
    {
        $world = new World(threshold: 2);
        $into = $world->idea('ana');
        $duplicate = $world->idea('bob');
        $world->supports->support('cy', $into->id());
        $world->supports->support('dee', $duplicate->id());
        $world->events->clear();

        $world->merges->merge('mod', $duplicate->id(), $into->id());

        self::assertEquals([new ResponseThresholdReached($into->id(), 'product'), new IdeaMerged($duplicate->id(), $into->id())], $world->events->all());
    }

    public function testTheMovedSupportsFollowWhetherTheIdeaIsConsidered(): void
    {
        $world = new World(budget: 5);
        $into = $world->idea('ana');
        $duplicate = $world->idea('bob');
        $world->supports->support('cy', $duplicate->id());
        $world->statuses->change('mod', $into->id(), IdeaStatus::Done);

        $world->merges->merge('mod', $duplicate->id(), $into->id());

        self::assertFalse($world->active($into, 'cy'));
        self::assertSame(5, $world->supports->remaining('cy', 'product'));

        $world->statuses->change('mod', $into->id(), IdeaStatus::Open);
        self::assertSame(4, $world->supports->remaining('cy', 'product'));
    }

    public function testTheDuplicatesOfTheDuplicateAreRepointed(): void
    {
        $world = new World();
        $into = $world->idea();
        $duplicate = $world->idea('bob');
        $older = $world->idea('cy');
        $world->merges->merge('mod', $older->id(), $duplicate->id());

        $world->merges->merge('mod', $duplicate->id(), $into->id());

        self::assertSame($into->id(), $world->fresh($older)->mergedInto());
        self::assertSame(2, $world->repository->countMergedInto($into->id()));
    }

    public function testAMergeIntoAnIdeaDeletedMeanwhileIsNotAnnounced(): void
    {
        $world = new World();
        $into = $world->idea();
        $duplicate = $world->idea('bob');
        $world->store->beforeChange = static fn () => $world->repository->remove($into);
        $world->events->clear();

        self::assertThrown(IdeaNotFound::class, $into->id(), static fn (): Idea => $world->merges->merge('mod', $duplicate->id(), $into->id()));
        self::assertSame([], $world->events->all());
    }

    public function testWhatIsNotMerged(): void
    {
        $world = new World();
        $into = $world->idea();
        $duplicate = $world->idea('bob');
        $elsewhere = $world->idea('bob', 'other');

        self::assertThrown(ActionNotAllowed::class, 'An idea is not merged into itself.', static fn (): Idea => $world->merges->merge('mod', $into->id(), $into->id()));
        self::assertThrown(ActionNotAllowed::class, 'Two ideas of different boards are not merged.', static fn (): Idea => $world->merges->merge('mod', $elsewhere->id(), $into->id()));
        self::assertThrown(ActionNotAllowed::class, 'Only a moderator merges ideas.', static fn (): Idea => $world->merges->merge('ana', $duplicate->id(), $into->id()));

        $world->merges->merge('mod', $duplicate->id(), $into->id());
        self::assertThrown(ActionNotAllowed::class, 'The idea was merged into another.', static fn (): Idea => $world->merges->merge('mod', $duplicate->id(), $into->id()));
        self::assertThrown(ActionNotAllowed::class, 'The idea was merged into another.', static fn (): Idea => $world->merges->merge('mod', $into->id(), $duplicate->id()));
    }

    public function testNoMergeAroundAnOpenConsultation(): void
    {
        $world = new World();
        $first = $world->idea();
        $second = $world->idea('bob');
        $third = $world->idea('cy');
        $world->consultations->open('mod', 'product', 'Which first?', [$first->id(), $second->id()]);

        self::assertThrown(ActionNotAllowed::class, 'An idea of an open consultation is not merged.', static fn (): Idea => $world->merges->merge('mod', $first->id(), $third->id()));
        self::assertThrown(ActionNotAllowed::class, 'An idea of an open consultation is not merged.', static fn (): Idea => $world->merges->merge('mod', $third->id(), $second->id()));
    }
}
