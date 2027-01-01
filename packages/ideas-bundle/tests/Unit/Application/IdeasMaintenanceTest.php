<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Unit\Application;

use Phil\IdeasBundle\Application\IdeaBox;
use Phil\IdeasBundle\Application\IdeasMaintenance;
use Phil\IdeasBundle\Domain\Enum\IdeaStatus;
use Phil\IdeasBundle\Domain\Exception\InvalidIdea;
use Phil\IdeasBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\IdeasBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(IdeasMaintenance::class)]
#[CoversClass(IdeaBox::class)]
final class IdeasMaintenanceTest extends TestCase
{
    use AssertsThrown;

    public function testTheKeysStillDecayingAreRefreshed(): void
    {
        $world = new World();
        $old = $world->idea();
        $new = $world->idea();
        $world->supports->support('bob', $old->id());
        $world->clock->modify('+1 day');

        self::assertSame(1, $world->maintenance->refreshKeys(1));
        self::assertEquals($world->clock->now(), $world->fresh($new)->keyRefreshedAt());
        self::assertSame(2, $world->maintenance->refreshKeys());
        self::assertEquals($world->clock->now(), $world->fresh($old)->keyRefreshedAt());

        $world->clock->modify('+1 year');
        self::assertSame(2, $world->maintenance->refreshKeys(1000));
        self::assertSame(0, $world->maintenance->refreshKeys());
        self::assertThrown(InvalidIdea::class, 'A batch handles 1 to 1000 rows.', static fn (): int => $world->maintenance->refreshKeys(0));
        self::assertThrown(InvalidIdea::class, 'A batch handles 1 to 1000 rows.', static fn (): int => $world->maintenance->refreshKeys(1001));
    }

    public function testAnErasedMemberIsForgotten(): void
    {
        $world = new World(threshold: 1);
        $theirs = $world->idea('bob');
        $other = $world->idea('ana');
        $world->supports->support('bob', $other->id());
        $world->supports->support('cy', $theirs->id());
        $world->statuses->change('mod', $theirs->id(), IdeaStatus::Planned, 'Next month.');
        $world->consultations->open('mod', 'product', 'Which first?', [$theirs->id(), $other->id()]);
        $world->events->clear();

        self::assertSame(1, $world->maintenance->forgetMember('bob'));
        self::assertSame('ghost', $world->fresh($theirs)->author());
        self::assertSame(0, $world->fresh($other)->supports());
        self::assertSame(1, $world->fresh($theirs)->supports());
        self::assertNull($world->repository->support($other->id(), 'bob'));
        self::assertSame([], $world->eventNames());

        self::assertSame(3, $world->maintenance->forgetMember('mod'));
        self::assertSame('ghost', $world->fresh($theirs)->respondedBy());
        self::assertSame('ghost', $world->statuses->history($theirs->id())[0]->author());
        self::assertSame(0, $world->maintenance->forgetMember('nobody'));
    }

    public function testAnIdeaDeletedMeanwhileDoesNotStopTheForgetting(): void
    {
        $world = new World();
        $gone = $world->idea();
        $kept = $world->idea();
        $world->supports->support('bob', $gone->id());
        $world->supports->support('bob', $kept->id());
        $world->store->beforeChange = static fn () => $world->repository->remove($gone);

        $world->maintenance->forgetMember('bob');

        self::assertSame(0, $world->fresh($kept)->supports());
    }

    public function testTheSupportsGoByBatches(): void
    {
        $world = new World();
        $ideas = [];

        for ($n = 0; $n <= IdeasMaintenance::FORGET_BATCH; ++$n) {
            $idea = $world->idea();
            $world->supports->support('bob', $idea->id());
            $ideas[] = $idea;
        }

        $world->store->calls();
        $world->maintenance->forgetMember('bob');

        self::assertSame(3, array_count_values($world->store->calls())['supportsBy']);
        self::assertSame(0, $world->fresh($ideas[IdeasMaintenance::FORGET_BATCH])->supports());
    }

    public function testTheStandInIsAMember(): void
    {
        $world = new World();

        self::assertThrown(InvalidIdea::class, 'A member', static fn (): IdeasMaintenance => new IdeasMaintenance($world->box, $world->clock, null, 'a@b'));
        self::assertSame(IdeasMaintenance::STAND_IN, 'deleted-member');
    }
}
