<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Infrastructure\DependencyInjection;

use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\ContentTransfer\Contract\IdentityMapInterface;
use Phil\ContentTransfer\Contract\SourceSiteInterface;
use Phil\ContentTransfer\Contract\TargetSiteInterface;
use Phil\ContentTransfer\InMemoryIdentityMap;
use Phil\ContentTransfer\Origin;
use Phil\ContentTransfer\PackageJson;
use Phil\ContentTransfer\Rules;
use Phil\ContentTransferBundle\Application\ContentTransfers;
use Phil\ContentTransferBundle\Application\Contract\ReceiptStoreInterface;
use Phil\ContentTransferBundle\Application\InMemoryReceiptStore;
use Phil\ContentTransferBundle\Application\PackagePuller;
use Phil\ContentTransferBundle\Application\PackageSource;
use Phil\ContentTransferBundle\Infrastructure\Console\ImportCommand;
use Phil\ContentTransferBundle\Infrastructure\Console\PullCommand;
use Phil\ContentTransferBundle\Infrastructure\Console\PurgeCommand;
use Phil\ContentTransferBundle\Infrastructure\Console\ReceiveCommand;
use Phil\ContentTransferBundle\Infrastructure\Doctrine\ContentTransferSchemaListener;
use Phil\ContentTransferBundle\Infrastructure\Doctrine\DbalIdentityMap;
use Phil\ContentTransferBundle\Infrastructure\Doctrine\DbalReceiptStore;
use Phil\ContentTransferBundle\Infrastructure\Http\ExportController;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\SafeHttpClient;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The bundle's services: the identity map and the receipts in their store, then the import side — the transfers, the
 * puller and its client, the commands — and the export side, each only when it is on and what it needs is there.
 *
 * @phpstan-type Source array{url: string, origin: string, token: string, allow_localhost: bool}
 * @phpstan-type Config array{
 *     store: string,
 *     connection: string,
 *     import: array{
 *         enabled: bool,
 *         target: ?string,
 *         rules: array{default: string, kinds: array<string, string>, keep_existing: bool},
 *         keep_packages: bool,
 *         retention_days: int,
 *         http: array{timeout: float, max_duration: float, user_agent: string},
 *         sources: array<string, Source>,
 *     },
 *     export: array{
 *         enabled: bool,
 *         source: ?string,
 *         origin: array{id: string, bases: list<string>, allow_localhost: bool},
 *         tokens: list<string>,
 *         max_depth: int,
 *         max_bytes: int,
 *     },
 * }
 */
final class ContentTransferServices
{
    public const string HTTP_CLIENT = 'phil_content_transfer.http_client';

    public const string RULES = 'phil_content_transfer.rules';

    public const string ORIGIN = 'phil_content_transfer.origin';

    private function __construct()
    {
    }

