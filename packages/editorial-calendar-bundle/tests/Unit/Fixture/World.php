<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Unit\Fixture;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use LogicException;
use Override;
use Phil\EditorialCalendar\ItemState;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendarBundle\Application\CalendarPages;
use Phil\EditorialCalendarBundle\Application\DispatchedEvents;
use Phil\EditorialCalendarBundle\Application\EditorialFeeds;
use Phil\EditorialCalendarBundle\Application\EditorialPlanner;
use Phil\EditorialCalendarBundle\Application\EditorialRights;
use Phil\EditorialCalendarBundle\Application\ItemInput;
use Phil\EditorialCalendarBundle\Application\LocalTime;
use Phil\EditorialCalendarBundle\Application\Publications;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialBatch;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialItem;
use Phil\EditorialCalendarBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\EditorialCalendarBundle\Infrastructure\Doctrine\DoctrineCalendarRepository;
use Phil\EditorialCalendarBundle\Infrastructure\Doctrine\DoctrineFeedTokenRepository;
use Psr\Log\AbstractLogger;
use Stringable;
use Symfony\Component\Clock\MockClock;

/**
 * The services of the bundle on SQLite in memory, or on the connection given, on Wednesday 6 May 2026 at noon in UTC:
 * 8 in the morning in Toronto, the time zone of the calendar.
 */
final class World
{
    public const string NOW = '2026-05-06 12:00:00 UTC';

    public readonly MockClock $clock;

    public readonly EntityManager $entityManager;

    public readonly DoctrineCalendarRepository $calendar;

    public readonly DoctrineFeedTokenRepository $tokens;

    public readonly LocalTime $time;

    public readonly RecordingDispatcher $dispatcher;

    public readonly Publisher $publisher;

    public readonly Access $access;

    public readonly EditorialPlanner $planner;

    public readonly EditorialRights $rights;

    public readonly Publications $publications;

    public readonly EditorialFeeds $feeds;

    /** @var list<array{string, array<array-key, mixed>}> */
    public array $logged = [];

    public function __construct(?Connection $connection = null, bool $create = true, string $zone = 'America/Toronto')
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager($connection ?? DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $configuration);
        $this->entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, new BinaryKeysListener());

        if ($create) {
            $tool = new SchemaTool($this->entityManager);
            $tables = $this->entityManager->getMetadataFactory()->getAllMetadata();
            $tool->dropSchema($tables);
            $tool->createSchema($tables);
        }

        $this->clock = new MockClock(self::NOW);
        $this->calendar = new DoctrineCalendarRepository($this->entityManager);
        $this->tokens = new DoctrineFeedTokenRepository($this->entityManager);
        $this->time = new LocalTime($zone);
        $this->dispatcher = new RecordingDispatcher();
        $this->publisher = new Publisher();
        $this->access = new Access();
        $events = new DispatchedEvents($this->dispatcher, $this->logger());
        $this->planner = new EditorialPlanner($this->calendar, $this->time, $events);
        $this->rights = new EditorialRights($this->access);
        $this->publications = new Publications($this->calendar, $this->clock, $this->publisher, 3, $events, $this->logger());
        $this->feeds = new EditorialFeeds($this->tokens, $this->calendar, $this->access, $this->clock, 'site.example');
    }

    public function pages(?Names $names = null, int $firstDay = 1, int $maxEntries = 1000, int $perPage = 50): CalendarPages
    {
        return new CalendarPages($this->calendar, $this->time, $this->clock, authors: $names, contents: $names, firstDay: $firstDay, maxEntries: $maxEntries, perPage: $perPage);
    }

    /**
     * An item in a state, its moment written in UTC; an idea without a content when the state is `Idea`.
     */
    public function item(string $title = 'One', ItemState $state = ItemState::Idea, ?string $at = null, string $author = 'ada', ?string $section = null): EditorialItem
    {
        $content = ItemState::Idea === $state ? null : 'article:'.strtr(strtolower($title), ' ', '-');
        $id = $this->planner->plan(new ItemInput($title, 'en', $author, $content, null === $at ? null : self::at($at), $section))->id;
        $path = match ($state) {
            ItemState::Idea => [],
            ItemState::Drafting => [ItemState::Drafting],
            ItemState::Ready, ItemState::Published => [ItemState::Drafting, ItemState::Ready],
            ItemState::Scheduled => [ItemState::Drafting, ItemState::Ready, ItemState::Scheduled],
            ItemState::Withdrawn => [ItemState::Withdrawn],
        };

        foreach ($path as $next) {
            $this->planner->moveTo($id, $this->read($id)->revision(), $next);
        }

        if (ItemState::Published === $state) {
            $this->publications->publishItem($id, $this->read($id)->revision());
            $this->publisher->published = [];
        }

        $this->dispatcher->take();

        return $this->read($id);
    }

    /**
     * A batch of the items, in their order.
     */
    public function batch(string $title, ?string $at, EditorialItem $first, EditorialItem ...$others): EditorialBatch
    {
        $id = $this->planner->startBatch($title, null === $at ? null : self::at($at), $first->id, $this->read($first->id)->revision());

        foreach ($others as $other) {
            $this->planner->joinBatch($other->id, $this->read($other->id)->revision(), $id);
        }

        $this->dispatcher->take();

        return $this->readBatch($id);
    }

    public function read(string $id): EditorialItem
    {
        return $this->calendar->item($id) ?? throw new LogicException('No such item.');
    }

    public function readBatch(string $id): EditorialBatch
    {
        return $this->calendar->batch($id) ?? throw new LogicException('No such batch.');
    }

    /**
     * The titles and the states of the items of a batch, read again from the table.
     *
     * @return array<string, string>
     */
    public function states(string $batch): array
    {
        $this->entityManager->clear();

        return array_column(array_map(static fn (EditorialItem $item): array => [$item->item()->title, $item->state()->value], $this->calendar->itemsOf($batch)), 1, 0);
    }

    public static function at(string $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment, new DateTimeZone('UTC'));
    }

    /**
     * An item as the forms and the applications give it.
     */
    public static function input(string $title = 'One', ?string $content = null, ?string $at = null, string $locale = 'en', string $author = 'ada', ?string $section = null): ItemInput
    {
        return new ItemInput($title, $locale, $author, $content, null === $at ? null : self::at($at), $section);
    }

    /**
     * @return list<string>
     */
    public static function titles(PlannedItem|EditorialItem ...$items): array
    {
        return array_map(static fn (PlannedItem|EditorialItem $item): string => $item instanceof EditorialItem ? $item->item()->title : $item->title, array_values($items));
    }

    public function logger(): AbstractLogger
    {
        $note = function (string $message, array $context): void {
            $this->logged[] = [$message, $context];
        };

        return new class($note) extends AbstractLogger {
            /**
             * @param Closure(string, array<array-key, mixed>): void $note
             */
            public function __construct(private readonly Closure $note)
            {
            }

            #[Override]
            public function log($level, string|Stringable $message, array $context = []): void
            {
                ($this->note)((string) $message, $context);
            }
        };
    }

    /**
     * What was logged, forgotten once read.
     *
     * @return list<array{string, array<array-key, mixed>}>
     */
    public function takeLog(): array
    {
        [$logged, $this->logged] = [$this->logged, []];

        return $logged;
    }

    /**
     * A number of the database, which some drivers give as text.
     */
    public static function number(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : throw new LogicException('Not a number.');
    }
}
