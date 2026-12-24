<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Tests\Unit\Application;

use Closure;
use DateTimeImmutable;
use Phil\IdeasBundle\Domain\Enum\IdeaStatus;
use Phil\RoadmapBundle\Application\Links;
use Phil\RoadmapBundle\Application\RoadmapDesk;
use Phil\RoadmapBundle\Domain\Contract\RoadmapRepositoryInterface;
use Phil\RoadmapBundle\Domain\Enum\Horizon;
use Phil\RoadmapBundle\Domain\Event\IdeaLinked;
use Phil\RoadmapBundle\Domain\Event\IdeaUnlinked;
use Phil\RoadmapBundle\Domain\Exception\ActionNotAllowed;
use Phil\RoadmapBundle\Domain\Exception\InvalidRoadmapItem;
use Phil\RoadmapBundle\Domain\Model\IdeaLink;
use Phil\RoadmapBundle\Domain\Model\RoadmapItem;
use Phil\RoadmapBundle\Infrastructure\Listener\IdeaEventsListener;
use Phil\RoadmapBundle\Infrastructure\Policy\ConfiguredRoadmapPolicy;
use Phil\RoadmapBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\RoadmapBundle\Tests\Unit\Fixture\RacingRepository;
use Phil\RoadmapBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Links::class)]
#[CoversClass(RoadmapDesk::class)]
#[CoversClass(IdeaEventsListener::class)]
final class LinksTest extends TestCase
{
    use AssertsThrown;

    private const string EVENTS = 'Phil\RoadmapBundle\Domain\Event\\';

    private const string NOWHERE = '01JKA00000000000000000000Z';

    public function testAnIdeaLinkedBringsItsSupports(): void
    {
        $world = new World();
        $item = $world->item();
        $idea = $world->idea();
        $world->support($idea, 'bo', 'cy');
        $world->events->clear();

        $linked = $world->links->link('pm', $item->id(), $idea->id());

        self::assertSame(2, $linked->supports());
        self::assertSame(2, $world->freshItem($item)->supports());
        self::assertEquals([new IdeaLinked($item->id(), $idea->id())], $world->events->of(self::EVENTS));
        self::assertEquals(new IdeaLink($idea->id(), $item->id(), 'pm', new DateTimeImmutable('2026-12-04 10:02:00 UTC')), $world->store->linkOf($idea->id()));
        self::assertEquals([$world->fresh($idea)], $world->links->ideasOf($item->id()));
    }

    public function testTheCountIsTheSumOfTheIdeas(): void
    {
        $world = new World(listening: false);
        $item = $world->item();
        $first = $world->idea();
        $second = $world->idea(title: 'A darker theme for the editor');
        $world->support($first, 'bo', 'cy');
        $world->support($second, 'bo', 'cy', 'di');
        $world->links->link('ed', $item->id(), $first->id());

        self::assertSame(5, $world->links->link('ed', $item->id(), $second->id())->supports());
    }

    public function testLinkingTheSameIdeaAgainChangesNothing(): void
    {
        $world = new World();
        $item = $world->item();
        $idea = $world->idea();
        $world->links->link('ed', $item->id(), $idea->id());
        $world->events->clear();
        $world->clock->modify('+1 hour');
        $world->links->link('ed', $item->id(), $idea->id());

        self::assertSame([], $world->events->of(self::EVENTS));
        self::assertSame(1, $world->store->countLinks($item->id()));
        self::assertEquals(new DateTimeImmutable('2026-12-04 10:02:00 UTC'), $world->store->linkOf($idea->id())?->linkedAt());
    }

    public function testAnIdeaBelongsToOneItem(): void
    {
        $world = new World();
        $first = $world->item();
        $second = $world->item('Light mode');
        $idea = $world->idea();
        $world->links->link('ed', $first->id(), $idea->id());

        self::assertThrown(ActionNotAllowed::class, 'The idea is already linked to another item; unlink it first.', static fn (): RoadmapItem => $world->links->link('ed', $second->id(), $idea->id()));
    }

