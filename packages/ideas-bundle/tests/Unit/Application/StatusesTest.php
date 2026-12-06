<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Unit\Application;

use Phil\IdeasBundle\Application\IdeaBox;
use Phil\IdeasBundle\Application\Statuses;
use Phil\IdeasBundle\Domain\Enum\IdeaStatus;
use Phil\IdeasBundle\Domain\Event\IdeaResponded;
use Phil\IdeasBundle\Domain\Event\IdeaStatusChanged;
use Phil\IdeasBundle\Domain\Exception\ActionNotAllowed;
use Phil\IdeasBundle\Domain\Exception\InvalidIdea;
use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\IdeasBundle\Domain\Model\IdeaUpdate;
use Phil\IdeasBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\IdeasBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Statuses::class)]
#[CoversClass(IdeaBox::class)]
final class StatusesTest extends TestCase
{
    use AssertsThrown;

    public function testAModeratorChangesTheStatus(): void
    {
        $world = new World();
        $idea = $world->idea();
        $world->clock->modify('+1 hour');
        $world->events->clear();

        $changed = $world->statuses->change('lead', $idea->id(), IdeaStatus::Planned);

        self::assertSame(IdeaStatus::Planned, $changed->status());
        self::assertSame(IdeaStatus::Planned, $world->fresh($idea)->status());
        self::assertNull($world->fresh($idea)->response());
        self::assertEquals($world->clock->now(), $world->fresh($idea)->lastActivityAt());
        self::assertEquals($world->clock->now(), $world->fresh($idea)->keyRefreshedAt());
        self::assertEquals([new IdeaStatusChanged($idea->id(), 'open', 'planned')], $world->events->all());

        $history = $world->statuses->history($idea->id());
        self::assertCount(1, $history);
        self::assertSame(['lead', IdeaStatus::Open, IdeaStatus::Planned, null], [$history[0]->author(), $history[0]->from(), $history[0]->to(), $history[0]->text()]);
    }

    public function testOnlyAModeratorOfTheBoard(): void
    {
        $world = new World();
        $idea = $world->idea(board: 'other');

        self::assertThrown(ActionNotAllowed::class, 'Only a moderator changes the status of an idea.', static fn (): Idea => $world->statuses->change('lead', $idea->id(), IdeaStatus::Planned));
        self::assertThrown(ActionNotAllowed::class, 'Only a moderator responds to an idea.', static fn (): Idea => $world->statuses->respond('ana', $idea->id(), 'Mine.'));
        self::assertSame(IdeaStatus::Open, $world->fresh($idea)->status());
    }

    public function testAReasonBecomesTheResponse(): void
    {
        $world = new World();
        $idea = $world->idea();
        $world->events->clear();

        $world->statuses->change('mod', $idea->id(), IdeaStatus::UnderReview, "  We are looking.\r\nSoon.  ");

        self::assertSame("We are looking.\nSoon.", $world->fresh($idea)->response());
        self::assertSame('mod', $world->fresh($idea)->respondedBy());
        self::assertEquals($world->clock->now(), $world->fresh($idea)->respondedAt());
        self::assertSame(['IdeaStatusChanged', 'IdeaResponded'], $world->eventNames());
        self::assertSame("We are looking.\nSoon.", $world->statuses->history($idea->id())[0]->text());
    }

    public function testABlankReasonIsNone(): void
    {
        $world = new World();
        $idea = $world->idea();
        $world->events->clear();

        $world->statuses->change('mod', $idea->id(), IdeaStatus::UnderReview, '   ');

        self::assertNull($world->fresh($idea)->response());
        self::assertSame(['IdeaStatusChanged'], $world->eventNames());
    }

    public function testADeclinedIdeaSaysWhy(): void
    {
        $world = new World();
        $idea = $world->idea();

        self::assertThrown(InvalidIdea::class, 'A declined idea says why.', static fn (): Idea => $world->statuses->change('mod', $idea->id(), IdeaStatus::Declined));
        self::assertThrown(InvalidIdea::class, 'A declined idea says why.', static fn (): Idea => $world->statuses->change('mod', $idea->id(), IdeaStatus::Declined, ''));

        $world->statuses->change('mod', $idea->id(), IdeaStatus::Declined, 'Out of scope.');
        self::assertSame('Out of scope.', $world->fresh($idea)->response());
    }

    public function testTheSameStatusAndTheMergedStatusAreRefused(): void
    {
        $world = new World();
        $idea = $world->idea();

        self::assertThrown(ActionNotAllowed::class, 'The idea is already open.', static fn (): Idea => $world->statuses->change('mod', $idea->id(), IdeaStatus::Open));
        self::assertThrown(ActionNotAllowed::class, 'Only a merge gives an idea the merged status.', static fn (): Idea => $world->statuses->change('mod', $idea->id(), IdeaStatus::Merged));
        self::assertSame([], $world->statuses->history($idea->id()));
    }

