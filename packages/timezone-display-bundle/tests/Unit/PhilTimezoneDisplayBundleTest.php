<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Tests\Unit;

use DateTimeZone;
use Phil\TimezoneDisplay\DisplayTimeZone;
use Phil\TimezoneDisplay\FormatStyle;
use Phil\TimezoneDisplay\LocalTimeFormatter;
use Phil\TimezoneDisplayBundle\Application\Contract\AccountTimeZoneStoreInterface;
use Phil\TimezoneDisplayBundle\Application\Contract\CurrentAccountInterface;
use Phil\TimezoneDisplayBundle\Application\VisitorTimeZone;
use Phil\TimezoneDisplayBundle\Infrastructure\DependencyInjection\RequirementsPass;
use Phil\TimezoneDisplayBundle\Infrastructure\DependencyInjection\TimezoneDisplayServices;
use Phil\TimezoneDisplayBundle\Infrastructure\Doctrine\DbalAccountTimeZoneStore;
use Phil\TimezoneDisplayBundle\Infrastructure\Doctrine\TimezoneDisplaySchemaListener;
use Phil\TimezoneDisplayBundle\Infrastructure\Http\OfferController;
use Phil\TimezoneDisplayBundle\Infrastructure\Http\OfferGuard;
use Phil\TimezoneDisplayBundle\Infrastructure\Memory\InMemoryAccountTimeZoneStore;
use Phil\TimezoneDisplayBundle\Infrastructure\Privacy\TimezoneDisplayPrivacy;
use Phil\TimezoneDisplayBundle\Infrastructure\Security\TokenCurrentAccount;
use Phil\TimezoneDisplayBundle\Infrastructure\Twig\LocalTimeExtension;
use Phil\TimezoneDisplayBundle\Infrastructure\Twig\TimeZoneOfferExtension;
use Phil\TimezoneDisplayBundle\PhilTimezoneDisplayBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\LogicException;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilTimezoneDisplayBundle::class)]
#[CoversClass(TimezoneDisplayServices::class)]
#[CoversClass(RequirementsPass::class)]
final class PhilTimezoneDisplayBundleTest extends TestCase
{
    private const array TWIG = ['TwigBundle' => TwigBundle::class];

    public function testTheAlias(): void
    {
        self::assertSame('phil_timezone_display', $this->extension()->getAlias());
    }

    public function testTheBuildAddsTheRequirements(): void
    {
        $container = new ContainerBuilder();
        new PhilTimezoneDisplayBundle()->build($container);

        self::assertCount(1, array_filter($container->getCompilerPassConfig()->getPasses(), static fn (object $pass): bool => $pass instanceof RequirementsPass));
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);
        $connection = new Reference('doctrine.dbal.default_connection');

