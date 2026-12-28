<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Tests\Unit;

use Closure;
use DateTimeImmutable;
use JsonException;
use Phil\ContentArchive\ArchiveReader;
use Phil\ContentArchive\ArchiveWriter;
use Phil\ContentArchive\BodySource;
use Phil\ContentArchive\ContentModels;
use Phil\ContentArchive\Exception\InvalidArchive;
use Phil\ContentArchive\Internal\Json;
use Phil\ContentArchive\Internal\JsonValues;
use Phil\ContentArchive\Internal\Manifest;
use Phil\ContentArchive\Limits;
use Phil\ContentArchive\Tests\Unit\Fixture\Samples;
use Phil\ContentArchive\Tests\Unit\Fixture\Zip;
use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\MediaFile;
use Phil\ContentTransfer\Origin;
use Phil\ContentTransfer\TransferPackage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * An archive whose parts do not agree is refused whole, whoever altered it.
 *
 * @phpstan-type Declared array<string, mixed>
 */
#[CoversClass(ArchiveReader::class)]
#[CoversClass(ArchiveWriter::class)]
#[CoversClass(Manifest::class)]
#[CoversClass(Json::class)]
#[CoversClass(JsonValues::class)]
#[CoversClass(InvalidArchive::class)]
final class HostileArchiveTest extends TestCase
{
    /**
     * @param Closure(array<mixed>): array<mixed> $change
     */
    #[DataProvider('forgedManifests')]
    public function testAForgedManifestIsRefused(Closure $change, string $message): void
    {
        $bytes = Zip::forged(self::archive(), $change);

        try {
            new ArchiveReader(Samples::models())->read($bytes);
            self::fail('The archive is read.');
        } catch (InvalidArchive $invalidArchive) {
            self::assertStringContainsString($message, $invalidArchive->getMessage());
        }
    }

