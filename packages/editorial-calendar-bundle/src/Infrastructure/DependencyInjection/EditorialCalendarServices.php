<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Infrastructure\DependencyInjection;

use Phil\EditorialCalendar\Contract\TransitionReader;
use Phil\EditorialCalendar\Review\Review;
use Phil\EditorialCalendar\Review\ReviewRules;
use Phil\EditorialCalendar\Transition\NoTransitions;
use Phil\EditorialCalendarBundle\Application\CalendarPages;
use Phil\EditorialCalendarBundle\Application\Contract\CalendarAccess;
use Phil\EditorialCalendarBundle\Application\DispatchedEvents;
use Phil\EditorialCalendarBundle\Application\EditorialFeeds;
use Phil\EditorialCalendarBundle\Application\EditorialPlanner;
use Phil\EditorialCalendarBundle\Application\EditorialRights;
use Phil\EditorialCalendarBundle\Application\LocalTime;
use Phil\EditorialCalendarBundle\Application\Publications;
use Phil\EditorialCalendarBundle\Domain\Contract\CalendarRepository;
use Phil\EditorialCalendarBundle\Domain\Contract\FeedTokenRepository;
use Phil\EditorialCalendarBundle\Infrastructure\Console\PublishCommand;
use Phil\EditorialCalendarBundle\Infrastructure\Doctrine\DoctrineCalendarRepository;
use Phil\EditorialCalendarBundle\Infrastructure\Doctrine\DoctrineFeedTokenRepository;
use Phil\EditorialCalendarBundle\Infrastructure\Http\BatchController;
use Phil\EditorialCalendarBundle\Infrastructure\Http\CalendarController;
use Phil\EditorialCalendarBundle\Infrastructure\Http\FeedController;
use Phil\EditorialCalendarBundle\Infrastructure\Http\FeedFileController;
use Phil\EditorialCalendarBundle\Infrastructure\Http\ItemController;
use Phil\EditorialCalendarBundle\Infrastructure\Http\PageKit;
use Phil\EditorialCalendarBundle\Infrastructure\Privacy\EditorialCalendarPrivacy;
use Phil\EditorialCalendarBundle\Infrastructure\ScheduledTransitions\ScheduledTransitions;
use Phil\EditorialCalendarBundle\Infrastructure\ScheduledTransitions\TransitionHandlerPublisher;
use Phil\EditorialCalendarBundle\Infrastructure\Security\NoAccess;
use Phil\EditorialCalendarBundle\Infrastructure\Security\VotersAccess;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\ScheduledTransitionsBundle\PhilScheduledTransitionsBundle;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Authorization\UserAuthorizationCheckerInterface;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Registers the services of the bundle from its configuration.
 *
 * @internal
 *
 * @phpstan-type Config array{enabled: bool, entity_manager: string, layout: string, time_zone: ?string, first_day: int, max_entries: int, per_page: int, review: array{minimum_spacing: int, maximum_gap: ?int}, publisher: ?string, max_attempts: int, transitions: ?string, contents: ?string, authors: ?string, access: ?string, feed: array{domain: ?string, name: string}}
 */
final class EditorialCalendarServices
{
    public const string LAYOUT = '@PhilEditorialCalendar/layout.html.twig';

    /**
     * @param Config $config
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        self::ports($container, $config);
        self::application($container, $config);
        self::infrastructure($container, $config);
    }

    /**
     * @param Config $config
     */
    private static function ports(ContainerBuilder $container, array $config): void
    {
        $manager = self::references('doctrine.orm.'.$config['entity_manager'].'_entity_manager');

        foreach ([CalendarRepository::class => DoctrineCalendarRepository::class, FeedTokenRepository::class => DoctrineFeedTokenRepository::class] as $port => $adapter) {
            $container->register($adapter, $adapter)->setArguments($manager);
            $container->setAlias($port, $adapter)->setPublic(true);
        }

        $container->register(NoTransitions::class, NoTransitions::class);
        $transitions = $config['transitions'];

        if (class_exists(PhilScheduledTransitionsBundle::class)) {
            $container->register(TransitionHandlerPublisher::class, TransitionHandlerPublisher::class)
                ->setArguments([new TaggedIteratorArgument(PhilScheduledTransitionsBundle::HANDLER_TAG)]);

            if (null === $transitions) {
                // The entity manager that bundle keeps its table with.
                $container->register(ScheduledTransitions::class, ScheduledTransitions::class)->setArguments(self::references('doctrine.orm.entity_manager'));
                $transitions = ScheduledTransitions::class;
            }
        }

        $container->setAlias(TransitionReader::class, $transitions ?? NoTransitions::class)->setPublic(true);
        $access = $config['access'];

        if (null === $access) {
            $access = NoAccess::class;
            $definition = new Definition(NoAccess::class);

            if (interface_exists(AuthorizationCheckerInterface::class)) {
                $access = VotersAccess::class;
                $definition = new Definition(VotersAccess::class, [
                    self::optional('security.authorization_checker'),
                    self::optional('security.token_storage'),
                    self::optional(UserAuthorizationCheckerInterface::class),
                    self::optional(UserProviderInterface::class),
                    // Not `security.user_checker`, which ignores the checker a firewall names: this alias is then absent.
                    self::optional(UserCheckerInterface::class),
                ]);
            }

            $container->setDefinition($access, $definition);
        }

        $container->setAlias(CalendarAccess::class, $access)->setPublic(true);
    }

