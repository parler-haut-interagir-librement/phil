<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Infrastructure\DependencyInjection;

use DateMalformedStringException;
use DateTimeImmutable;
use InvalidArgumentException;
use Phil\AnalyticsBundle\Application\Measure\ServerEventCounter;
use Phil\AnalyticsBundle\Domain\ValueObject\SiteId;
use Phil\BookingBundle\Application\Appointments;
use Phil\BookingBundle\Application\AppointmentTypes;
use Phil\BookingBundle\Application\GuestBookings;
use Phil\BookingBundle\Application\GuestLinks;
use Phil\BookingBundle\Application\Invitations;
use Phil\BookingBundle\Application\PageTypes;
use Phil\BookingBundle\Application\SessionPackages;
use Phil\BookingBundle\Application\SlotWeeks;
use Phil\BookingBundle\Domain\Event\AppointmentCancelled;
use Phil\BookingBundle\Domain\Repository\BookingLinkRepository;
use Phil\BookingBundle\Domain\Repository\GuestAppointmentRepository;
use Phil\BookingBundle\Domain\Repository\SessionPackageRepository;
use Phil\BookingBundle\Domain\Repository\TimeProposalRepository;
use Phil\BookingBundle\Infrastructure\Analytics\CountCancellations;
use Phil\BookingBundle\Infrastructure\Console\PurgeCommand;
use Phil\BookingBundle\Infrastructure\Doctrine\DoctrineBookingLinkRepository;
use Phil\BookingBundle\Infrastructure\Doctrine\DoctrineGuestAppointmentRepository;
use Phil\BookingBundle\Infrastructure\Doctrine\DoctrineSessionPackageRepository;
use Phil\BookingBundle\Infrastructure\Doctrine\DoctrineTimeProposalRepository;
use Phil\BookingBundle\Infrastructure\EventListener\ForgetHeldAppointments;
use Phil\BookingBundle\Infrastructure\EventListener\ReleaseExpiredHold;
use Phil\BookingBundle\Infrastructure\Form\GuestBookingType;
use Phil\BookingBundle\Infrastructure\Forms\FormQuestions;
use Phil\BookingBundle\Infrastructure\Http\AppointmentController;
use Phil\BookingBundle\Infrastructure\Http\BookingController;
use Phil\BookingBundle\Infrastructure\Http\GuestForms;
use Phil\BookingBundle\Infrastructure\Http\Pages;
use Phil\BookingBundle\Infrastructure\Http\ProposalController;
use Phil\BookingBundle\Infrastructure\Http\Refusals;
use Phil\BookingBundle\Infrastructure\Privacy\BookingPrivacy;
use Phil\BookingBundle\Infrastructure\RateLimiter\GuestRateLimiter;
use Phil\BookingBundle\Infrastructure\StoredValue\StoredValueSessionLedger;
use Phil\CommerceStoredValueBundle\Domain\Repository\InstrumentRepository;
use Phil\FormsBundle\Application\Submissions;
use Phil\FormsBundle\Domain\Repository\FormRepository;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\RateLimit\RateLimitGuard;
use Phil\RateLimit\StrictCacheStorage;
use Phil\ReservationBundle\Application\Reservations;
use Phil\ReservationBundle\Domain\Contract\ReservationRepository;
use Phil\ReservationBundle\Domain\Contract\ResourceRepository;
use Phil\ReservationBundle\Domain\Event\HolderErasing;
use Phil\ReservationBundle\Domain\Event\ReservationExpired;
use Phil\ReservationBundle\Infrastructure\Translation\ViolationMessages;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\RateLimiter\RateLimiterFactory;

/**
 * The services of the packages of sessions and of the page. The questions need `phil/forms-bundle`, the packages
 * `phil/commerce-stored-value-bundle`, the count of cancellations `phil/analytics-bundle`: a configuration that asks for
 * one that is not registered stops the container.
 *
 * @phpstan-type PageTypeConfig array{label: ?string, description: ?string, deposit: ?string, currency: string, form: ?string, private: bool, cancellable: bool, continue_url: ?string}
 * @phpstan-type PageConfig array{enabled: bool, secret: string, layout: string, embed_origins: list<string>, retention_days: int, deposits: ?string, holder: ?string, rate_limit: array{enabled: bool, limit: int, interval: string, cache_pool: string, single_server: bool}, types: array<array-key, PageTypeConfig>}
 */
final class BookingPageServices
{
    /** The tags of `phil/privacy-bundle`, which autoconfiguration does not add to the services of a bundle. */
    private const array PRIVACY_TAGS = ['phil_privacy.exporter', 'phil_privacy.eraser'];