    public function testOnlyAnEditorLinks(): void
    {
        $world = new World();
        $item = $world->item();
        $idea = $world->idea();

        self::assertThrown(ActionNotAllowed::class, 'Only an editor of the roadmap links an idea.', static fn (): RoadmapItem => $world->links->link('mod', $item->id(), $idea->id()));
    }

    public function testAClosedItemTakesNoIdea(): void
    {
        $world = new World();
        $item = $world->item();
        $idea = $world->idea();
        $world->roadmap->ship('ed', $item->id(), '1.0');

        self::assertThrown(ActionNotAllowed::class, 'Ideas are linked to open items only.', static fn (): RoadmapItem => $world->links->link('ed', $item->id(), $idea->id()));
    }

    public function testAnUnknownIdea(): void
    {
        $world = new World();
        $item = $world->item();

        self::assertThrown(ActionNotAllowed::class, 'No idea "'.self::NOWHERE.'".', static fn (): RoadmapItem => $world->links->link('ed', $item->id(), self::NOWHERE));
    }

    public function testAnIdeaIdentifierIsAUlid(): void
    {
        $world = new World();
        $item = $world->item();

        $this->expectException(InvalidRoadmapItem::class);
        $world->links->link('ed', $item->id(), 'nope');
    }

    public function testAMergedIdeaIsNotLinked(): void
    {
        $world = new World();
        $item = $world->item();
        $duplicate = $world->idea();
        $into = $world->idea(title: 'A darker theme for the editor');
        $world->merges->merge('mod', $duplicate->id(), $into->id());

        self::assertThrown(ActionNotAllowed::class, 'A merged idea is not linked; link the idea it was merged into.', static fn (): RoadmapItem => $world->links->link('ed', $item->id(), $duplicate->id()));
    }

    public function testAnIdeaOfAnotherBoardIsNotLinked(): void
    {
        $world = new World();
        $item = $world->item();
        $idea = $world->idea('docs');

        self::assertThrown(ActionNotAllowed::class, 'An item links the ideas of its own board only.', static fn (): RoadmapItem => $world->links->link('ed', $item->id(), $idea->id()));
    }

    public function testAnItemLinksFiftyIdeasAtMost(): void
    {
        $world = new World(listening: false);
        $item = $world->item();

        for ($i = 0; $i < RoadmapDesk::MAX_LINKS; ++$i) {
            $world->links->link('ed', $item->id(), $world->idea(title: 'An idea number '.$i)->id());
        }

        $idea = $world->idea(title: 'One idea too many');

        try {
            $world->links->link('ed', $item->id(), $idea->id());
            self::fail('The fifty-first idea was linked.');
        } catch (ActionNotAllowed $actionNotAllowed) {
            self::assertSame('An item links 50 ideas at most.', $actionNotAllowed->getMessage());
        }

        self::assertSame(50, $world->store->countLinks($item->id()));
        self::assertCount(50, $world->links->ideasOf($item->id()));
    }

    public function testALinkAddedPastTheBoundMeanwhileTakesItselfBack(): void
    {
        $world = new World(listening: false);
        $item = $world->item();

        for ($i = 1; $i < RoadmapDesk::MAX_LINKS; ++$i) {
            $world->store->link(new IdeaLink(\sprintf('01JKB%021d', $i), $item->id(), 'ed', $world->clock->now()));
        }

        $idea = $world->idea();
        $race = static fn (RoadmapRepositoryInterface $store): bool => $store->link(new IdeaLink(\sprintf('01JKB%021d', 0), $item->id(), 'ed', $world->clock->now()));

        try {
            $this->links($world, $race)->link('ed', $item->id(), $idea->id());
            self::fail('The link past the bound stayed.');
        } catch (ActionNotAllowed $actionNotAllowed) {
            self::assertSame('An item links 50 ideas at most.', $actionNotAllowed->getMessage());
        }

        self::assertSame(50, $world->store->countLinks($item->id()));
        self::assertNull($world->store->linkOf($idea->id()));
    }

