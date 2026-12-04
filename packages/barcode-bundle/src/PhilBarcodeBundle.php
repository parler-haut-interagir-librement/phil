<?php

declare(strict_types=1);

namespace Phil\BarcodeBundle;

use Override;
use Phil\Barcode\Gs1\ElementString;
use Phil\Barcode\Scanner\ScannerInput;
use Phil\BarcodeBundle\Application\Barcodes;
use Phil\BarcodeBundle\Infrastructure\Twig\BarcodeExtension;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * phil/barcode in a Symfony application: the sizes and colours of every code, `barcode()` in Twig, the scanner field
 * `barcode_scanner()` with its Stimulus controller, the `Barcodes` service that draws codes and reads scans, and the
 * constraints `Gtin`, `Upc`, `Code128` and `Gs1`.
 *
 * ```yaml
 * phil_barcode:
 *     render:
 *         module_width: 0.33
 *     scanner:
 *         suffix_key: Enter
 * ```
 */
final class PhilBarcodeBundle extends AbstractBundle
{
    private const string COLOUR = '/^#[0-9a-fA-F]{6}$/D';

    #[Override]
    protected string $extensionAlias = 'phil_barcode';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $colour = static fn (mixed $value): bool => !\is_string($value) || 1 !== preg_match(self::COLOUR, $value);
        $short = static fn (mixed $value): bool => !\is_string($value) || \strlen($value) > 16;

        $definition->rootNode()
            ->children()
                ->arrayNode('render')
                    ->info('How codes are drawn; barcode() may override each option for one code.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->floatNode('module_width')->info('The width of the narrowest bar, in millimetres; 0.33 is the EAN nominal.')->defaultValue(0.33)->min(0.1)->max(2.0)->end()
                        ->floatNode('bar_height')->info("The height of the bars, in millimetres; null for the least the symbology's standard asks.")->defaultNull()->min(2.0)->max(200.0)->end()
                        ->integerNode('quiet_zone')->info("The light modules on each side; null for the symbology's standard.")->defaultNull()->min(0)->max(50)->end()
                        ->booleanNode('text')->info('Whether the legend is drawn.')->defaultTrue()->end()
                        ->floatNode('font_size')->info('The height of the legend, in millimetres; null for eight modules.')->defaultNull()->min(1.0)->max(20.0)->end()
                        ->scalarNode('dark')
                            ->info('The colour of the bars, #rrggbb.')
                            ->defaultValue('#000000')
                            ->validate()->ifTrue($colour)->thenInvalid('%s is not a colour written #rrggbb.')->end()
                        ->end()
                        ->scalarNode('light')
                            ->info('The colour of the background, #rrggbb.')
                            ->defaultValue('#ffffff')
                            ->validate()->ifTrue($colour)->thenInvalid('%s is not a colour written #rrggbb.')->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('scanner')
                    ->info('What the handheld scanners of the application add to each code.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('prefix')
                            ->info('What a scanner types before each code, 16 bytes at most.')
                            ->defaultValue('')
                            ->validate()->ifTrue($short)->thenInvalid('%s is not a text of 16 bytes at most.')->end()
                        ->end()
                        ->scalarNode('suffix')
                            ->info('What a scanner types after each code when its text reaches the server, 16 bytes at most.')
                            ->defaultValue('')
                            ->validate()->ifTrue($short)->thenInvalid('%s is not a text of 16 bytes at most.')->end()
                        ->end()
                        ->scalarNode('group_separator')
                            ->info('What a scanner types for the group separator of GS1 data when it cannot type byte 0x1D; empty when it can.')
                            ->defaultValue('')
                            ->validate()->ifTrue(static fn (mixed $value): bool => !\is_string($value) || \strlen($value) > 4 || 1 === preg_match('/[0-9A-Za-z]/', $value))->thenInvalid('%s is not 0 to 4 characters that are neither digits nor letters.')->end()
                        ->end()
                        ->enumNode('suffix_key')->info('The key a scanner presses after each code in the scanner field.')->values(['Enter', 'Tab'])->defaultValue('Enter')->end()
                        ->booleanNode('camera')->info("Whether the scanner field offers the camera, where the browser's Barcode Detection API reads codes.")->defaultTrue()->end()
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
        /** @var array{render: array{module_width: float, bar_height: float|null, quiet_zone: int|null, text: bool, font_size: float|null, dark: string, light: string}, scanner: array{prefix: string, suffix: string, group_separator: string, suffix_key: string, camera: bool}} $config */
        $scanner = $config['scanner'];
        $services = $container->services();

        $services->set('phil_barcode.barcodes', Barcodes::class)
            ->args([
                $config['render'],
                inline_service(ScannerInput::class)->args([$scanner['prefix'], $scanner['suffix'], '' === $scanner['group_separator'] ? ElementString::SEPARATOR : $scanner['group_separator']]),
            ]);
        $services->alias(Barcodes::class, 'phil_barcode.barcodes');

        $services->set('phil_barcode.twig_extension', BarcodeExtension::class)
            ->args([service('phil_barcode.barcodes'), ['prefix' => $scanner['prefix'], 'group_separator' => $scanner['group_separator'], 'suffix_key' => $scanner['suffix_key'], 'camera' => $scanner['camera']]])
            ->tag('twig.extension');
    }
}
