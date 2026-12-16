<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads\Tests\Unit;

use DateTimeImmutable;
use Phil\DigitalDownloads\Delivery;
use Phil\DigitalDownloads\Email;
use Phil\DigitalDownloads\Entitlement;
use Phil\DigitalDownloads\Exception\InvalidDownload;
use Phil\DigitalDownloads\File;
use Phil\DigitalDownloads\Format;
use Phil\DigitalDownloads\Identifier;
use Phil\DigitalDownloads\Product;
use Phil\DigitalDownloads\Tests\Fixtures\Books;
use Phil\PdfWatermark\Mark;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Identifier::class)]
#[CoversClass(Email::class)]
#[CoversClass(Format::class)]
#[CoversClass(File::class)]
#[CoversClass(Product::class)]
#[CoversClass(Entitlement::class)]
#[CoversClass(Delivery::class)]
#[CoversClass(InvalidDownload::class)]
final class ValuesTest extends TestCase
{
    #[TestWith(['a'])]
    #[TestWith(['Order-2026.12:1_A'])]
    public function testAnIdentifierIsKept(string $identifier): void
    {
        self::assertSame($identifier, Identifier::check($identifier, 'an order'));
        self::assertSame(str_repeat('a', 128), Identifier::check(str_repeat('a', 128), 'an order'));
    }

    #[TestWith([''])]
    #[TestWith(['-a'])]
    #[TestWith(['a b'])]
    #[TestWith(["a\n"])]
    #[TestWith(['é'])]
    public function testAMalformedIdentifierIsRefused(string $identifier): void
    {
        $this->expectException(InvalidDownload::class);
        $this->expectExceptionMessageIs(\sprintf('"%s" is not the identifier of an order: up to 128 letters, digits, "_", ".", ":" or "-".', mb_scrub($identifier)));

        Identifier::check($identifier, 'an order');
    }

    public function testATooLongIdentifierIsRefusedAndCutInTheMessage(): void
    {
        $this->expectExceptionMessageIs('"'.str_repeat('a', 160).'" is not the identifier of a product: up to 128 letters, digits, "_", ".", ":" or "-".');

        Identifier::check(str_repeat('a', 200), 'a product');
    }

    #[TestWith([' Zoé@Example.ORG ', 'Zoé@example.org'])]
    #[TestWith(['ZOÉ@EXAMPLE.ÇA', 'ZOÉ@example.ça'])]
    #[TestWith(['a@b', 'a@b'])]
    #[TestWith(['"A@B"@C', '"A@B"@c'])]
    public function testAnAddressIsTrimmedAndOnlyItsDomainLowercased(string $email, string $normalized): void
    {
        self::assertSame($normalized, Email::normalize($email));
    }

    #[TestWith([''])]
    #[TestWith(['nobody'])]
    #[TestWith(['@example.org'])]
    #[TestWith(['zoe@'])]
    #[TestWith(['zo e@example.org'])]
    #[TestWith(["zoe@example.org\u{200B}x"])]
    #[TestWith(["zoe\u{FEFF}@example.org"])]
    #[TestWith(["zo\xE9@example.org"])]
    public function testAMalformedAddressIsRefused(string $email): void
    {
        $this->expectException(InvalidDownload::class);
        $this->expectExceptionMessageIs('A purchase is delivered to an address of the form name@domain, of 254 bytes at most.');

        Email::normalize($email);
    }

    public function testAnAddressHolds254BytesAtMost(): void
    {
        $email = str_repeat('a', 64).'@'.str_repeat('b', 189);
        self::assertSame($email, Email::normalize($email));

        $this->expectException(InvalidDownload::class);

        Email::normalize($email.'b');
    }

    public function testADomainLongerOnceLowercasedCountsItsLowercaseBytes(): void
    {
        // "İ" takes 2 bytes, and 3 in lowercase: the address is measured as it is kept.
        $email = str_repeat('a', 64).'@'.str_repeat('b', 187).'İ';
        self::assertSame(254, \strlen($email));

        $this->expectException(InvalidDownload::class);

        Email::normalize($email);
    }

