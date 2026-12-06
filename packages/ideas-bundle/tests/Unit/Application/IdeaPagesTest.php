<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Unit\Application;

use Phil\IdeasBundle\Application\IdeaPages;
use Phil\IdeasBundle\Domain\Enum\IdeaSort;
use Phil\IdeasBundle\Domain\Enum\IdeaStatus;
use Phil\IdeasBundle\Domain\Exception\InvalidIdea;
use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\IdeasBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\IdeasBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(IdeaPages::class)]
final class IdeaPagesTest extends TestCase
{
    use AssertsThrown;

    public function testTheSortsOfABoard(): void
    {
        $world = new World();
        $old = $world->idea();
        $world->clock->modify('+2 days');
        $popular = $world->idea();
        $fresh = $world->idea();
        $world->idea(board: 'other');
        $world->supports->support('bob', $old->id());
        $world->supports->support('bob', $popular->id());
        $world->supports->support('cy', $popular->id());

        self::assertSame([$popular->id(), $old->id(), $fresh->id()], $this->ids($world->pages->list('product', IdeaSort::Top)));
        self::assertSame([$fresh->id(), $popular->id(), $old->id()], $this->ids($world->pages->list('product', IdeaSort::New)));
        self::assertSame([$popular->id(), $old->id(), $fresh->id()], $this->ids($world->pages->list('product', IdeaSort::Active)));
        self::assertSame([$popular->id(), $fresh->id(), $old->id()], $this->ids($world->pages->list('product')));
        self::assertSame([$old->id()], $this->ids($world->pages->list('product', IdeaSort::Top, null, 1, 1)));
    }

    public function testFiltersAndTheRoadmap(): void
    {
        $world = new World();
        $planned = $world->idea();
        $started = $world->idea();
        $done = $world->idea();
        $merged = $world->idea();
        $world->statuses->change('mod', $planned->id(), IdeaStatus::Planned);
        $world->statuses->change('mod', $started->id(), IdeaStatus::InProgress);
        $world->statuses->change('mod', $done->id(), IdeaStatus::Done);
        $world->supports->support('bob', $planned->id());
        $world->merges->merge('mod', $merged->id(), $done->id());

        self::assertSame([$planned->id(), $started->id()], $this->ids($world->pages->roadmap('product')));
        self::assertSame([$started->id(), $planned->id()], $this->ids($world->pages->roadmap('product', IdeaSort::New)));
        self::assertSame([$done->id()], $this->ids($world->pages->list('product', IdeaSort::New, [IdeaStatus::Done, IdeaStatus::Merged])));
        self::assertSame([$done->id(), $started->id(), $planned->id()], $this->ids($world->pages->list('product', IdeaSort::New)));
        self::assertSame([$started->id()], $this->ids($world->pages->roadmap('product', IdeaSort::New, 1)));
        self::assertSame([$planned->id()], $this->ids($world->pages->roadmap('product', IdeaSort::New, 1, 1)));
    }

    public function testThePageBounds(): void
    {
        $world = new World();

        self::assertThrown(InvalidIdea::class, 'A listing returns 1 to 200 rows from an offset of 0 or more.', static fn (): array => $world->pages->list('product', IdeaSort::Hot, null, 201));
        self::assertThrown(InvalidIdea::class, 'A listing returns 1 to 200 rows', static fn (): array => $world->pages->list('product', IdeaSort::Hot, null, 10, -1));
        self::assertThrown(InvalidIdea::class, 'A board key', static fn (): array => $world->pages->list('-'));
        self::assertSame([], $world->pages->list('product', IdeaSort::Hot, null, 200));
    }

    /**
     * @param list<Idea> $ideas
     *
     * @return list<string>
     */
    private function ids(array $ideas): array
    {
        return array_map(static fn (Idea $idea): string => $idea->id(), $ideas);
    }
}
