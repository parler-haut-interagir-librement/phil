<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle;

use Override;
use Phil\AccessibilityInfoBundle\Infrastructure\DependencyInjection\AccessibilityInfoServices;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/**
 * The accessibility information of the venues and events of a Symfony application, wired from its configuration:
 *
 * ```yaml
 * phil_accessibility_info:
 *     organizer: { attribute: ROLE_ORGANIZER }
 *     access_needs: { enabled: true, kms: app.kms, key_id: access-needs }
 * ```
 *
 * The information is kept in the table `phil_accessibility_info`, the public page served at
 * `/accessibility-info/{key}` in English and `/infos-accessibilite/{key}` in French; the organisers read its gaps and
 * the needs the participants declared at `/accessibility-info/{key}/organizer`, once Symfony Security grants them the
 * attribute on the key. The needs are sealed by Symfony KeyManagement before they reach their table.
 *
 * @phpstan-import-type Config from AccessibilityInfoServices
 */
final class PhilAccessibilityInfoBundle extends AbstractBundle
{
    /** The tags phil/privacy-bundle gathers its exporters and erasers by. */
    public const string EXPORTER_TAG = 'phil_privacy.exporter';

    public const string ERASER_TAG = 'phil_privacy.eraser';

    public const string LAYOUT = '@PhilAccessibilityInfo/layout.html.twig';

    #[Override]
    protected string $extensionAlias = 'phil_accessibility_info';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->enumNode('store')->info('Where the information and the sealed needs are kept: "doctrine", tables of the connection, or "memory", for the life of the process.')->values(['doctrine', 'memory'])->defaultValue('doctrine')->end()
                ->scalarNode('connection')->info('The DBAL connection of the tables of the "doctrine" store.')->defaultValue('default')->cannotBeEmpty()->end()
                ->scalarNode('clock')->info('Service id of the PSR-20 clock that tells which disruptions are current.')->defaultValue('clock')->cannotBeEmpty()->end()
                ->scalarNode('layout')->info('The Twig layout the pages extend; it defines the "title", "head" and "content" blocks.')->defaultValue(self::LAYOUT)->cannotBeEmpty()->end()
                ->integerNode('cache_max_age')->info('The seconds browsers and shared caches may keep the public page; a disruption shows no later than that.')->min(0)->defaultValue(300)->end()
                ->arrayNode('organizer')
                    ->info('The page of the organisers.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('attribute')->info('The role, or the attribute a voter grants on the key, that opens the page.')->defaultValue('ROLE_ADMIN')->cannotBeEmpty()->end()
                    ->end()
                ->end()
                ->arrayNode('access_needs')
                    ->info('The access needs participants declare, sealed, read by the organisers alone.')
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('kms')->info('Service id of the Symfony KeyManagement data key generator that seals the needs.')->defaultNull()->end()
                        ->scalarNode('key_id')->info('The master key of the KMS that wraps the data keys.')->defaultNull()->end()
                        ->scalarNode('sealer')->info('Service id of an AccessNeedsSealer of your own, instead of the KMS.')->defaultNull()->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var Config $config */
        AccessibilityInfoServices::register($builder, $config);
    }
}
