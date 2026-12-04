<?php

declare(strict_types=1);

namespace Phil\BarcodeBundle\Tests\Unit;

use Phil\Barcode\Scanner\ScannerInput;
use Phil\BarcodeBundle\Application\Barcodes;
use Phil\BarcodeBundle\Infrastructure\Twig\BarcodeExtension;
use Phil\BarcodeBundle\PhilBarcodeBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilBarcodeBundle::class)]
final class PhilBarcodeBundleTest extends TestCase
{
    public function testTheDefaults(): void
    {
        $container = $this->load([]);
        $barcodes = $container->getDefinition('phil_barcode.barcodes');

        self::assertSame(Barcodes::class, $barcodes->getClass());
        self::assertSame(['module_width' => 0.33, 'bar_height' => null, 'quiet_zone' => null, 'text' => true, 'font_size' => null, 'dark' => '#000000', 'light' => '#ffffff'], $barcodes->getArgument(0));
        $scanner = $barcodes->getArgument(1);
        self::assertInstanceOf(Definition::class, $scanner);
        self::assertSame(ScannerInput::class, $scanner->getClass());
        self::assertSame(['', '', "\x1D"], $scanner->getArguments());
        self::assertSame('phil_barcode.barcodes', (string) $container->getAlias(Barcodes::class));

        $twig = $container->getDefinition('phil_barcode.twig_extension');
        self::assertSame(BarcodeExtension::class, $twig->getClass());
        self::assertInstanceOf(Reference::class, $twig->getArgument(0));
        self::assertSame('phil_barcode.barcodes', (string) $twig->getArgument(0));
        self::assertSame(['prefix' => '', 'group_separator' => '', 'suffix_key' => 'Enter', 'camera' => true], $twig->getArgument(1));
        self::assertTrue($twig->hasTag('twig.extension'));
    }

    public function testTheOptions(): void
    {
        $container = $this->load([[
            'render' => ['module_width' => 0.264, 'bar_height' => 15.0, 'quiet_zone' => 12, 'text' => false, 'font_size' => 2.0, 'dark' => '#112233', 'light' => '#FFEEDD'],
            'scanner' => ['prefix' => '@', 'suffix' => "\r", 'group_separator' => '~', 'suffix_key' => 'Tab', 'camera' => false],
        ]]);

        self::assertSame(['module_width' => 0.264, 'bar_height' => 15.0, 'quiet_zone' => 12, 'text' => false, 'font_size' => 2.0, 'dark' => '#112233', 'light' => '#FFEEDD'], $container->getDefinition('phil_barcode.barcodes')->getArgument(0));
        $scanner = $container->getDefinition('phil_barcode.barcodes')->getArgument(1);
        self::assertInstanceOf(Definition::class, $scanner);
        self::assertSame(['@', "\r", '~'], $scanner->getArguments());
        self::assertSame(['prefix' => '@', 'group_separator' => '~', 'suffix_key' => 'Tab', 'camera' => false], $container->getDefinition('phil_barcode.twig_extension')->getArgument(1));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalid(): iterable
    {
        yield 'a module too narrow' => [['render' => ['module_width' => 0.09]]];
        yield 'a module too wide' => [['render' => ['module_width' => 2.1]]];
        yield 'bars too short' => [['render' => ['bar_height' => 1.9]]];
        yield 'bars too high' => [['render' => ['bar_height' => 200.1]]];
        yield 'a negative quiet zone' => [['render' => ['quiet_zone' => -1]]];
        yield 'a quiet zone too wide' => [['render' => ['quiet_zone' => 51]]];
        yield 'a font too small' => [['render' => ['font_size' => 0.9]]];
        yield 'a font too large' => [['render' => ['font_size' => 20.1]]];
        yield 'a dark colour by name' => [['render' => ['dark' => 'black']]];
        yield 'a light colour of three digits' => [['render' => ['light' => '#fff']]];
        yield 'a light colour that is no text' => [['render' => ['light' => 12]]];
        yield 'a prefix too long' => [['scanner' => ['prefix' => str_repeat('x', 17)]]];
        yield 'a suffix too long' => [['scanner' => ['suffix' => str_repeat('x', 17)]]];
        yield 'a prefix that is no text' => [['scanner' => ['prefix' => []]]];
        yield 'a stand-in of a letter' => [['scanner' => ['group_separator' => 'G']]];
        yield 'a stand-in of a digit' => [['scanner' => ['group_separator' => '1']]];
        yield 'a stand-in too long' => [['scanner' => ['group_separator' => '~~~~~']]];
        yield 'a stand-in that is no text' => [['scanner' => ['group_separator' => 1.5]]];
        yield 'another suffix key' => [['scanner' => ['suffix_key' => 'Space']]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalid')]
    public function testAnInvalidOptionIsRefused(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->load([$config]);
    }

    public function testTheEdgesAreAccepted(): void
    {
        $container = $this->load([[
            'render' => ['module_width' => 2.0, 'bar_height' => 200.0, 'quiet_zone' => 50, 'font_size' => 20.0],
            'scanner' => ['prefix' => str_repeat('x', 16), 'suffix' => str_repeat('y', 16), 'group_separator' => '^]~~'],
        ]]);

        $render = $container->getDefinition('phil_barcode.barcodes')->getArgument(0);
        self::assertIsArray($render);
        self::assertSame(2.0, $render['module_width']);

        $low = $this->load([['render' => ['module_width' => 0.1, 'bar_height' => 2.0, 'quiet_zone' => 0, 'font_size' => 1.0], 'scanner' => ['suffix_key' => 'Tab']]]);
        $render = $low->getDefinition('phil_barcode.barcodes')->getArgument(0);
        self::assertIsArray($render);
        self::assertSame(0, $render['quiet_zone']);
        $field = $low->getDefinition('phil_barcode.twig_extension')->getArgument(1);
        self::assertIsArray($field);
        self::assertSame('Tab', $field['suffix_key']);

        $enter = $this->load([['scanner' => ['suffix_key' => 'Enter']]])->getDefinition('phil_barcode.twig_extension')->getArgument(1);
        self::assertIsArray($enter);
        self::assertSame('Enter', $enter['suffix_key']);
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_barcode', $this->extension()->getAlias());
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    private function load(array $configs): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilBarcodeBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