    public function testAnIdeaLinkedMeanwhileIsRefused(): void
    {
        $world = new World();
        $item = $world->item();
        $other = $world->item('Light mode');
        $idea = $world->idea();
        $race = static fn (RoadmapRepositoryInterface $store): bool => $store->link(new IdeaLink($idea->id(), $other->id(), 'ed', $world->clock->now()));

        try {
            $this->links($world, $race)->link('ed', $item->id(), $idea->id());
            self::fail('The idea was linked twice.');
        } catch (ActionNotAllowed $actionNotAllowed) {
            self::assertSame('The idea was linked to an item meanwhile.', $actionNotAllowed->getMessage());
        }

        self::assertSame($other->id(), $world->store->linkOf($idea->id())?->itemId());
    }

    public function testAnIdeaIsUnlinked(): void
    {
        $world = new World();
        $item = $world->item();
        $idea = $world->idea();
        $world->support($idea, 'bo');
        $world->links->link('ed', $item->id(), $idea->id());
        $world->events->clear();

        $unlinked = $world->links->unlink('pm', $item->id(), $idea->id());

        self::assertSame(0, $unlinked->supports());
        self::assertSame(0, $world->freshItem($item)->supports());
        self::assertNull($world->links->itemOf($idea->id()));
        self::assertEquals([new IdeaUnlinked($item->id(), $idea->id())], $world->events->of(self::EVENTS));

        $world->events->clear();
        $world->links->unlink('pm', $item->id(), $idea->id());
        self::assertSame([], $world->events->of(self::EVENTS));
    }

    public function testOnlyAnEditorUnlinks(): void
    {
        $world = new World();
        $item = $world->item();

        self::assertThrown(ActionNotAllowed::class, 'Only an editor of the roadmap unlinks an idea.', static fn (): RoadmapItem => $world->links->unlink('mod', $item->id(), self::NOWHERE));
    }

    public function testTheItemOfAnIdea(): void
    {
        $world = new World();
        $item = $world->item();
        $idea = $world->idea();
        $alone = $world->idea(title: 'An idea on its own here');
        $world->links->link('ed', $item->id(), $idea->id());

        self::assertSame($item->id(), $world->links->itemOf($idea->id())?->id());
        self::assertNull($world->links->itemOf($alone->id()));
        self::assertSame([$idea->id()], array_keys($world->links->itemsOf([$idea->id(), $alone->id()])));
        self::assertSame($item->id(), $world->links->itemsOf([$idea->id()])[$idea->id()]->id());
        self::assertSame([], $world->links->itemsOf([]));
    }

    public function testTheItemsOfTwoHundredIdeasAtMost(): void
    {
        $world = new World();

        self::assertSame([], $world->links->itemsOf(array_fill(0, 200, self::NOWHERE)));
        self::assertThrown(ActionNotAllowed::class, 'The items of 200 ideas at most are read at once.', static fn (): array => $world->links->itemsOf(array_fill(0, 201, self::NOWHERE)));
    }

    public function testTheItemsOfIdeasAreChecked(): void
    {
        $this->expectException(InvalidRoadmapItem::class);
        new World()->links->itemsOf(['nope']);
    }

    public function testASupportGivenOrWithdrawnCountsTheItemAgain(): void
    {
        $world = new World();
        $item = $world->item();
        $idea = $world->idea();
        $world->links->link('ed', $item->id(), $idea->id());
        $world->support($idea, 'bo', 'cy');

        self::assertSame(2, $world->freshItem($item)->supports());

        $world->supports->withdraw('bo', $idea->id());
        self::assertSame(1, $world->freshItem($item)->supports());

        $world->support($world->idea(title: 'An idea on its own here'), 'bo');
        self::assertSame(1, $world->freshItem($item)->supports());
    }

