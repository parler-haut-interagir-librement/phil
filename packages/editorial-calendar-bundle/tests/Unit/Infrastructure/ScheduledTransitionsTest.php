<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\EditorialCalendar\AuthorId;
use Phil\EditorialCalendar\ItemState;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendar\Transition\PlannedTransition;
use Phil\EditorialCalendarBundle\Infrastructure\ScheduledTransitions\ScheduledTransitions;
use Phil\EditorialCalendarBundle\Infrastructure\ScheduledTransitions\TransitionHandlerPublisher;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\World;
use Phil\Resource\ResourceReference;
use Phil\ScheduledTransitionsBundle\Application\TransitionHandler;
use Phil\ScheduledTransitionsBundle\Domain\Exception\NoHandler;
use Phil\ScheduledTransitionsBundle\Domain\Model\ScheduledTransition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(ScheduledTransitions::class)]
#[CoversClass(TransitionHandlerPublisher::class)]
final class ScheduledTransitionsTest extends TestCase
{
    public function testTheTransitionsStillWaitingAreShown(): void
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname((string) new ReflectionClass(ScheduledTransition::class)->getFileName())], true);
        $configuration->enableNativeLazyObjects(true);

        $manager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $configuration);
        new SchemaTool($manager)->createSchema($manager->getMetadataFactory()->getAllMetadata());

        foreach (['start' => '2026-05-07 00:00', 'last' => '2026-05-07 23:59:59', 'end' => '2026-05-08 00:00', 'before' => '2026-05-06 23:59:59', 'cancelled' => '2026-05-07 12:00', 'applied' => '2026-05-07 12:00'] as $transition => $at) {
            $planned = ScheduledTransition::of(ResourceReference::of('page', '1'), $transition, World::at($at));

            if ('cancelled' === $transition) {
                $planned->cancel();
            } elseif ('applied' === $transition) {
                $planned->applied(World::at($at));
            }

            $manager->persist($planned);
        }

        $manager->flush();
        $manager->clear();
        // Asked in the time zone of Toronto: the same instants.
        $read = iterator_to_array(new ScheduledTransitions($manager)->between(new DateTimeImmutable('2026-05-06T20:00:00-04:00'), new DateTimeImmutable('2026-05-07T20:00:00-04:00')), false);
        self::assertEquals([new PlannedTransition(ResourceReference::of('page', '1'), 'start', World::at('2026-05-07')), new PlannedTransition(ResourceReference::of('page', '1'), 'last', World::at('2026-05-07 23:59:59'))], $read);
    }

    public function testAContentIsPublishedByTheFirstHandlerThatKnowsIt(): void
    {
        $handler = static fn (string $kind): TransitionHandler => new class($kind) implements TransitionHandler {
            /** @var list<string> */
            public array $applied = [];

            public function __construct(private readonly string $kind)
            {
            }

            #[Override]
            public function supports(ResourceReference $resource, string $transition): bool
            {
                return $this->kind === $resource->key && \in_array($transition, ['publish', 'release'], true);
            }

            #[Override]
            public function apply(ResourceReference $resource, string $transition): void
            {
                $this->applied[] = $resource->toString().' '.$transition;
            }
        };
        [$pages, $articles, $others] = [$handler('page'), $handler('article'), $handler('article')];
        new TransitionHandlerPublisher([$pages, $articles, $others])->publish($this->item('article'));
        new TransitionHandlerPublisher([$pages, $articles], 'release')->publish($this->item('page'));
        self::assertSame([['page:1 release'], ['article:1 publish'], []], array_map(static fn (object $handler): mixed => get_object_vars($handler)['applied'] ?? null, [$pages, $articles, $others]));

        $this->expectException(NoHandler::class);
        new TransitionHandlerPublisher([$pages])->publish($this->item('article'));
    }

    private function item(string $kind): PlannedItem
    {
        return PlannedItem::restore('item', ResourceReference::of($kind, '1'), 'One', 'en', new AuthorId('ada'), ItemState::Ready, null);
    }
}
