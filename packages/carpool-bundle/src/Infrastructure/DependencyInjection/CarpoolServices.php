<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Infrastructure\DependencyInjection;

use Phil\CarpoolBundle\Application\AreaLocator;
use Phil\CarpoolBundle\Application\CarpoolBoard;
use Phil\CarpoolBundle\Application\CarpoolEvents;
use Phil\CarpoolBundle\Application\Contract\EventAccess;
use Phil\CarpoolBundle\Application\Contract\MemberDirectory;
use Phil\CarpoolBundle\Application\Contract\MemberIdentity;
use Phil\CarpoolBundle\Application\Contract\MemberMeetings;
use Phil\CarpoolBundle\Application\Contract\MessageLinks;
use Phil\CarpoolBundle\Application\CostSharing;
use Phil\CarpoolBundle\Application\Message\PurgeEndedEvents;
use Phil\CarpoolBundle\Application\Rides;
use Phil\CarpoolBundle\Application\Seats;
use Phil\CarpoolBundle\Application\WaitingList;
use Phil\CarpoolBundle\Domain\Contract\CarpoolRepository;
use Phil\CarpoolBundle\Infrastructure\Console\PurgeCommand;
use Phil\CarpoolBundle\Infrastructure\Conversation\ConversationLinks;
use Phil\CarpoolBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CarpoolBundle\Infrastructure\Doctrine\DoctrineCarpoolRepository;
use Phil\CarpoolBundle\Infrastructure\Http\BoardController;
use Phil\CarpoolBundle\Infrastructure\Http\CarpoolPage;
use Phil\CarpoolBundle\Infrastructure\Http\RideController;
use Phil\CarpoolBundle\Infrastructure\Http\TeamController;
use Phil\CarpoolBundle\Infrastructure\Messenger\PurgeEndedEventsHandler;
use Phil\CarpoolBundle\Infrastructure\Notifications\CarpoolNotifier;
use Phil\CarpoolBundle\Infrastructure\Notifications\CarpoolSubjects;
use Phil\CarpoolBundle\Infrastructure\Privacy\CarpoolPrivacy;
use Phil\CarpoolBundle\Infrastructure\Scheduler\CarpoolSchedule;
use Phil\CarpoolBundle\Infrastructure\Security\SignedInMember;
use Phil\CarpoolBundle\Infrastructure\Security\VotedEventAccess;
use Phil\CarpoolBundle\Infrastructure\UserBlocks\BlockedMembers;
use Phil\ConversationBundle\Infrastructure\Http\ConversationController;
use Phil\NotificationsBundle\Application\Notifications;
use Phil\NotificationsBundle\Application\NotificationTypes;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\UserBlocks\Contract\UserBlocksStoreInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Twig\Environment;

/**
 * The bundle's services. What depends on an optional package or component is registered when it is installed, and
 * `OptionalServicesPass` takes it out when the application did not enable it.
 *
 * @internal
 *
 * @phpstan-type Config array{enabled: bool, entity_manager: string, layout: string, max_seats: int, cost_sharing: array{currency: string, rate_per_km: string}, geocoder: ?string, identity: ?string, access: ?string, directory: ?string, meetings: ?string, messages: ?string, notifications: array<string, ?string>, purge: array{after_days: int, schedule: array{enabled: bool, time: string}}}
 */
final class CarpoolServices
{
    /**
     * @param Config $config
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        $container->register(DoctrineCarpoolRepository::class, DoctrineCarpoolRepository::class)
            ->setArguments([new Reference('doctrine.orm.'.$config['entity_manager'].'_entity_manager')]);
        $container->setAlias(CarpoolRepository::class, DoctrineCarpoolRepository::class)->setPublic(true);
        $container->register(BinaryKeysListener::class, BinaryKeysListener::class)->addTag('doctrine.event_listener', ['event' => 'loadClassMetadata']);

        self::ports($container, $config);
        self::application($container, $config);
        self::purge($container, $config);
        self::integrations($container, $config);
        self::pages($container, $config);
    }

    /**
     * @param Config $config
     */
    private static function ports(ContainerBuilder $container, array $config): void
    {
        if (null === $config['identity']) {
            $container->register(SignedInMember::class, SignedInMember::class)->setArguments([self::optional('security.token_storage')]);
        }

        if (null === $config['access']) {
            $container->register(VotedEventAccess::class, VotedEventAccess::class)->setArguments([self::optional('security.authorization_checker')]);
        }

        $meetings = $config['meetings'];
        $messages = $config['messages'];

        if (null === $meetings && interface_exists(UserBlocksStoreInterface::class)) {
            $meetings = BlockedMembers::class;
            $container->register(BlockedMembers::class, BlockedMembers::class)->setArguments(self::references(UserBlocksStoreInterface::class, 'clock'));
        }

        if (null === $messages && class_exists(ConversationController::class)) {
            $messages = ConversationLinks::class;
            $container->register(ConversationLinks::class, ConversationLinks::class)->setArguments(self::references('router'));
        }

        $chosen = [
            MemberIdentity::class => $config['identity'] ?? SignedInMember::class,
            EventAccess::class => $config['access'] ?? VotedEventAccess::class,
            MemberDirectory::class => $config['directory'],
            MemberMeetings::class => $meetings,
            MessageLinks::class => $messages,
        ];

        foreach (array_filter($chosen, is_string(...)) as $port => $service) {
            $container->setAlias($port, $service);
        }
    }