    /**
     * @return iterable<string, array{Closure(array<mixed>): array<mixed>, string}>
     */
    public static function forgedManifests(): iterable
    {
        /** @return Closure(array<mixed>): array<mixed> */
        $set = static fn (mixed $value, int|string ...$path): Closure => static function (array $manifest) use ($value, $path): array {
            $at = &$manifest;

            foreach ($path as $key) {
                \assert(\is_array($at));
                $at = &$at[$key];
            }

            $at = $value;
            \assert(\is_array($manifest));

            return $manifest;
        };
        $page = 'content/page/les-regles-'.substr(hash('sha256', 'page:42'), 0, 32);
        $combat = 'content/page/le-combat-'.substr(hash('sha256', 'page:43'), 0, 32);

        yield 'another format' => [$set('zip', 'format'), 'The manifest is not that of an archive of phil/content-archive.'];
        yield 'no format' => [$set(null, 'format'), 'The manifest is not that of an archive'];
        yield 'another version' => [$set(2, 'version'), 'The archive is not of version 1, the one this library reads.'];
        yield 'a version as a text' => [$set('1', 'version'), 'The archive is not of version 1'];
        yield 'no origin' => [$set(null, 'origin'), 'The origin is not a JSON object.'];
        yield 'an origin without identifier' => [$set(null, 'origin', 'id'), 'The identifier of the origin is not a text.'];
        yield 'base addresses that are no list' => [$set(['a' => 'https://a.example'], 'origin', 'bases'), 'The list of base addresses is not a JSON array.'];
        yield 'a base address that is no text' => [$set([1], 'origin', 'bases'), 'A base address is not a text.'];
        yield 'an origin on localhost' => [$set(['http://localhost'], 'origin', 'bases'), 'A base address is an absolute'];
        yield 'no date' => [$set(null, 'exportedAt'), 'The moment of the export is not a text.'];
        yield 'a date without offset' => [$set('2026-12-23T10:00:00', 'exportedAt'), 'The moment of the export is not an RFC 3339 date and time, with seconds and an offset.'];
        yield 'a day that does not exist' => [$set('2026-02-31T10:00:00+00:00', 'exportedAt'), 'The moment of the export is not an RFC 3339'];
        yield 'roots that are no list' => [$set(['a' => 1], 'roots'), 'The list of roots is not a JSON array.'];
        yield 'a root that is no map' => [$set(['page:42'], 'roots'), 'An item is not a JSON object.'];
        yield 'a root absent' => [$set([['kind' => 'page', 'id' => '99']], 'roots'), 'The root "page:99" is not an item of the package'];
        yield 'items that are no list' => [$set(null, 'items'), 'The list of items is not a JSON array.'];
        yield 'an item that is no map' => [$set(1, 'items', 0), 'An item is not a JSON object.'];
        yield 'an item without kind' => [$set(null, 'items', 0, 'kind'), 'The kind of an item is not a text.'];
        yield 'an item without identifier' => [$set(42, 'items', 0, 'id'), 'The identifier of an item is not a text.'];
        yield 'a null character in an identifier' => [$set("4\u{0}2", 'items', 0, 'id'), 'The identifier of an item is 1 to 191 bytes of printable UTF-8.'];
        yield 'an address that is no text' => [$set(1, 'items', 0, 'url'), 'The address of an item is not a text.'];
        yield 'an address elsewhere' => [$set('https://evil.example/', 'items', 0, 'url'), 'The address of the item "page:42" is not on the source site.'];
        yield 'references that are no list' => [$set('x', 'items', 0, 'references'), 'The list of references is not a JSON array.'];
        yield 'no data' => [$set(null, 'items', 0, 'data'), 'The name of the file of an item is not a text.'];
        yield 'data nobody holds' => [$set('content/page/x.json', 'items', 0, 'data'), 'The archive does not hold the file "content/page/x.json".'];
        yield 'the data of another item' => [$set('99', 'items', 0, 'id'), 'The file "'.$page.'.json" is not that of the item "page:99".'];
        yield 'the data of another kind' => [$set('author', 'items', 0, 'kind'), 'The file "'.$page.'.json" is not that of the item "author:42".'];
        yield 'data that is no JSON' => [$set('index.md', 'items', 0, 'data'), 'The file "index.md" is not JSON, or nests deeper than 24 levels.'];
        yield 'a Markdown file that is no text' => [$set(1, 'items', 0, 'markdown'), 'The name of a Markdown file is not a text.'];
        yield 'a Markdown file nobody holds' => [$set('content/page/x.md', 'items', 0, 'markdown'), 'The archive does not hold the file "content/page/x.md".'];
        yield 'a media file that is no map' => [$set(1, 'items', 2, 'file'), 'A media file is not a JSON object.'];
        yield 'a media file without name' => [$set(null, 'items', 2, 'file', 'name'), 'The name of a media file is not a text.'];
        yield 'a media file that climbs' => [$set('../x.png', 'items', 2, 'file', 'name'), 'The name of a media file is 1 to 255 bytes'];
        yield 'a media file without type' => [$set(null, 'items', 2, 'file', 'mediaType'), 'The media type of a media file is not a text.'];
        yield 'a media file without size' => [$set(-1, 'items', 2, 'file', 'size'), 'The size of a media file is not a size.'];
        yield 'a media file of another size' => [$set(0, 'items', 2, 'file', 'size'), 'The bytes of the file of "media:plan" are missing or do not match'];
        yield 'a media file without sum' => [$set(null, 'items', 2, 'file', 'sha256'), 'The SHA-256 of a media file is not a text.'];
        yield 'a media file without path' => [$set(null, 'items', 2, 'file', 'path'), 'The path of a media file is not a text.'];
        yield 'a media file nobody holds' => [$set('media/x.png', 'items', 2, 'file', 'path'), 'The archive does not hold the file "media/x.png".'];
        yield 'files that are no list' => [$set(null, 'files'), 'The list of files is not a JSON array.'];
        yield 'a file that is no map' => [$set(1, 'files', 0), 'A file is not a JSON object.'];
        yield 'a file without path' => [$set(null, 'files', 0, 'path'), 'The path of a file is not a text.'];
        yield 'a path that climbs' => [$set('content/../../x.json', 'files', 0, 'path'), 'The manifest names a file an archive does not hold.'];
        yield 'a path followed by a line' => [$set($page.".json\n", 'files', 0, 'path'), 'The manifest names a file an archive does not hold.'];
        yield 'a size as a text' => [$set('12', 'files', 0, 'size'), 'The size of a file is not a size.'];
        yield 'another size' => [$set(0, 'files', 0, 'size'), 'does not match its size and SHA-256.'];
        yield 'another sum' => [$set(str_repeat('0', 64), 'files', 0, 'sha256'), 'does not match its size and SHA-256.'];
        yield 'no sum' => [$set(null, 'files', 0, 'sha256'), 'The SHA-256 of a file is not a text.'];
        yield 'a file named twice' => [static function (array $manifest): array {
            \assert(\is_array($manifest['files']));
            $manifest['files'][] = $manifest['files'][0];

            return $manifest;
        }, 'twice.'];
        yield 'an item twice' => [static function (array $manifest): array {
            \assert(\is_array($manifest['items']));
            $manifest['items'][] = $manifest['items'][0];

            return $manifest;
        }, 'The manifest names the item "page:42" twice.'];
        yield 'the same data for two items' => [$set($combat.'.json', 'items', 0, 'data'), 'The manifest gives the file "'.$combat.'.json" to two items.'];
        yield 'the same Markdown file for two items' => [$set($combat.'.md', 'items', 0, 'markdown'), 'The manifest gives the file "'.$combat.'.md" to two items.'];
        // The items are not read: none is one.
        yield 'more items than a package holds' => [$set(array_fill(0, 10_001, 1), 'items'), 'The manifest names more than 10000 items.'];
        yield 'as many items as a package holds' => [$set(array_fill(0, 10_000, 1), 'items'), 'An item is not a JSON object.'];
    }

