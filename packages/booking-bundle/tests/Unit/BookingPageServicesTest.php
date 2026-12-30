<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit;

use Phil\AnalyticsBundle\Application\Measure\ServerEventCounter;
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
use Phil\BookingBundle\Infrastructure\DependencyInjection\BookingConfiguration;
use Phil\BookingBundle\Infrastructure\DependencyInjection\BookingPageServices;
use Phil\BookingBundle\Infrastructure\Doctrine\BinaryKeysListener;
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
use Phil\BookingBundle\PhilBookingBundle;
use Phil\CommerceStoredValueBundle\Domain\Repository\InstrumentRepository;
use Phil\FormsBundle\Application\Submissions;
use Phil\FormsBundle\Domain\Repository\FormRepository;
use Phil\RateLimit\RateLimitGuard;
use Phil\RateLimit\StrictCacheStorage;
use Phil\ReservationBundle\Application\Reservations;
use Phil\ReservationBundle\Domain\Contract\ReservationRepository;
use Phil\ReservationBundle\Domain\Contract\ResourceRepository;
use Phil\ReservationBundle\Domain\Event\HolderErasing;
use Phil\ReservationBundle\Domain\Event\ReservationExpired;
use Phil\ReservationBundle\Infrastructure\Translation\ViolationMessages;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\RateLimiter\RateLimiterFactory;

