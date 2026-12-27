<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle;

use Override;
use Phil\AccessibilityCheck\AccessibilityChecker;
use Phil\LivePreviewBundle\Infrastructure\Check\TitlePreviewCheck;
use Phil\LivePreviewBundle\Infrastructure\DependencyInjection\LivePreviewServices;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/**
 * A content shown beside its form while it is edited: the targets of the application rendered with the input of the
 * form, their HTML replaced in place with Turbo morphing, at the size of a device or in a window of its own, with
 * checks of the page and a way back from an element to its field.
 */
final class PhilLivePreviewBundle extends AbstractBundle
{
    public const string CONTROLLERS_DIR = __DIR__.'/../assets/src';

    public const string STYLES_DIR = __DIR__.'/../assets/styles';

    /** What the voters are asked for by default: the right to edit. */
    public const string ATTRIBUTE = 'EDIT';

    /** How long the panel waits after the last change before it asks for a preview, by default, in milliseconds. */
    public const int DEBOUNCE = 400;

    /** How much input a preview reads, by default: 1 MiB. */
    public const int MAX_BYTES = 1_048_576;

    /** How many fields a preview reads, by default. */
    public const int MAX_FIELDS = 2000;

    /** The sizes the panel offers by default, in CSS pixels. */
    public const array DEVICES = [
        'phone' => ['label' => null, 'width' => 390, 'height' => 844],
        'tablet' => ['label' => null, 'width' => 820, 'height' => 1180],
        'desktop' => ['label' => null, 'width' => 1280, 'height' => 800],
    ];

    #[Override]
    protected string $extensionAlias = 'phil_live_preview';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->scalarNode('attribute')
                    ->info('The attribute the voters of the application are asked for: the right to edit a content by default, or to read it.')
                    ->cannotBeEmpty()
                    ->defaultValue(self::ATTRIBUTE)
                ->end()
                ->integerNode('debounce')
                    ->info('How long the panel waits after the last change before it asks for a preview, in milliseconds.')
                    ->min(100)
                    ->max(10000)
                    ->defaultValue(self::DEBOUNCE)
                ->end()
                ->integerNode('max_bytes')
                    ->info('How much input a preview reads, in bytes.')
                    ->min(1024)
                    ->max(16777216)
                    ->defaultValue(self::MAX_BYTES)
                ->end()
                ->integerNode('max_fields')
                    ->info('How many fields a preview reads.')
                    ->min(1)
                    ->max(10000)
                    ->defaultValue(self::MAX_FIELDS)
                ->end()
                ->arrayNode('devices')
                    ->info('The sizes the panel offers besides the whole width, by name; they replace the default ones.')
                    ->useAttributeAsKey('name')
                    ->defaultValue(self::DEVICES)
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('label')
                                ->info('What the panel calls it; null for the name, translated for phone, tablet and desktop.')
                                ->defaultNull()
                            ->end()
                            ->integerNode('width')->isRequired()->min(120)->max(7680)->end()
                            ->integerNode('height')->isRequired()->min(120)->max(7680)->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('checks')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('accessibility')
                            ->info('Whether the panel lists what phil/accessibility-check finds; by default, when it is installed.')
                            ->defaultValue(class_exists(AccessibilityChecker::class))
                        ->end()
                        ->arrayNode('title')
                            ->info('The check of the length of the title of the page, in characters.')
                            ->canBeDisabled()
                            ->validate()
                                ->ifTrue(static fn (array $title): bool => $title['min'] > $title['max'])
                                ->thenInvalid('The shortest title expected is longer than the longest one: %s.')
                            ->end()
                            ->children()
                                ->integerNode('min')->min(1)->max(1000)->defaultValue(TitlePreviewCheck::MIN_LENGTH)->end()
                                ->integerNode('max')->min(1)->max(1000)->defaultValue(TitlePreviewCheck::MAX_LENGTH)->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        // The controller and the stylesheet, for AssetMapper to serve, when its bundle is registered.
        if ($builder->hasExtension('asset_mapper')) {
            $container->extension('asset_mapper', ['paths' => [
                self::CONTROLLERS_DIR => '@phil/live-preview-bundle',
                self::STYLES_DIR => 'phil-live-preview',
            ]]);
        }
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{enabled: bool, attribute: string, debounce: int, max_bytes: int, max_fields: int, devices: array<string, array{label: ?string, width: int, height: int}>, checks: array{accessibility: bool, title: array{enabled: bool, min: int, max: int}}} $config */
        $builder->setParameter('phil_live_preview.enabled', $config['enabled']);

        if ($config['enabled']) {
            LivePreviewServices::register($builder, $config);
        }
    }
}
