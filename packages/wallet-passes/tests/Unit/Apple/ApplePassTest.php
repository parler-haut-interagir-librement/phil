<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Tests\Unit\Apple;

use Closure;
use DateTimeImmutable;
use LogicException;
use Phil\WalletPasses\Apple\ApplePass;
use Phil\WalletPasses\Apple\Artwork;
use Phil\WalletPasses\Apple\Field;
use Phil\WalletPasses\Apple\Fields;
use Phil\WalletPasses\Apple\PassStyle;
use Phil\WalletPasses\Apple\UpdateAddress;
use Phil\WalletPasses\Barcode;
use Phil\WalletPasses\BarcodeFormat;
use Phil\WalletPasses\Color;
use Phil\WalletPasses\Exception\PassRefused;
use Phil\WalletPasses\Tests\Unit\Fixture\Passes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ApplePass::class)]
#[CoversClass(Artwork::class)]
#[CoversClass(Field::class)]
#[CoversClass(Fields::class)]
#[CoversClass(PassStyle::class)]
#[CoversClass(UpdateAddress::class)]
final class ApplePassTest extends TestCase
{
    public function testTheQrCodeComesFirstUnlessAskedOtherwise(): void
    {
        $barcodes = [new Barcode(BarcodeFormat::Aztec, 'A'), Passes::qr('Q')];

        self::assertSame(['Q', 'A'], $this->messages(self::pass(barcodes: $barcodes)));
        self::assertSame(['A', 'Q'], $this->messages(self::pass(barcodes: $barcodes, qrFirst: false)));
    }

    public function testATicketShowsAStripOrABackground(): void
    {
        self::assertSame(['icon', 'strip'], self::pass(images: ['icon.png', 'strip.png', 'strip@2x.png'])->artwork->kinds());
        self::assertSame(['icon', 'background', 'thumbnail'], self::pass(images: ['icon.png', 'background.png', 'thumbnail@3x.png'])->artwork->kinds());
    }

    public function testTheAddressOfTheUpdatesHasNoFinalSlash(): void
    {
        $token = str_repeat('a', 16);

        self::assertSame('https://example.org/wallet', new UpdateAddress('https://example.org/wallet/', $token)->webServiceUrl);
        self::assertSame('https://example.org', new UpdateAddress('https://example.org', $token)->webServiceUrl);
        $shown = print_r(new UpdateAddress('https://example.org', $token), true);
        self::assertStringContainsString('https://example.org', $shown);
        self::assertStringNotContainsString($token, $shown);
    }

    public function testAPassIsValidAndNotSharedUnlessAskedOtherwise(): void
    {
        $pass = new ApplePass(PassStyle::EventTicket, 'a', 'Example Hall', Passes::text('Ticket', 'Billet'), [new Barcode(BarcodeFormat::Aztec, 'A'), Passes::qr('Q')], new Fields(), Artwork::of(['icon.png' => Passes::png()]));

        self::assertFalse($pass->voided);
        self::assertTrue($pass->sharingProhibited);
        self::assertSame(['Q', 'A'], $this->messages($pass));
    }

    public function testColorsEasyToReadAreAccepted(): void
    {
        self::assertNull(self::pass(background: '#ffffff', foreground: '#000000')->label);
        self::assertSame('#333333', self::pass(background: '#ffffff', foreground: '#000000', label: '#333333')->label?->toHex());
    }

    /**
     * @param list<string> $kinds
     */
    #[DataProvider('images')]
    public function testEachStyleShowsItsImages(PassStyle $style, array $kinds): void
    {
        $images = [...array_map(static fn (string $kind): string => $kind.'.png', $kinds), $kinds[0].'@2x.png'];

        self::assertSame($kinds, self::pass(style: $style, images: $images)->artwork->kinds());
    }

    /**
     * @return iterable<string, array{PassStyle, non-empty-list<string>}>
     */
    public static function images(): iterable
    {
        yield 'coupon' => [PassStyle::Coupon, ['icon', 'logo', 'strip']];
        yield 'store card' => [PassStyle::StoreCard, ['icon', 'logo', 'strip']];
        yield 'generic' => [PassStyle::Generic, ['icon', 'logo', 'thumbnail']];
        yield 'event ticket' => [PassStyle::EventTicket, ['icon', 'logo', 'background', 'thumbnail']];
    }