    public function testAFormatKnowsWhetherItIsAPdf(): void
    {
        self::assertTrue(Books::pdf()->isPdf());
        self::assertFalse(Books::epub()->isPdf());
        self::assertSame(0, new Format('a1', str_repeat('k', 1024), 'a/b', str_repeat('é', 127).'a', 0)->bytes);
    }

    #[TestWith(['application/pdf', 'guide'])]
    #[TestWith(['application/x-pdf', 'guide'])]
    #[TestWith(['application/octet-stream', 'guide.pdf'])]
    #[TestWith(['application/octet-stream', 'Guide.PDF'])]
    public function testAPdfServedUnderAnotherTypeIsAPdf(string $mediaType, string $filename): void
    {
        self::assertTrue(new Format('pdf', 'k', $mediaType, $filename, 1)->isPdf());
    }

    #[TestWith(['application/octet-stream', 'guide.pdf.zip'])]
    #[TestWith(['application/octet-stream', 'guide.pdfx'])]
    #[TestWith(['application/octet-stream', "guide.pdf\u{A0}"])]
    #[TestWith(['application/pdfx', 'guide'])]
    public function testWhatIsNoPdfIsNoPdf(string $mediaType, string $filename): void
    {
        self::assertFalse(new Format('zip', 'k', $mediaType, $filename, 1)->isPdf());
    }

    /**
     * @return iterable<string, array{string, string, string, string, int, string}>
     */
    public static function malformedFormats(): iterable
    {
        yield 'name in capitals' => ['PDF', 'k', 'a/b', 'f', 1, '"PDF" is not a format: up to 16 lowercase letters and digits.'];
        yield 'name too long' => [str_repeat('a', 17), 'k', 'a/b', 'f', 1, '"aaaaaaaaaaaaaaaaa" is not a format: up to 16 lowercase letters and digits.'];
        yield 'name with a final line' => ["pdf\n", 'k', 'a/b', 'f', 1, "\"pdf\n\" is not a format: up to 16 lowercase letters and digits."];
        yield 'name cut in the message' => [str_repeat('a', 50), 'k', 'a/b', 'f', 1, '"'.str_repeat('a', 40).'" is not a format: up to 16 lowercase letters and digits.'];
        yield 'name empty' => ['', 'k', 'a/b', 'f', 1, '"" is not a format: up to 16 lowercase letters and digits.'];
        yield 'key empty' => ['pdf', '', 'a/b', 'f', 1, 'A storage key holds 1 to 1024 bytes, without a control character.'];
        yield 'key too long' => ['pdf', str_repeat('k', 1025), 'a/b', 'f', 1, 'A storage key holds 1 to 1024 bytes, without a control character.'];
        yield 'key with a line' => ['pdf', "k\n", 'a/b', 'f', 1, 'A storage key holds 1 to 1024 bytes, without a control character.'];
        yield 'key with a delete' => ['pdf', "k\x7F", 'a/b', 'f', 1, 'A storage key holds 1 to 1024 bytes, without a control character.'];
        yield 'media type without slash' => ['pdf', 'k', 'pdf', 'f', 1, '"pdf" is not a media type.'];
        yield 'media type with parameters' => ['pdf', 'k', 'text/plain; charset=utf-8', 'f', 1, '"text/plain; charset=utf-8" is not a media type.'];
        yield 'media type with a final line' => ['pdf', 'k', "a/b\n", 'f', 1, "\"a/b\n\" is not a media type."];
        yield 'media type in capitals' => ['pdf', 'k', 'Application/PDF', 'f', 1, '"Application/PDF" is not a media type.'];
        yield 'file name empty' => ['pdf', 'k', 'a/b', '', 1, 'A file name holds 1 to 255 bytes of UTF-8, without a slash, a backslash or a control character.'];
        yield 'file name too long' => ['pdf', 'k', 'a/b', str_repeat('a', 256), 1, 'A file name holds 1 to 255 bytes of UTF-8, without a slash, a backslash or a control character.'];
        yield 'file name with a slash' => ['pdf', 'k', 'a/b', 'a/b', 1, 'A file name holds 1 to 255 bytes of UTF-8, without a slash, a backslash or a control character.'];
        yield 'file name with a backslash' => ['pdf', 'k', 'a/b', 'a\\b', 1, 'A file name holds 1 to 255 bytes of UTF-8, without a slash, a backslash or a control character.'];
        yield 'file name with a line' => ['pdf', 'k', 'a/b', "a\nb", 1, 'A file name holds 1 to 255 bytes of UTF-8, without a slash, a backslash or a control character.'];
        yield 'file name with a delete' => ['pdf', 'k', 'a/b', "a\x7F", 1, 'A file name holds 1 to 255 bytes of UTF-8, without a slash, a backslash or a control character.'];
        yield 'file name not UTF-8' => ['pdf', 'k', 'a/b', "\xE9", 1, 'A file name holds 1 to 255 bytes of UTF-8, without a slash, a backslash or a control character.'];
        yield 'negative size' => ['pdf', 'k', 'a/b', 'f', -1, 'A file has no negative size.'];
    }

