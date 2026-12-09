<?php

declare(strict_types=1);

namespace Phil\SmsBundle;

use Override;
use Phil\SmsBundle\Application\Consents;
use Phil\SmsBundle\Application\SmsReceiver;
use Phil\SmsBundle\Application\SmsSender;
use Phil\SmsBundle\Domain\Contract\ConsentStoreInterface;
use Phil\SmsBundle\Infrastructure\Memory\InMemoryConsentStore;
use Phil\SmsBundle\Infrastructure\RemoteEvent\SmsEventConsumer;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Notifier\TexterInterface;

/**
 * Sending and receiving SMS on symfony/notifier.
 *
 * ```yaml
 * phil_sms:
 *     from: '+15145550100'
 *     consent_store: App\Sms\DoctrineConsentStore
 *     replies:
 *         stop: 'You will receive no more texts. Reply START to resume.'
 *     remote_event_consumers: [twilio]
 * ```
 */
final class PhilSmsBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_sms';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->scalarNode('from')
                    ->info("The sender's number or name, or null for the transport's own.")
                    ->defaultNull()
                ->end()
                ->booleanNode('require_mobile')
                    ->info('Refuses a number its numbering plan does not give as mobile.')
                    ->defaultTrue()
                ->end()
                ->integerNode('max_segments')
                    ->info('The most segments a text sent may take.')
                    ->defaultValue(10)
                    ->min(1)
                    ->max(255)
                ->end()
                ->scalarNode('default_region')
                    ->info('The ISO 3166-1 alpha-2 country of the numbers a provider reports without their country code.')
                    ->defaultNull()
                    ->validate()
                        ->ifTrue(static fn (mixed $region): bool => null !== $region && (!\is_string($region) || 1 !== preg_match('/^[A-Z]{2}$/', $region)))
                        ->thenInvalid('The default region is an ISO 3166-1 alpha-2 code in capitals, %s given.')
                    ->end()
                ->end()
                ->scalarNode('consent_store')
                    ->info('The service of ConsentStoreInterface; null keeps the records in memory, lost at the end of the process.')
                    ->defaultNull()
                ->end()
                ->arrayNode('replies')
                    ->info('The answer to each keyword received; null sends none.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('stop')->defaultNull()->end()
                        ->scalarNode('start')->defaultNull()->end()
                        ->scalarNode('help')->defaultNull()->end()
                    ->end()
                ->end()
                ->arrayNode('remote_event_consumers')
                    ->info('The names of the webhooks of symfony/webhook whose SMS reports the bundle reads.')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{enabled: bool, from: ?string, require_mobile: bool, max_segments: int, default_region: ?string, consent_store: ?string, replies: array{stop: ?string, start: ?string, help: ?string}, remote_event_consumers: list<string>} $config */
        $builder->setParameter('phil_sms.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();

        if (null === $config['consent_store']) {
            $services->set(InMemoryConsentStore::class)->tag('kernel.reset', ['method' => 'reset']);
            $services->alias(ConsentStoreInterface::class, InMemoryConsentStore::class)->public();
        } else {
            $services->alias(ConsentStoreInterface::class, $config['consent_store'])->public();
        }

        $consents = new Reference(Consents::class);
        $texter = new Reference(TexterInterface::class);
        $events = new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE);

        $services->set('phil_sms.clock', Clock::class)->factory(Clock::get(...));
        $services->set(Consents::class)->args([new Reference(ConsentStoreInterface::class), new Reference('phil_sms.clock'), $events])->public();
        $services->set(SmsSender::class)
            ->args([$texter, $consents, $events, $config['require_mobile'], $config['max_segments'], $config['from']])
            ->public();
        $services->set(SmsReceiver::class)->args([$consents, $texter, $events, $config['replies'], $config['from']])->public();

        foreach ($config['remote_event_consumers'] as $name) {
            $services->set('phil_sms.remote_event_consumer.'.$name, SmsEventConsumer::class)
                ->args([$consents, $events, $config['default_region']])
                ->tag('remote_event.consumer', ['consumer' => $name]);
        }
    }
}