    public function testAnImageMayHaveTheWholeSize(): void
    {
        $image = str_pad(Passes::png(), Artwork::MAX_BYTES, "\0");

        self::assertSame(['icon.png' => $image, 'icon@2x.png' => $image, 'logo.png' => $image], Artwork::of(['icon.png' => $image, 'icon@2x.png' => $image, 'logo.png' => $image])->images);
        self::assertSame(['icon', 'logo'], Artwork::of(['icon.png' => $image, 'icon@2x.png' => $image, 'logo.png' => $image])->kinds());
    }

    public function testAFieldKeepsWhatItIsGiven(): void
    {
        $gate = Field::text('gate', Passes::text('Gate', 'Porte'), 'A', Passes::text('Gate: %@', 'Porte : %@'));
        self::assertSame(['gate', 'A', false], [$gate->key, $gate->value, $gate->inEventTimeZone]);
        self::assertSame('Porte : %@', $gate->changeMessage?->in('fr'));

        $name = Passes::text('Hall', 'Salle');
        self::assertSame($name, Field::text('hall', $name, $name)->value);

        $starts = new DateTimeImmutable('2027-01-01T10:00:00Z');
        $time = Field::dateTime('starts', $name, $starts);
        self::assertSame([$starts, true], [$time->value, $time->inEventTimeZone]);
        self::assertFalse(Field::dateTime('starts', $name, $starts, inEventTimeZone: false)->inEventTimeZone);

        $link = Field::link('site', Passes::text('Site', 'Site'), 'https://example.org/');
        self::assertSame(['https://example.org/', false], [$link->value, $link->inEventTimeZone]);
    }

    public function testTheAddressOfTheUpdatesIsNotSerialized(): void
    {
        $this->expectException(LogicException::class);

        serialize(new UpdateAddress('https://example.org', str_repeat('a', 16)));
    }

    /**
     * @param Closure(): mixed $make
     */
    #[DataProvider('refused')]
    public function testAPassIsRefused(Closure $make): void
    {
        $this->expectException(PassRefused::class);

        $make();
    }