    #[DataProvider('malformedFormats')]
    public function testAMalformedFormatIsRefused(string $name, string $key, string $mediaType, string $filename, int $bytes, string $message): void
    {
        $this->expectException(InvalidDownload::class);
        $this->expectExceptionMessageIs($message);

        new Format($name, $key, $mediaType, $filename, $bytes);
    }

    public function testAMalformedFormatIsCutInTheMessage(): void
    {
        $this->expectExceptionMessageIs('"'.str_repeat('a', 80).'" is not a media type.');

        new Format('pdf', 'k', str_repeat('a', 100), 'f', 1);
    }

    public function testAFileFindsItsFormats(): void
    {
        $file = Books::guide()->files[0];

        self::assertSame(Books::epub()->key, $file->format('epub')?->key);
        self::assertNull($file->format('mp3'));
        self::assertTrue($file->forEarlierBuyers);
        self::assertFalse($file->withdrawn);
    }

    public function testAFileIsRevisedAndWithdrawn(): void
    {
        $file = new File('book', 'The guide', '1.0', [Books::pdf()], forEarlierBuyers: false);
        $revised = $file->revised('1.1', [Books::pdf('books/guide-2.pdf')]);

        self::assertSame(['book', 'The guide', '1.1', 'books/guide-2.pdf', false, false], [$revised->id, $revised->title, $revised->version, $revised->formats[0]->key, $revised->forEarlierBuyers, $revised->withdrawn]);

        $withdrawn = $revised->withdraw();

        self::assertSame(['book', 'The guide', '1.1', 'books/guide-2.pdf', false, true], [$withdrawn->id, $withdrawn->title, $withdrawn->version, $withdrawn->formats[0]->key, $withdrawn->forEarlierBuyers, $withdrawn->withdrawn]);
        self::assertTrue($withdrawn->revised('2', [Books::pdf()])->withdrawn);
    }

    public function testAFileHasTitleAndVersionAtTheirBounds(): void
    {
        $file = new File('b', str_repeat('é', 200), str_repeat('v', 64), [Books::pdf()]);

        self::assertSame(200, mb_strlen($file->title));
        self::assertSame('Prix 10 €', new File('b', 'Prix 10 €', '1 €', [Books::pdf()])->title);
    }

    /**
     * @return iterable<string, array{string, string, list<Format>, string}>
     */
    public static function malformedFiles(): iterable
    {
        yield 'empty title' => [' ', '1', [Books::pdf()], 'The title of a file holds 1 to 200 characters, without a control character.'];
        yield 'long title' => [str_repeat('a', 201), '1', [Books::pdf()], 'The title of a file holds 1 to 200 characters, without a control character.'];
        yield 'title with a line' => ["a\nb", '1', [Books::pdf()], 'The title of a file holds 1 to 200 characters, without a control character.'];
        yield 'title not UTF-8' => ["\xE9", '1', [Books::pdf()], 'The title of a file holds 1 to 200 characters, without a control character.'];
        yield 'empty version' => ['a', '', [Books::pdf()], 'The version of a file holds 1 to 64 characters, without a control character.'];
        yield 'long version' => ['a', str_repeat('1', 65), [Books::pdf()], 'The version of a file holds 1 to 64 characters, without a control character.'];
        yield 'no format' => ['a', '1', [], 'File b needs one format at least, each of its own name.'];
        yield 'two formats of one name' => ['a', '1', [Books::pdf(), Books::pdf('other.pdf')], 'File b needs one format at least, each of its own name.'];
    }

