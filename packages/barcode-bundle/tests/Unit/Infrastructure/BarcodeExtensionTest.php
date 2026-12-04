<?php

declare(strict_types=1);

namespace Phil\BarcodeBundle\Tests\Unit\Infrastructure;

use Phil\Barcode\Exception\InvalidOption;
use Phil\BarcodeBundle\Application\Barcodes;
use Phil\BarcodeBundle\Infrastructure\Twig\BarcodeExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;

#[CoversClass(BarcodeExtension::class)]
final class BarcodeExtensionTest extends TestCase
{
    private const array DEFAULTS = ['module_width' => 0.33, 'bar_height' => null, 'quiet_zone' => null, 'text' => true, 'font_size' => null, 'dark' => '#000000', 'light' => '#ffffff'];

    public function testTheFunctionAndTheFilterPrintTheSvgAsItIs(): void
    {
        $twig = $this->twig([
            'function' => "{{ barcode('4006381333931') }}",
            'filter' => "{{ code|barcode('gs1-128', {text: true}) }}",
        ]);

        self::assertStringStartsWith('<svg xmlns="http://www.w3.org/2000/svg"', $twig->render('function'));
        $svg = $twig->render('filter', ['code' => '(10)<b>']);
        self::assertStringContainsString('<title>GS1-128 (10)&lt;b&gt;</title>', $svg);
        self::assertStringNotContainsString('<b>', $svg);
    }

    public function testTheScannerFieldCarriesTheConfiguredScanner(): void
    {
        $twig = $this->twig(['field' => "{{ barcode_scanner('code') }}"], ['prefix' => '@"', 'group_separator' => '~', 'suffix_key' => 'Tab', 'camera' => false]);
        $html = $twig->render('field');

        self::assertStringContainsString('data-controller="phil--barcode-bundle--scanner"', $html);
        self::assertStringContainsString('data-phil--barcode-bundle--scanner-prefix-value="@&quot;"', $html);
        self::assertStringContainsString('data-phil--barcode-bundle--scanner-group-separator-value="~"', $html);
        self::assertStringContainsString('data-phil--barcode-bundle--scanner-suffix-key-value="Tab"', $html);
        self::assertStringContainsString('data-phil--barcode-bundle--scanner-camera-value="false"', $html);
        self::assertStringContainsString('data-phil--barcode-bundle--scanner-submit-value="false"', $html);
        self::assertStringContainsString('<label for="code">Scan a code</label>', $html);
        self::assertStringContainsString('id="code" name="code"', $html);
        self::assertStringContainsString('aria-describedby="code-status"', $html);
        self::assertStringContainsString('<p id="code-status" role="status" aria-live="polite"', $html);
        self::assertStringContainsString('>Scan with the camera</button>', $html);
        self::assertStringContainsString('data-phil--barcode-bundle--scanner-announcement-value="Code read: %code%"', $html);
        self::assertStringContainsString('data-phil--barcode-bundle--scanner-camera-error-value="The camera could not be opened."', $html);
        self::assertStringContainsString('data-phil--barcode-bundle--scanner-stop-label-value="Stop the camera"', $html);
    }

    public function testTheFieldsOwnTexts(): void
    {
        $twig = $this->twig(['field' => "{{ barcode_scanner('order[code]', {label: 'Article <b>', submit: true, camera: true, announcement: 'Lu : %code%', camera_error: 'E', start_label: 'Go', stop_label: 'Stop', id: null}) }}"], ['prefix' => '', 'group_separator' => '', 'suffix_key' => 'Enter', 'camera' => false]);
        $html = $twig->render('field');

        self::assertStringContainsString('<label for="order[code]">Article &lt;b&gt;</label>', $html);
        self::assertStringContainsString('data-phil--barcode-bundle--scanner-submit-value="true"', $html);
        self::assertStringContainsString('data-phil--barcode-bundle--scanner-camera-value="true"', $html);
        self::assertStringContainsString('-announcement-value="Lu : %code%"', $html);
        self::assertStringContainsString('-camera-error-value="E"', $html);
        self::assertStringContainsString('>Go</button>', $html);
        self::assertStringContainsString('-stop-label-value="Stop"', $html);
        self::assertStringContainsString('id="sku"', $this->twig(['f' => "{{ barcode_scanner('code', {id: 'sku'}) }}"])->render('f'));
    }

    public function testTheDefaultScannerOffersTheCamera(): void
    {
        $html = $this->twig(['f' => "{{ barcode_scanner('code') }}"])->render('f');

        self::assertStringContainsString('-camera-value="true"', $html);
        self::assertStringContainsString('-suffix-key-value="Enter"', $html);
    }

    public function testAnUnknownFieldOptionIsRefused(): void
    {
        try {
            $this->twig(['f' => "{{ barcode_scanner('code', {lable: 'x'}) }}"])->render('f');
            self::fail('An unknown option was accepted.');
        } catch (RuntimeError $runtimeError) {
            self::assertInstanceOf(InvalidOption::class, $runtimeError->getPrevious());
            self::assertStringContainsString('got lable', $runtimeError->getPrevious()->getMessage());
        }
    }

    /**
     * @param array<string, string>                                                                 $templates
     * @param array{prefix: string, group_separator: string, suffix_key: string, camera: bool}|null $scanner
     */
    private function twig(array $templates, ?array $scanner = null): Environment
    {
        $files = new FilesystemLoader();
        $files->addPath(\dirname(__DIR__, 3).'/templates', 'PhilBarcode');

        $twig = new Environment(new ChainLoader([new ArrayLoader($templates), $files]), ['strict_variables' => true]);
        $barcodes = new Barcodes(self::DEFAULTS);
        $twig->addExtension(null === $scanner ? new BarcodeExtension($barcodes) : new BarcodeExtension($barcodes, $scanner));

        return $twig;
    }

    public function testTheMessageListsTheFieldOptions(): void
    {
        try {
            $this->twig(['f' => "{{ barcode_scanner('code', {lable: 'x'}) }}"])->render('f');
            self::fail('An unknown option was accepted.');
        } catch (RuntimeError $runtimeError) {
            self::assertSame('The option of a scanner field must be one of id, label, submit, camera, announcement, camera_error, start_label, stop_label; got lable.', $runtimeError->getPrevious()?->getMessage());
        }
    }

    public function testAnOptionLeftNullKeepsItsDefault(): void
    {
        $html = $this->twig(['f' => "{{ barcode_scanner('code', {label: null, start_label: null}) }}"])->render('f');

        self::assertStringContainsString('<label for="code">Scan a code</label>', $html);
        self::assertStringContainsString('>Scan with the camera</button>', $html);
    }
}
