<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle;

use Override;
use Phil\AbandonedCartBundle\Application\AbandonedCarts;
use Phil\AbandonedCartBundle\Application\OrderEndListener;
use Phil\AbandonedCartBundle\Application\Port\ReminderSender;
use Phil\AbandonedCartBundle\Application\Port\SubjectAddresses;
use Phil\AbandonedCartBundle\Application\ReminderConsents;
use Phil\AbandonedCartBundle\Domain\Contract\ConsentLedger;
use Phil\AbandonedCartBundle\Domain\Contract\WatchedCarts;
use Phil\AbandonedCartBundle\Domain\ReminderPolicy;
use Phil\AbandonedCartBundle\Domain\SenderIdentity;
use Phil\AbandonedCartBundle\Infrastructure\Console\PurgeCommand;
use Phil\AbandonedCartBundle\Infrastructure\Console\SweepCommand;
use Phil\AbandonedCartBundle\Infrastructure\Doctrine\AbandonedCartSchemaListener;
use Phil\AbandonedCartBundle\Infrastructure\Doctrine\DbalConsentLedger;
use Phil\AbandonedCartBundle\Infrastructure\Doctrine\DbalWatchedCarts;
use Phil\AbandonedCartBundle\Infrastructure\Memory\InMemoryConsentLedger;
use Phil\AbandonedCartBundle\Infrastructure\Memory\InMemoryWatchedCarts;
use Phil\AbandonedCartBundle\Infrastructure\Notifications\NotificationsReminderSender;
use Phil\AbandonedCartBundle\Infrastructure\Privacy\AbandonedCartPrivacy;
use Phil\AbandonedCartBundle\Infrastructure\Privacy\SubjectIsAddress;
use Phil\CommerceBundle\Domain\Event\OrderCancelled;
use Phil\CommerceBundle\Domain\Event\OrderPurchased;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\NotificationsBundle\Infrastructure\Mailer\MailerChannelSender;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Psr\Clock\ClockInterface;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * One reminder of a cart left behind, only to an address that expressly consented (CASL). The application gives the
 * sender identity every commercial message shows, and either turns on the email channel of phil/notifications-bundle or
 * aliases `ReminderSender` to a service of its own; it schedules `phil:abandoned-cart:sweep` and
 * `phil:abandoned-cart:purge`. The sweep takes its own lock from a `LockFactory`, FrameworkBundle's `lock.factory` by
 * default, whose store every host that sweeps must share. With phil/privacy-bundle installed, the package answers its access and erasure requests.
 *
 * ```yaml
 * phil_abandoned_cart:
 *     sender:
 *         name: Dice Shop
 *         mailing_address: 1 Main Street, Montréal QC H2X 1Y4
 *         contact: https://shop.example/contact
 *     delay_minutes: 600
 *     notifications:
 *         enabled: true
 *         reopen_route: shop_cart_reopen
 *         unsubscribe_route: shop_cart_unsubscribe
 * ```
 *
 * @phpstan-type Config array{
 *     enabled: bool,
 *     store: string,
 *     connection: string,
 *     sender: array{name: ?string, mailing_address: ?string, contact: ?string},
 *     delay_minutes: int,
 *     window_days: int,
 *     reopen_hours: int,
 *     retention_days: int,
 *     consent_proof_years: int,
 *     lock_factory: string,
 *     privacy: array{enabled: bool},
 *     notifications: array{enabled: bool, reopen_route: ?string, unsubscribe_route: ?string, channel: string, locale: ?string},
 * }
 */
