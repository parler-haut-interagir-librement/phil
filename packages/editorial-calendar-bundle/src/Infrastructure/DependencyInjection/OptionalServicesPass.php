<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\EditorialCalendar\Contract\TransitionReader;
use Phil\EditorialCalendar\Transition\NoTransitions;
use Phil\EditorialCalendarBundle\Infrastructure\Http\BatchController;
use Phil\EditorialCalendarBundle\Infrastructure\Http\CalendarController;
use Phil\EditorialCalendarBundle\Infrastructure\Http\FeedController;
use Phil\EditorialCalendarBundle\Infrastructure\Http\ItemController;
use Phil\EditorialCalendarBundle\Infrastructure\Http\PageKit;
use Phil\EditorialCalendarBundle\Infrastructure\ScheduledTransitions\ScheduledTransitions;
use Phil\ScheduledTransitionsBundle\Application\Scheduler;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Leaves out the services whose collaborators the application did not enable: the pages without Twig, the translator
 * and the CSRF tokens, the scheduled transitions without their bundle.
 */
final readonly class OptionalServicesPass implements CompilerPassInterface
{
    private const array PAGES = [CalendarController::class, ItemController::class, BatchController::class, FeedController::class, PageKit::class];

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if (array_any(['twig', 'translator', 'security.csrf.token_manager'], static fn (string $id): bool => !$container->has($id))) {
            foreach (self::PAGES as $page) {
                if ($container->hasDefinition($page)) {
                    $container->removeDefinition($page);
                }
            }
        }

        if ($container->hasDefinition(ScheduledTransitions::class) && !$container->has(Scheduler::class)) {
            $container->removeDefinition(ScheduledTransitions::class);
            $container->setAlias(TransitionReader::class, NoTransitions::class)->setPublic(true);
        }
    }
}