    public function testAMergedDuplicateHandsItsItemToTheIdeaItWasMergedInto(): void
    {
        $world = new World();
        $item = $world->item();
        $duplicate = $world->idea();
        $into = $world->idea(title: 'A darker theme for the editor');
        $world->support($duplicate, 'bo', 'cy');
        $world->support($into, 'di');
        $world->links->link('pm', $item->id(), $duplicate->id());
        $world->events->clear();
        $world->merges->merge('mod', $duplicate->id(), $into->id());

        self::assertNull($world->store->linkOf($duplicate->id()));
        self::assertSame($item->id(), $world->store->linkOf($into->id())?->itemId());
        self::assertSame('pm', $world->store->linkOf($into->id())->linkedBy());
        self::assertSame(3, $world->freshItem($item)->supports());
        self::assertEquals([new IdeaUnlinked($item->id(), $duplicate->id()), new IdeaLinked($item->id(), $into->id())], $world->events->of(self::EVENTS));
    }

    public function testAMergeIntoAnIdeaOfAnotherItemCountsBoth(): void
    {
        $world = new World();
        $first = $world->item();
        $second = $world->item('Light mode');
        $duplicate = $world->idea();
        $into = $world->idea(title: 'A darker theme for the editor');
        $world->support($duplicate, 'bo', 'cy');
        $world->support($into, 'di');
        $world->links->link('ed', $first->id(), $duplicate->id());
        $world->links->link('ed', $second->id(), $into->id());
        $world->events->clear();
        $world->merges->merge('mod', $duplicate->id(), $into->id());

        self::assertSame(0, $world->freshItem($first)->supports());
        self::assertSame(3, $world->freshItem($second)->supports());
        self::assertSame($second->id(), $world->store->linkOf($into->id())?->itemId());
        self::assertEquals([new IdeaUnlinked($first->id(), $duplicate->id())], $world->events->of(self::EVENTS));
    }

    public function testAMergeOfAnIdeaOnNoItemCountsTheItemOfTheOther(): void
    {
        $world = new World();
        $item = $world->item();
        $duplicate = $world->idea();
        $into = $world->idea(title: 'A darker theme for the editor');
        $world->support($duplicate, 'bo', 'cy');
        $world->links->link('ed', $item->id(), $into->id());
        $world->events->clear();
        $world->merges->merge('mod', $duplicate->id(), $into->id());

        self::assertSame(2, $world->freshItem($item)->supports());
        self::assertSame([], $world->events->of(self::EVENTS));
    }

    public function testADeletedIdeaLeavesItsItem(): void
    {
        $world = new World();
        $item = $world->item();
        $idea = $world->idea();
        $other = $world->idea(title: 'A darker theme for the editor');
        $world->support($idea, 'bo');
        $world->support($other, 'cy');
        $world->links->link('ed', $item->id(), $idea->id());
        $world->links->link('ed', $item->id(), $other->id());
        $world->events->clear();
        $world->ideas->delete('mod', $idea->id());

        self::assertNull($world->store->linkOf($idea->id()));
        self::assertSame(1, $world->freshItem($item)->supports());
        self::assertEquals([new IdeaUnlinked($item->id(), $idea->id())], $world->events->of(self::EVENTS));

        $world->events->clear();
        $world->ideas->delete('mod', $world->idea(title: 'An idea on its own here')->id());
        self::assertSame([], $world->events->of(self::EVENTS));
    }

