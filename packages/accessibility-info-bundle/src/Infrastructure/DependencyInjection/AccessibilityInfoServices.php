<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Infrastructure\DependencyInjection;

use Doctrine\DBAL\Connection;
use Phil\AccessibilityInfoBundle\Application\AccessNeedsVault;
use Phil\AccessibilityInfoBundle\Application\Contract\AccessNeedsSealer;
use Phil\AccessibilityInfoBundle\Domain\Contract\AccessNeedsStore;
use Phil\AccessibilityInfoBundle\Domain\Contract\InfoStore;
use Phil\AccessibilityInfoBundle\Infrastructure\Doctrine\AccessibilityInfoSchemaListener;
use Phil\AccessibilityInfoBundle\Infrastructure\Doctrine\DbalAccessNeedsStore;
use Phil\AccessibilityInfoBundle\Infrastructure\Doctrine\DbalInfoStore;
use Phil\AccessibilityInfoBundle\Infrastructure\Http\OrganizerController;
use Phil\AccessibilityInfoBundle\Infrastructure\Http\PageController;
use Phil\AccessibilityInfoBundle\Infrastructure\KeyManagement\KeyManagementSealer;
use Phil\AccessibilityInfoBundle\Infrastructure\Memory\InMemoryAccessNeedsStore;
use Phil\AccessibilityInfoBundle\Infrastructure\Memory\InMemoryInfoStore;
use Phil\AccessibilityInfoBundle\Infrastructure\Privacy\AccessNeedsPrivacy;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\KeyManagement\DataKeyGeneratorInterface;

/**
 * The services of the configuration. An option that needs a package which is not installed fails the container
 * build, not the first request.
 *
 * @phpstan-type Config array{
 *     store: string,
 *     connection: string,
 *     clock: string,
 *     layout: string,
 *     cache_max_age: int,
 *     organizer: array{attribute: string},
 *     access_needs: array{enabled: bool, kms: string|null, key_id: string|null, sealer: string|null},
 * }
 */
final class AccessibilityInfoServices
{
    /** The tags phil/privacy-bundle gathers its exporters and erasers by. */
    public const string EXPORTER_TAG = 'phil_privacy.exporter';

    public const string ERASER_TAG = 'phil_privacy.eraser';

    private function __construct()
    {
    }

    /**
     * @param Config $config
     *
     * @throws InvalidConfigurationException when the "doctrine" store lacks Doctrine, or the access needs a way to seal them
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        $doctrine = 'doctrine' === $config['store'];
        $connection = new Reference(\sprintf('doctrine.dbal.%s_connection', $config['connection']));

        if ($doctrine) {
            if (!class_exists(Connection::class)) {
                throw new InvalidConfigurationException('phil_accessibility_info.store "doctrine" needs doctrine/dbal and doctrine/orm: composer require doctrine/orm.');
            }

            $container->register(DbalInfoStore::class, DbalInfoStore::class)->setArguments([$connection]);
            $container->setAlias(InfoStore::class, DbalInfoStore::class)->setPublic(true);
            $container->register(AccessibilityInfoSchemaListener::class, AccessibilityInfoSchemaListener::class)
                ->setArguments([$connection])
                ->addTag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $config['connection']]);
        } else {
            $container->register(InMemoryInfoStore::class, InMemoryInfoStore::class);
            $container->setAlias(InfoStore::class, InMemoryInfoStore::class)->setPublic(true);
        }

        $vault = self::accessNeeds($container, $config, $doctrine, $connection);

        $container->register(PageController::class, PageController::class)
            ->setArguments([
                new Reference(InfoStore::class),
                new Reference('twig'),
                new Reference($config['clock']),
                $config['layout'],
                $config['cache_max_age'],
            ])
            ->setPublic(true)
            ->addTag('controller.service_arguments');
        $container->register(OrganizerController::class, OrganizerController::class)
            ->setArguments([
                new Reference(InfoStore::class),
                $vault,
                new Reference('twig'),
                $config['layout'],
                $config['organizer']['attribute'],
                new Reference('security.authorization_checker', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ])
            ->setPublic(true)
            ->addTag('controller.service_arguments');
    }

    /**
     * @param Config $config
     */
    private static function accessNeeds(ContainerBuilder $container, array $config, bool $doctrine, Reference $connection): ?Reference
    {
        $needs = $config['access_needs'];

        if (!$needs['enabled']) {
            return null;
        }

        if (null !== $needs['sealer']) {
            $container->setAlias(AccessNeedsSealer::class, $needs['sealer']);
        } elseif (null !== $needs['kms'] && null !== $needs['key_id']) {
            if (!interface_exists(DataKeyGeneratorInterface::class)) {
                throw new InvalidConfigurationException('phil_accessibility_info.access_needs.kms needs Symfony KeyManagement: composer require symfony/key-management.');
            }

            $container->register(KeyManagementSealer::class, KeyManagementSealer::class)->setArguments([new Reference($needs['kms']), $needs['key_id']]);
            $container->setAlias(AccessNeedsSealer::class, KeyManagementSealer::class);
        } else {
            throw new InvalidConfigurationException('phil_accessibility_info.access_needs seals the needs: name the "kms" service and its "key_id", or a "sealer" service.');
        }

        if ($doctrine) {
            $container->register(DbalAccessNeedsStore::class, DbalAccessNeedsStore::class)->setArguments([$connection]);
            $container->setAlias(AccessNeedsStore::class, DbalAccessNeedsStore::class);
        } else {
            $container->register(InMemoryAccessNeedsStore::class, InMemoryAccessNeedsStore::class);
            $container->setAlias(AccessNeedsStore::class, InMemoryAccessNeedsStore::class);
        }

        $container->register(AccessNeedsVault::class, AccessNeedsVault::class)
            ->setArguments([new Reference(AccessNeedsStore::class), new Reference(AccessNeedsSealer::class)])
            ->setPublic(true);

        if (interface_exists(PersonalDataEraser::class)) {
            $container->register(AccessNeedsPrivacy::class, AccessNeedsPrivacy::class)
                ->setArguments([new Reference(AccessNeedsVault::class)])
                ->addTag(self::EXPORTER_TAG)
                ->addTag(self::ERASER_TAG);
        }

        return new Reference(AccessNeedsVault::class);
    }
}
