<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Unit\Infrastructure;

use Closure;
use Phil\EditorialCalendar\ItemState;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendarBundle\Application\EditorialPlanner;
use Phil\EditorialCalendarBundle\Application\EditorialRights;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialItem;
use Phil\EditorialCalendarBundle\Infrastructure\Http\ItemController;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\Browser;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * What voters that judge by the section, the author or the content let the pages do: an item is judged as it was and as
 * it would be saved.
 */
#[CoversClass(EditorialPlanner::class)]
#[CoversClass(EditorialRights::class)]
#[CoversClass(ItemController::class)]
final class ItemRightsTest extends TestCase
{
    private const array SAVED = ['title' => 'One', 'content' => 'article:one', 'locale' => 'en', 'author' => 'bob', 'section' => 'news', 'publish_at' => ''];

    private World $world;

    private Browser $browser;

    protected function setUp(): void
    {
        $this->world = new World();
        $this->browser = new Browser($this->world);
    }

    /**
     * @return iterable<string, array{Closure(PlannedItem): bool, array<string, string>}>
     */
    public static function takeovers(): iterable
    {
        yield 'by the section' => [self::sports(...), ['section' => 'sports']];
        yield 'by the author' => [self::ofAda(...), ['author' => 'ada']];
        yield 'by the section, the content changed too' => [self::sports(...), ['section' => 'sports', 'content' => 'article:two']];
        yield 'by the author, the section changed too' => [self::ofAda(...), ['section' => 'sports', 'author' => 'ada']];
    }

    /**
     * Whoever plans everything but publishes a part does not bring an item into that part to publish it.
     *
     * @param Closure(PlannedItem): bool $publishes
     * @param array<string, string>      $typed
     */
    #[DataProvider('takeovers')]
    public function testAnItemIsNotTakenOverToPublishIt(Closure $publishes, array $typed): void
    {
        $item = $this->world->item('One', ItemState::Ready, author: 'bob', section: 'news');
        $this->world->access->publishes = $publishes;

        $this->assertDenied(fn () => $this->save($item, $typed));
        self::assertEquals($item->item(), $this->world->read($item->id)->item());
        self::assertSame($item->revision(), $this->world->read($item->id)->revision());

        $this->assertDenied(fn (): Response => $this->browser->item($item->id, ['action' => 'state', 'state' => 'published', 'revision' => $item->revision()]));
        self::assertSame([], $this->world->publisher->published);
    }

    /**
     * @return iterable<string, array{Closure(PlannedItem): bool, array<string, string>}>
     */
    public static function changes(): iterable
    {
        yield 'to a part nobody gains by' => [self::sports(...), ['section' => 'travel', 'title' => 'Typed']];
        yield 'out of the part published' => [static fn (PlannedItem $item): bool => 'news' === $item->section, ['section' => 'sports']];
        yield 'within what is published' => [static fn (): bool => true, ['section' => 'sports', 'author' => 'ada']];
        yield 'the content of an item of the part published' => [static fn (PlannedItem $item): bool => 'article:two' === $item->content->toString(), ['content' => 'article:two']];
    }

    /**
     * @param Closure(PlannedItem): bool $publishes
     * @param array<string, string>      $typed
     */
    #[DataProvider('changes')]
    public function testTheOtherChangesAreSaved(Closure $publishes, array $typed): void
    {
        $item = $this->world->item('One', ItemState::Ready, author: 'bob', section: 'news');
        $this->world->access->publishes = $publishes;
        $this->save($item, $typed);

        $saved = $this->world->read($item->id)->item();
        self::assertEquals($typed + self::SAVED, ['title' => $saved->title, 'content' => $saved->content->toString(), 'locale' => $saved->locale, 'author' => $saved->author->value, 'section' => $saved->section, 'publish_at' => '']);
    }

    /**
     * @return iterable<string, array{Closure(PlannedItem): bool, array<string, string>}>
     */
    public static function outOfReach(): iterable
    {
        yield 'another section' => [static fn (PlannedItem $item): bool => 'news' === $item->section, ['section' => 'sports']];
        yield 'another author' => [static fn (PlannedItem $item): bool => 'bob' === $item->author->value, ['author' => 'ada']];
        yield 'another content' => [static fn (PlannedItem $item): bool => 'article:one' === $item->content->toString(), ['content' => 'article:secret']];
    }

    /**
     * @param Closure(PlannedItem): bool $plans
     * @param array<string, string>      $typed
     */
    #[DataProvider('outOfReach')]
    public function testAnItemIsNotTakenWhereThisPersonPlansNothing(Closure $plans, array $typed): void
    {
        $item = $this->world->item('One', ItemState::Ready, author: 'bob', section: 'news');
        $this->world->access->plans = $plans;

        $this->assertDenied(fn () => $this->save($item, $typed));
        self::assertSame($item->revision(), $this->world->read($item->id)->revision());

        $this->save($item, ['title' => 'Typed']);
        self::assertSame('Typed', $this->world->read($item->id)->item()->title);
    }

    /**
     * What is scheduled goes out alone: its content is replaced only by one this person may publish.
     *
     * @param Closure(PlannedItem): bool $publishes
     * @param array<string, string>      $typed
     */
    #[DataProvider('outOfReach')]
    public function testAnItemScheduledStaysAmongWhatThisPersonPublishes(Closure $publishes, array $typed): void
    {
        $item = $this->world->item('One', ItemState::Scheduled, '2026-05-10 12:00', 'bob', 'news');
        $this->world->access->publishes = $publishes;

        $this->assertDenied(fn () => $this->save($item, $typed + ['publish_at' => '2026-05-10T08:00']));
        self::assertEquals($item->item(), $this->world->read($item->id)->item());
    }

    /**
     * @param Closure(PlannedItem): bool $plans
     * @param array<string, string>      $typed
     */
    #[DataProvider('outOfReach')]
    public function testANewItemIsJudgedAsItWouldBeSaved(Closure $plans, array $typed): void
    {
        $this->world->access->plans = $plans;

        $this->assertDenied(fn (): Response => $this->browser->create($typed + self::SAVED));
        self::assertSame(0, $this->world->entityManager->getRepository(EditorialItem::class)->count());
        self::assertSame([], $this->world->dispatcher->take());

        self::assertSame(303, $this->browser->create(self::SAVED)->getStatusCode());
        self::assertSame(1, $this->world->entityManager->getRepository(EditorialItem::class)->count());
    }

    private static function sports(PlannedItem $item): bool
    {
        return 'sports' === $item->section;
    }

    private static function ofAda(PlannedItem $item): bool
    {
        return 'ada' === $item->author->value;
    }

    /**
     * @param array<string, string> $typed
     */
    private function save(EditorialItem $item, array $typed): void
    {
        self::assertSame(303, $this->browser->item($item->id, ['action' => 'save', 'revision' => $item->revision()] + $typed + self::SAVED)->getStatusCode());
    }

    /**
     * @param Closure(): mixed $attempt
     */
    private function assertDenied(Closure $attempt): void
    {
        try {
            $attempt();
        } catch (AccessDeniedHttpException) {
            $this->world->entityManager->clear();

            return;
        }

        self::fail('This person was let through.');
    }
}