    public function testAnItemGoneLeavesNothingToCount(): void
    {
        $world = new World();
        $item = $world->item();
        $idea = $world->idea();
        $world->store->link(new IdeaLink($idea->id(), self::NOWHERE, 'ed', $world->clock->now()));

        $world->links->supportsChanged($idea->id());
        $world->links->deleted($idea->id());
        self::assertNull($world->store->linkOf($idea->id()));

        $world->store->link(new IdeaLink($idea->id(), self::NOWHERE, 'ed', $world->clock->now()));
        $into = $world->idea(title: 'A darker theme for the editor');
        $world->links->merged($idea->id(), $into->id());
        self::assertSame(self::NOWHERE, $world->store->linkOf($into->id())?->itemId());
        self::assertNull($world->links->itemOf($into->id()));
        self::assertSame([], $world->links->itemsOf([$into->id()]));
        self::assertSame(0, $world->freshItem($item)->supports());
    }

    public function testAnIdeaGoneFromTheStoreIsLeftOutAndRecounted(): void
    {
        $world = new World(listening: false);
        $item = $world->item();
        $idea = $world->idea();
        $world->support($idea, 'bo');
        $world->links->link('ed', $item->id(), $idea->id());
        $world->ideaStore->remove($world->fresh($idea));

        self::assertSame([], $world->links->ideasOf($item->id()));
        self::assertSame(0, $world->links->recount($item->id())->supports());
        self::assertSame(0, $world->freshItem($item)->supports());
    }

    public function testALinkedIdeaTakesTheStatusOfItsItemWhenAsked(): void
    {
        $world = new World(sync: true);
        $later = $world->item();
        $now = $world->item('Being done', Horizon::Now);
        $planned = $world->idea();
        $progress = $world->idea(title: 'A darker theme for the editor');
        $world->links->link('ed', $later->id(), $planned->id());
        $world->links->link('ed', $now->id(), $progress->id());

        self::assertSame(IdeaStatus::Planned, $world->fresh($planned)->status());
        self::assertSame(IdeaStatus::InProgress, $world->fresh($progress)->status());
    }

    public function testAnEditorWhoDoesNotModerateTheIdeasLinksNothingWhenTheyFollow(): void
    {
        $world = new World(sync: true);
        $item = $world->item();
        $idea = $world->idea();

        self::assertThrown(ActionNotAllowed::class, 'The member does not moderate the ideas of the board, whose statuses follow the roadmap.', static fn (): RoadmapItem => $world->links->link('pm', $item->id(), $idea->id()));
        self::assertNull($world->store->linkOf($idea->id()));
        self::assertSame(IdeaStatus::Open, $world->fresh($idea)->status());
    }

    public function testTheItemsOfSeveralIdeas(): void
    {
        $world = new World();
        $first = $world->item();
        $second = $world->item('Light mode');
        $one = $world->idea();
        $two = $world->idea(title: 'A darker theme for the editor');
        $world->links->link('ed', $first->id(), $one->id());
        $world->links->link('ed', $second->id(), $two->id());

        $items = $world->links->itemsOf([$one->id(), $two->id()]);

        self::assertCount(2, $items);
        self::assertSame($first->id(), $items[$one->id()]->id());
        self::assertSame($second->id(), $items[$two->id()]->id());
    }

    public function testWithoutADispatcherNothingIsDispatched(): void
    {
        $world = new World(dispatching: false);
        $item = $world->item();
        $idea = $world->idea();
        $world->links->link('ed', $item->id(), $idea->id());
        $world->links->unlink('ed', $item->id(), $idea->id());
        $world->links->link('ed', $item->id(), $idea->id());
        $world->ideas->delete('mod', $idea->id());

        $duplicate = $world->idea(title: 'A darker theme for the editor');
        $world->links->link('ed', $item->id(), $duplicate->id());
        $world->merges->merge('mod', $duplicate->id(), $world->idea(title: 'An idea on its own here')->id());

        self::assertSame([], $world->events->of(self::EVENTS));
    }

    /**
     * @param Closure(RoadmapRepositoryInterface): bool $race
     */
    private function links(World $world, Closure $race): Links
    {
        return new Links(new RoadmapDesk(new RacingRepository($world->store, $race), new ConfiguredRoadmapPolicy(['ed']), $world->ideaStore), $world->clock);
    }
}
