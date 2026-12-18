<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle;

use DateInterval;
use Override;
use Phil\ShareLinks\Contract\DailySalts;
use Phil\ShareLinks\Contract\Hierarchy;
use Phil\ShareLinks\Contract\ShareLinkStore;
use Phil\ShareLinks\Contract\SharingPolicy;
use Phil\ShareLinks\Contract\ThresholdListener;
use Phil\ShareLinks\Contract\VisitStore;
use Phil\ShareLinks\InMemoryDailySalts;
use Phil\ShareLinks\InMemoryShareLinkStore;
use Phil\ShareLinks\InMemoryVisitStore;
use Phil\ShareLinks\NoHierarchy;
use Phil\ShareLinks\ShareLinks;
use Phil\ShareLinks\SharingAllowed;
use Phil\ShareLinks\TokenHasher;
use Phil\ShareLinksBundle\Application\Port\SharedPages;
use Phil\ShareLinksBundle\Application\Port\SubscriptionStore;
use Phil\ShareLinksBundle\Infrastructure\Doctrine\DbalDailySalts;
use Phil\ShareLinksBundle\Infrastructure\Doctrine\DbalShareLinkStore;
use Phil\ShareLinksBundle\Infrastructure\Doctrine\DbalSubscriptionStore;
use Phil\ShareLinksBundle\Infrastructure\Doctrine\DbalVisitStore;
use Phil\ShareLinksBundle\Infrastructure\Doctrine\ShareLinksSchemaListener;
use Phil\ShareLinksBundle\Infrastructure\EventDispatcher\DispatchingThresholdListener;
use Phil\ShareLinksBundle\Infrastructure\Http\ManageController;
use Phil\ShareLinksBundle\Infrastructure\Http\Pages;
use Phil\ShareLinksBundle\Infrastructure\Http\PasswordCookie;
use Phil\ShareLinksBundle\Infrastructure\Http\ShareController;
use Phil\ShareLinksBundle\Infrastructure\Http\SharedPageHeaders;
use Phil\ShareLinksBundle\Infrastructure\Http\SubscriptionController;
use Phil\ShareLinksBundle\Infrastructure\Subscription\InMemorySubscriptionStore;
use Phil\ShareLinksBundle\Infrastructure\Subscription\LinkOrigin;
use Phil\ShareLinksBundle\Infrastructure\Subscription\SubscriptionMailer;
use Phil\ShareLinksBundle\Infrastructure\Subscription\Subscriptions;
use Phil\ShareLinksBundle\Infrastructure\Subscription\SubscriptionSeal;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Wires phil/share-links into Symfony: `ShareLinks` on stores in Doctrine DBAL, the alert of a link as an event;
 * with `pages`, the routes a link opens, its password form and the headers of a shared page; with `management`, the
 * page that creates, lists and revokes the links of a resource; with `subscriptions`, the subscription of a reader to
 * the changes of what a link shares.
 *
 * ```yaml
 * phil_share_links:
 *     hierarchy: App\Sharing\DocumentTree
 *     pages:
 *         enabled: true
 *         renderer: App\Sharing\DocumentPages
 *     management: true
 *     subscriptions:
 *         sender: 'pages@example.com'
 *         public_origin: 'https://example.com'
 * ```
 *
 * @phpstan-type WebPages array{enabled: bool, renderer: ?string, password_limiter: string}
 * @phpstan-type ReaderSubscriptions array{enabled: bool, sender: ?string, public_origin: ?string, limiter: string}
 * @phpstan-type Config array{enabled: bool, secret: string, store: string, connection: string, lifetime: int, hierarchy: ?string, policy: ?string, layout: string, pages: WebPages, management: array{enabled: bool}, subscriptions: ReaderSubscriptions}
 */
final class PhilShareLinksBundle extends AbstractBundle
{
    /**
     * The rate limiter of the password form the bundle defines in FrameworkBundle: five tries in 15 minutes, by link
     * and address.
     */
    public const string PASSWORD_LIMITER = 'phil_share_links_password';

    /**
     * The rate limiter of the subscription form: five requests an hour, by link and address of the visitor, and by
     * link and email address.
     */
    public const string SUBSCRIPTION_LIMITER = 'phil_share_links_subscription';