#[CoversClass(BookingPageServices::class)]
#[CoversClass(BookingConfiguration::class)]
#[CoversClass(PhilBookingBundle::class)]
final class BookingPageServicesTest extends TestCase
{
    private const array TYPE = ['label' => null, 'description' => null, 'deposit' => null, 'currency' => 'CAD', 'form' => null, 'private' => false, 'cancellable' => true, 'continue_url' => null];

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function withoutAPage(): iterable
    {
        yield 'left out' => [[]];
        yield 'false' => [['page' => false]];
        yield 'not enabled' => [['page' => ['enabled' => false, 'types' => ['a' => []]]]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('withoutAPage')]
    public function testWithoutAPageNothingOfItIsRegistered(array $config): void
    {
        $container = $this->load($config);

        self::assertSame(['service_container', BinaryKeysListener::class, AppointmentTypes::class, Appointments::class], array_keys($container->getDefinitions()));
        self::assertFalse($container->hasAlias(GuestAppointmentRepository::class));
    }

    public function testThePageWithItsDefaults(): void
    {
        $container = $this->load(['page' => null]);
        $manager = new Reference('doctrine.orm.entity_manager');
        $clock = new Reference('clock');

        foreach ([
            GuestAppointmentRepository::class => DoctrineGuestAppointmentRepository::class,
            BookingLinkRepository::class => DoctrineBookingLinkRepository::class,
            TimeProposalRepository::class => DoctrineTimeProposalRepository::class,
        ] as $port => $adapter) {
            self::assertSame($adapter, (string) $container->getAlias($port));
            self::assertTrue($container->getAlias($port)->isPublic());
            self::assertEquals([$manager], $container->getDefinition($adapter)->getArguments());
        }

        self::assertSame([PageTypes::class, 'fromConfiguration'], $container->getDefinition(PageTypes::class)->getFactory());

        foreach ([
            PageTypes::class => [new Reference(AppointmentTypes::class), []],
            GuestLinks::class => [new Reference('router'), '%kernel.secret%'],
            GuestBookings::class => [
                new Reference(PageTypes::class), new Reference(Appointments::class), new Reference(Reservations::class), new Reference(ReservationRepository::class),
                new Reference(GuestAppointmentRepository::class), new Reference(BookingLinkRepository::class), new Reference(TimeProposalRepository::class), $clock,
                new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE), null, null, null, new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ],
            Invitations::class => [new Reference(PageTypes::class), new Reference(Appointments::class), new Reference(BookingLinkRepository::class), new Reference(TimeProposalRepository::class), $clock],
            SlotWeeks::class => [new Reference(Appointments::class), new Reference(ResourceRepository::class), $clock],
            BookingController::class => [
                new Reference(PageTypes::class), new Reference(SlotWeeks::class), new Reference(GuestBookings::class), new Reference(GuestLinks::class), new Reference(BookingLinkRepository::class),
                new Reference(GuestForms::class), new Reference(Refusals::class), new Reference(Pages::class), $clock, new Reference(GuestRateLimiter::class),
            ],
            AppointmentController::class => [
                new Reference(PageTypes::class), new Reference(GuestBookings::class), new Reference(GuestLinks::class), new Reference(ReservationRepository::class), new Reference(SlotWeeks::class),
                new Reference(Refusals::class), new Reference(Pages::class), new Reference('translator'), $clock,
            ],
            ProposalController::class => [
                new Reference(TimeProposalRepository::class), new Reference(Invitations::class), new Reference(PageTypes::class), new Reference(GuestBookings::class), new Reference(GuestLinks::class),
                new Reference(SlotWeeks::class), new Reference(GuestForms::class), new Reference(Refusals::class), new Reference(Pages::class), $clock, new Reference(GuestRateLimiter::class),
            ],
        ] as $id => $arguments) {
            self::assertEquals($arguments, $container->getDefinition($id)->getArguments(), $id);
            self::assertTrue($container->getDefinition($id)->isPublic(), $id);
        }

        foreach ([
            ReleaseExpiredHold::class => [new Reference(GuestBookings::class)],
            PurgeCommand::class => [new Reference(GuestAppointmentRepository::class), new Reference(BookingLinkRepository::class), new Reference(TimeProposalRepository::class), $clock, 90],
            GuestBookingType::class => [],
            Refusals::class => [new Reference(ViolationMessages::class), new Reference('translator')],
            Pages::class => [new Reference('twig'), '@PhilBooking/layout.html.twig', []],
            GuestForms::class => [new Reference('form.factory'), new Reference('translator'), null, null, null],
            BookingPrivacy::class => [new Reference(GuestAppointmentRepository::class), null],
            ForgetHeldAppointments::class => [new Reference(GuestAppointmentRepository::class)],
        ] as $id => $arguments) {
            self::assertEquals($arguments, $container->getDefinition($id)->getArguments(), $id);
        }

        self::assertSame(['kernel.event_listener' => [['event' => ReservationExpired::class]]], $container->getDefinition(ReleaseExpiredHold::class)->getTags());
        self::assertSame(['console.command' => [[]]], $container->getDefinition(PurgeCommand::class)->getTags());
        self::assertSame(['form.type' => [[]]], $container->getDefinition(GuestBookingType::class)->getTags());
        self::assertSame(['kernel.event_listener' => [['event' => HolderErasing::class]]], $container->getDefinition(ForgetHeldAppointments::class)->getTags());
        self::assertSame(['phil_privacy.exporter' => [[]], 'phil_privacy.eraser' => [[]]], $container->getDefinition(BookingPrivacy::class)->getTags());

        foreach ([BookingController::class, AppointmentController::class, ProposalController::class] as $controller) {
            self::assertSame(['controller.service_arguments' => [[]]], $container->getDefinition($controller)->getTags());
        }

        self::assertFalse($container->hasDefinition(SessionPackages::class));
        self::assertFalse($container->hasDefinition(FormQuestions::class));
        self::assertFalse($container->hasDefinition(CountCancellations::class));
    }