    /**
     * @param PageConfig $page
     */
    public static function register(ContainerBuilder $container, array $page, bool $packages, ?string $analyticsSite): void
    {
        if (!$page['enabled'] && !$packages && null === $analyticsSite) {
            return;
        }

        $container->register(DoctrineGuestAppointmentRepository::class, DoctrineGuestAppointmentRepository::class)->setArguments([new Reference('doctrine.orm.entity_manager')]);
        $container->setAlias(GuestAppointmentRepository::class, DoctrineGuestAppointmentRepository::class)->setPublic(true);

        if ($packages) {
            self::packages($container);
        }

        if ($page['enabled']) {
            self::page($container, $page, $packages);
        }

        if (null !== $analyticsSite) {
            self::analytics($container, $analyticsSite);
        }

        if (interface_exists(PersonalDataEraser::class)) {
            $privacy = $container->register(BookingPrivacy::class, BookingPrivacy::class)
                ->setArguments([new Reference(GuestAppointmentRepository::class), $packages ? new Reference(SessionPackages::class) : null]);

            foreach (self::PRIVACY_TAGS as $tag) {
                $privacy->addTag($tag);
            }

            $container->register(ForgetHeldAppointments::class, ForgetHeldAppointments::class)
                ->setArguments([new Reference(GuestAppointmentRepository::class)])
                ->addTag('kernel.event_listener', ['event' => HolderErasing::class]);
        }
    }

    private static function packages(ContainerBuilder $container): void
    {
        self::requireBundle($container, 'PhilCommerceStoredValueBundle', 'phil_booking.packages', 'phil/commerce-stored-value-bundle');
        $container->register(DoctrineSessionPackageRepository::class, DoctrineSessionPackageRepository::class)->setArguments([new Reference('doctrine.orm.entity_manager')]);
        $container->setAlias(SessionPackageRepository::class, DoctrineSessionPackageRepository::class)->setPublic(true);
        $container->register(StoredValueSessionLedger::class, StoredValueSessionLedger::class)
            ->setArguments([new Reference('doctrine.orm.entity_manager'), new Reference(InstrumentRepository::class), new Reference('clock')]);
        $container->register(SessionPackages::class, SessionPackages::class)
            ->setArguments([new Reference(SessionPackageRepository::class), new Reference(StoredValueSessionLedger::class), new Reference('clock')])
            ->setPublic(true);
    }

    /**
     * @param PageConfig $page
     */
    private static function page(ContainerBuilder $container, array $page, bool $packages): void
    {
        $questions = array_any($page['types'], static fn (array $type): bool => null !== $type['form']);

        if (null === $page['deposits'] && array_any($page['types'], static fn (array $type): bool => null !== $type['deposit'])) {
            throw new InvalidConfigurationException('A type of "phil_booking.page.types" takes a deposit: name the service that takes it in "phil_booking.page.deposits".');
        }

        foreach ([BookingLinkRepository::class => DoctrineBookingLinkRepository::class, TimeProposalRepository::class => DoctrineTimeProposalRepository::class] as $port => $adapter) {
            $container->register($adapter, $adapter)->setArguments([new Reference('doctrine.orm.entity_manager')]);
            $container->setAlias($port, $adapter)->setPublic(true);
        }

        if ($questions) {
            self::requireBundle($container, 'PhilFormsBundle', 'The "form" of a type of phil_booking.page.types', 'phil/forms-bundle');
            $container->register(FormQuestions::class, FormQuestions::class)->setArguments([new Reference(FormRepository::class), new Reference(Submissions::class)]);
        }

        $clock = new Reference('clock');
        $packagesOrNull = $packages ? new Reference(SessionPackages::class) : null;
        $questionsOrNull = $questions ? new Reference(FormQuestions::class) : null;
        $container->register(PageTypes::class, PageTypes::class)
            ->setFactory([PageTypes::class, 'fromConfiguration'])
            ->setArguments([new Reference(AppointmentTypes::class), $page['types']])
            ->setPublic(true);
        $container->register(GuestLinks::class, GuestLinks::class)->setArguments([new Reference('router'), $page['secret']])->setPublic(true);
        $container->register(GuestBookings::class, GuestBookings::class)
            ->setArguments([
                new Reference(PageTypes::class),
                new Reference(Appointments::class),
                new Reference(Reservations::class),
                new Reference(ReservationRepository::class),
                new Reference(GuestAppointmentRepository::class),
                new Reference(BookingLinkRepository::class),
                new Reference(TimeProposalRepository::class),
                $clock,
                new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                null === $page['deposits'] ? null : new Reference($page['deposits']),
                $questionsOrNull,
                $packagesOrNull,
                new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ])
            ->setPublic(true);
        $container->register(Invitations::class, Invitations::class)
            ->setArguments([new Reference(PageTypes::class), new Reference(Appointments::class), new Reference(BookingLinkRepository::class), new Reference(TimeProposalRepository::class), $clock])
            ->setPublic(true);
        $container->register(SlotWeeks::class, SlotWeeks::class)
            ->setArguments([new Reference(Appointments::class), new Reference(ResourceRepository::class), $clock])
            ->setPublic(true);
        $container->register(ReleaseExpiredHold::class, ReleaseExpiredHold::class)
            ->setArguments([new Reference(GuestBookings::class)])
            ->addTag('kernel.event_listener', ['event' => ReservationExpired::class]);

        if (class_exists(Command::class)) {
            $container->register(PurgeCommand::class, PurgeCommand::class)
                ->setArguments([new Reference(GuestAppointmentRepository::class), new Reference(BookingLinkRepository::class), new Reference(TimeProposalRepository::class), $clock, $page['retention_days']])
                ->addTag('console.command');
        }

        self::controllers($container, $page, $questionsOrNull, $packagesOrNull);
    }

