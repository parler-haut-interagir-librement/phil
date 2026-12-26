<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Infrastructure\DependencyInjection;

use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\OwnershipTransfer\Contract\OwnerRegistryInterface;
use Phil\OwnershipTransfer\Contract\OwnershipTransferStoreInterface;
use Phil\OwnershipTransfer\Contract\TransactionInterface;
use Phil\OwnershipTransfer\Contract\TransferPolicyInterface;
use Phil\OwnershipTransfer\InMemoryOwnershipTransferStore;
use Phil\OwnershipTransfer\NamedAdministrators;
use Phil\OwnershipTransfer\OwnershipTransfers;
use Phil\OwnershipTransferBundle\Application\Contract\MemberDirectoryInterface;
use Phil\OwnershipTransferBundle\Application\Message\ExpireOffers;
use Phil\OwnershipTransferBundle\Infrastructure\Console\ExpireCommand;
use Phil\OwnershipTransferBundle\Infrastructure\Doctrine\DbalOwnershipTransferStore;
use Phil\OwnershipTransferBundle\Infrastructure\Doctrine\DbalTransaction;
use Phil\OwnershipTransferBundle\Infrastructure\Doctrine\OwnershipTransferSchemaListener;
use Phil\OwnershipTransferBundle\Infrastructure\Http\Access;
use Phil\OwnershipTransferBundle\Infrastructure\Http\OfferController;
use Phil\OwnershipTransferBundle\Infrastructure\Http\Pages;
use Phil\OwnershipTransferBundle\Infrastructure\Http\ResourceController;
use Phil\OwnershipTransferBundle\Infrastructure\Http\TransferGuard;
use Phil\OwnershipTransferBundle\Infrastructure\Messenger\ExpireOffersHandler;
use Phil\OwnershipTransferBundle\Infrastructure\Privacy\OwnershipTransferPrivacy;
use Phil\OwnershipTransferBundle\Infrastructure\Scheduler\OwnershipTransferSchedule;
use Phil\OwnershipTransferBundle\Infrastructure\Security\TokenMemberDirectory;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * The bundle's services: the store, the policy and the `OwnershipTransfers` service, then each integration — the schema
 * listener, the expiry by message, schedule and command, the privacy requests, the pages — only when what it needs is
 * there.
 *
 * @phpstan-type Config array{
 *     store: string,
 *     connection: string,
 *     owners: ?string,
 *     policy: ?string,
 *     administrators: list<string>,
 *     kept_roles: list<string>,
 *     lifetime: string,
 *     members: ?string,
 *     reauthentication: string,
 *     pages: bool,
 *     layout: string,
 *     expire: array{schedule: array{enabled: bool, every: string, time: string}},
 *     privacy: array{enabled: bool},
 * }
 */
final class OwnershipTransferServices
{
    private function __construct()
    {
    }

