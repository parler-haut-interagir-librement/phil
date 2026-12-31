<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Tests\Unit;

use LogicException;
use Phil\Availability\AbsenceReason;
use Phil\Availability\Contract\HolidaySource;
use Phil\Availability\Holidays\CalendarImportHolidays;
use Phil\Availability\Holidays\FeedProblem;
use Phil\Availability\Holidays\FeedRefresher;
use Phil\AvailabilityBundle\Application\AvailabilityPurge;
use Phil\AvailabilityBundle\Application\Contract\ComputedHolidays;
use Phil\AvailabilityBundle\Application\HolidayFeeds;
use Phil\AvailabilityBundle\Application\StoredResourceHours;
use Phil\AvailabilityBundle\Infrastructure\DependencyInjection\HolidaySourcePass;
use Phil\AvailabilityBundle\Infrastructure\Http\AbsenceController;
use Phil\AvailabilityBundle\Infrastructure\Http\HolidaysController;
use Phil\AvailabilityBundle\Infrastructure\Scheduler\AvailabilitySchedule;
use Phil\AvailabilityBundle\Infrastructure\Security\AvailabilityVoter;
use Phil\AvailabilityBundle\Integration\Booking\BookingAwayPeriods;
use Phil\AvailabilityBundle\Integration\Calendar\AbsenceItems;
use Phil\AvailabilityBundle\Integration\Privacy\AvailabilityPrivacy;
use Phil\AvailabilityBundle\PhilAvailabilityBundle;
use Phil\BookingBundle\PhilBookingBundle;
use Phil\ReservationBundle\Application\Contract\ResourceHours;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * The configuration, the recipe and the two catalogues.
 */
#[CoversNothing]
final class PhilAvailabilityBundleTest extends TestCase
{
    private const array PAGES = ['SecurityBundle' => 's', 'TwigBundle' => 't', 'PhilUxKitBundle' => 'u'];

    private const array FEEDS = ['holidays' => ['feeds' => ['quebec' => ['label' => 'Québec', 'address' => 'https://calendar.example/secret.ics']]]];

    private const string ROOT = __DIR__.'/../..';

    public function testTheDefaults(): void
    {
        $container = $this->container([]);

        self::assertSame(StoredResourceHours::class, (string) $container->getAlias(ResourceHours::class));
        self::assertSame(90, $container->getDefinition(AvailabilityPurge::class)->getArgument(3));
        self::assertSame(['ROLE_AVAILABILITY_MANAGER', true], \array_slice($container->getDefinition(AvailabilityVoter::class)->getArguments(), 3));
        self::assertTrue($container->hasDefinition(AbsenceController::class));
        self::assertSame([['name' => 'phil_availability']], $container->getDefinition(AvailabilitySchedule::class)->getTag('scheduler.schedule_provider'));

        foreach ([FeedRefresher::class, AbsenceItems::class, AvailabilityPrivacy::class, BookingAwayPeriods::class] as $absent) {
            self::assertFalse($container->hasDefinition($absent), $absent);
        }

        self::assertFalse($container->hasAlias(ComputedHolidays::class));
    }

    public function testWithoutSecurityThereIsNoPage(): void
    {
        $container = $this->container([], []);

        self::assertFalse($container->hasDefinition(AvailabilityVoter::class));
        self::assertFalse($container->hasDefinition(AbsenceController::class));
        self::assertTrue($container->hasAlias(ResourceHours::class));
    }

    public function testTheOptionalPackages(): void
    {
        $container = $this->container(
            ['calendar' => true, 'holidays' => ['almanac' => ['tags' => ['closed']]] + self::FEEDS['holidays']],
            self::PAGES + ['PhilBookingBundle' => 'b', 'PhilCalendarBundle' => 'c', 'PhilPrivacyBundle' => 'p', 'PhilAlmanacBundle' => 'a'],
        );

        self::assertTrue($container->hasDefinition(FeedRefresher::class));
        self::assertTrue($container->hasDefinition(BookingAwayPeriods::class));
        self::assertTrue($container->hasAlias(ComputedHolidays::class));
        self::assertTrue($container->getDefinition(AbsenceItems::class)->hasTag('phil_calendar.item_source'));
        self::assertTrue($container->getDefinition(AvailabilityPrivacy::class)->hasTag('phil_privacy.eraser'));
        self::assertSame(CalendarImportHolidays::class, (string) $container->getAlias(HolidaySource::class));
        self::assertSame(self::FEEDS['holidays']['feeds'], $container->getDefinition(HolidayFeeds::class)->getArgument(3));
    }

