<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Unit\Application;

use Phil\IdeasBundle\Application\Consultations;
use Phil\IdeasBundle\Application\IdeaBox;
use Phil\IdeasBundle\Application\Ideas;
use Phil\IdeasBundle\Application\IdeasMaintenance;
use Phil\IdeasBundle\Application\Merges;
use Phil\IdeasBundle\Application\Statuses;
use Phil\IdeasBundle\Application\Supports;
use Phil\IdeasBundle\Domain\Enum\IdeaStatus;
use Phil\IdeasBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Ideas::class)]
#[CoversClass(Supports::class)]
#[CoversClass(Statuses::class)]
#[CoversClass(Merges::class)]
#[CoversClass(Consultations::class)]
#[CoversClass(IdeasMaintenance::class)]
#[CoversClass(IdeaBox::class)]
final class NoDispatcherTest extends TestCase
{
    public function testEveryServiceRunsWithoutADispatcher(): void
    {
        $world = new World(threshold: 1, dispatching: false);
        $idea = $world->idea();
        $other = $world->idea('bob');
        $world->ideas->revise('ana', $idea->id(), 'A darker theme for the editor', 'Darker.');
        $world->supports->support('bob', $idea->id());
        $world->supports->withdraw('bob', $idea->id());
        $world->supports->support('cy', $idea->id());
        $world->statuses->change('mod', $idea->id(), IdeaStatus::UnderReview, 'Looking.');
        $world->statuses->respond('mod', $idea->id(), 'Still looking.');

        $consultation = $world->consultations->open('mod', 'product', 'Which?', [$idea->id(), $other->id()]);
        $world->consultations->close('mod', $consultation->id());
        $world->merges->merge('mod', $other->id(), $idea->id());
        $world->maintenance->forgetMember('cy');

        $third = $world->idea();
        $world->ideas->delete('ana', $third->id());

        self::assertSame([], $world->events->all());
        self::assertNotNull($world->fresh($idea)->thresholdReachedAt());
        self::assertSame('Still looking.', $world->fresh($idea)->response());
    }
}