    #[Override]
    protected string $extensionAlias = 'phil_share_links';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->scalarNode('secret')
                    ->info('The secret the keys of the tokens and of the password cookie are derived from, at least 32 bytes.')
                    ->cannotBeEmpty()
                    ->defaultValue('%kernel.secret%')
                ->end()
                ->enumNode('store')
                    ->info('Where the links, their visits and the salt of the day are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('connection')
                    ->info('The Doctrine DBAL connection of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->integerNode('lifetime')
                    ->info('How many days a link works when its owner gives no expiry.')
                    ->min(1)
                    ->max(3650)
                    ->defaultValue(30)
                ->end()
                ->scalarNode('hierarchy')
                    ->info('The service of the containers above a resource, an implementation of Phil\ShareLinks\Contract\Hierarchy; none shares no subtree.')
                    ->defaultNull()
                ->end()
                ->scalarNode('policy')
                    ->info('The service that turns sharing off for a resource or a container, an implementation of Phil\ShareLinks\Contract\SharingPolicy; none allows sharing everywhere.')
                    ->defaultNull()
                ->end()
                ->scalarNode('layout')
                    ->info('The template the pages extend, which defines the blocks "title" and "share_links".')
                    ->cannotBeEmpty()
                    ->defaultValue('@PhilShareLinks/layout.html.twig')
                ->end()
                ->arrayNode('pages')
                    ->info('The routes a link opens, its password form and the headers of a shared page.')
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('renderer')
                            ->info('The service that shows a shared resource, an implementation of Phil\ShareLinksBundle\Application\Port\SharedPages.')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('password_limiter')
                            ->info('The rate limiter factory of the password form.')
                            ->cannotBeEmpty()
                            ->defaultValue('limiter.'.self::PASSWORD_LIMITER)
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('management')
                    ->info('The page that creates, lists and revokes the links of a resource, behind the attribute PHIL_SHARE_LINKS_MANAGE.')
                    ->canBeEnabled()
                ->end()
                ->arrayNode('subscriptions')
                    ->info('The subscription of a reader to the changes of what a link shares, by email with a double opt-in; needs the pages.')
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('sender')
                            ->info('The address the emails of the subscriptions are sent from.')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('public_origin')
                            ->info('The canonical address of the site, such as https://example.com, that the links of the emails point to; null takes the host of the request, which framework.trusted_hosts must then bound. In the prod environment, the bundle refuses to boot when neither is set.')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('limiter')
                            ->info('The rate limiter factory of the subscription form.')
                            ->cannotBeEmpty()
                            ->defaultValue('limiter.'.self::SUBSCRIPTION_LIMITER)
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var Config $config */
        $builder->setParameter('phil_share_links.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();

        if ('memory' === $config['store']) {
            $services->set(InMemoryShareLinkStore::class);
            $services->alias(ShareLinkStore::class, InMemoryShareLinkStore::class)->public();
            $services->set(InMemoryVisitStore::class);
            $services->alias(VisitStore::class, InMemoryVisitStore::class)->public();
            $services->set(InMemoryDailySalts::class);
            $services->alias(DailySalts::class, InMemoryDailySalts::class);
            $services->set(InMemorySubscriptionStore::class);
            $services->alias(SubscriptionStore::class, InMemorySubscriptionStore::class)->public();
        } else {
            $connection = new Reference(\sprintf('doctrine.dbal.%s_connection', $config['connection']));
            $services->set(DbalShareLinkStore::class)->args([$connection]);
            $services->alias(ShareLinkStore::class, DbalShareLinkStore::class)->public();
            $services->set(DbalVisitStore::class)->args([$connection]);
            $services->alias(VisitStore::class, DbalVisitStore::class)->public();
            $services->set(DbalDailySalts::class)->args([$connection]);
            $services->alias(DailySalts::class, DbalDailySalts::class);
            $services->set(DbalSubscriptionStore::class)->args([$connection]);
            $services->alias(SubscriptionStore::class, DbalSubscriptionStore::class)->public();
            $services->set(ShareLinksSchemaListener::class)
                ->args([$connection])
                ->tag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $config['connection']]);
        }

        if (null === $config['hierarchy']) {
            $services->set(NoHierarchy::class);
        }

        if (null === $config['policy']) {
            $services->set(SharingAllowed::class);
        }

        $services->alias(Hierarchy::class, $config['hierarchy'] ?? NoHierarchy::class);
        $services->alias(SharingPolicy::class, $config['policy'] ?? SharingAllowed::class);
        $services->set(TokenHasher::class)->args([$config['secret']]);
        $services->set(DispatchingThresholdListener::class)->args([new Reference('event_dispatcher')]);
        $services->alias(ThresholdListener::class, DispatchingThresholdListener::class);
        $services->set(ShareLinks::class)
            ->args([
                new Reference(ShareLinkStore::class),
                new Reference(VisitStore::class),
                new Reference(DailySalts::class),
                new Reference(TokenHasher::class),
                new Reference(Hierarchy::class),
                new Reference(SharingPolicy::class),
                new Reference(ThresholdListener::class),
                new Definition(DateInterval::class, [\sprintf('P%dD', $config['lifetime'])]),
            ])
            ->public();

        if ($config['pages']['enabled'] || $config['management']['enabled']) {
            $services->set(Pages::class)->args([new Reference('twig'), $config['layout']]);
            $services->set(SharedPageHeaders::class)
                ->tag('kernel.event_listener', ['event' => KernelEvents::RESPONSE, 'method' => 'onResponse']);
        }

        if ($config['pages']['enabled']) {
            $this->wirePages($config['pages'], $config['secret'], $container);
        }

        if ($config['subscriptions']['enabled']) {
            $builder->setParameter(LinkOrigin::PARAMETER, $config['subscriptions']['public_origin']);
            $this->wireSubscriptions($config, $container);
        }

        if ($config['management']['enabled']) {
            $services->set(ManageController::class)
                ->args([
                    new Reference(ShareLinks::class),
                    new Reference('security.authorization_checker'),
                    new Reference('security.token_storage'),
                    new Reference('security.csrf.token_manager'),
                    new Reference(Pages::class),
                    new Reference('router'),
                    new Reference('clock'),
                ])
                ->public()
                ->tag('controller.service_arguments');
        }
    }

