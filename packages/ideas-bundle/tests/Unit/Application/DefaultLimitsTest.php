<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Unit\Application;

use Phil\IdeasBundle\Application\IdeaPages;
use Phil\IdeasBundle\Application\IdeasMaintenance;
use Phil\IdeasBundle\Application\Statuses;
use Phil\IdeasBundle\Domain\Enum\IdeaStatus;
use Phil\IdeasBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The pages and batches the documentation promises when no limit is given.
 */
#[CoversClass(IdeaPages::class)]
#[CoversClass(Statuses::class)]
#[CoversClass(IdeasMaintenance::class)]
final class DefaultLimitsTest extends TestCase
{
    public function testAPageHoldsFiftyRows(): void
    {
        $world = new World(threshold: 1);
        $first = $world->idea();

        for ($n = 0; $n < 51; ++$n) {
            $idea = $world->idea();
            $world->supports->support('bob', $idea->id());
            $world->statuses->change('mod', $idea->id(), IdeaStatus::Planned);
            $world->statuses->respond('mod', $first->id(), 'Response '.$n.'.');
        }

        for ($n = 0; $n < 51; ++$n) {
            $awaiting = $world->idea();
            $world->supports->support('bob', $awaiting->id());
        }

        self::assertCount(50, $world->pages->list('product'));
        self::assertCount(50, $world->pages->roadmap('product'));
        self::assertCount(50, $world->statuses->awaitingResponse('product'));
        self::assertCount(50, $world->statuses->history($first->id()));
    }

    public function testABatchRefreshesFiveHundredKeys(): void
    {
        $world = new World();

        for ($n = 0; $n < 501; ++$n) {
            $world->idea();
        }

        self::assertSame(500, $world->maintenance->refreshKeys());
    }
}
