<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle;

use Override;
use Phil\CommerceBundle\Domain\Contract\RefundRepository;
use Phil\CommerceBundle\Domain\Event\OrderCancelled;
use Phil\CommerceBundle\Domain\Event\OrderPurchased;
use Phil\CommerceBundle\Domain\Event\OrderRefunded;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\CommerceBundle\Domain\Repository\PaymentRepository;
use Phil\DigitalDownloads\Contract\Catalog;
use Phil\DigitalDownloads\Contract\ClaimStore;
use Phil\DigitalDownloads\Contract\EntitlementStore;
use Phil\DigitalDownloads\Contract\FileReader;
use Phil\DigitalDownloads\Doctrine\DbalClaimStore;
use Phil\DigitalDownloads\Doctrine\DbalEntitlementStore;
use Phil\DigitalDownloads\Doctrine\KeyMigration;
use Phil\DigitalDownloads\Downloads;
use Phil\DigitalDownloads\FileContents;
use Phil\DigitalDownloads\Giveaways;
use Phil\DigitalDownloads\Memory\InMemoryClaimStore;
use Phil\DigitalDownloads\Memory\InMemoryEntitlementStore;
use Phil\DigitalDownloadsBundle\Application\Port\Recipients;
use Phil\DigitalDownloadsBundle\Infrastructure\Commerce\CommercePurchases;
use Phil\DigitalDownloadsBundle\Infrastructure\Console\MigrateKeysCommand;
use Phil\DigitalDownloadsBundle\Infrastructure\Console\PurgeCommand;
use Phil\DigitalDownloadsBundle\Infrastructure\Doctrine\DownloadsSchemaListener;
use Phil\DigitalDownloadsBundle\Infrastructure\Http\AfterResponse;
use Phil\DigitalDownloadsBundle\Infrastructure\Http\DownloadsGuard;
use Phil\DigitalDownloadsBundle\Infrastructure\Http\FileController;
use Phil\DigitalDownloadsBundle\Infrastructure\Http\GiveawayController;
use Phil\DigitalDownloadsBundle\Infrastructure\Http\PageController;
use Phil\DigitalDownloadsBundle\Infrastructure\Http\Pages;
use Phil\DigitalDownloadsBundle\Infrastructure\Mailer\DownloadMail;
use Phil\DigitalDownloadsBundle\Infrastructure\Mailer\DownloadPages;
use Phil\DigitalDownloadsBundle\Infrastructure\Mailer\MailAttempt;
use Phil\DigitalDownloadsBundle\Infrastructure\Routing\PublicOrigin;
use Phil\DigitalDownloadsBundle\Infrastructure\Storage\DirectoryFiles;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpFoundation\Request;

/**
 * Wires phil/digital-downloads into Symfony: `Downloads` and `Giveaways` on the application's catalogue, the rights,
 * download pages and requests for free products in Doctrine DBAL; with `pages`, the routes of the download page, of the
 * files and of the free products, and their emails; and, with phil/commerce-bundle, the files of a paid order granted
 * to its buyer and revoked when the order is refunded in full or cancelled.
 *
 * ```yaml
 * phil_digital_downloads:
 *     catalog: App\Shop\DownloadCatalog
 *     pages:
 *         enabled: true
 *         from: shop@example.org
 *         public_origin: https://shop.example.org
 *         directory: '%kernel.project_dir%/var/downloads'
 *     commerce:
 *         enabled: true
 *         recipients: App\Shop\OrderRecipients
 * ```
 *
 * @phpstan-type Commerce array{enabled: bool, recipients: ?string, sellable_types: list<string>}
 * @phpstan-type WebPages array{enabled: bool, from: ?string, public_origin: ?string, layout: string, directory: ?string, reader: ?string, stamp_cache: ?string, stamp_ttl: int}
 * @phpstan-type Config array{enabled: bool, catalog: ?string, link_lifetime: int, confirmation_lifetime: int, store: string, connection: string, pages: WebPages, commerce: Commerce}
 */
final class PhilDigitalDownloadsBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_digital_downloads';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->scalarNode('catalog')
                    ->info('The service of the products on sale, an implementation of Phil\DigitalDownloads\Contract\Catalog.')
                    ->defaultNull()
                ->end()
                ->integerNode('link_lifetime')
                    ->info('How long a download link works, in seconds.')
                    ->min(Downloads::MIN_LIFETIME)
                    ->max(Downloads::MAX_LIFETIME)
                    ->defaultValue(900)
                ->end()
                ->integerNode('confirmation_lifetime')
                    ->info('How long the link that confirms a request for a free product works, in seconds.')
                    ->min(Giveaways::MIN_LIFETIME)
                    ->max(Giveaways::MAX_LIFETIME)
                    ->defaultValue(86_400)
                ->end()
                ->enumNode('store')
                    ->info('Where the rights, the download pages and the requests for free products are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('connection')
                    ->info('The Doctrine DBAL connection of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->arrayNode('pages')
                    ->info('The routes of the download page, of the files and of the free products, with their emails.')
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('from')
                            ->info('The address the emails are sent from.')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('public_origin')
                            ->info('The canonical address of the site, such as https://shop.example.org, that the links of the emails point to; null takes the host of the request, which framework.trusted_hosts must then bound. In the prod environment, the bundle refuses to boot when neither is set.')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('layout')
                            ->info('The template the pages extend, which defines the blocks "title" and "downloads".')
                            ->cannotBeEmpty()
                            ->defaultValue('@PhilDigitalDownloads/layout.html.twig')
                        ->end()
                        ->scalarNode('directory')
                            ->info('The directory that holds the files under their storage keys.')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('reader')
                            ->info('Instead of "directory", the service that reads the files, an implementation of Phil\DigitalDownloads\Contract\FileReader.')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('stamp_cache')
                            ->info('The cache pool that keeps the stamped PDF, an implementation of Symfony\Contracts\Cache\CacheInterface.')
                            ->defaultNull()
                        ->end()
                        ->integerNode('stamp_ttl')
                            ->info('How long a stamped PDF, which names its buyer, stays in that pool, in seconds.')
                            ->min(60)
                            ->defaultValue(FileController::STAMP_TTL)
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('commerce')
                    ->info('Grants the downloads of the orders of phil/commerce-bundle when they are paid.')
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('recipients')
                            ->info('The service that gives the address of the buyer of an order, an implementation of Phil\DigitalDownloadsBundle\Application\Port\Recipients.')
                            ->defaultNull()
                        ->end()
                        ->arrayNode('sellable_types')
                            ->info('The types of sellable whose order lines are downloads; the identifier of the sellable is the product.')
                            ->scalarPrototype()->cannotBeEmpty()->end()
                            ->requiresAtLeastOneElement()
                            ->defaultValue(['download'])
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * Refuses to boot, in the `prod` environment, when the secret links of the emails would take the host of the
     * request: no `pages.public_origin` and no `framework.trusted_hosts`. The origin is read here, once its environment
     * variable is known.
     */
    #[Override]
    public function boot(): void
    {
        // Unset until the kernel gives the container, which it does before booting a bundle.
        $container = $this->container ?? null;

        if (!$container instanceof ContainerInterface || !$container->hasParameter(PublicOrigin::PARAMETER)) {
            return;
        }

        $origin = $container->getParameter(PublicOrigin::PARAMETER);
        $environment = $container->getParameter('kernel.environment');

        PublicOrigin::assertBound(PublicOrigin::read(\is_string($origin) ? $origin : null, true === $container->getParameter('kernel.debug')), \is_string($environment) ? $environment : '', Request::getTrustedHosts());
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var Config $config */
        $builder->setParameter('phil_digital_downloads.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        if (null === $config['catalog']) {
            throw new InvalidConfigurationException('phil_digital_downloads.catalog names the service of the products on sale: an implementation of Phil\DigitalDownloads\Contract\Catalog.');
        }

        $services = $container->services();

        if ('memory' === $config['store']) {
            $services->set(InMemoryEntitlementStore::class)->tag('kernel.reset', ['method' => 'reset']);
            $services->alias(EntitlementStore::class, InMemoryEntitlementStore::class)->public();
            $services->set(InMemoryClaimStore::class)->tag('kernel.reset', ['method' => 'reset']);
            $services->alias(ClaimStore::class, InMemoryClaimStore::class)->public();
        } else {
            $connection = new Reference(\sprintf('doctrine.dbal.%s_connection', $config['connection']));
            $services->set(DbalEntitlementStore::class)->args([$connection]);
            $services->alias(EntitlementStore::class, DbalEntitlementStore::class)->public();
            $services->set(DbalClaimStore::class)->args([$connection]);
            $services->alias(ClaimStore::class, DbalClaimStore::class)->public();
            $services->set(KeyMigration::class)->args([$connection]);
            $services->set(DownloadsSchemaListener::class)
                ->args([$connection])
                ->tag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $config['connection']]);
        }

        $services->alias(Catalog::class, $config['catalog']);
        $services->set(Downloads::class)
            ->args([new Reference(EntitlementStore::class), new Reference(Catalog::class), new Reference('uri_signer'), new Reference('clock'), $config['link_lifetime']])
            ->public();
        $services->set(Giveaways::class)
            ->args([new Reference(Downloads::class), new Reference(Catalog::class), new Reference(ClaimStore::class), new Reference('clock'), $config['confirmation_lifetime']])
            ->public();
        $services->set(PurgeCommand::class)
            ->args([new Reference(Giveaways::class)])
            ->tag('console.command', ['command' => PurgeCommand::NAME, 'description' => 'Removes the requests for free products never confirmed whose link has expired']);

        if ($config['pages']['enabled']) {
            $builder->setParameter(PublicOrigin::PARAMETER, $config['pages']['public_origin']);
            $this->wirePages($config['pages'], $container);
        }

        if ($config['commerce']['enabled']) {
            $this->wireCommerce($config['commerce'], $config['pages']['enabled'], $container);

            // The rights of 0.1 are only in a database, and only the orders give the case of their addresses.
            if ('doctrine' === $config['store']) {
                $services->set(MigrateKeysCommand::class)
                    ->args([new Reference(KeyMigration::class), new Reference(OrderRepository::class), new Reference(Recipients::class)])
                    ->tag('console.command', ['command' => MigrateKeysCommand::NAME, 'description' => 'Moves the rights kept under an address in lowercase to the address of their order']);
            }
        }
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('framework')) {
            $container->extension('framework', ['csrf_protection' => ['stateless_token_ids' => [DownloadsGuard::TOKEN_ID]]]);
        }
    }

    /**
     * @param WebPages $pages
     */
    private function wirePages(array $pages, ContainerConfigurator $container): void
    {
        if (null === $pages['from']) {
            throw new InvalidConfigurationException('phil_digital_downloads.pages.from names the address the emails of the downloads are sent from.');
        }

        if ((null === $pages['directory']) === (null === $pages['reader'])) {
            throw new InvalidConfigurationException('phil_digital_downloads.pages names where the files are read: "directory", the directory that holds them, or "reader", a service implementing Phil\DigitalDownloads\Contract\FileReader; one of the two.');
        }

        $services = $container->services();
        $directory = null;

        if (null !== $pages['directory']) {
            $services->set(DirectoryFiles::class)->args([$pages['directory']]);
            $services->alias(FileReader::class, DirectoryFiles::class);
            $directory = new Reference(DirectoryFiles::class);
        } else {
            $services->alias(FileReader::class, (string) $pages['reader']);
        }

        $optional = static fn (?string $id): ?Reference => null === $id ? null : new Reference($id);
        $services->set(FileContents::class)->args([new Reference(FileReader::class)]);
        $services->set(DownloadsGuard::class)->args([new Reference('security.csrf.token_manager')]);
        $services->set(PublicOrigin::class)->args([new Reference('router'), '%'.PublicOrigin::PARAMETER.'%', '%kernel.debug%']);
        $origin = new Reference(PublicOrigin::class);
        $services->set(AfterResponse::class)
            ->tag('kernel.event_listener', ['event' => 'kernel.terminate', 'method' => 'run'])
            ->tag('kernel.reset', ['method' => 'reset']);
        $services->set(MailAttempt::class)->args([new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE)]);
        $services->set(Pages::class)->args([new Reference('twig'), new Reference('router'), new Reference(DownloadsGuard::class), $pages['layout'], $origin]);
        $services->set(DownloadMail::class)->args([new Reference('mailer.transports'), new Reference('twig'), new Reference('translator'), $pages['from']]);
        $services->set(DownloadPages::class)->args([new Reference(Downloads::class), new Reference('router'), new Reference(DownloadMail::class), $origin]);

        $services->set(PageController::class)
            ->args([new Reference(Downloads::class), new Reference(EntitlementStore::class), new Reference(DownloadPages::class), new Reference(Pages::class), new Reference(DownloadsGuard::class), new Reference(AfterResponse::class), new Reference(MailAttempt::class)])
            ->public()
            ->tag('controller.service_arguments');
        $services->set(FileController::class)
            ->args([new Reference(Downloads::class), new Reference(FileContents::class), new Reference(Pages::class), $directory, $optional($pages['stamp_cache']), $pages['stamp_ttl']])
            ->public()
            ->tag('controller.service_arguments');
        $services->set(GiveawayController::class)
            ->args([new Reference(Giveaways::class), new Reference(Downloads::class), new Reference(DownloadMail::class), new Reference(DownloadPages::class), new Reference(Pages::class), new Reference(DownloadsGuard::class), new Reference(AfterResponse::class), new Reference(MailAttempt::class)])
            ->public()
            ->tag('controller.service_arguments');
    }

    /**
     * @param Commerce $commerce
     */
    private function wireCommerce(array $commerce, bool $pages, ContainerConfigurator $container): void
    {
        if (!interface_exists(OrderRepository::class)) {
            throw new InvalidConfigurationException('phil_digital_downloads.commerce needs phil/commerce-bundle: run "composer require phil/commerce-bundle", or set "enabled" to false.');
        }

        if (null === $commerce['recipients']) {
            throw new InvalidConfigurationException('phil_digital_downloads.commerce.recipients names the service that gives the address of the buyer of an order: an implementation of Phil\DigitalDownloadsBundle\Application\Port\Recipients.');
        }

        $services = $container->services();
        $services->alias(Recipients::class, $commerce['recipients']);
        $services->set(CommercePurchases::class)
            ->args([
                new Reference(Downloads::class),
                new Reference(OrderRepository::class),
                new Reference(PaymentRepository::class),
                new Reference(RefundRepository::class),
                new Reference(Recipients::class),
                array_values(array_unique($commerce['sellable_types'])),
                new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                $pages ? new Reference(DownloadPages::class) : null,
            ])
            ->tag('kernel.event_listener', ['event' => OrderPurchased::class, 'method' => 'purchased'])
            ->tag('kernel.event_listener', ['event' => OrderRefunded::class, 'method' => 'refunded'])
            ->tag('kernel.event_listener', ['event' => OrderCancelled::class, 'method' => 'cancelled'])
            ->public();
    }
}