    public function testAMediaFileSharedByManyItemsIsHashedOnce(): void
    {
        $bytes = str_repeat('a', 2 * 1024 * 1024);
        $file = MediaFile::of('a.png', 'image/png', $bytes);
        $read = static function (int $count) use ($file, $bytes): float {
            $items = array_map(static fn (int $i): Item => new Item(Samples::ref('media:'.$i), [], [], null, $file), range(1, $count));
            $origin = new Origin('a.example', ['https://a.example']);
            $archive = new ArchiveWriter()->write(new TransferPackage($origin, new DateTimeImmutable('2026-12-23T10:00:00+00:00'), [$items[0]->ref], $items, [$file->sha256 => $bytes]))->bytes;
            $start = hrtime(true);
            new ArchiveReader()->read($archive);

            return (hrtime(true) - $start) / 1e6;
        };

        self::assertLessThan(20 * min($read(1), $read(1), $read(1)), $read(200));
    }

    public function testAnArchiveWithoutManifest(): void
    {
        $this->expectExceptionObject(InvalidArchive::because('The archive has no manifest.'));

        new ArchiveReader()->read(Zip::pack(['index.md' => 'x']));
    }

    public function testAManifestThatIsNoJson(): void
    {
        try {
            new ArchiveReader()->read(Zip::pack(['manifest.json' => '{']));
            self::fail('The archive is read.');
        } catch (InvalidArchive $invalidArchive) {
            self::assertSame('The manifest is not JSON, or nests deeper than 24 levels.', $invalidArchive->getMessage());
            self::assertSame(0, $invalidArchive->getCode());
            self::assertInstanceOf(JsonException::class, $invalidArchive->getPrevious());
        }
    }

    public function testJsonNestsTwentyFourLevels(): void
    {
        self::assertCount(1, Json::decode(str_repeat('[', 24).str_repeat(']', 24), 'It', new JsonValues(24)));
        $this->expectExceptionObject(InvalidArchive::because('It is not JSON, or nests deeper than 24 levels.'));

        Json::decode(str_repeat('[', 25).str_repeat(']', 25), 'It', new JsonValues(25));
    }

    public function testJsonThatIsNoObject(): void
    {
        $this->expectExceptionObject(InvalidArchive::because('It is not a JSON object.'));

        Json::decode('1', 'It', new JsonValues(1));
    }