    /**
     * @param list<Format> $formats
     */
    #[DataProvider('malformedFiles')]
    public function testAMalformedFileIsRefused(string $title, string $version, array $formats, string $message): void
    {
        $this->expectException(InvalidDownload::class);
        $this->expectExceptionMessageIs($message);

        new File('b', $title, $version, $formats);
    }

    public function testAFileHasAnIdentifier(): void
    {
        $this->expectException(InvalidDownload::class);

        new File('', 'a', '1', [Books::pdf()]);
    }

    public function testAProductFindsItsFilesAndThoseOnSale(): void
    {
        $guide = Books::guide();
        $product = new Product('guide', [$guide->files[0]->withdraw(), $guide->files[1]]);

        self::assertSame('map', $product->file('map')?->id);
        self::assertNull($product->file('poster'));
        self::assertSame(['map'], $product->onSale());
        self::assertSame(['book', 'map'], Books::guide()->onSale());
        self::assertFalse($product->watermark);
        self::assertFalse($product->free);
        self::assertTrue(Books::guide(true)->watermark);
    }

    public function testAFreeProductIsStampedUnlessItSaysOtherwise(): void
    {
        self::assertTrue(Books::sample()->free);
        self::assertTrue(Books::sample()->watermark);
        self::assertFalse(Books::sample(false)->watermark);
        self::assertFalse(Books::guide()->watermark);
        self::assertFalse(Books::guide(false)->watermark);
    }

    public function testAProductHasEachFileOnce(): void
    {
        $this->expectException(InvalidDownload::class);
        $this->expectExceptionMessageIs('Product guide has two files of the same identifier.');

        new Product('guide', [Books::guide()->files[0], Books::guide()->files[0]]);
    }

    public function testAProductHasAnIdentifier(): void
    {
        $this->expectException(InvalidDownload::class);

        new Product('a b', []);
    }

    public function testARightCoversItsFilesAndTheUpdatesForEarlierBuyers(): void
    {
        $right = new Entitlement('id', 'a@b', 'o', 'guide', ['book'], null, new DateTimeImmutable());
        $book = Books::guide()->files[0];

        self::assertTrue($right->covers($book));
        self::assertTrue($right->covers($book->withdraw()), 'a file it was granted with, withdrawn since');
        self::assertTrue($right->covers(new File('extra', 'Extra', '1', [Books::pdf()])), 'a file added since');
        self::assertFalse($right->covers(new File('extra', 'Extra', '1', [Books::pdf()], forEarlierBuyers: false)), 'a file kept for later buyers');
        self::assertFalse($right->covers(new File('extra', 'Extra', '1', [Books::pdf()])->withdraw()), 'a file added and withdrawn since');
        self::assertSame(['book', 'map'], array_map(static fn (File $file): string => $file->id, $right->filesOf(Books::guide())));
        self::assertSame(['map'], array_map(static fn (File $file): string => $file->id, $right->filesOf(new Product('guide', [new File('x', 'X', '1', [Books::pdf()], false), Books::guide()->files[1]]))));
        self::assertFalse($right->isRevoked());
        self::assertTrue(new Entitlement('id', 'a@b', 'o', 'guide', ['book'], null, new DateTimeImmutable(), new DateTimeImmutable())->isRevoked());
    }

    public function testADeliveryHasAKeyForItsBytes(): void
    {
        $right = new Entitlement('id', 'a@b', 'o', 'guide', ['book'], null, new DateTimeImmutable());
        $file = Books::guide()->files[0];
        $plain = new Delivery($right, $file, Books::pdf(), null);
        $marked = new Delivery($right, $file, Books::pdf(), Mark::of('Zoé · o'));

        self::assertSame(hash('sha256', "books/guide-1.pdf\x001.0\x00"), $plain->cacheKey());
        self::assertSame(hash('sha256', "books/guide-1.pdf\x001.0\x00Zoé · o"), $marked->cacheKey());
    }
}
