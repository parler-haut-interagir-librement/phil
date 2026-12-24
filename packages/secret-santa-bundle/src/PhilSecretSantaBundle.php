<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle;

use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\SecretSanta\Drawer;
use Phil\SecretSantaBundle\Application\GiftExchanges;
use Phil\SecretSantaBundle\Application\Sealer;
use Phil\SecretSantaBundle\Domain\Contract\ExchangeRepository;
use Phil\SecretSantaBundle\Infrastructure\Doctrine\DbalExchanges;
use Phil\SecretSantaBundle\Infrastructure\Doctrine\SchemaListener;
use Phil\SecretSantaBundle\Infrastructure\InMemory\InMemoryExchanges;
use Phil\SecretSantaBundle\Infrastructure\Privacy\SecretSantaPrivacy;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The gift exchanges of phil/secret-santa in a Symfony application: the `GiftExchanges` service, its store in three
 * Doctrine DBAL tables added to the schema the ORM generates, and the secret its draws, addresses and questions are
 * sealed with.
 *
 * ```yaml
 * phil_secret_santa:
 *     store: doctrine                # or "memory" for tests
 *     secret: '%env(SECRET_SANTA_SECRET)%'
 * ```
 */
final class PhilSecretSantaBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_secret_santa';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->enumNode('store')
                    ->info('Where the exchanges are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('connection')
                    ->info('The Doctrine DBAL connection of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('secret')
                    ->info('The secret, of 32 bytes or more, the draws, addresses and questions are sealed with; changing it makes them unreadable.')
                    ->cannotBeEmpty()
                    ->defaultValue('%kernel.secret%')
                ->end()
                ->integerNode('max_questions_per_giver')
                    ->info('How many questions a giver may ask their receiver.')
                    ->min(1)
                    ->defaultValue(GiftExchanges::MAX_QUESTIONS_PER_GIVER)
                ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{enabled: bool, store: string, connection: string, secret: string, max_questions_per_giver: int} $config */
        $builder->setParameter('phil_secret_santa.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();
        $services->set('phil_secret_santa.clock', Clock::class)->factory(Clock::get(...));
        $services->set('phil_secret_santa.sealer', Sealer::class)->args([$config['secret']]);
        $services->set('phil_secret_santa.drawer', Drawer::class);

        if ('memory' === $config['store']) {
            $services->set(InMemoryExchanges::class);
            $services->alias(ExchangeRepository::class, InMemoryExchanges::class);
        } else {
            $connection = new Reference(\sprintf('doctrine.dbal.%s_connection', $config['connection']));
            $services->set(DbalExchanges::class)->args([$connection]);
            $services->alias(ExchangeRepository::class, DbalExchanges::class);

            if (class_exists(GenerateSchemaEventArgs::class)) {
                $services->set(SchemaListener::class)
                    ->args([$connection])
                    ->tag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $config['connection']]);
            }
        }

        $services->set(GiftExchanges::class)
            ->args([
                new Reference(ExchangeRepository::class),
                new Reference('phil_secret_santa.sealer'),
                new Reference('phil_secret_santa.clock'),
                new Reference('phil_secret_santa.drawer'),
                $config['max_questions_per_giver'],
            ])
            ->public();

        if (interface_exists(PersonalDataEraser::class)) {
            $services->set(SecretSantaPrivacy::class)
                ->args([new Reference(GiftExchanges::class)])
                ->tag('phil_privacy.exporter')
                ->tag('phil_privacy.eraser');
        }
    }
}