    public function testSupportsChangeSidesWhenTheIdeaStopsBeingConsidered(): void
    {
        $world = new World(budget: 1);
        $idea = $world->idea();
        $world->supports->support('bob', $idea->id());
        $world->store->calls();

        $world->statuses->change('mod', $idea->id(), IdeaStatus::Planned);
        self::assertNotContains('activateSupports', $world->store->calls());
        self::assertTrue($world->active($idea, 'bob'));

        $world->statuses->change('mod', $idea->id(), IdeaStatus::Declined, 'Not now.');
        self::assertFalse($world->active($idea, 'bob'));
        self::assertSame(1, $world->fresh($idea)->supports());

        $world->supports->support('bob', $world->idea('cy')->id());
        $world->store->calls();

        $world->statuses->change('mod', $idea->id(), IdeaStatus::Done);
        self::assertNotContains('activateSupports', $world->store->calls());

        $world->statuses->change('mod', $idea->id(), IdeaStatus::Open);
        self::assertTrue($world->active($idea, 'bob'));
        self::assertSame(2, $world->repository->countActiveSupportsBy('bob', 'product'));
        self::assertSame(0, $world->supports->remaining('bob', 'product'));
    }

    public function testAResponseLeavesTheStatus(): void
    {
        $world = new World(threshold: 1);
        $idea = $world->idea();
        $world->supports->support('bob', $idea->id());
        self::assertTrue($world->fresh($idea)->isAwaitingResponse());
        $world->clock->modify('+1 hour');
        $world->events->clear();

        $responded = $world->statuses->respond('mod', $idea->id(), ' Thank you. ');

        self::assertSame('Thank you.', $responded->response());
        self::assertSame(IdeaStatus::Open, $world->fresh($idea)->status());
        self::assertFalse($world->fresh($idea)->isAwaitingResponse());
        self::assertEquals($world->clock->now(), $world->fresh($idea)->lastActivityAt());
        self::assertEquals($world->clock->now(), $world->fresh($idea)->keyRefreshedAt());
        self::assertEquals([new IdeaResponded($idea->id())], $world->events->all());

        $history = $world->statuses->history($idea->id());
        self::assertCount(1, $history);
        self::assertInstanceOf(IdeaUpdate::class, $history[0]);
        self::assertSame([null, null, 'Thank you.'], [$history[0]->from(), $history[0]->to(), $history[0]->text()]);
    }

    public function testAMergedIdeaTakesNeitherStatusNorResponse(): void
    {
        $world = new World();
        $idea = $world->idea();
        $world->merges->merge('mod', $idea->id(), $world->idea('bob')->id());

        self::assertThrown(ActionNotAllowed::class, 'The idea was merged into another.', static fn (): Idea => $world->statuses->change('mod', $idea->id(), IdeaStatus::Open));
        self::assertThrown(ActionNotAllowed::class, 'The idea was merged into another.', static fn (): Idea => $world->statuses->respond('mod', $idea->id(), 'Text.'));
    }

    public function testTheIdeasAwaitingAResponse(): void
    {
        $world = new World(threshold: 1);
        $first = $world->idea();
        $second = $world->idea();
        $world->idea();
        $world->supports->support('bob', $second->id());
        $world->clock->modify('+1 minute');
        $world->supports->support('bob', $first->id());

        self::assertSame([$second->id(), $first->id()], array_map(static fn (Idea $idea): string => $idea->id(), $world->statuses->awaitingResponse('product')));
        self::assertSame([$first->id()], array_map(static fn (Idea $idea): string => $idea->id(), $world->statuses->awaitingResponse('product', 1, 1)));

        $world->statuses->respond('mod', $second->id(), 'Seen.');
        self::assertSame([$first->id()], array_map(static fn (Idea $idea): string => $idea->id(), $world->statuses->awaitingResponse('product')));
        self::assertThrown(InvalidIdea::class, 'A listing returns 1 to 200 rows', static fn (): array => $world->statuses->awaitingResponse('product', 0));
        self::assertThrown(InvalidIdea::class, 'A listing returns 1 to 200 rows', static fn (): array => $world->statuses->history($first->id(), 201));
    }

    public function testTheHistoryPages(): void
    {
        $world = new World();
        $idea = $world->idea();
        $world->statuses->change('mod', $idea->id(), IdeaStatus::UnderReview);
        $world->clock->modify('+1 minute');
        $world->statuses->change('mod', $idea->id(), IdeaStatus::Planned);

        self::assertSame([IdeaStatus::Planned], array_map(static fn (IdeaUpdate $update): ?IdeaStatus => $update->to(), $world->statuses->history($idea->id(), 1, 1)));
        self::assertSame([IdeaStatus::UnderReview], array_map(static fn (IdeaUpdate $update): ?IdeaStatus => $update->to(), $world->statuses->history($idea->id(), 1)));
    }
}