    /**
     * Refuses to boot, in the `prod` environment, when the readers subscribe and the links of their emails would take
     * the host of the request: no `subscriptions.public_origin` and no `framework.trusted_hosts`. The origin is read
     * here, once its environment variable is known.
     */
    #[Override]
    public function boot(): void
    {
        // Unset until the kernel gives the container, which it does before booting a bundle.
        $container = $this->container ?? null;

        if (!$container instanceof ContainerInterface || !$container->hasParameter(LinkOrigin::PARAMETER)) {
            return;
        }

        $origin = $container->getParameter(LinkOrigin::PARAMETER);
        $environment = $container->getParameter('kernel.environment');

        LinkOrigin::assertBound(LinkOrigin::read(\is_string($origin) ? $origin : null, true === $container->getParameter('kernel.debug')), \is_string($environment) ? $environment : '', Request::getTrustedHosts());
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('framework')) {
            $container->extension('framework', ['rate_limiter' => [
                self::PASSWORD_LIMITER => ['policy' => 'sliding_window', 'limit' => 5, 'interval' => '15 minutes'],
                self::SUBSCRIPTION_LIMITER => ['policy' => 'sliding_window', 'limit' => 5, 'interval' => '1 hour'],
            ]]);
        }
    }

    /**
     * @param WebPages $pages
     */
    private function wirePages(array $pages, string $secret, ContainerConfigurator $container): void
    {
        if (null === $pages['renderer']) {
            throw new InvalidConfigurationException('phil_share_links.pages.renderer names the service that shows a shared resource: an implementation of Phil\ShareLinksBundle\Application\Port\SharedPages.');
        }

        $services = $container->services();
        $services->alias(SharedPages::class, $pages['renderer']);
        $services->set(PasswordCookie::class)->args([$secret]);
        $services->set(ShareController::class)
            ->args([
                new Reference(ShareLinks::class),
                new Reference(ShareLinkStore::class),
                new Reference(TokenHasher::class),
                new Reference(SharedPages::class),
                new Reference(Pages::class),
                new Reference(PasswordCookie::class),
                new Reference($pages['password_limiter']),
                new Reference('router'),
                new Reference('clock'),
                new Reference('security.csrf.token_manager'),
            ])
            ->public()
            ->tag('controller.service_arguments');
    }

    /**
     * @param Config $config
     */
    private function wireSubscriptions(array $config, ContainerConfigurator $container): void
    {
        if (!$config['pages']['enabled']) {
            throw new InvalidConfigurationException('phil_share_links.subscriptions needs phil_share_links.pages: a reader subscribes from the page a link opens.');
        }

        if (null === $config['subscriptions']['sender'] || '' === $config['subscriptions']['sender']) {
            throw new InvalidConfigurationException('phil_share_links.subscriptions.sender names the address the emails of the subscriptions are sent from.');
        }

        $services = $container->services();
        $services->set(SubscriptionSeal::class)->args([$config['secret']]);
        $services->set(LinkOrigin::class)->args(['%'.LinkOrigin::PARAMETER.'%', '%kernel.debug%']);
        $services->set(SubscriptionMailer::class)->args([new Reference('mailer'), new Reference('twig'), new Reference('router'), $config['subscriptions']['sender'], new Reference(LinkOrigin::class)]);
        $services->set(Subscriptions::class)
            ->args([
                new Reference(SubscriptionStore::class),
                new Reference(ShareLinkStore::class),
                new Reference(TokenHasher::class),
                new Reference(Hierarchy::class),
                new Reference(SharingPolicy::class),
                new Reference(SubscriptionSeal::class),
                new Reference(SubscriptionMailer::class),
                new Reference('clock'),
            ])
            ->public();
        $services->set(SubscriptionController::class)
            ->args([
                new Reference(Subscriptions::class),
                new Reference(ShareLinks::class),
                new Reference(ShareLinkStore::class),
                new Reference(TokenHasher::class),
                new Reference(Pages::class),
                new Reference(PasswordCookie::class),
                new Reference($config['subscriptions']['limiter']),
                new Reference('router'),
                new Reference('clock'),
                new Reference('security.csrf.token_manager'),
            ])
            ->public()
            ->tag('controller.service_arguments');
    }
}
