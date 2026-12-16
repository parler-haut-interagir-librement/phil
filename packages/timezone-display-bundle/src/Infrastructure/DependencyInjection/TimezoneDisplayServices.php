<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Infrastructure\DependencyInjection;

use DateTimeZone;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\TimezoneDisplay\DisplayTimeZone;
use Phil\TimezoneDisplay\FormatStyle;
use Phil\TimezoneDisplay\LocalTimeFormatter;
use Phil\TimezoneDisplayBundle\Application\Contract\AccountTimeZoneStoreInterface;
use Phil\TimezoneDisplayBundle\Application\Contract\CurrentAccountInterface;
use Phil\TimezoneDisplayBundle\Application\VisitorTimeZone;
use Phil\TimezoneDisplayBundle\Infrastructure\Doctrine\DbalAccountTimeZoneStore;
use Phil\TimezoneDisplayBundle\Infrastructure\Doctrine\TimezoneDisplaySchemaListener;
use Phil\TimezoneDisplayBundle\Infrastructure\Http\OfferController;
use Phil\TimezoneDisplayBundle\Infrastructure\Http\OfferGuard;
use Phil\TimezoneDisplayBundle\Infrastructure\Memory\InMemoryAccountTimeZoneStore;
use Phil\TimezoneDisplayBundle\Infrastructure\Privacy\TimezoneDisplayPrivacy;
use Phil\TimezoneDisplayBundle\Infrastructure\Security\TokenCurrentAccount;
use Phil\TimezoneDisplayBundle\Infrastructure\Twig\LocalTimeExtension;
use Phil\TimezoneDisplayBundle\Infrastructure\Twig\TimeZoneOfferExtension;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The bundle's services: the store of the accounts' zones, the account signed in and the visitor's zone, then each
 * integration — the schema listener, the privacy requests, the Twig functions, the offer's form and its answer — only
 * when what it needs is there.
 *
 * @phpstan-type Config array{
 *     site_time_zone: string,
 *     date_style: string,
 *     time_style: string,
 *     store: string,
 *     connection: string,
 *     accounts: ?string,
 *     current_account: ?string,
 *     offer: array{enabled: bool},
 *     privacy: array{enabled: bool},
 * }
 */
final class TimezoneDisplayServices
{
    private function __construct()
    {
    }

    /**
     * @param Config $config
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        if (null === $config['accounts']) {
            self::store($container, $config['store'], $config['connection']);
        } else {
            $container->setAlias(AccountTimeZoneStoreInterface::class, $config['accounts'])->setPublic(true);
        }

        if (null === $config['current_account']) {
            $container->register(TokenCurrentAccount::class, TokenCurrentAccount::class)
                ->setArguments([new Reference('security.token_storage', ContainerInterface::NULL_ON_INVALID_REFERENCE)]);
        }

        $container->setAlias(CurrentAccountInterface::class, $config['current_account'] ?? TokenCurrentAccount::class);
        $container->register(DisplayTimeZone::class, DisplayTimeZone::class)
            ->setArguments([new Definition(DateTimeZone::class, [$config['site_time_zone']])]);
        $container->register(LocalTimeFormatter::class, LocalTimeFormatter::class)
            ->setArguments([FormatStyle::from($config['date_style']), FormatStyle::from($config['time_style'])])
            ->setPublic(true);
        $container->register(VisitorTimeZone::class, VisitorTimeZone::class)
            ->setArguments([new Reference(DisplayTimeZone::class), new Reference(AccountTimeZoneStoreInterface::class), new Reference(CurrentAccountInterface::class)])
            ->addTag('kernel.reset', ['method' => 'reset'])
            ->setPublic(true);

        if ($config['privacy']['enabled'] && interface_exists(PersonalDataEraser::class)) {
            $container->register(TimezoneDisplayPrivacy::class, TimezoneDisplayPrivacy::class)
                ->setArguments([new Reference(AccountTimeZoneStoreInterface::class)])
                ->addTag('phil_privacy.exporter')
                ->addTag('phil_privacy.eraser');
        }

        if ($config['offer']['enabled']) {
            $container->register(OfferGuard::class, OfferGuard::class)->setArguments([new Reference(RequirementsPass::TOKEN_MANAGER)]);
            $container->register(OfferController::class, OfferController::class)
                ->setArguments([new Reference(VisitorTimeZone::class), new Reference(OfferGuard::class)])
                ->addTag('controller.service_arguments')
                ->setPublic(true);
        }

        if (self::has($container, 'twig', 'TwigBundle')) {
            self::twig($container, $config['offer']['enabled']);
        }
    }

    private static function store(ContainerBuilder $container, string $store, string $connection): void
    {
        if ('memory' === $store) {
            $container->register(InMemoryAccountTimeZoneStore::class, InMemoryAccountTimeZoneStore::class);
            $container->setAlias(AccountTimeZoneStoreInterface::class, InMemoryAccountTimeZoneStore::class)->setPublic(true);

            return;
        }

        $dbal = new Reference('doctrine.dbal.'.$connection.'_connection');
        $container->register(DbalAccountTimeZoneStore::class, DbalAccountTimeZoneStore::class)->setArguments([$dbal]);
        $container->setAlias(AccountTimeZoneStoreInterface::class, DbalAccountTimeZoneStore::class)->setPublic(true);

        if (class_exists(GenerateSchemaEventArgs::class)) {
            $container->register(TimezoneDisplaySchemaListener::class, TimezoneDisplaySchemaListener::class)
                ->setArguments([$dbal])
                ->addTag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $connection]);
        }
    }

    private static function twig(ContainerBuilder $container, bool $offer): void
    {
        $zones = new Reference(VisitorTimeZone::class);
        $requests = new Reference('request_stack');
        $container->register(LocalTimeExtension::class, LocalTimeExtension::class)
            ->setArguments([$zones, new Reference(LocalTimeFormatter::class), $requests, '%kernel.default_locale%'])
            ->addTag('twig.attribute_extension')
            ->addTag('twig.runtime');

        if ($offer) {
            $container->register(TimeZoneOfferExtension::class, TimeZoneOfferExtension::class)
                ->setArguments([$zones, new Reference(OfferGuard::class), new Reference('router'), $requests])
                ->addTag('twig.attribute_extension')
                ->addTag('twig.runtime');
        }
    }

    /**
     * Whether the application has a bundle: its extension, in a container that has them all, else its name among the
     * kernel's bundles, which is all an extension sees of the others while it loads.
     */
    private static function has(ContainerBuilder $container, string $extension, string $bundle): bool
    {
        if ($container->hasExtension($extension)) {
            return true;
        }

        $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];

        return \is_array($bundles) && isset($bundles[$bundle]);
    }
}