    /**
     * @param Config $config
     */
    private static function application(ContainerBuilder $container, array $config): void
    {
        $dispatcher = self::optional('event_dispatcher');
        $container->register(CostSharing::class, CostSharing::class)->setArguments([$config['cost_sharing']['currency'], $config['cost_sharing']['rate_per_km']]);
        $container->register(AreaLocator::class, AreaLocator::class)->setArguments([null === $config['geocoder'] ? null : new Reference($config['geocoder'])]);
        $container->register(CarpoolEvents::class, CarpoolEvents::class)->setArguments([...self::references(CarpoolRepository::class, 'clock'), $config['purge']['after_days']]);
        $container->register(Rides::class, Rides::class)->setArguments([...self::references(CarpoolRepository::class, CostSharing::class, 'clock'), $dispatcher, $config['max_seats']]);
        $container->register(Seats::class, Seats::class)->setArguments([...self::references(CarpoolRepository::class, 'clock'), $dispatcher, self::optional(MemberMeetings::class)]);
        $container->register(WaitingList::class, WaitingList::class)->setArguments([...self::references(CarpoolRepository::class, 'clock'), $dispatcher, self::optional(MemberMeetings::class)]);
        $container->register(CarpoolBoard::class, CarpoolBoard::class)
            ->setArguments([...self::references(CarpoolRepository::class, 'clock'), self::optional(MemberDirectory::class), self::optional(MemberMeetings::class), self::optional(MessageLinks::class)]);

        foreach ([CostSharing::class, AreaLocator::class, CarpoolEvents::class, Rides::class, Seats::class, WaitingList::class, CarpoolBoard::class] as $service) {
            $container->getDefinition($service)->setPublic(true);
        }
    }

    /**
     * @param Config $config
     */
    private static function purge(ContainerBuilder $container, array $config): void
    {
        $container->register(PurgeEndedEventsHandler::class, PurgeEndedEventsHandler::class)
            ->setArguments(self::references(CarpoolEvents::class))
            ->addTag('messenger.message_handler', ['handles' => PurgeEndedEvents::class]);

        if ($config['purge']['schedule']['enabled']) {
            $container->register(CarpoolSchedule::class, CarpoolSchedule::class)
                ->setArguments([$config['purge']['schedule']['time']])
                ->addTag('scheduler.schedule_provider', ['name' => CarpoolSchedule::NAME]);
        }

        if (class_exists(Command::class)) {
            $container->register(PurgeCommand::class, PurgeCommand::class)
                ->setArguments(self::references(CarpoolEvents::class))
                ->addTag('console.command', ['command' => PurgeCommand::NAME, 'description' => PurgeCommand::DESCRIPTION]);
        }
    }

    /**
     * @param Config $config
     */
    private static function integrations(ContainerBuilder $container, array $config): void
    {
        if (interface_exists(PersonalDataExporter::class)) {
            $container->register(CarpoolPrivacy::class, CarpoolPrivacy::class)
                ->setArguments(self::references(CarpoolRepository::class, Rides::class, Seats::class, WaitingList::class))
                ->setAutoconfigured(true);
        }

        if (class_exists(Notifications::class)) {
            $notifier = $container->register(CarpoolNotifier::class, CarpoolNotifier::class)
                ->setArguments([...self::references(Notifications::class, NotificationTypes::class), $config['notifications']]);

            foreach (CarpoolNotifier::EVENTS as $event) {
                $notifier->addTag('kernel.event_listener', ['event' => $event]);
            }

            $container->register(CarpoolSubjects::class, CarpoolSubjects::class)
                ->setArguments([...self::references(CarpoolRepository::class, 'translator'), self::optional('router')])
                ->setAutoconfigured(true);
        }
    }

    /**
     * @param Config $config
     */
    private static function pages(ContainerBuilder $container, array $config): void
    {
        if (!class_exists(Environment::class) || !class_exists(AccessDeniedException::class)) {
            return;
        }

        $container->register(CarpoolPage::class, CarpoolPage::class)
            ->setArguments([...self::references(CarpoolRepository::class, MemberIdentity::class, EventAccess::class, 'twig', 'router', 'security.csrf.token_manager'), $config['layout']]);

        $controllers = [
            BoardController::class => [...self::references(CarpoolPage::class, CarpoolBoard::class, WaitingList::class, AreaLocator::class), $config['max_seats']],
            RideController::class => self::references(CarpoolPage::class, CarpoolBoard::class, Rides::class, Seats::class, CarpoolRepository::class, AreaLocator::class, CostSharing::class),
            TeamController::class => self::references(CarpoolPage::class, CarpoolBoard::class, WaitingList::class, Rides::class),
        ];

        foreach ($controllers as $controller => $arguments) {
            $container->register($controller, $controller)->setArguments($arguments)->addTag('controller.service_arguments')->setPublic(true);
        }
    }

    /**
     * @return array<Reference>
     */
    private static function references(string ...$ids): array
    {
        return array_map(static fn (string $id): Reference => new Reference($id), $ids);
    }

    private static function optional(string $id): Reference
    {
        return new Reference($id, ContainerInterface::NULL_ON_INVALID_REFERENCE);
    }
}
