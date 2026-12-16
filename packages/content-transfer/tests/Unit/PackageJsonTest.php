<?php

declare(strict_types=1);

namespace Phil\ContentTransfer\Tests\Unit;

use DateTimeImmutable;
use Phil\ContentTransfer\Exception\InvalidPackage;
use Phil\ContentTransfer\Exception\InvalidTransfer;
use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\Origin;
use Phil\ContentTransfer\PackageJson;
use Phil\ContentTransfer\Tests\Unit\Fixture\Samples;
use Phil\ContentTransfer\TransferPackage;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PackageJson::class)]
#[CoversClass(InvalidPackage::class)]
final class PackageJsonTest extends TestCase
{
    public function testAPackageReadsBackAsItWasWritten(): void
    {
        $package = Samples::package();
        $json = PackageJson::encode($package);

        self::assertEquals($package, PackageJson::decode($json));
        self::assertStringStartsWith('{"format":"phil-content-transfer","version":1,"origin":{"id":"site.example","bases":["https://site.example"]},"exportedAt":"2026-12-05T10:00:00+00:00","roots":[{"kind":"page","id":"1"}],"items":[{"kind":"page","id":"1","url":"https://site.example/p/1","fields":{"title":"Le donjon",', $json);
        self::assertStringContainsString('{"kind":"author","id":"ana","fields":{"handle":"ana","name":"Ana"},"references":[]}', $json);
        self::assertStringContainsString('"file":{"name":"plan.png","mediaType":"image/png","size":12,"sha256":"'.hash('sha256', Samples::PICTURE).'"}', $json);
        self::assertStringEndsWith('"media":{"'.hash('sha256', Samples::PICTURE).'":"'.sodium_bin2base64(Samples::PICTURE, \SODIUM_BASE64_VARIANT_ORIGINAL).'"}}', $json);
    }

    public function testEmptyFieldsAndMediaAreObjectsAndFloatsKeepTheirFraction(): void
    {
        $package = new TransferPackage(new Origin('dev', ['http://localhost:8000'], true), new DateTimeImmutable('2026-12-05T10:00:00-05:00'), [new ItemRef('page', '1')], [
            new Item(new ItemRef('page', '1'), ['ratio' => 1.0, 'list' => [1, 2], 'name' => 'é'], [], 'http://localhost:8000/p/1'),
        ]);
        $json = PackageJson::encode($package);

        self::assertStringContainsString('"fields":{"ratio":1.0,"list":[1,2]', $json);
        self::assertStringContainsString('"media":{}', $json);
        self::assertStringContainsString('"exportedAt":"2026-12-05T10:00:00-05:00"', $json);
        self::assertEquals($package, PackageJson::decode($json, true));
        self::assertStringContainsString('"items":[{"kind":"page","id":"1","fields":{},"references":[]}]', PackageJson::encode(new TransferPackage(Samples::origin(), new DateTimeImmutable('2026-12-05T10:00:00+00:00'), [new ItemRef('page', '1')], [new Item(new ItemRef('page', '1'))])));

        $this->expectException(InvalidPackage::class);
        $this->expectExceptionMessageIsOrContains('A base address is an absolute http or https address');

        PackageJson::decode($json);
    }

    public function testATooLargeDocumentIsRefusedBeforeItIsRead(): void
    {
        $json = PackageJson::encode(Samples::package());
        self::assertEquals(Samples::package(), PackageJson::decode($json, false, \strlen($json)));

        $this->expectException(InvalidPackage::class);
        $this->expectExceptionMessageIsOrContains('A package is '.(\strlen($json) - 1).' bytes at most.');

        PackageJson::decode($json, false, \strlen($json) - 1);
    }

    public function testADocumentLargerThanItsReaderReadsIsNeverWritten(): void
    {
        $json = PackageJson::encode(Samples::package());
        self::assertSame($json, PackageJson::encode(Samples::package(), \strlen($json)));

        $this->expectExceptionObject(InvalidTransfer::because('A package is '.(\strlen($json) - 1).' bytes at most.'));

        PackageJson::encode(Samples::package(), \strlen($json) - 1);
    }

