<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Tests\Unit;

use Phil\WalletPasses\Barcode;
use Phil\WalletPasses\BarcodeFormat;
use Phil\WalletPasses\Color;
use Phil\WalletPasses\Exception\PassRefused;
use Phil\WalletPasses\Internal\Json;
use Phil\WalletPasses\Internal\Text;
use Phil\WalletPasses\LocalizedText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LocalizedText::class)]
#[CoversClass(Color::class)]
#[CoversClass(Barcode::class)]
#[CoversClass(Text::class)]
#[CoversClass(Json::class)]
#[CoversClass(PassRefused::class)]
final class ValuesTest extends TestCase
{
    public function testATextFallsBackToItsLanguageThenToTheDefault(): void
    {
        $text = LocalizedText::of('en', ['en' => 'Seat', 'fr' => 'Place', 'fr-BE' => 'Siège', 'pt-BR' => 'Lugar']);

        self::assertSame('Place', $text->in('fr'));
        self::assertSame('Place', $text->in('fr-CA'));
        self::assertSame('Siège', $text->in('fr-BE'));
        self::assertSame('Lugar', $text->in('pt-BR'));
        self::assertSame('Seat', $text->in('pt'));
        self::assertSame('Seat', $text->in('de'));
    }

    /**
     * @param array<string, string> $translations
     */
    #[DataProvider('refusedTexts')]
    public function testATextIsRefused(string $default, array $translations): void
    {
        $this->expectException(PassRefused::class);

        LocalizedText::of($default, $translations);
    }

    /**
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function refusedTexts(): iterable
    {
        yield 'no default' => ['en', ['fr' => 'Place']];
        yield 'a path' => ['en', ['en' => 'Seat', '../fr' => 'Place']];
        yield 'empty' => ['en', ['en' => ' ']];
        yield 'not UTF-8' => ['en', ['en' => "\xFF"]];
        yield 'a control character' => ['en', ['en' => "a\x00b"]];
        yield 'too long' => ['en', ['en' => str_repeat('é', 4097)]];
        yield 'nothing' => ['en', ['en' => '']];
        yield 'too many languages' => ['en', array_fill_keys(['en', 'fr', 'de', 'es', 'it', 'pt', 'nl', 'sv', 'da', 'fi', 'ja'], 'x')];
    }

    public function testATextHasUpToTenLanguages(): void
    {
        $texts = array_fill_keys(['en', 'fr', 'de', 'es', 'it', 'pt', 'nl', 'sv', 'da', 'fi'], 'x');

        self::assertSame($texts, LocalizedText::of('en', $texts)->translations);
    }

    public function testATextKeepsItsLines(): void
    {
        self::assertSame("a\nb\tc", Text::block("a\r\nb\tc", 'A text'));
        self::assertSame(str_repeat('é', 4096), Text::line(str_repeat('é', 4096), 'A text'));

        $this->expectExceptionObject(PassRefused::because('A text holds a control character.'));
        Text::line("a\nb", 'A text');
    }

    public function testAnAddressIsInHttps(): void
    {
        self::assertSame('https://example.org/a', Text::https('https://example.org/a', 'An address'));

        foreach (['http://example.org/' => 'An address is an HTTPS address.', 'https://' => 'An address is not a valid address.'] as $address => $message) {
            try {
                Text::https($address, 'An address');
                self::fail('The address is refused.');
            } catch (PassRefused $passRefused) {
                self::assertSame($message, $passRefused->getMessage());
            }
        }
    }

    #[DataProvider('codes')]
    public function testOnlyAPlainCodeIsTakenFromAnAnswer(string $json, ?string $code): void
    {
        self::assertSame($code, Json::text($json, ['error', 'status']));
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function codes(): iterable
    {
        yield 'a code' => ['{"error":{"status":"NOT_FOUND"}}', 'NOT_FOUND'];
        yield 'no code' => ['{"error":{}}', null];
        yield 'no object' => ['{"error":"NOT_FOUND"}', null];
        yield 'no JSON' => ['oops', null];
        yield 'a number' => ['{"error":{"status":404}}', null];
        yield 'a sentence' => ['{"error":{"status":"Not found"}}', null];
        yield 'a space before' => ['{"error":{"status":" NOT_FOUND"}}', null];
        yield 'a line after' => ['{"error":{"status":"NOT_FOUND\n"}}', null];
        yield 'values it adds' => ['{"error":{"status":"A"},"a":'.str_repeat('[', 14).str_repeat(']', 14).'}', 'A'];
        yield 'values too deep' => ['{"error":{"status":"A"},"a":'.str_repeat('[', 15).str_repeat(']', 15).'}', null];
    }

    public function testAColorIsWrittenForEachWallet(): void
    {
        $color = Color::fromHex('#0A64ff');

        self::assertSame('#0a64ff', $color->toHex());
        self::assertSame('rgb(10, 100, 255)', $color->toRgb());
    }

    public function testTheContrastIsThatOfWcag(): void
    {
        $white = Color::fromHex('#ffffff');

        self::assertEqualsWithDelta(21.0, $white->contrastWith(Color::fromHex('#000000')), 0.001);
        self::assertEqualsWithDelta(1.0, $white->contrastWith($white), 0.001);
        self::assertEqualsWithDelta(19.80, $white->contrastWith(Color::fromHex('#0a0a0a')), 0.01);
        self::assertEqualsWithDelta(4.54, Color::fromHex('#767676')->contrastWith($white), 0.01);
    }

    #[DataProvider('refusedColors')]
    public function testAColorWithoutItsSixDigitsIsRefused(string $hex): void
    {
        $this->expectException(PassRefused::class);

        Color::fromHex($hex);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedColors(): iterable
    {
        yield 'three digits' => ['#fff'];
        yield 'a space before' => [' #ffffff'];
        yield 'eight digits' => ['#ffffffff'];
        yield 'a line after' => ["#ffffff\n"];
    }

    public function testTheMessageOfABarcodeIsBounded(): void
    {
        self::assertSame(512, \strlen(new Barcode(BarcodeFormat::Qr, str_repeat('a', 512))->message));

        $this->expectException(PassRefused::class);
        new Barcode(BarcodeFormat::Qr, str_repeat('a', 513));
    }

    public function testARefusedBarcodeDoesNotSayItsMessage(): void
    {
        try {
            new Barcode(BarcodeFormat::Qr, "secret-code\xFF");
            self::fail('The barcode is refused.');
        } catch (PassRefused $passRefused) {
            self::assertStringNotContainsString('secret-code', $passRefused->getMessage());
        }
    }
}