    #[DataProvider('countedJson')]
    public function testTheValuesOfJsonAreCounted(string $json, int $count): void
    {
        new JsonValues($count)->take($json);
        $this->expectExceptionObject(InvalidArchive::because(\sprintf('The JSON of the archive holds more than %d values.', $count - 1)));

        new JsonValues($count - 1)->take($json);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function countedJson(): iterable
    {
        yield 'a list' => ['[1,2,3]', 3];
        yield 'an object' => ['{"a":1,"b":[]}', 3];
        yield 'signs in a text' => ['["[,{,]","}"]', 2];
        yield 'an escaped quote' => ['["a\\",[[[",1]', 2];
        yield 'an escaped backslash' => ['["a\\\\",["\\\\\\",,"]]', 3];
        yield 'an escaped backslash before a text of signs' => ['["a\\\\",",,"]', 2];
        yield 'a text of two lines' => ["[\"a\n,\",1]", 2];
        yield 'a text of many escapes' => ['["'.str_repeat('\\",', 1_000_000).'",1]', 2];
    }

    public function testTheValuesAreThoseOfTheWholeArchive(): void
    {
        $values = new JsonValues(4);
        $values->take('[1,2]');
        $values->take('[1,2]');
        $this->expectExceptionObject(InvalidArchive::because('The JSON of the archive holds more than 4 values.'));

        $values->take('[]');
    }

    public function testASmallArchiveOfCountlessValuesIsRefused(): void
    {
        $archive = self::archive();
        $name = Zip::name($archive, 'content/author/');
        $data = '{"kind":"author","id":"ana","fields":{"x":['.substr(str_repeat('[0],', 1_000_000), 0, -1).']}}';
        $bytes = self::withFile($archive, $name, $data);
        self::assertLessThan(100_000, \strlen($bytes));

        $this->expectExceptionObject(InvalidArchive::because('The JSON of the archive holds more than 2000000 values.'));

        new ArchiveReader()->read($bytes);
    }

    public function testTheWriterRefusesWhatTheReaderWould(): void
    {
        $archive = self::archive();
        $count = 0;

        foreach (Zip::unpack($archive) as $name => $bytes) {
            foreach (str_ends_with($name, '.json') ? ["[\n", "{\n", ",\n", '[]', '{}'] : [] as $sign) {
                $count += substr_count($bytes, $sign);
            }
        }

        $limits = new Limits(jsonValues: $count);
        self::assertSame([], new ArchiveReader(Samples::models(), $limits)->read(new ArchiveWriter(Samples::models(), $limits)->write(Samples::package())->bytes)->issues);
        $refused = InvalidArchive::because(\sprintf('The JSON of the archive holds more than %d values.', $count - 1));

        try {
            new ArchiveReader(Samples::models(), new Limits(jsonValues: $count - 1))->read($archive);
            self::fail('The archive is read.');
        } catch (InvalidArchive $invalidArchive) {
            self::assertSame($refused->getMessage(), $invalidArchive->getMessage());
        }

        $this->expectExceptionObject($refused);

        new ArchiveWriter(Samples::models(), new Limits(jsonValues: $count - 1))->write(Samples::package());
    }

    public function testWhatJsonCannotSayIsRefused(): void
    {
        $this->expectExceptionObject(InvalidArchive::because('A part of the archive cannot be written as JSON.'));

        Json::encode(['x' => \NAN]);
    }

    #[DataProvider('alteredFiles')]
    public function testAnAlteredFileRefusesTheArchive(string $path, ?string $bytes, string $message): void
    {
        $archive = self::archive();
        $name = str_contains($path, '*') ? Zip::name($archive, ...explode('*', $path)) : $path;

        $this->expectExceptionObject(InvalidArchive::because(\sprintf($message, $name)));

        new ArchiveReader(Samples::models())->read(Zip::altered($archive, [$name => $bytes]));
    }

    /**
     * @return iterable<string, array{string, string|null, string}>
     */
    public static function alteredFiles(): iterable
    {
        yield 'a file added' => ['content/page/x.json', '{}', 'The archive holds a file its manifest does not name.'];
        yield 'a file that climbs' => ['../../x.php', 'x', 'The archive holds a file its manifest does not name.'];
        yield 'a file removed' => ['media/*.png', null, 'The archive does not hold the file "%s".'];
        yield 'a media file altered, of the same size' => ['media/*.png', "\x89PNG Picture", 'The file "%s" does not match its size and SHA-256.'];
        yield 'fields altered' => ['content/page/les-*.json', '{}', 'The file "%s" does not match its size and SHA-256.'];
        yield 'a text altered' => ['content/page/les-*.md', 'x', 'The file "%s" does not match its size and SHA-256.'];
        yield 'the index altered' => ['index.md', 'x', 'The file "%s" does not match its size and SHA-256.'];
    }

    public function testOnlyMarkdownFilesMayBeEdited(): void
    {
        $archive = self::archive();
        $name = Zip::name($archive, 'content/page/les-', '.json');

        self::assertSame([], new ArchiveReader(Samples::models())->read(Zip::altered($archive, ['index.md' => 'x']), BodySource::EditedMarkdown)->issues);
        $this->expectExceptionObject(InvalidArchive::because(\sprintf('The file "%s" does not match its size and SHA-256.', $name)));

        new ArchiveReader(Samples::models())->read(Zip::altered($archive, [$name => '{}']), BodySource::EditedMarkdown);
    }

    public function testFieldsAnItemDoesNotTakeAreRefused(): void
    {
        $archive = self::archive();
        $name = Zip::name($archive, 'content/author/');

        foreach (['{"kind":"author","id":"ana","fields":{"un nom":1}}' => 'The name of a field is', '{"kind":"author","id":"ana"}' => 'The list of fields is not a JSON object.'] as $data => $message) {
            try {
                new ArchiveReader(new ContentModels())->read(self::withFile($archive, $name, $data));
                self::fail('The archive is read.');
            } catch (InvalidArchive $invalidArchive) {
                self::assertStringContainsString($message, $invalidArchive->getMessage());
            }
        }
    }

    /**
     * The archive with other bytes in one of its files, and the manifest that says so.
     */
    private static function withFile(string $archive, string $name, string $data): string
    {
        return Zip::forged(Zip::altered($archive, [$name => $data]), static function (array $manifest) use ($name, $data): array {
            \assert(\is_array($manifest['files']));

            foreach ($manifest['files'] as $position => $file) {
                if (\is_array($file) && $name === $file['path']) {
                    $manifest['files'][$position] = ['path' => $name, 'size' => \strlen($data), 'sha256' => hash('sha256', $data)];
                }
            }

            return $manifest;
        });
    }

    private static function archive(): string
    {
        return new ArchiveWriter(Samples::models())->write(Samples::package())->bytes;
    }
}