    public function testTheDefaultLimitIsSixtyFourMebibytes(): void
    {
        $this->expectException(InvalidPackage::class);
        $this->expectExceptionMessageIsOrContains('A package is 67108864 bytes at most.');

        PackageJson::decode(str_repeat(' ', 64 * 1024 * 1024 + 1));
    }

    public function testAFieldNestedSixteenDeepIsRead(): void
    {
        $value = 'deep';

        for ($i = 0; $i < 16; ++$i) {
            $value = [$value];
        }

        $package = new TransferPackage(Samples::origin(), new DateTimeImmutable('2026-12-05T10:00:00+00:00'), [new ItemRef('page', '1')], [new Item(new ItemRef('page', '1'), ['body' => $value])]);
        self::assertEquals($package, PackageJson::decode(PackageJson::encode($package)));

        $this->expectException(InvalidPackage::class);
        $this->expectExceptionMessageIsOrContains('The package is not JSON, or nests deeper than 21 levels.');

        PackageJson::decode(str_replace('"deep"', '["deep"]', PackageJson::encode($package)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badDocuments(): iterable
    {
        $good = PackageJson::encode(Samples::package());
        $sha = hash('sha256', Samples::PICTURE);
        $with = static function (string $search, string $replace) use ($good): string {
            Assert::assertSame(substr_count($good, $search), 1);

            return str_replace($search, $replace, $good);
        };
        $file = '"file":{"name":"plan.png","mediaType":"image/png","size":12,"sha256":"'.$sha.'"}';
        $author = '"fields":{"handle":"ana","name":"Ana"}';

        yield 'not JSON' => ['{', 'The package is not JSON'];
        yield 'a string' => ['"package"', 'The package is a JSON object.'];
        yield 'another format' => [$with('"format":"phil-content-transfer"', '"format":"wxr"'), 'The document is not a package of phil/content-transfer.'];
        yield 'no format' => [$with('"format":"phil-content-transfer",', ''), 'The document is not a package of phil/content-transfer.'];
        yield 'another version' => [$with('"version":1', '"version":2'), 'The package is not of version 1, the one this library reads.'];
        yield 'a version as a string' => [$with('"version":1', '"version":"1"'), 'The package is not of version 1'];
        yield 'no version' => [$with('"version":1,', ''), 'The package is not of version 1'];
        yield 'no origin' => [$with('"origin":', '"source":'), 'The origin is a JSON object.'];
        yield 'no origin identifier' => [$with('"id":"site.example",', ''), 'The identifier of the origin is a string.'];
        yield 'a bad origin identifier' => [$with('"id":"site.example"', '"id":"Site"'), 'The identifier of a site'];
        yield 'no bases' => [$with(',"bases":["https://site.example"]', ''), 'The base addresses are a JSON array.'];
        yield 'bases as an object' => [$with('"bases":["https://site.example"]', '"bases":{"a":"https://site.example"}'), 'The base addresses are a JSON array.'];
        yield 'a base as a number' => [$with('"bases":["https://site.example"]', '"bases":[1]'), 'A base address is a string.'];
        yield 'no date' => [$with('"exportedAt":', '"at":'), 'The moment of the export is a string.'];
        yield 'a date without an offset' => [$with('2026-12-05T10:00:00+00:00', '2026-12-05T10:00:00'), 'The moment of the export is an RFC 3339 date and time'];
        yield 'a date with a Z' => [$with('2026-12-05T10:00:00+00:00', '2026-12-05T10:00:00Z'), 'The moment of the export is an RFC 3339 date and time'];
        yield 'a date that overflows' => [$with('2026-12-05T10:00:00+00:00', '2026-02-30T10:00:00+00:00'), 'The moment of the export is an RFC 3339 date and time'];
        yield 'no roots' => [$with('"roots":', '"tops":'), 'The roots are a JSON array.'];
        yield 'a root as a string' => [$with('"roots":[{"kind":"page","id":"1"}]', '"roots":["page:1"]'), 'An item is a JSON object.'];
        yield 'a root without a kind' => [$with('"roots":[{"kind":"page","id":"1"}]', '"roots":[{"id":"1"}]'), 'The kind of an item is a string.'];
        yield 'a root without an identifier' => [$with('"roots":[{"kind":"page","id":"1"}]', '"roots":[{"kind":"page"}]'), 'The identifier of an item is a string.'];
        yield 'no items' => [$with('"items":', '"things":'), 'The items are a JSON array.'];
        yield 'an item as a string' => [$with('"items":[', '"items":["page",'), 'An item is a JSON object.'];
        yield 'fields as a list' => [$with($author, '"fields":["ana"]'), 'The name of a field'];
        yield 'fields as a string' => [$with($author, '"fields":"ana"'), 'The fields of an item is a JSON object.'];
        yield 'a numbered field' => [$with($author, '"fields":{"12":"ana"}'), 'The name of a field'];
        yield 'references as an object' => [$with('"references":[{"kind":"page","id":"1"}]', '"references":{"a":{"kind":"page","id":"1"}}'), 'The references of an item are a JSON array.'];
        yield 'an address as a number' => [$with('"url":"https://site.example/p/1"', '"url":1'), 'The address of an item is a string.'];
        yield 'a file as a string' => [$with($file, '"file":"plan.png"'), 'A media file is a JSON object.'];
        yield 'a size as a string' => [$with('"size":12', '"size":"12"'), 'The size of a media file is an integer.'];
        yield 'no size' => [$with('"size":12,', ''), 'The size of a media file is an integer.'];
        yield 'no file name' => [$with('"name":"plan.png",', ''), 'The name of a media file is a string.'];
        yield 'no media type' => [$with('"mediaType":"image/png",', ''), 'The media type of a media file is a string.'];
        yield 'no hash' => [$with(',"sha256":"'.$sha.'"', ''), 'The SHA-256 of a media file is a string.'];
        yield 'media as a string' => [$with('"media":{"'.$sha.'":"iVBORyBwaWN0dXJl"}', '"media":"bytes"'), 'The media is a JSON object.'];
        yield 'bytes as a number' => [$with('"iVBORyBwaWN0dXJl"', '1'), 'The bytes of a media file is a string.'];
        yield 'bytes not in base 64' => [$with('"iVBORyBwaWN0dXJl"', '"*"'), 'The bytes of a media file are not in base 64.'];
        yield 'no media' => [$with(',"media":{"'.$sha.'":"iVBORyBwaWN0dXJl"}', ''), 'The bytes of the file of "media:plan" are missing'];
        yield 'bytes altered' => [$with('"iVBORyBwaWN0dXJl"', '"b3RoZXI="'), 'The bytes of the file of "media:plan" are missing'];
    }

    #[DataProvider('badDocuments')]
    public function testABadDocumentIsRefused(string $json, string $message): void
    {
        $this->expectException(InvalidPackage::class);
        $this->expectExceptionMessageIsOrContains($message);

        PackageJson::decode($json);
    }

    public function testTheCheckOfAPartIsKeptAsTheCause(): void
    {
        try {
            PackageJson::decode(str_replace('"id":"site.example"', '"id":"Site"', PackageJson::encode(Samples::package())));
            self::fail('The package is refused.');
        } catch (InvalidPackage $invalidPackage) {
            self::assertInstanceOf(InvalidTransfer::class, $invalidPackage->getPrevious());
            self::assertSame(0, $invalidPackage->getCode());
        }
    }

    public function testMissingOptionalPartsAreEmpty(): void
    {
        $json = '{"format":"phil-content-transfer","version":1,"origin":{"id":"s","bases":["https://site.example"]},"exportedAt":"2026-12-05T10:00:00+00:00","roots":[{"kind":"page","id":"1"}],"items":[{"kind":"page","id":"1","url":null,"file":null}]}';

        self::assertEquals(new TransferPackage(new Origin('s', ['https://site.example']), new DateTimeImmutable('2026-12-05T10:00:00+00:00'), [new ItemRef('page', '1')], [new Item(new ItemRef('page', '1'))]), PackageJson::decode($json));
    }
}