    /**
     * @param Config $config
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        self::store($container, $config['store'], $config['connection']);

        if ($config['import']['enabled']) {
            self::import($container, $config['import']);
        }

        if ($config['export']['enabled']) {
            self::export($container, $config['export']);
        }
    }

    private static function store(ContainerBuilder $container, string $store, string $connection): void
    {
        if ('memory' === $store) {
            $container->register(InMemoryIdentityMap::class, InMemoryIdentityMap::class);
            $container->register(InMemoryReceiptStore::class, InMemoryReceiptStore::class);
            $container->setAlias(IdentityMapInterface::class, InMemoryIdentityMap::class)->setPublic(true);
            $container->setAlias(ReceiptStoreInterface::class, InMemoryReceiptStore::class)->setPublic(true);

            return;
        }

        $dbal = new Reference('doctrine.dbal.'.$connection.'_connection');
        $container->register(DbalIdentityMap::class, DbalIdentityMap::class)->setArguments([$dbal]);
        $container->register(DbalReceiptStore::class, DbalReceiptStore::class)->setArguments([$dbal]);
        $container->setAlias(IdentityMapInterface::class, DbalIdentityMap::class)->setPublic(true);
        $container->setAlias(ReceiptStoreInterface::class, DbalReceiptStore::class)->setPublic(true);

        if (class_exists(GenerateSchemaEventArgs::class)) {
            $container->register(ContentTransferSchemaListener::class, ContentTransferSchemaListener::class)
                ->setArguments([$dbal])
                ->addTag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $connection]);
        }
    }

    /**
     * @param array{enabled: bool, target: ?string, rules: array{default: string, kinds: array<string, string>, keep_existing: bool}, keep_packages: bool, retention_days: int, http: array{timeout: float, max_duration: float, user_agent: string}, sources: array<string, Source>} $import
     */
    private static function import(ContainerBuilder $container, array $import): void
    {
        if (null !== $import['target']) {
            $container->setAlias(TargetSiteInterface::class, $import['target'])->setPublic(true);
        }

        $container->register(self::RULES, Rules::class)
            ->setFactory([ConfiguredRules::class, 'create'])
            ->setArguments([$import['rules']['default'], $import['rules']['kinds'], $import['rules']['keep_existing']]);
        $container->register(ContentTransfers::class, ContentTransfers::class)
            ->setArguments([
                new Reference(ReceiptStoreInterface::class),
                new Reference(TargetSiteInterface::class),
                new Reference(IdentityMapInterface::class),
                new Reference('clock'),
                new Reference(self::RULES),
                !$import['keep_packages'],
            ])
            ->setPublic(true);

        $sources = [];

        foreach ($import['sources'] as $name => $source) {
            $sources[] = new Definition(PackageSource::class, [$name, $source['url'], $source['origin'], $source['token'], $source['allow_localhost']]);
        }

        $container->register(self::HTTP_CLIENT, SafeHttpClient::class)
            ->setArguments([
                new Reference('http_client', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                new Definition(Limits::class, [$import['http']['timeout'], $import['http']['max_duration'], PackageJson::MAX_BYTES, 3, $import['http']['user_agent']]),
            ])
            ->addTag('kernel.reset', ['method' => 'reset']);
        $container->register(PackagePuller::class, PackagePuller::class)
            ->setArguments([$sources, new Reference(ContentTransfers::class), new Reference(self::HTTP_CLIENT)])
            ->setPublic(true);

        if (class_exists(Command::class)) {
            $container->register(PullCommand::class, PullCommand::class)
                ->setArguments([new Reference(PackagePuller::class)])
                ->addTag('console.command', ['command' => PullCommand::NAME, 'description' => 'Pulls a package of content from a source site and keeps it until it is imported']);
            $container->register(ReceiveCommand::class, ReceiveCommand::class)
                ->setArguments([new Reference(ContentTransfers::class)])
                ->addTag('console.command', ['command' => ReceiveCommand::NAME, 'description' => 'Receives a package of content from a file and keeps it until it is imported']);
            $container->register(ImportCommand::class, ImportCommand::class)
                ->setArguments([new Reference(ContentTransfers::class)])
                ->addTag('console.command', ['command' => ImportCommand::NAME, 'description' => 'Previews or imports a package of content received']);
            $container->register(PurgeCommand::class, PurgeCommand::class)
                ->setArguments([new Reference(ContentTransfers::class), $import['retention_days']])
                ->addTag('console.command', ['command' => PurgeCommand::NAME, 'description' => 'Deletes the packages of content and the receipts older than the retention']);
        }
    }

    /**
     * @param array{enabled: bool, source: ?string, origin: array{id: string, bases: list<string>, allow_localhost: bool}, tokens: list<string>, max_depth: int, max_bytes: int} $export
     */
    private static function export(ContainerBuilder $container, array $export): void
    {
        if (null !== $export['source']) {
            $container->setAlias(SourceSiteInterface::class, $export['source'])->setPublic(true);
        }

        $container->register(self::ORIGIN, Origin::class)->setArguments([$export['origin']['id'], $export['origin']['bases'], $export['origin']['allow_localhost']]);
        $container->register(ExportController::class, ExportController::class)
            ->setArguments([
                new Reference(SourceSiteInterface::class),
                new Reference(self::ORIGIN),
                new Reference('clock'),
                $export['tokens'],
                $export['max_depth'],
                $export['max_bytes'],
            ])
            ->addTag('controller.service_arguments')
            ->setPublic(true);
    }
}
