<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\CarpoolBundle\Application\Contract\MemberMeetings;
use Phil\CarpoolBundle\Application\Contract\MessageLinks;
use Phil\CarpoolBundle\Infrastructure\Conversation\ConversationLinks;
use Phil\CarpoolBundle\Infrastructure\Http\BoardController;
use Phil\CarpoolBundle\Infrastructure\Http\CarpoolPage;
use Phil\CarpoolBundle\Infrastructure\Http\RideController;
use Phil\CarpoolBundle\Infrastructure\Http\TeamController;
use Phil\CarpoolBundle\Infrastructure\Notifications\CarpoolNotifier;
use Phil\CarpoolBundle\Infrastructure\Notifications\CarpoolSubjects;
use Phil\CarpoolBundle\Infrastructure\Scheduler\CarpoolSchedule;
use Phil\CarpoolBundle\Infrastructure\UserBlocks\BlockedMembers;
use Phil\NotificationsBundle\Application\Notifications;
use Phil\UserBlocks\Contract\UserBlocksStoreInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;

/**
 * Leaves out the services whose collaborators are installed but not enabled: the notifications, the blocks, the
 * messages, and the pages without Twig, the router, the translator and the CSRF protection. A schedule nothing would run
 * stops the container instead.
 *
 * @internal
 */
final readonly class OptionalServicesPass implements CompilerPassInterface
{
    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if ($container->hasDefinition(CarpoolSchedule::class) && !$container->has('scheduler.messenger_transport_factory')) {
            throw new LogicException('The schedule of "phil_carpool.purge" needs the scheduler and the messenger of FrameworkBundle: without them, nothing would ever be deleted. Enable "framework.scheduler" and "framework.messenger", or run the command "phil:carpool:purge" from a cron job.');
        }

        $pages = ['twig', 'router', 'translator', 'security.csrf.token_manager'];
        $needs = [
            BlockedMembers::class => [UserBlocksStoreInterface::class],
            ConversationLinks::class => ['router'],
            CarpoolNotifier::class => [Notifications::class],
            CarpoolSubjects::class => [Notifications::class, 'translator'],
            CarpoolPage::class => $pages,
            BoardController::class => $pages,
            RideController::class => $pages,
            TeamController::class => $pages,
        ];

        foreach ($needs as $service => $ids) {
            if ($container->hasDefinition($service) && array_any($ids, static fn (string $id): bool => !$container->has($id))) {
                $container->removeDefinition($service);
            }
        }

        // An alias to a service taken out would not be read as absent.
        foreach ([MemberMeetings::class => BlockedMembers::class, MessageLinks::class => ConversationLinks::class] as $port => $service) {
            if ($container->hasAlias($port) && $service === (string) $container->getAlias($port) && !$container->hasDefinition($service)) {
                $container->removeAlias($port);
            }
        }
    }
}
