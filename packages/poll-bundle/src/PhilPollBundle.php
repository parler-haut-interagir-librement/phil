<?php

declare(strict_types=1);

namespace Phil\PollBundle;

use Override;
use Phil\PollBundle\Infrastructure\DependencyInjection\KitSubdirectoryPass;
use Phil\PollBundle\Infrastructure\DependencyInjection\PollServices;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/**
 * The voting engine of phil/poll for an application: polls and their ballots kept with Doctrine, anonymous or not,
 * the application's policy asked before every action, its own counting methods beside the library's and the single
 * transferable vote, and the results counted on demand and kept until the next ballot. The tables are mapped for
 * Doctrine. The templates draw their parts with recipes of the PHIL UX kit installed by the Symfony UX Toolkit.
 */
final class PhilPollBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_poll';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->enumNode('store')
                    ->info('Where polls and ballots are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('entity_manager')
                    ->info('The Doctrine entity manager of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('policy')
                    ->info('The service, a PollPolicy, that says who may create polls, vote and manage them; by default everyone may vote and the creator manages.')
                    ->defaultNull()
                ->end()
                ->arrayNode('results_cache')
                    ->info('Where counts are kept until the next ballot; none by default, every count reading every ballot.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('pool')
                            ->info('The cache pool, a Symfony\\Contracts\\Cache\\CacheInterface such as "cache.app"; null keeps no count.')
                            ->defaultNull()
                        ->end()
                        ->integerNode('lifetime')
                            ->info('The seconds a count is kept at most.')
                            ->min(1)
                            ->defaultValue(3600)
                        ->end()
                    ->end()
                ->end()
                ->scalarNode('kit_subdirectory')
                    ->info('Where the recipes of the kit are, under the components directory; the subdirectory of "ux_toolkit" when null. To set in an environment without the Toolkit.')
                    ->defaultNull()
                ->end()
                ->arrayNode('privacy')
                    ->info('The export and the erasure through phil/privacy-bundle.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('account_kind')
                            ->info('The kind of the references of the members when the data subjects are named by their identifier alone.')
                            ->defaultValue('user')
                            ->validate()->ifTrue(static fn (mixed $kind): bool => !\is_string($kind) || 1 !== preg_match('/^[a-z][a-z0-9_.-]{0,63}$/D', $kind))->thenInvalid('A kind is 1 to 64 lower-case letters, digits, "_", "." or "-", starting with a letter; %s is not.')->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
        $container->addCompilerPass(new KitSubdirectoryPass());
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('doctrine')) {
            $container->extension('doctrine', ['orm' => ['mappings' => ['PhilPollBundle' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Domain/Model',
                'prefix' => 'Phil\PollBundle\Domain\Model',
            ]]]]);
        }
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{store: string, entity_manager: string, policy: ?string, results_cache: array{pool: ?string, lifetime: int}, kit_subdirectory: ?string, privacy: array{account_kind: string}} $config */
        PollServices::register($builder, $config);
    }
}