    public function testTheTimeZoneOfTheReadingIsUtcUntilAnotherIsGiven(): void
    {
        $toronto = ['holidays' => ['refresh' => ['timezone' => 'America/Toronto']] + self::FEEDS['holidays']];

        self::assertSame('UTC', $this->container(self::FEEDS, self::PAGES)->getDefinition(HolidaysController::class)->getArgument(2));
        self::assertSame('America/Toronto', $this->container($toronto, self::PAGES)->getDefinition(HolidaysController::class)->getArgument(2));
    }

    public function testAFeedNothingReadsStopsTheBuild(): void
    {
        $container = $this->container(self::FEEDS);
        new HolidaySourcePass()->process($container);
        $container->removeAlias(HolidaySource::class);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('phil/calendar-import');
        new HolidaySourcePass()->process($container);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function missing(): iterable
    {
        yield 'the almanac' => [['holidays' => ['almanac' => true]]];
        yield 'the calendar' => [['calendar' => true]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('missing')]
    public function testAnOptionWithoutItsBundle(array $config): void
    {
        $this->expectException(LogicException::class);
        $this->container($config);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function wrong(): iterable
    {
        yield 'a prefix' => [['table_prefix' => 'Away-']];
        yield 'no retention' => [['retention_days' => 0]];
        yield 'a feed named as the almanac' => [['holidays' => ['feeds' => ['almanac' => ['label' => 'A', 'address' => 'https://calendar.example/a.ics']]]]];
        yield 'a feed named by a number' => [['holidays' => ['feeds' => ['2027' => ['label' => 'A', 'address' => 'https://calendar.example/a.ics']]]]];
        yield 'a feed without an address' => [['holidays' => ['feeds' => ['quebec' => ['label' => 'A']]]]];
        yield 'a time' => [['holidays' => ['refresh' => ['time' => '24:00']]]];
        yield 'a time zone' => [['holidays' => ['refresh' => ['timezone' => 'Toronto']]]];
        yield 'a delay' => [['holidays' => ['refresh' => ['retry_minutes' => 1]]]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('wrong')]
    public function testAWrongConfiguration(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->container($config);
    }

    /**
     * The value of the application comes after ours, and wins, null included.
     */
    public function testBookingIsWiredUnlessTheApplicationSaysOtherwise(): void
    {
        $container = new ContainerBuilder();
        $booking = new PhilBookingBundle()->getContainerExtension();
        $extension = new PhilAvailabilityBundle()->getContainerExtension();
        self::assertNotNull($booking);
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $container->registerExtension($booking);
        $container->loadFromExtension('phil_booking', ['away_periods' => null]);

        $extension->prepend($container);

        self::assertSame([['away_periods' => BookingAwayPeriods::class], ['away_periods' => null]], $container->getExtensionConfig('phil_booking'));
    }

    public function testTheRecipe(): void
    {
        $manifest = json_decode((string) file_get_contents(self::ROOT.'/recipe/0.1/manifest.json'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame(['bundles' => [PhilAvailabilityBundle::class => ['all']], 'copy-from-recipe' => ['config/' => '%CONFIG_DIR%/']], $manifest);

        $config = Yaml::parseFile(self::ROOT.'/recipe/0.1/config/packages/phil_availability.yaml');
        self::assertIsArray($config);
        self::assertTrue($this->container((array) $config['phil_availability'])->hasAlias(ResourceHours::class));
    }

    public function testTheTwoCataloguesSayTheSameThings(): void
    {
        [$english, $french] = array_map(static fn (string $locale): array => (array) require self::ROOT.'/translations/phil_availability+intl-icu.'.$locale.'.php', ['en', 'fr']);
        self::assertSame(array_keys($english), array_keys($french));

        foreach ($english as $key => $message) {
            self::assertIsString($message);
            self::assertIsString($french[$key]);
            self::assertSame($this->variables($message), $this->variables($french[$key]), (string) $key);
            self::assertDoesNotMatchRegularExpression('/\s!/u', $french[$key]);
        }

        foreach (AbsenceReason::cases() as $reason) {
            self::assertArrayHasKey('reason.'.$reason->value, $english);
        }

        foreach (FeedProblem::cases() as $problem) {
            self::assertArrayHasKey('problem.'.$problem->value, $english);
        }
    }

    /**
     * @return list<string>
     */
    private function variables(string $message): array
    {
        preg_match_all('/\{([a-z]+)[,}]/', $message, $found);
        $names = array_values(array_unique($found[1]));
        sort($names);

        return $names;
    }

    /**
     * @param array<array-key, mixed> $config
     * @param array<string, string>   $bundles
     */
    private function container(array $config, array $bundles = self::PAGES): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());
        $container->setParameter('kernel.project_dir', '/app');
        $container->setParameter('kernel.bundles', $bundles);

        $extension = new PhilAvailabilityBundle()->getContainerExtension();
        self::assertNotNull($extension);
        $extension->load([$config], $container);

        return $container;
    }
}