        self::assertSame(DbalAccountTimeZoneStore::class, (string) $container->getAlias(AccountTimeZoneStoreInterface::class));
        self::assertTrue($container->getAlias(AccountTimeZoneStoreInterface::class)->isPublic());
        self::assertEquals([$connection], $container->getDefinition(DbalAccountTimeZoneStore::class)->getArguments());
        self::assertEquals([$connection], $container->getDefinition(TimezoneDisplaySchemaListener::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $container->getDefinition(TimezoneDisplaySchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertEquals([new Reference('security.token_storage', ContainerInterface::NULL_ON_INVALID_REFERENCE)], $container->getDefinition(TokenCurrentAccount::class)->getArguments());
        self::assertSame(TokenCurrentAccount::class, (string) $container->getAlias(CurrentAccountInterface::class));
        self::assertEquals([new Definition(DateTimeZone::class, ['UTC'])], $container->getDefinition(DisplayTimeZone::class)->getArguments());
        self::assertSame([FormatStyle::Medium, FormatStyle::Short], $container->getDefinition(LocalTimeFormatter::class)->getArguments());
        self::assertTrue($container->getDefinition(LocalTimeFormatter::class)->isPublic());
        self::assertEquals([new Reference(DisplayTimeZone::class), new Reference(AccountTimeZoneStoreInterface::class), new Reference(CurrentAccountInterface::class)], $container->getDefinition(VisitorTimeZone::class)->getArguments());
        self::assertSame([['method' => 'reset']], $container->getDefinition(VisitorTimeZone::class)->getTag('kernel.reset'));
        self::assertTrue($container->getDefinition(VisitorTimeZone::class)->isPublic());
        self::assertEquals([new Reference(AccountTimeZoneStoreInterface::class)], $container->getDefinition(TimezoneDisplayPrivacy::class)->getArguments());
        self::assertSame([[]], $container->getDefinition(TimezoneDisplayPrivacy::class)->getTag('phil_privacy.exporter'));
        self::assertSame([[]], $container->getDefinition(TimezoneDisplayPrivacy::class)->getTag('phil_privacy.eraser'));
        self::assertEquals([new Reference('security.csrf.token_manager')], $container->getDefinition(OfferGuard::class)->getArguments());
        self::assertEquals([new Reference(VisitorTimeZone::class), new Reference(OfferGuard::class)], $container->getDefinition(OfferController::class)->getArguments());
        self::assertSame([[]], $container->getDefinition(OfferController::class)->getTag('controller.service_arguments'));
        self::assertTrue($container->getDefinition(OfferController::class)->isPublic());
        self::assertFalse($container->hasDefinition(LocalTimeExtension::class), 'The functions need Twig.');
        self::assertFalse($container->hasDefinition(TimeZoneOfferExtension::class));
    }

    public function testTheTwigFunctionsWhenTwigIsThere(): void
    {
        foreach ([$this->load([], self::TWIG), $this->withTwigExtension()] as $container) {
            $zones = new Reference(VisitorTimeZone::class);
            $requests = new Reference('request_stack');

            self::assertEquals([$zones, new Reference(LocalTimeFormatter::class), $requests, '%kernel.default_locale%'], $container->getDefinition(LocalTimeExtension::class)->getArguments());
            self::assertSame([[]], $container->getDefinition(LocalTimeExtension::class)->getTag('twig.attribute_extension'));
            self::assertSame([[]], $container->getDefinition(LocalTimeExtension::class)->getTag('twig.runtime'));
            self::assertEquals([$zones, new Reference(OfferGuard::class), new Reference('router'), $requests], $container->getDefinition(TimeZoneOfferExtension::class)->getArguments());
            self::assertSame([[]], $container->getDefinition(TimeZoneOfferExtension::class)->getTag('twig.attribute_extension'));
            self::assertSame([[]], $container->getDefinition(TimeZoneOfferExtension::class)->getTag('twig.runtime'));
        }
    }

    public function testWithoutTheOfferNeitherItsFormNorItsAnswer(): void
    {
        $container = $this->load([['offer' => false]], self::TWIG);

        self::assertTrue($container->hasDefinition(LocalTimeExtension::class));
        self::assertFalse($container->hasDefinition(TimeZoneOfferExtension::class));
        self::assertFalse($container->hasDefinition(OfferController::class));
        self::assertFalse($container->hasDefinition(OfferGuard::class));
    }

    public function testWithoutPrivacy(): void
    {
        self::assertFalse($this->load([['privacy' => false]])->hasDefinition(TimezoneDisplayPrivacy::class));
    }

    public function testTheMemoryStore(): void
    {
        $container = $this->load([['store' => 'memory']]);

        self::assertSame(InMemoryAccountTimeZoneStore::class, (string) $container->getAlias(AccountTimeZoneStoreInterface::class));
        self::assertTrue($container->getAlias(AccountTimeZoneStoreInterface::class)->isPublic());
        self::assertTrue($container->hasDefinition(InMemoryAccountTimeZoneStore::class));
        self::assertFalse($container->hasDefinition(DbalAccountTimeZoneStore::class));
        self::assertFalse($container->hasDefinition(TimezoneDisplaySchemaListener::class));
    }

    public function testTheApplicationsOwnServices(): void
    {
        $container = $this->load([['connection' => 'archive', 'accounts' => 'app.accounts', 'current_account' => 'app.current']]);

        self::assertSame('app.accounts', (string) $container->getAlias(AccountTimeZoneStoreInterface::class));
        self::assertTrue($container->getAlias(AccountTimeZoneStoreInterface::class)->isPublic());
        self::assertFalse($container->hasDefinition(DbalAccountTimeZoneStore::class));
        self::assertSame('app.current', (string) $container->getAlias(CurrentAccountInterface::class));
        self::assertFalse($container->hasDefinition(TokenCurrentAccount::class));
    }

    public function testTheConnection(): void
    {
        $container = $this->load([['store' => 'doctrine', 'connection' => 'archive']]);

        self::assertEquals([new Reference('doctrine.dbal.archive_connection')], $container->getDefinition(DbalAccountTimeZoneStore::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'archive']], $container->getDefinition(TimezoneDisplaySchemaListener::class)->getTag('doctrine.event_listener'));
    }

    public function testTheSitesZoneAndTheStyles(): void
    {
        $container = $this->load([['site_time_zone' => 'America/Toronto', 'date_style' => 'full', 'time_style' => 'none']]);

        self::assertEquals([new Definition(DateTimeZone::class, ['America/Toronto'])], $container->getDefinition(DisplayTimeZone::class)->getArguments());
        self::assertSame([FormatStyle::Full, FormatStyle::None], $container->getDefinition(LocalTimeFormatter::class)->getArguments());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refusedConfigurations(): iterable
    {
        yield 'an offset for the site' => [['site_time_zone' => '+05:00'], 'The site\'s time zone is an IANA name written as the tz database writes it, such as "America/Toronto"; "+05:00" is not.'];
        yield 'an abbreviation for the site' => [['site_time_zone' => 'EST5EDT_'], 'is not.'];
        yield 'another case for the site' => [['site_time_zone' => 'america/toronto'], 'is not.'];
        yield 'a number for the site' => [['site_time_zone' => 5], 'is not.'];
        yield 'an unknown style' => [['date_style' => 'tiny'], 'The value "tiny" is not allowed'];
        yield 'an unknown store' => [['store' => 'redis'], 'The value "redis" is not allowed'];
        yield 'an empty connection' => [['connection' => ''], 'cannot contain an empty value'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('refusedConfigurations')]
    public function testAConfigurationTheBundleCannotUseIsRefused(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->load([$config]);
    }

    public function testACompatibilityNameIsASitesZone(): void
    {
        self::assertEquals([new Definition(DateTimeZone::class, ['US/Eastern'])], $this->load([['site_time_zone' => 'US/Eastern']])->getDefinition(DisplayTimeZone::class)->getArguments());
    }

    public function testTheOfferNeedsTheCsrfProtection(): void
    {
        $container = $this->load([]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIs('phil/timezone-display-bundle checks the form of its time zone offer with Symfony\'s CSRF protection, but "framework.csrf_protection" is false. Set it to true, or set "phil_timezone_display.offer" to false.');

        new RequirementsPass()->process($container);
    }

    public function testTheRequirementsAreMetWithTheCsrfProtectionOrWithoutTheOffer(): void
    {
        $container = $this->load([]);
        $container->register('security.csrf.token_manager', stdClass::class);
        new RequirementsPass()->process($container);

        $withoutOffer = $this->load([['offer' => false]]);
        new RequirementsPass()->process($withoutOffer);

        self::assertTrue($container->has('security.csrf.token_manager'));
        self::assertFalse($withoutOffer->hasDefinition(OfferGuard::class));
    }

    /**
     * @param list<array<string, mixed>>  $configs
     * @param array<string, class-string> $bundles
     */
    private function load(array $configs, array $bundles = []): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', $bundles);
        $this->extension()->load($configs, $container);

        return $container;
    }

    /**
     * A container that knows Twig by its extension, as the full container does, and has no list of bundles.
     */
    private function withTwigExtension(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new class extends Extension {
            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getAlias(): string
            {
                return 'twig';
            }
        });
        $this->extension()->load([], $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilTimezoneDisplayBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