    public function testTheLimitByDefault(): void
    {
        $container = $this->load(['page' => null]);

        self::assertEquals([
            new Definition(RateLimiterFactory::class, [
                ['id' => 'phil_booking.guest', 'policy' => 'sliding_window', 'limit' => 10, 'interval' => '10 minutes'],
                new Definition(StrictCacheStorage::class, [new Reference('cache.app')]),
                new Reference('lock.factory', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ]),
            '%kernel.secret%',
        ], $container->getDefinition(GuestRateLimiter::class)->getArguments());
        self::assertSame(['phil_booking.page.rate_limit.cache_pool' => ['store' => 'cache.app', 'switch' => 'phil_booking.page.rate_limit']], $container->getParameter(RateLimitGuard::STORES_PARAMETER));
    }

    public function testEveryOptionOfThePage(): void
    {
        $container = $this->load([
            'packages' => true,
            'analytics_site' => 'shop',
            'away_periods' => 'app.away',
            'page' => [
                'secret' => '%env(BOOKING_SECRET)%',
                'layout' => 'booking.html.twig',
                'embed_origins' => ['https://example.org', 'https://*.example.org', 'http://localhost:8080'],
                'retention_days' => 3650,
                'deposits' => 'app.deposits',
                'holder' => 'app.holder',
                'rate_limit' => ['limit' => 1, 'interval' => '1 day', 'cache_pool' => 'cache.shared', 'single_server' => true],
                'types' => [
                    'premier-essai' => ['label' => 'First', 'description' => 'D', 'deposit' => '20.00', 'currency' => 'EUR', 'form' => 'intake', 'private' => true, 'cancellable' => false, 'continue_url' => '/next'],
                    '12' => [],
                ],
            ],
        ], ['PhilFormsBundle' => 'x', 'PhilCommerceStoredValueBundle' => 'x', 'PhilAnalyticsBundle' => 'x']);

        self::assertEquals(new Reference('app.away'), $container->getDefinition(Appointments::class)->getArgument(6));
        self::assertSame([
            'premier-essai' => ['label' => 'First', 'description' => 'D', 'deposit' => '20.00', 'currency' => 'EUR', 'form' => 'intake', 'private' => true, 'cancellable' => false, 'continue_url' => '/next'],
            12 => self::TYPE,
        ], $container->getDefinition(PageTypes::class)->getArgument(1));
        self::assertEquals([new Reference('app.deposits'), new Reference(FormQuestions::class), new Reference(SessionPackages::class)], \array_slice($container->getDefinition(GuestBookings::class)->getArguments(), 9, 3));
        self::assertEquals([new Reference(FormQuestions::class), new Reference(SessionPackages::class), new Reference('app.holder')], \array_slice($container->getDefinition(GuestForms::class)->getArguments(), 2));
        self::assertEquals([new Reference(FormRepository::class), new Reference(Submissions::class)], $container->getDefinition(FormQuestions::class)->getArguments());
        self::assertEquals([new Reference('twig'), 'booking.html.twig', ['https://example.org', 'https://*.example.org', 'http://localhost:8080']], $container->getDefinition(Pages::class)->getArguments());
        self::assertSame('%env(BOOKING_SECRET)%', $container->getDefinition(GuestLinks::class)->getArgument(1));
        self::assertSame('%env(BOOKING_SECRET)%', $container->getDefinition(GuestRateLimiter::class)->getArgument(1));
        self::assertSame(3650, $container->getDefinition(PurgeCommand::class)->getArgument(4));
        $factory = $container->getDefinition(GuestRateLimiter::class)->getArgument(0);
        self::assertInstanceOf(Definition::class, $factory);
        self::assertSame(['id' => 'phil_booking.guest', 'policy' => 'sliding_window', 'limit' => 1, 'interval' => '1 day'], $factory->getArgument(0));
        self::assertEquals(new Definition(StrictCacheStorage::class, [new Reference('cache.shared')]), $factory->getArgument(1));
        // One server: its own pool is enough.
        self::assertFalse($container->hasParameter(RateLimitGuard::STORES_PARAMETER));
        self::assertEquals([new Reference(ServerEventCounter::class), 'shop'], $container->getDefinition(CountCancellations::class)->getArguments());
        self::assertSame(['kernel.event_listener' => [['event' => AppointmentCancelled::class]]], $container->getDefinition(CountCancellations::class)->getTags());
        self::assertEquals([new Reference(GuestAppointmentRepository::class), new Reference(SessionPackages::class)], $container->getDefinition(BookingPrivacy::class)->getArguments());
    }

    public function testThePackagesWithoutThePage(): void
    {
        $container = $this->load(['packages' => true], ['PhilCommerceStoredValueBundle' => 'x']);
        $manager = new Reference('doctrine.orm.entity_manager');

        self::assertSame(DoctrineSessionPackageRepository::class, (string) $container->getAlias(SessionPackageRepository::class));
        self::assertTrue($container->getAlias(SessionPackageRepository::class)->isPublic());
        self::assertEquals([$manager], $container->getDefinition(DoctrineSessionPackageRepository::class)->getArguments());
        self::assertEquals([$manager, new Reference(InstrumentRepository::class), new Reference('clock')], $container->getDefinition(StoredValueSessionLedger::class)->getArguments());
        self::assertEquals([new Reference(SessionPackageRepository::class), new Reference(StoredValueSessionLedger::class), new Reference('clock')], $container->getDefinition(SessionPackages::class)->getArguments());
        self::assertTrue($container->getDefinition(SessionPackages::class)->isPublic());
        self::assertEquals([new Reference(GuestAppointmentRepository::class), new Reference(SessionPackages::class)], $container->getDefinition(BookingPrivacy::class)->getArguments());
        self::assertFalse($container->hasDefinition(GuestBookings::class));
    }

    public function testTheLimitTurnedOff(): void
    {
        $container = $this->load(['page' => ['rate_limit' => false]]);

        self::assertFalse($container->hasDefinition(GuestRateLimiter::class));
        self::assertNull($container->getDefinition(BookingController::class)->getArgument(9));
        self::assertNull($container->getDefinition(ProposalController::class)->getArgument(10));
        self::assertFalse($container->hasParameter(RateLimitGuard::STORES_PARAMETER));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refused(): iterable
    {
        yield 'packages without their bundle' => [['packages' => true], 'phil_booking.packages needs phil/commerce-stored-value-bundle: install it and register its bundle.'];
        yield 'an analytics site without its bundle' => [['analytics_site' => 'shop'], 'phil_booking.analytics_site needs phil/analytics-bundle: install it and register its bundle.'];
        yield 'questions without their bundle' => [['page' => ['types' => ['b' => [], 'a' => ['form' => 'intake']]]], 'The "form" of a type of phil_booking.page.types needs phil/forms-bundle: install it and register its bundle.'];
        yield 'a deposit nobody takes' => [['page' => ['types' => ['b' => [], 'a' => ['deposit' => '20.00']]]], 'A type of "phil_booking.page.types" takes a deposit: name the service that takes it in "phil_booking.page.deposits".'];
        yield 'an amount that is a number' => [['page' => ['deposits' => 'x', 'types' => ['a' => ['deposit' => 20.0]]]], 'Invalid type for path "phil_booking.page.types.a.deposit". Expected "string" or "null", but got "float".'];
        yield 'a fee that is a number' => [['appointment_types' => ['a' => ['resource' => 'r', 'durations' => [30], 'cancellation' => ['late_fee' => 25]]]], 'Invalid type for path "phil_booking.appointment_types.a.cancellation.late_fee". Expected "string" or "null", but got "int".'];

        foreach (['a path' => 'https://example.org/a', 'no scheme' => 'example.org', 'a script' => 'javascript:alert(1)', 'a wildcard alone' => '*', 'two of them' => 'https://a.example https://b.example', 'a directive' => 'https://a.example;script-src', 'a line after it' => "https://a.example\n"] as $name => $origin) {
            yield 'an origin: '.$name => [['page' => ['embed_origins' => [$origin]]], 'A site that frames the page is an origin, such as "https://example.org", not '.json_encode($origin).'.'];
        }

        foreach (['soon', '0 seconds', '-1 hour', 'tomorrow'] as $interval) {
            yield 'an interval of '.$interval => [['page' => ['rate_limit' => ['interval' => $interval]]], '"phil_booking.page.rate_limit.interval" is a duration, such as "10 minutes", not "'.$interval.'".'];
        }

        yield 'a limit of zero' => [['page' => ['rate_limit' => ['limit' => 0]]], 'phil_booking.page.rate_limit.limit'];
        yield 'a retention of zero' => [['page' => ['retention_days' => 0]], 'phil_booking.page.retention_days'];
        yield 'a retention too long' => [['page' => ['retention_days' => 3651]], 'phil_booking.page.retention_days'];

        foreach (['secret', 'layout'] as $option) {
            yield 'no '.$option => [['page' => [$option => '']], 'The path "phil_booking.page.'.$option.'" cannot contain an empty value'];
        }

        yield 'no pool' => [['page' => ['rate_limit' => ['cache_pool' => '']]], 'The path "phil_booking.page.rate_limit.cache_pool" cannot contain an empty value'];
        yield 'no interval' => [['page' => ['rate_limit' => ['interval' => '']]], 'The path "phil_booking.page.rate_limit.interval" cannot contain an empty value'];
        yield 'no resource' => [['appointment_types' => ['a' => ['resource' => '', 'durations' => [30]]]], 'The path "phil_booking.appointment_types.a.resource" cannot contain an empty value'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('refused')]
    public function testTheConfigurationRefuses(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->load($config);
    }

    public function testAnAnalyticsSiteIsOne(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('"phil_booking.analytics_site" is not a site: A site reference cannot be empty.');

        $this->load(['analytics_site' => ''], ['PhilAnalyticsBundle' => 'x']);
    }

    public function testTheBoundsAreTaken(): void
    {
        $container = $this->load(['page' => ['retention_days' => 1, 'rate_limit' => ['interval' => '1 second']]]);

        self::assertSame(1, $container->getDefinition(PurgeCommand::class)->getArgument(4));
        self::assertTrue($container->hasDefinition(GuestRateLimiter::class));
    }

    public function testTheTablesAreMappedAndTheTokenIsStateless(): void
    {
        $mapping = ['orm' => ['mappings' => ['PhilBookingBundle' => ['type' => 'attribute', 'is_bundle' => false, 'dir' => \dirname(__DIR__, 2).'/src/Domain/Model', 'prefix' => 'Phil\BookingBundle\Domain\Model']]]];
        $token = ['csrf_protection' => ['stateless_token_ids' => ['phil_booking_guest']]];

        self::assertSame([[$mapping], [$token]], $this->prepended([['page' => null]], ['doctrine', 'framework']));
        self::assertSame([[$mapping], [$token]], $this->prepended([['page' => false], ['page' => ['layout' => 'x']]], ['doctrine', 'framework']));
        self::assertSame([[$mapping], []], $this->prepended([['page' => false], ['packages' => true]], ['doctrine', 'framework']));
        self::assertSame([[], []], $this->prepended([['page' => null]], []));
    }

    public function testThePoolOfTheLimitIsWatched(): void
    {
        $container = new ContainerBuilder();
        new PhilBookingBundle()->build($container);

        self::assertTrue(array_any($container->getCompilerPassConfig()->getPasses(), static fn (object $pass): bool => $pass instanceof RateLimitGuard));
    }

    public function testATypeWithoutQuestionsNeedsNoFormsBundle(): void
    {
        $container = $this->load(['page' => ['types' => ['a' => []]]], []);

        self::assertFalse($container->hasDefinition(FormQuestions::class));
    }

    /**
     * @param list<array<string, mixed>> $configs
     * @param list<string>               $extensions
     *
     * @return array{list<mixed>, list<mixed>}
     */
    private function prepended(array $configs, array $extensions): array
    {
        $container = new ContainerBuilder();

        foreach ($extensions as $alias) {
            $other = self::createStub(ExtensionInterface::class);
            $other->method('getAlias')->willReturn($alias);
            $container->registerExtension($other);
        }

        $extension = $this->extension();
        $container->registerExtension($extension);

        foreach ($configs as $config) {
            $container->loadFromExtension('phil_booking', $config);
        }

        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        return [$container->getExtensionConfig('doctrine'), $container->getExtensionConfig('framework')];
    }

    /**
     * @param array<string, mixed>  $config
     * @param array<string, string> $bundles
     */
    private function load(array $config, ?array $bundles = null): ContainerBuilder
    {
        $container = new ContainerBuilder();

        if (null !== $bundles) {
            $container->setParameter('kernel.bundles', $bundles);
        }

        $this->extension()->load([$config], $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilBookingBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
