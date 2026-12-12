<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Application\Contract\DocumentLogos;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Receipt;
use Phil\CommerceBundle\Domain\ValueObject\Issuer;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceBundle\Infrastructure\Pdf\ConfiguredDocumentLogos;
use Phil\CommerceBundle\Infrastructure\Pdf\ReceiptPdf;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\PagedMedia\Pdf\PageSize;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The issuer's logo at the top right of a receipt, fitted into its box, and its contact lines under its address.
 */
#[CoversClass(ReceiptPdf::class)]
#[CoversClass(ConfiguredDocumentLogos::class)]
final class ReceiptLogoTest extends TestCase
{
    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-commerce-logos-'.bin2hex(random_bytes(4));
        mkdir($this->directory);
    }

    #[Override]
    protected function tearDown(): void
    {
        $files = glob($this->directory.'/*');
        array_map(unlink(...), false === $files ? [] : $files);
        rmdir($this->directory);
    }

    /**
     * A wide logo takes the box's width, a tall one its height, its top level with the top of the issuer's name.
     */
    public function testTheLogoIsFittedIntoItsBoxAtTheTopRight(): void
    {
        $wide = $this->render($this->logos(['wide' => $this->png(288, 54)]), 'wide');
        self::assertStringContainsString("q 144 0 0 27 414 723 cm /Im1 Do Q\n", $wide);
        self::assertStringContainsString('/Width 288 /Height 54', $wide);

        $tall = $this->render($this->logos(['tall' => $this->png(20, 108)]), 'tall');
        self::assertStringContainsString("q 10 0 0 54 548 696 cm /Im1 Do Q\n", $tall);

        $small = $this->render($this->logos(['small' => $this->png(36, 18)]), 'small', PageSize::a4());
        self::assertStringContainsString(\sprintf("q 108 0 0 54 %s %s cm /Im1 Do Q\n", $this->number(PageSize::a4()->width - 54 - 108), $this->number(PageSize::a4()->height - 54 + 12 - 54)), $small);
    }

    public function testAReceiptGoesWithoutALogoItsIssuerDoesNotNameOrNobodyKnows(): void
    {
        $logos = $this->logos(['main' => $this->png(10, 10)]);

        self::assertStringNotContainsString('/Im1', $this->render($logos, null));
        self::assertStringNotContainsString('/Im1', $this->render($logos, 'other'));
        self::assertStringNotContainsString('/Im1', $this->render(null, 'main'));
    }

    public function testTheContactLinesFollowTheAddressBeforeTheTaxNumbers(): void
    {
        $output = $this->render(null, null);

        self::assertSame(1, preg_match('/\(12 rue Principale\) Tj ET\nBT \/F2 10 Tf 54 (\S+) Td \(514 555-0100\) Tj ET\nBT \/F2 10 Tf 54 (\S+) Td \(kiosque.example.ca\) Tj ET\nBT \/F2 10 Tf 54 (\S+) Td \(GST 123456789 RT0001\) Tj ET/', $output, $lines));
        self::assertSame([710.0, 696.0, 682.0], [(float) $lines[1], (float) $lines[2], (float) $lines[3]]);
    }

    public function testConfiguredLogosAreReadFromTheirFiles(): void
    {
        file_put_contents($this->directory.'/main.png', 'bytes');
        $logos = new ConfiguredDocumentLogos(['main' => $this->directory.'/main.png', 'gone' => $this->directory.'/gone.png', 'folder' => $this->directory]);

        self::assertSame('bytes', $logos->logo('main'));
        self::assertNull($logos->logo('other'));
        self::assertNull(new ConfiguredDocumentLogos()->logo('main'));

        foreach (['gone' => $this->directory.'/gone.png', 'folder' => $this->directory] as $name => $path) {
            try {
                $logos->logo($name);
                self::fail('A logo whose file cannot be read was given.');
            } catch (RuntimeException $runtimeException) {
                self::assertSame(\sprintf('The file "%s" of the logo "%s" cannot be read.', $path, $name), $runtimeException->getMessage());
            }
        }
    }

    public function testAnUnreadableFileIsRefused(): void
    {
        if (0 === posix_geteuid()) {
            self::markTestSkipped('Root reads every file.');
        }

        file_put_contents($this->directory.'/locked.png', 'bytes');
        chmod($this->directory.'/locked.png', 0o000);

        $this->expectException(RuntimeException::class);

        try {
            new ConfiguredDocumentLogos(['locked' => $this->directory.'/locked.png'])->logo('locked');
        } finally {
            chmod($this->directory.'/locked.png', 0o600);
        }
    }

    private function render(?DocumentLogos $logos, ?string $logo, ?PageSize $size = null): string
    {
        $cad = Currency::of('CAD');
        $order = Order::open('A-1', $cad);
        $order->add(Sellable::of(SellableReference::of('product', 'dice'), 'Dice', Money::of(500, $cad), 'standard'), 1, Money::of(500, $cad));
        $order->place(new DateTimeImmutable('2026-12-11 UTC'));

        $issuer = Issuer::of('Le Kiosque', ['12 rue Principale'], ['GST' => '123456789 RT0001'], ['514 555-0100', 'kiosque.example.ca'], $logo);

        return $this->inflate(new ReceiptPdf(size: $size, logos: $logos)->render(Receipt::issue('R-1', $order, $issuer, new DateTimeImmutable('2026-12-11 UTC'))));
    }

    /**
     * @param array<string, string> $files logo name → bytes
     */
    private function logos(array $files): ConfiguredDocumentLogos
    {
        $paths = [];

        foreach ($files as $name => $bytes) {
            $paths[$name] = $this->directory.'/'.$name.'.png';
            file_put_contents($paths[$name], $bytes);
        }

        return new ConfiguredDocumentLogos($paths);
    }

    /**
     * An opaque grey PNG of the size given.
     */
    private function png(int $width, int $height): string
    {
        $chunk = static fn (string $type, string $data): string => pack('N', \strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $rows = str_repeat("\0".str_repeat("\x80", $width), $height);

        return "\x89PNG\r\n\x1A\n".$chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 0, 0, 0, 0)).$chunk('IDAT', (string) gzcompress($rows)).$chunk('IEND', '');
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(\sprintf('%.4F', $value), '0'), '.');
    }

    private function inflate(string $pdf): string
    {
        $readable = '';
        $at = 0;

        while (1 === preg_match('/\/Filter \/FlateDecode \/Length (\d+) >>\nstream\n/', $pdf, $match, \PREG_OFFSET_CAPTURE, $at)) {
            $start = $match[0][1] + \strlen($match[0][0]);
            $data = substr($pdf, $start, (int) $match[1][0]);
            $readable .= substr($pdf, $at, $start - $at).gzuncompress($data);
            $at = $start + \strlen($data);
        }

        return $readable.substr($pdf, $at);
    }
}