    /**
     * @param Config $config
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        self::store($container, $config['store'], $config['connection']);

        if (null !== $config['owners']) {
            $container->setAlias(OwnerRegistryInterface::class, $config['owners'])->setPublic(true);
        }

        if (null === $config['policy']) {
            $container->register(NamedAdministrators::class, NamedAdministrators::class)->setArguments([$config['administrators'], $config['kept_roles']]);
        }

        $container->setAlias(TransferPolicyInterface::class, $config['policy'] ?? NamedAdministrators::class)->setPublic(true);
        $container->register(OwnershipTransfers::class, OwnershipTransfers::class)
            ->setArguments([
                new Reference(OwnershipTransferStoreInterface::class),
                new Reference(OwnerRegistryInterface::class),
                new Reference('clock'),
                new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                new Reference(TransferPolicyInterface::class),
                $config['lifetime'],
                new Reference(TransactionInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ])
            ->setPublic(true);

        self::expiry($container, $config['expire']['schedule']);

        if ($config['privacy']['enabled'] && interface_exists(PersonalDataEraser::class)) {
            $container->register(OwnershipTransferPrivacy::class, OwnershipTransferPrivacy::class)
                ->setArguments([new Reference(OwnershipTransfers::class)])
                ->addTag('phil_privacy.exporter')
                ->addTag('phil_privacy.eraser');
        }

        if ($config['pages'] && self::has($container, 'twig', 'TwigBundle')) {
            self::pages($container, $config);
        }
    }

    private static function store(ContainerBuilder $container, string $store, string $connection): void
    {
        if ('memory' === $store) {
            $container->register(InMemoryOwnershipTransferStore::class, InMemoryOwnershipTransferStore::class);
            $container->setAlias(OwnershipTransferStoreInterface::class, InMemoryOwnershipTransferStore::class)->setPublic(true);

            return;
        }

        $dbal = new Reference('doctrine.dbal.'.$connection.'_connection');
        $container->register(DbalOwnershipTransferStore::class, DbalOwnershipTransferStore::class)->setArguments([$dbal]);
        $container->setAlias(OwnershipTransferStoreInterface::class, DbalOwnershipTransferStore::class)->setPublic(true);
        $container->register(DbalTransaction::class, DbalTransaction::class)->setArguments([$dbal]);
        $container->setAlias(TransactionInterface::class, DbalTransaction::class);

        if (class_exists(GenerateSchemaEventArgs::class)) {
            $container->register(OwnershipTransferSchemaListener::class, OwnershipTransferSchemaListener::class)
                ->setArguments([$dbal])
                ->addTag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $connection]);
        }
    }

    /**
     * @param array{enabled: bool, every: string, time: string} $schedule
     */
    private static function expiry(ContainerBuilder $container, array $schedule): void
    {
        $transfers = new Reference(OwnershipTransfers::class);

        if (interface_exists(MessageBusInterface::class)) {
            $container->register(ExpireOffersHandler::class, ExpireOffersHandler::class)
                ->setArguments([$transfers])
                ->addTag('messenger.message_handler', ['handles' => ExpireOffers::class]);
        }

        if ($schedule['enabled'] && interface_exists(ScheduleProviderInterface::class)) {
            $container->register(OwnershipTransferSchedule::class, OwnershipTransferSchedule::class)
                ->setArguments([$schedule['every'], $schedule['time']])
                ->addTag('scheduler.schedule_provider', ['name' => OwnershipTransferSchedule::NAME]);
        }

        if (class_exists(Command::class)) {
            $container->register(ExpireCommand::class, ExpireCommand::class)
                ->setArguments([$transfers])
                ->addTag('console.command', ['command' => ExpireCommand::NAME, 'description' => 'Ends the ownership offers whose time ran out']);
        }
    }

    /**
     * @param Config $config
     */
    private static function pages(ContainerBuilder $container, array $config): void
    {
        if (null === $config['members']) {
            $container->register(TokenMemberDirectory::class, TokenMemberDirectory::class)->setArguments([new Reference('security.token_storage')]);
        }

        $container->setAlias(MemberDirectoryInterface::class, $config['members'] ?? TokenMemberDirectory::class);
        $container->register(TransferGuard::class, TransferGuard::class)->setArguments([new Reference(RequirementsPass::TOKEN_MANAGER)]);
        $container->register(Access::class, Access::class)->setArguments([
            new Reference(RequirementsPass::AUTHORIZATION),
            new Reference(MemberDirectoryInterface::class),
            $config['reauthentication'],
        ]);
        $container->register(Pages::class, Pages::class)->setArguments([new Reference('twig'), $config['layout']]);

        $transfers = new Reference(OwnershipTransfers::class);
        $shared = [new Reference(Access::class), new Reference(TransferGuard::class), new Reference(Pages::class), new Reference('router')];
        $container->register(OfferController::class, OfferController::class)->setArguments([$transfers, ...$shared])->setPublic(true);
        $container->register(ResourceController::class, ResourceController::class)
            ->setArguments([
                $transfers,
                new Reference(OwnerRegistryInterface::class),
                new Reference(TransferPolicyInterface::class),
                new Reference(MemberDirectoryInterface::class),
                ...$shared,
                $config['kept_roles'],
            ])
            ->setPublic(true);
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