final class PhilAbandonedCartBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_abandoned_cart';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->validate()
                ->ifTrue($this->lacksSender(...))
                ->thenInvalid('A reminder names its sender (CASL): give "sender.name", "sender.mailing_address" and "sender.contact".')
            ->end()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->enumNode('store')
                    ->info('Where the watched carts and the consents are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('connection')
                    ->info('The Doctrine DBAL connection of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->arrayNode('sender')
                    ->info('Who sends the reminders, as every commercial electronic message must say.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('name')->info('The name the store does business under.')->defaultNull()->end()
                        ->scalarNode('mailing_address')->info('Its mailing address.')->defaultNull()->end()
                        ->scalarNode('contact')->info('A telephone number, an email address or a web address to reach it.')->defaultNull()->end()
                    ->end()
                ->end()
                ->integerNode('delay_minutes')
                    ->info('How long a cart is left untouched before its reminder: 30 minutes to 7 days.')
                    ->defaultValue(600)
                ->end()
                ->integerNode('window_days')
                    ->info('Past how many days untouched a cart is never reminded of: 1 to 30, longer than the delay.')
                    ->defaultValue(7)
                ->end()
                ->integerNode('reopen_hours')
                    ->info('How long the link of a reminder reopens the cart: 1 to 168 hours.')
                    ->defaultValue(48)
                ->end()
                ->integerNode('retention_days')
                    ->info('How long a reminded cart is kept, its unsubscribe link working: 60 to 3 650 days.')
                    ->defaultValue(90)
                ->end()
                ->integerNode('consent_proof_years')
                    ->info('How many years the consent history of an address is kept after its withdrawal, as the proof CASL asks of the sender: 3 to 10.')
                    ->defaultValue(ReminderPolicy::MIN_CONSENT_PROOF_YEARS)
                ->end()
                ->scalarNode('lock_factory')
                    ->info('The service id of the LockFactory the sweep takes its lock from; its store must be shared by every host that sweeps.')
                    ->cannotBeEmpty()
                    ->defaultValue('lock.factory')
                ->end()
                ->arrayNode('privacy')
                    ->info('Answers the access and erasure requests of phil/privacy-bundle, when it is installed.')
                    ->canBeDisabled()
                ->end()
                ->arrayNode('notifications')
                    ->info('Sends the reminders by the email channel of phil/notifications-bundle, instead of a ReminderSender of the application.')
                    ->canBeEnabled()
                    ->validate()
                        ->ifTrue($this->lacksRoutes(...))
                        ->thenInvalid('The reminder carries its two links: give "notifications.reopen_route" and "notifications.unsubscribe_route".')
                    ->end()
                    ->children()
                        ->scalarNode('reopen_route')->info('The route that takes the parameter "token" and reopens the cart.')->defaultNull()->end()
                        ->scalarNode('unsubscribe_route')->info('The route that takes the parameter "token" and confirms the unsubscription.')->defaultNull()->end()
                        ->scalarNode('channel')
                            ->info('"email", or "email/<transport>" for a Mailer transport of its own.')
                            ->defaultValue('email')
                            ->validate()
                                ->ifTrue(static fn (mixed $channel): bool => !\is_string($channel) || 1 !== preg_match('~^email(/[a-z0-9][a-z0-9_-]{0,63})?$~D', $channel))
                                ->thenInvalid('The channel of the reminders is "email" or "email/<transport>".')
                            ->end()
                        ->end()
                        ->scalarNode('locale')->info("The language of the reminders; the translator's when null.")->defaultNull()->end()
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
        $builder->setParameter('phil_abandoned_cart.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();

        if ('memory' === $config['store']) {
            $services->set(InMemoryWatchedCarts::class)->tag('kernel.reset', ['method' => 'reset']);
            $services->set(InMemoryConsentLedger::class)->tag('kernel.reset', ['method' => 'reset']);
            $services->alias(WatchedCarts::class, InMemoryWatchedCarts::class)->public();
            $services->alias(ConsentLedger::class, InMemoryConsentLedger::class)->public();
        } else {
            $connection = new Reference(\sprintf('doctrine.dbal.%s_connection', $config['connection']));
            $services->set(DbalWatchedCarts::class)->args([$connection]);
            $services->set(DbalConsentLedger::class)->args([$connection]);
            $services->alias(WatchedCarts::class, DbalWatchedCarts::class)->public();
            $services->alias(ConsentLedger::class, DbalConsentLedger::class)->public();
            $services->set(AbandonedCartSchemaListener::class)
                ->args([$connection])
                ->tag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $config['connection']]);
        }

        $services->set(ReminderPolicy::class)
            ->args([$config['delay_minutes'], $config['window_days'], $config['reopen_hours'], $config['retention_days'], $config['consent_proof_years']]);
        $services->set(SenderIdentity::class)
            ->args([$config['sender']['name'], $config['sender']['mailing_address'], $config['sender']['contact']]);
        $services->set(ReminderConsents::class)
            ->args([new Reference(ConsentLedger::class)])
            ->public();
        $services->set(AbandonedCarts::class)
            ->args([
                new Reference(WatchedCarts::class),
                new Reference(OrderRepository::class),
                new Reference(ReminderConsents::class),
                new Reference(ReminderSender::class),
                new Reference(SenderIdentity::class),
                new Reference($config['lock_factory']),
                new Reference(ReminderPolicy::class),
            ])
            ->public();
        $services->set(OrderEndListener::class)
            ->args([new Reference(AbandonedCarts::class)])
            ->tag('kernel.event_listener', ['event' => OrderPurchased::class])
            ->tag('kernel.event_listener', ['event' => OrderCancelled::class]);
        $services->set(SweepCommand::class)
            ->args([new Reference(AbandonedCarts::class), new Reference(ClockInterface::class)])
            ->tag('console.command', ['command' => 'phil:abandoned-cart:sweep', 'description' => 'Reminds once of each cart left untouched past the delay']);
        $services->set(PurgeCommand::class)
            ->args([new Reference(AbandonedCarts::class), new Reference(ClockInterface::class)])
            ->tag('console.command', ['command' => 'phil:abandoned-cart:purge', 'description' => 'Deletes the watched carts and the consent histories no longer needed']);

        if ($config['notifications']['enabled']) {
            if (!class_exists(MailerChannelSender::class)) {
                throw new InvalidConfigurationException('phil_abandoned_cart.notifications needs phil/notifications-bundle: run "composer require phil/notifications-bundle", or set "enabled" to false.');
            }

            $notifications = $config['notifications'];
            $services->set(NotificationsReminderSender::class)
                ->args([
                    new Reference(MailerChannelSender::class),
                    new Reference(TranslatorInterface::class),
                    new Reference(UrlGeneratorInterface::class),
                    new Reference(ClockInterface::class),
                    $notifications['reopen_route'],
                    $notifications['unsubscribe_route'],
                    $notifications['channel'],
                    $notifications['locale'],
                ]);
            $services->alias(ReminderSender::class, NotificationsReminderSender::class);
        }

        if ($config['privacy']['enabled'] && interface_exists(PersonalDataExporter::class)) {
            $services->set(SubjectIsAddress::class);
            $services->alias(SubjectAddresses::class, SubjectIsAddress::class);
            $services->set(AbandonedCartPrivacy::class)
                ->args([new Reference(SubjectAddresses::class), new Reference(WatchedCarts::class), new Reference(ConsentLedger::class), new Reference(ClockInterface::class)])
                ->tag('phil_privacy.exporter')
                ->tag('phil_privacy.eraser');
        }
    }

    /**
     * @param array{enabled: bool, reopen_route: ?string, unsubscribe_route: ?string} $notifications
     */
    private function lacksRoutes(array $notifications): bool
    {
        return $notifications['enabled'] && (null === $notifications['reopen_route'] || null === $notifications['unsubscribe_route']);
    }

    /**
     * @param array{enabled: bool, sender: array<string, ?string>} $config
     */
    private function lacksSender(array $config): bool
    {
        return $config['enabled'] && \in_array(null, $config['sender'], true);
    }
}