    /**
     * @param Config $config
     */
    private static function application(ContainerBuilder $container, array $config): void
    {
        $review = new Definition(Review::class, [new Definition(ReviewRules::class, [$config['review']['minimum_spacing'], $config['review']['maximum_gap']])]);
        $services = [
            LocalTime::class => [$config['time_zone']],
            DispatchedEvents::class => [self::optional('event_dispatcher'), self::optional('logger')],
            EditorialPlanner::class => self::references(CalendarRepository::class, LocalTime::class, DispatchedEvents::class),
            EditorialRights::class => self::references(CalendarAccess::class),
            Publications::class => [...self::references(CalendarRepository::class, 'clock'), self::given($config['publisher']), $config['max_attempts'], new Reference(DispatchedEvents::class), self::optional('logger')],
            CalendarPages::class => [
                ...self::references(CalendarRepository::class, LocalTime::class, 'clock'),
                $review,
                new Reference(TransitionReader::class),
                self::given($config['authors']),
                self::given($config['contents']),
                $config['first_day'],
                $config['max_entries'],
                $config['per_page'],
            ],
            EditorialFeeds::class => [...self::references(FeedTokenRepository::class, CalendarRepository::class, CalendarAccess::class, 'clock'), $config['feed']['domain']],
        ];

        foreach ($services as $service => $arguments) {
            $container->register($service, $service)->setArguments($arguments)->setPublic(true);
        }
    }

    /**
     * @param Config $config
     */
    private static function infrastructure(ContainerBuilder $container, array $config): void
    {
        if (class_exists(Command::class)) {
            $container->register(PublishCommand::class, PublishCommand::class)
                ->setArguments(self::references(Publications::class))
                ->addTag('console.command', ['command' => PublishCommand::NAME, 'description' => PublishCommand::DESCRIPTION]);
        }

        if (interface_exists(PersonalDataExporter::class)) {
            $container->register(EditorialCalendarPrivacy::class, EditorialCalendarPrivacy::class)
                ->setArguments(self::references(CalendarRepository::class, FeedTokenRepository::class))
                ->setAutoconfigured(true);
        }

        $controllers = [FeedFileController::class => [new Reference(EditorialFeeds::class), $config['feed']['name']]];

        if (interface_exists(CsrfTokenManagerInterface::class)) {
            $container->register(PageKit::class, PageKit::class)
                ->setArguments([...self::references(CalendarAccess::class, 'router', 'twig', 'security.csrf.token_manager'), $config['layout']]);
            $shared = [PageKit::class, CalendarPages::class, CalendarRepository::class, EditorialPlanner::class];
            $controllers += [
                CalendarController::class => self::references(...$shared, ...[EditorialRights::class, CalendarAccess::class, EditorialFeeds::class, LocalTime::class]),
                ItemController::class => self::references(...$shared, ...[Publications::class, EditorialRights::class, CalendarAccess::class, LocalTime::class]),
                BatchController::class => self::references(...$shared, ...[Publications::class, EditorialRights::class, LocalTime::class]),
                FeedController::class => self::references(PageKit::class, EditorialFeeds::class, CalendarAccess::class, LocalTime::class),
            ];
        }

        foreach ($controllers as $controller => $arguments) {
            $container->register($controller, $controller)->setArguments($arguments)->addTag('controller.service_arguments')->setPublic(true);
        }
    }

    /**
     * @return list<Reference>
     */
    private static function references(string ...$ids): array
    {
        return array_map(static fn (string $id): Reference => new Reference($id), array_values($ids));
    }

    private static function optional(string $id): Reference
    {
        return new Reference($id, ContainerInterface::NULL_ON_INVALID_REFERENCE);
    }

    private static function given(?string $id): ?Reference
    {
        return null === $id ? null : new Reference($id);
    }
}
