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
use Phil\UxKitBundle\Application\RecipeNames;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

/**
 * Leaves out the services whose collaborators the application did not enable: the pages without Twig, the translator,
 * the CSRF tokens and the kit of their layout, the scheduled transitions without their bundle.
 */
final readonly class OptionalServicesPass implements CompilerPassInterface
{
    private const array PAGES = [CalendarController::class, ItemController::class, BatchController::class, FeedController::class, PageKit::class];

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if ($container->hasDefinition(PageKit::class) && !array_all($this->needs($container->getDefinition(PageKit::class)), $container->has(...))) {
            array_map($container->removeDefinition(...), self::PAGES);
        }

        if ($container->hasDefinition(ScheduledTransitions::class) && !$container->has(Scheduler::class)) {
            $container->removeDefinition(ScheduledTransitions::class);
            $container->setAlias(TransitionReader::class, NoTransitions::class)->setPublic(true);
        }
    }

    /**
     * The services the pages do not work without: those of the kit only when they extend its layout.
     *
     * @return list<string>
     */
    private function needs(Definition $pages): array
    {
        $kit = EditorialCalendarServices::LAYOUT === $pages->getArgument(4) ? ['ux.twig_component.component_factory', RecipeNames::class] : [];

        return ['twig', 'translator', 'security.csrf.token_manager', ...$kit];
    }
}
