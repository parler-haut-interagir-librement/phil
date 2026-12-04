<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\FieldLayout\Exception\InvalidLayout;
use Phil\FieldLayoutBundle\Application\Exception\UnreadableLayout;
use Phil\FieldLayoutBundle\Infrastructure\Layout\FileLayoutSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

#[CoversClass(FileLayoutSource::class)]
final class FileLayoutSourceTest extends TestCase
{
    private const string LAYOUTS = __DIR__.'/../../Functional/App/layouts';

    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-field-layout-bundle-files-'.bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    #[Override]
    protected function tearDown(): void
    {
        $files = glob($this->directory.'/*');

        foreach (false === $files ? [] : $files as $file) {
            unlink($file);
        }

        rmdir($this->directory);
    }

    public function testTheLayoutsOfYamlAndJsonFiles(): void
    {
        $source = new FileLayoutSource(['course' => self::LAYOUTS.'/course.yaml', 'session' => self::LAYOUTS.'/session.json']);

        self::assertSame(['course', 'session'], $source->names());
        self::assertSame(['title', 'online', 'room', 'price', 'topics', 'notes'], array_keys($source->layout('course')?->placements() ?? []));
        self::assertSame(['is_staff'], $source->layout('course')?->context);
        self::assertSame(['starts', 'ends'], array_keys($source->layout('session')?->placements() ?? []));
        self::assertNull($source->layout('other'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function extensions(): iterable
    {
        yield 'yml' => ['layout.yml'];
        yield 'upper-case JSON' => ['layout.JSON'];
    }

    #[DataProvider('extensions')]
    public function testTheFormatIsReadFromTheExtension(string $file): void
    {
        file_put_contents($this->directory.'/'.$file, '{"tabs": [{"name": "one", "label": "One", "fields": [{"field": "title"}]}]}');

        self::assertSame(['title'], array_keys(new FileLayoutSource(['course' => $this->directory.'/'.$file])->layout('course')?->placements() ?? []));
    }

    public function testAnUpperCaseExtensionIsStillJson(): void
    {
        // A repeated key is JSON, the last one read, and a refusal in YAML: only the JSON reader takes it.
        $path = $this->directory.'/layout.JSON';
        file_put_contents($path, '{"tabs": [{"name": "one", "label": "A", "label": "One", "fields": [{"field": "title"}]}]}');

        self::assertSame(['title'], array_keys(new FileLayoutSource(['course' => $path])->layout('course')?->placements() ?? []));
    }

    public function testTheCacheKeepsTheDecodedDefinitionUntilTheFileChanges(): void
    {
        $path = $this->directory.'/cached.json';
        file_put_contents($path, '{"tabs": [{"name": "one", "label": "One", "fields": [{"field": "title"}]}]}');
        touch($path, 1_000_000);
        clearstatcache();
        $cache = new ArrayAdapter(deepClone: false);
        $source = new FileLayoutSource(['course' => $path], cache: $cache);

        self::assertSame(['title'], array_keys($source->layout('course')?->placements() ?? []));
        $key = FileLayoutSource::CACHE_PREFIX.hash('xxh128', $path."\0".filesize($path)."\0".'1000000');
        self::assertSame([$key], array_keys($cache->getValues()));
        self::assertNotSame($source->layout('course'), $source->layout('course'));

        // The same size and time: the definition kept is read, not the file.
        file_put_contents($path, '{"tabs": [{"name": "one", "label": "One", "fields": [{"field": "other"}]}]}');
        touch($path, 1_000_000);
        clearstatcache();
        self::assertSame(['title'], array_keys($source->layout('course')?->placements() ?? []));

        touch($path, 1_000_001);
        clearstatcache();
        self::assertSame(['other'], array_keys($source->layout('course')?->placements() ?? []));
    }

    public function testAnUnreadableFileIsNotKept(): void
    {
        $path = $this->directory.'/broken.json';
        $valid = '{"tabs": [{"name": "one", "label": "One", "fields": [{"field": "title"}]}]}';
        file_put_contents($path, str_pad('{"tabs": [', \strlen($valid)));
        touch($path, 1_000_000);
        clearstatcache();
        $source = new FileLayoutSource(['course' => $path], cache: new ArrayAdapter(deepClone: false));

        try {
            $source->layout('course');
            self::fail('The file was read.');
        } catch (UnreadableLayout) {
            // Refused, and nothing kept: the same size and time read the corrected text.
        }

        file_put_contents($path, $valid);
        touch($path, 1_000_000);
        clearstatcache();
        self::assertSame(['title'], array_keys($source->layout('course')?->placements() ?? []));
    }

    public function testAMissingFile(): void
    {
        $this->expectExceptionObject(UnreadableLayout::because('course', \sprintf('"%s" is not a readable file.', $this->directory.'/missing.yaml')));
        new FileLayoutSource(['course' => $this->directory.'/missing.yaml'])->layout('course');
    }

    public function testADirectoryIsNoFile(): void
    {
        $this->expectExceptionObject(UnreadableLayout::because('course', \sprintf('"%s" is not a readable file.', $this->directory)));
        new FileLayoutSource(['course' => $this->directory])->layout('course');
    }

    public function testAFileLargerThanTheLimit(): void
    {
        file_put_contents($this->directory.'/large.yaml', str_repeat('#', 65));
        $path = $this->directory.'/large.yaml';

        $this->expectExceptionObject(UnreadableLayout::because('course', \sprintf('"%s" holds 65 bytes, more than the 64 read.', $path)));
        new FileLayoutSource(['course' => $path], 64)->layout('course');
    }

    public function testAFileAtTheLimitIsRead(): void
    {
        $text = '{"tabs":[{"name":"a","label":"A","fields":[{"field":"t"}]}]}';
        file_put_contents($this->directory.'/limit.json', $text);

        self::assertNotNull(new FileLayoutSource(['course' => $this->directory.'/limit.json'], \strlen($text))->layout('course'));
    }

    public function testATextLargerThanTheLimit(): void
    {
        $this->expectExceptionObject(UnreadableLayout::because('course', 'the definition holds 65 bytes, more than the 64 read.'));
        new FileLayoutSource([], 64)->read('course', str_repeat(' ', 65), true);
    }

    /**
     * @return iterable<string, array{string, bool, string}>
     */
    public static function unreadable(): iterable
    {
        yield 'broken JSON' => ['{"tabs": [', true, 'Syntax error'];
        yield 'deep JSON' => [str_repeat('[', 64).str_repeat(']', 64), true, 'Maximum stack depth exceeded'];
        yield 'a JSON text' => ['"tabs"', true, 'the definition is not a map'];
        yield 'broken YAML' => ["tabs: [\n", false, 'Malformed inline YAML'];
        yield 'a YAML object' => ['tabs: !php/object O:8:"stdClass":0:{}', false, 'Object support when parsing a YAML file has been disabled'];
        yield 'a YAML text' => ['tabs', false, 'the definition is not a map'];
    }

    #[DataProvider('unreadable')]
    public function testAnUnreadableText(string $text, bool $json, string $reason): void
    {
        try {
            new FileLayoutSource([])->read('course', $text, $json);
            self::fail('The text was read.');
        } catch (UnreadableLayout $unreadableLayout) {
            self::assertStringStartsWith('The layout "course" cannot be read: ', $unreadableLayout->getMessage());
            self::assertStringContainsString($reason, $unreadableLayout->getMessage());
        }
    }

    public function testJsonIsReadToTheDepthOf64OfJsonDecode(): void
    {
        $this->expectException(InvalidLayout::class);
        new FileLayoutSource([])->read('course', str_repeat('[', 63).str_repeat(']', 63), true);
    }

    public function testADefinitionTheLibraryRefuses(): void
    {
        $this->expectException(InvalidLayout::class);
        new FileLayoutSource([])->read('course', 'tabs: []', false);
    }
}
