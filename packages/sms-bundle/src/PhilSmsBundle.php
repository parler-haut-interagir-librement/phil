<?php

declare(strict_types=1);

namespace Phil\SmsBundle;

use Override;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\SmsBundle\Application\Consents;
use Phil\SmsBundle\Application\Contract\SubjectPhones;
use Phil\SmsBundle\Application\SmsReceiver;
use Phil\SmsBundle\Application\SmsSender;
use Phil\SmsBundle\Domain\Contract\ConsentStoreInterface;
use Phil\SmsBundle\Infrastructure\Doctrine\ConsentSchemaListener;
use Phil\SmsBundle\Infrastructure\Doctrine\DbalConsentStore;
use Phil\SmsBundle\Infrastructure\Memory\InMemoryConsentStore;
use Phil\SmsBundle\Infrastructure\Privacy\SmsPrivacy;
use Phil\SmsBundle\Infrastructure\Privacy\SubjectIsPhone;
use Phil\SmsBundle\Infrastructure\RemoteEvent\SmsEventConsumer;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Notifier\TexterInterface;

/**
 * Sending and receiving SMS on symfony/notifier. With phil/privacy-bundle installed, the consents are part of a person's
 * access and erasure requests.
 *
 * ```yaml
 * phil_sms:
 *     from: '+15145550100'
 *     consent_connection: default
 *     replies:
 *         stop: 'You will receive no more texts. Reply START to resume.'
 *     remote_event_consumers: [twilio]
 * ```
 */
final class PhilSmsBundle extends AbstractBundle
{
    /** The refusal of the records in memory, in the prod environment. */
    public const string MEMORY_STORE_IN_PROD = 'phil_sms: in the prod environment, the proof of consent must outlive the process. Set "consent_connection" to a Doctrine connection, such as "default", or "consent_store" to a service of ConsentStoreInterface. The records in memory are accepted outside production only.';

    #[Override]
    protected string $extensionAlias = 'phil_sms';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->validate()
                ->ifTrue(static fn (array $config): bool => null !== $config['consent_store'] && null !== $config['consent_connection'])
                ->thenInvalid('The consents are kept by a service or in a table of a connection, not both: %s given.')
            ->end()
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
                    ->info('The service of ConsentStoreInterface; with consent_connection null too, the records live in memory, refused in the prod environment.')
                    ->defaultNull()
                ->end()
                ->scalarNode('consent_connection')
                    ->info('The Doctrine connection whose table phil_sms_consent keeps the records: "default".')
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
        /** @var array{enabled: bool, from: ?string, require_mobile: bool, max_segments: int, default_region: ?string, consent_store: ?string, consent_connection: ?string, replies: array{stop: ?string, start: ?string, help: ?string}, remote_event_consumers: list<string>} $config */
        $builder->setParameter('phil_sms.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        // Read by the packages that text through symfony/notifier, such as phil/notifications-bundle.
        $builder->setParameter('phil_sms.default_region', $config['default_region']);

        $services = $container->services();

        if (null !== $config['consent_store']) {
            $services->alias(ConsentStoreInterface::class, $config['consent_store'])->public();
        } elseif (null !== $config['consent_connection']) {
            $connection = new Reference(\sprintf('doctrine.dbal.%s_connection', $config['consent_connection']));
            $services->set(DbalConsentStore::class)->args([$connection]);
            $services->alias(ConsentStoreInterface::class, DbalConsentStore::class)->public();
            $services->set(ConsentSchemaListener::class)
                ->args([$connection])
                ->tag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $config['consent_connection']]);
        } elseif ('prod' === ($builder->hasParameter('kernel.environment') ? $builder->getParameter('kernel.environment') : null)) {
            throw new InvalidConfigurationException(self::MEMORY_STORE_IN_PROD);
        } else {
            $services->set(InMemoryConsentStore::class)->tag('kernel.reset', ['method' => 'reset']);
            $services->alias(ConsentStoreInterface::class, InMemoryConsentStore::class)->public();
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

        if (interface_exists(PersonalDataEraser::class)) {
            $services->set(SubjectIsPhone::class);
            $services->alias(SubjectPhones::class, SubjectIsPhone::class);
            $services->set(SmsPrivacy::class)
                ->args([new Reference(SubjectPhones::class), $consents])
                ->tag('phil_privacy.exporter')
                ->tag('phil_privacy.eraser');
        }
    }
}