    /**
     * @return iterable<string, array{Closure(): mixed}>
     */
    public static function refused(): iterable
    {
        yield 'no QR code' => [static fn (): ApplePass => self::pass(barcodes: [new Barcode(BarcodeFormat::Code128, '1')])];
        yield 'no icon' => [static fn (): ApplePass => self::pass(images: ['logo.png'])];
        yield 'an image with a path' => [static fn (): ApplePass => self::pass(images: ['icon.png', '../logo.png'])];
        yield 'an image that is no PNG' => [static fn (): Artwork => Artwork::of(['icon.png' => 'GIF89a'])];
        yield 'an image too large' => [static fn (): Artwork => Artwork::of(['icon.png' => Passes::png().str_repeat("\0", Artwork::MAX_BYTES)])];
        yield 'a strip and a background' => [static fn (): ApplePass => self::pass(images: ['icon.png', 'strip.png', 'background.png'])];
        yield 'an image its style does not show' => [static fn (): ApplePass => self::pass(style: PassStyle::Coupon, images: ['icon.png', 'thumbnail.png'])];
        yield 'a serial number ended by a line' => [static fn (): ApplePass => self::pass(serial: "a\n")];
        yield 'a name of organization on two lines' => [static fn (): ApplePass => new ApplePass(PassStyle::EventTicket, 'a', "Example\nHall", Passes::text('Ticket', 'Billet'), [Passes::qr()], new Fields(), Artwork::of(['icon.png' => Passes::png()]))];
        yield 'a background without its text' => [static fn (): ApplePass => self::pass(background: '#ffffff')];
        yield 'a label alone' => [static fn (): ApplePass => self::pass(label: '#000000')];
        yield 'a strip and a thumbnail' => [static fn (): ApplePass => self::pass(images: ['icon.png', 'strip.png', 'thumbnail.png'])];
        yield 'a serial number with a slash' => [static fn (): ApplePass => self::pass(serial: 'a/b')];
        yield 'a group on two lines' => [static fn (): ApplePass => self::pass(group: "a\nb")];
        yield 'a group outside event tickets' => [static fn (): ApplePass => self::pass(style: PassStyle::Generic, group: 'night')];
        yield 'an end without a start' => [static fn (): ApplePass => self::pass(until: new DateTimeImmutable('2027-01-01'))];
        yield 'an end in the second of its start' => [static fn (): ApplePass => self::pass(from: new DateTimeImmutable('2027-01-01T10:00:00.100Z'), until: new DateTimeImmutable('2027-01-01T10:00:00.900Z'))];
        yield 'a color without its background' => [static fn (): ApplePass => self::pass(foreground: '#000000')];
        yield 'a text hard to read' => [static fn (): ApplePass => self::pass(background: '#ffffff', foreground: '#999999')];
        yield 'a label hard to read' => [static fn (): ApplePass => self::pass(background: '#ffffff', foreground: '#000000', label: '#999999')];
        yield 'two fields of the same key' => [static fn (): Fields => new Fields([Field::text('a', Passes::text('A', 'A'), '1')], back: [Field::text('a', Passes::text('B', 'B'), '2')])];
        yield 'an update address in HTTP' => [static fn (): UpdateAddress => new UpdateAddress('http://example.org/wallet', str_repeat('a', 16))];
        yield 'an update address with a query' => [static fn (): UpdateAddress => new UpdateAddress('https://example.org/wallet?a=1', str_repeat('a', 16))];
        yield 'an update address with a fragment' => [static fn (): UpdateAddress => new UpdateAddress('https://example.org/wallet#a', str_repeat('a', 16))];
        yield 'a token with a space before it' => [static fn (): UpdateAddress => new UpdateAddress('https://example.org/wallet', ' '.str_repeat('a', 16))];
        yield 'a token with a space after it' => [static fn (): UpdateAddress => new UpdateAddress('https://example.org/wallet', str_repeat('a', 16).' ')];
        yield 'a token ended by a line' => [static fn (): UpdateAddress => new UpdateAddress('https://example.org/wallet', str_repeat('a', 16)."\n")];
        yield 'a key with a space before it' => [static fn (): Field => Field::text(' gate', Passes::text('Gate', 'Porte'), 'A')];
        yield 'a key with a space after it' => [static fn (): Field => Field::text('gate ', Passes::text('Gate', 'Porte'), 'A')];
        yield 'a key ended by a line' => [static fn (): Field => Field::text("gate\n", Passes::text('Gate', 'Porte'), 'A')];
        yield 'a value with a control character' => [static fn (): Field => Field::text('gate', Passes::text('Gate', 'Porte'), "A\0")];
        yield 'a token too short' => [static fn (): UpdateAddress => new UpdateAddress('https://example.org/wallet', str_repeat('a', 15))];
        yield 'a link in HTTP' => [static fn (): Field => Field::link('site', Passes::text('Site', 'Site'), 'http://example.org/')];
        yield 'a change message without its value' => [static fn (): Field => Field::text('gate', Passes::text('Gate', 'Porte'), 'A', Passes::text('Gate: %@', 'La porte a changé'))];
    }

    /**
     * @param non-empty-list<Barcode>|null $barcodes
     * @param list<string>                 $images
     */
    private static function pass(PassStyle $style = PassStyle::EventTicket, string $serial = Passes::SERIAL, ?array $barcodes = null, array $images = ['icon.png'], bool $qrFirst = true, ?string $group = null, ?DateTimeImmutable $from = null, ?DateTimeImmutable $until = null, ?string $background = null, ?string $foreground = null, ?string $label = null): ApplePass
    {
        $color = static fn (?string $hex): ?Color => null === $hex ? null : Color::fromHex($hex);

        return new ApplePass($style, $serial, 'Example Hall', Passes::text('Ticket', 'Billet'), $barcodes ?? [Passes::qr()], new Fields(), Artwork::of(array_fill_keys($images, Passes::png())), relevantFrom: $from, relevantUntil: $until, groupingIdentifier: $group, background: $color($background), foreground: $color($foreground), label: $color($label), qrFirst: $qrFirst);
    }

    /**
     * @return list<string>
     */
    private function messages(ApplePass $pass): array
    {
        return array_map(static fn (Barcode $barcode): string => $barcode->message, $pass->barcodes);
    }
}
