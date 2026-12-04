<?php

declare(strict_types=1);

namespace Phil\BarcodeBundle\Tests\Functional;

use Override;
use Phil\BarcodeBundle\Application\Barcodes;
use Phil\BarcodeBundle\PhilBarcodeBundle;
use Phil\BarcodeBundle\Tests\Functional\App\Product;
use Phil\BarcodeBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Twig\Environment;

#[CoversClass(PhilBarcodeBundle::class)]
final class BarcodeBundleTest extends KernelTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    public function testTwigDrawsCodesAndTheScannerField(): void
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);
        $html = $twig->render('page.html.twig');

        self::assertStringContainsString('<div id="function"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 37.29 26.149"', $html);
        self::assertStringContainsString('<path fill="#112233"', $html);
        self::assertStringContainsString('<title>Lot 7</title>', $html);
        self::assertStringContainsString('data-controller="phil--barcode-bundle--scanner"', $html);
        self::assertStringContainsString('data-phil--barcode-bundle--scanner-prefix-value="@"', $html);
        self::assertStringContainsString('data-phil--barcode-bundle--scanner-group-separator-value="~"', $html);
        self::assertStringContainsString('data-phil--barcode-bundle--scanner-camera-value="false"', $html);
        self::assertStringContainsString('<label for="code">Article</label>', $html);
    }

    public function testTheServiceReadsWithTheConfiguredScanner(): void
    {
        $barcodes = self::getContainer()->get('test.phil_barcode.barcodes');
        self::assertInstanceOf(Barcodes::class, $barcodes);

        self::assertSame("10A\x1D21B", $barcodes->read('@10A~21B')->code);
    }

    public function testTheConstraintsSpeakFrench(): void
    {
        $validator = self::getContainer()->get('test.validator');
        self::assertInstanceOf(ValidatorInterface::class, $validator);

        self::assertCount(0, $validator->validate(new Product()));

        $violations = $validator->validate(new Product('4006381333932', '03600029145', 'café', '(10)LOT7', '978-0-306-40615-8'));
        $messages = [];

        foreach ($violations as $violation) {
            self::assertInstanceOf(ConstraintViolationInterface::class, $violation);
            $messages[$violation->getPropertyPath()] = (string) $violation->getMessage();
        }

        self::assertSame('La clé de contrôle de ce GTIN est fausse.', $messages['gtin']);
        self::assertSame('Cette valeur n’est pas un code UPC.', $messages['upc']);
        self::assertSame('Cette valeur contient des caractères qu’un Code 128 ne peut pas porter.', $messages['sku']);
        self::assertSame('Il manque l’identifiant (01) à cette chaîne d’éléments GS1.', $messages['label']);
        self::assertArrayHasKey('isbn', $messages);
    }

    public function testTheOtherMessagesInFrench(): void
    {
        $validator = self::getContainer()->get('test.validator');
        self::assertInstanceOf(ValidatorInterface::class, $validator);

        $messages = [];

        foreach ($validator->validate(new Product('123', '036000291453', 'ABCDEFGHIJK', '(17)261331')) as $violation) {
            $messages[$violation->getPropertyPath()] = (string) $violation->getMessage();
        }

        self::assertSame('Cette valeur n’est pas un GTIN de 8, 12, 13, 14 chiffres.', $messages['gtin']);
        self::assertSame('La clé de contrôle de ce code UPC est fausse.', $messages['upc']);
        self::assertSame('Cette valeur est trop longue pour un Code 128 : 10 caractères au plus.', $messages['sku']);
        self::assertSame('Cette valeur n’est pas une chaîne d’éléments GS1 valide.', $messages['label']);
    }
}