    /**
     * @param PageConfig $page
     */
    private static function controllers(ContainerBuilder $container, array $page, ?Reference $questions, ?Reference $packages): void
    {
        $clock = new Reference('clock');
        $limiter = self::limiter($container, $page);
        $container->register(GuestBookingType::class, GuestBookingType::class)->addTag('form.type');
        $container->register(Refusals::class, Refusals::class)->setArguments([new Reference(ViolationMessages::class), new Reference('translator')]);
        $container->register(Pages::class, Pages::class)->setArguments([new Reference('twig'), $page['layout'], $page['embed_origins']]);
        $container->register(GuestForms::class, GuestForms::class)
            ->setArguments([new Reference('form.factory'), new Reference('translator'), $questions, $packages, null === $page['holder'] ? null : new Reference($page['holder'])]);

        $controllers = [
            BookingController::class => [
                new Reference(PageTypes::class),
                new Reference(SlotWeeks::class),
                new Reference(GuestBookings::class),
                new Reference(GuestLinks::class),
                new Reference(BookingLinkRepository::class),
                new Reference(GuestForms::class),
                new Reference(Refusals::class),
                new Reference(Pages::class),
                $clock,
                $limiter,
            ],
            AppointmentController::class => [
                new Reference(PageTypes::class),
                new Reference(GuestBookings::class),
                new Reference(GuestLinks::class),
                new Reference(ReservationRepository::class),
                new Reference(SlotWeeks::class),
                new Reference(Refusals::class),
                new Reference(Pages::class),
                new Reference('translator'),
                $clock,
            ],
            ProposalController::class => [
                new Reference(TimeProposalRepository::class),
                new Reference(Invitations::class),
                new Reference(PageTypes::class),
                new Reference(GuestBookings::class),
                new Reference(GuestLinks::class),
                new Reference(SlotWeeks::class),
                new Reference(GuestForms::class),
                new Reference(Refusals::class),
                new Reference(Pages::class),
                $clock,
                $limiter,
            ],
        ];

        foreach ($controllers as $controller => $arguments) {
            $container->register($controller, $controller)->setArguments($arguments)->addTag('controller.service_arguments')->setPublic(true);
        }
    }

    /**
     * @param PageConfig $page
     *
     * @throws InvalidConfigurationException when the interval is not a duration
     */
    private static function limiter(ContainerBuilder $container, array $page): ?Reference
    {
        $limit = $page['rate_limit'];

        if (!$limit['enabled']) {
            return null;
        }

        $start = new DateTimeImmutable('@0');

        try {
            $end = $start->modify('+'.$limit['interval']);
        } catch (DateMalformedStringException) {
            $end = $start;
        }

        if ($end <= $start) {
            throw new InvalidConfigurationException(\sprintf('"phil_booking.page.rate_limit.interval" is a duration, such as "10 minutes", not "%s".', $limit['interval']));
        }

        RateLimitGuard::watch($container, $limit['cache_pool'], 'phil_booking.page.rate_limit.cache_pool', $limit['single_server'], 'phil_booking.page.rate_limit');
        $container->register(GuestRateLimiter::class, GuestRateLimiter::class)->setArguments([
            new Definition(RateLimiterFactory::class, [
                ['id' => 'phil_booking.guest', 'policy' => 'sliding_window', 'limit' => $limit['limit'], 'interval' => $limit['interval']],
                new Definition(StrictCacheStorage::class, [new Reference($limit['cache_pool'])]),
                new Reference('lock.factory', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ]),
            $page['secret'],
        ]);

        return new Reference(GuestRateLimiter::class);
    }

    private static function analytics(ContainerBuilder $container, string $site): void
    {
        self::requireBundle($container, 'PhilAnalyticsBundle', 'phil_booking.analytics_site', 'phil/analytics-bundle');

        try {
            SiteId::fromString($site);
        } catch (InvalidArgumentException $invalidArgumentException) {
            throw new InvalidConfigurationException('"phil_booking.analytics_site" is not a site: '.$invalidArgumentException->getMessage(), previous: $invalidArgumentException);
        }

        $container->register(CountCancellations::class, CountCancellations::class)
            ->setArguments([new Reference(ServerEventCounter::class), $site])
            ->addTag('kernel.event_listener', ['event' => AppointmentCancelled::class]);
    }

    private static function requireBundle(ContainerBuilder $container, string $bundle, string $option, string $package): void
    {
        $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];

        if (!\is_array($bundles) || !isset($bundles[$bundle])) {
            throw new InvalidConfigurationException(\sprintf('%s needs %s: install it and register its bundle.', $option, $package));
        }
    }
}
