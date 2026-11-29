<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\CustomFields\Exception\InvalidEncoding;
use Phil\CustomFields\JsonCodec;
use Phil\CustomFieldsBundle\Application\Exception\UnreadableSchema;
use Phil\CustomFieldsBundle\Infrastructure\Schema\JsonFileSchemaSource;
use Phil\CustomFieldsBundle\Tests\Fixtures\Courses;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(JsonFileSchemaSource::class)]
#[CoversClass(UnreadableSchema::class)]
final class JsonFileSchemaSourceTest extends TestCase
{
    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-custom-fields-bundle-'.bin2hex(random_bytes(6));
        mkdir($this->directory);
        $codec = new JsonCodec();
        $schema = Courses::schema();
        file_put_contents($this->directory.'/course.json', $codec->encodeFieldSet($schema->fields));
        file_put_contents($this->directory.'/course.kits.json', $codec->encodeKits($schema->kits));
        file_put_contents($this->directory.'/broken.json', '{"v":1,');
    }

    #[Override]
    protected function tearDown(): void
    {
        $files = glob($this->directory.'/*');
        array_map(unlink(...), false === $files ? [] : $files);
        rmdir($this->directory);
    }

    public function testASchemaIsReadFromItsFiles(): void
    {
        $source = $this->source(['course' => ['fields' => $this->directory.'/course.json', 'kits' => $this->directory.'/course.kits.json'], 'learner' => ['fields' => $this->directory.'/course.json', 'kits' => null]]);

        self::assertSame(['course', 'learner'], $source->names());
        $course = $source->schema('course');
        self::assertSame('course', $course?->name);
        self::assertSame(['title'], array_keys($course->fields->fields));
        self::assertSame(['safety', 'translation'], array_keys($course->kits->kits));
        self::assertSame([], $source->schema('learner')?->kits->kits);
        self::assertNull($source->schema('event'));
    }

    public function testAMissingFile(): void
    {
        $this->expectException(UnreadableSchema::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The schema "course" cannot be read: "%s/nope.json" is not a readable file.', $this->directory));

        $this->source(['course' => ['fields' => $this->directory.'/nope.json', 'kits' => null]])->schema('course');
    }

    public function testADirectoryIsNoFile(): void
    {
        $this->expectException(UnreadableSchema::class);
        $this->expectExceptionMessageIsOrContains('is not a readable file.');

        $this->source(['course' => ['fields' => $this->directory, 'kits' => null]])->schema('course');
    }

    public function testAFileLargerThanTheLimit(): void
    {
        $size = filesize($this->directory.'/course.json');
        self::assertIsInt($size);

        try {
            $this->source(['course' => ['fields' => $this->directory.'/course.json', 'kits' => null]], $size - 1)->schema('course');
            self::fail('A file larger than the limit is refused.');
        } catch (UnreadableSchema $unreadableSchema) {
            self::assertSame(\sprintf('The schema "course" cannot be read: "%s/course.json" holds %d bytes, more than the %d read.', $this->directory, $size, $size - 1), $unreadableSchema->getMessage());
        }

        self::assertSame('course', $this->source(['course' => ['fields' => $this->directory.'/course.json', 'kits' => null]], $size)->schema('course')?->name);
    }

    public function testAFileTheCodecRefuses(): void
    {
        try {
            $this->source(['course' => ['fields' => $this->directory.'/course.json', 'kits' => $this->directory.'/broken.json']])->schema('course');
            self::fail('A broken file is refused.');
        } catch (UnreadableSchema $unreadableSchema) {
            self::assertInstanceOf(InvalidEncoding::class, $unreadableSchema->getPrevious());
            self::assertSame('The schema "course" cannot be read: '.$unreadableSchema->getPrevious()->getMessage(), $unreadableSchema->getMessage());
        }
    }

    /**
     * @param array<string, array{fields: string, kits: ?string}> $files
     */
    private function source(array $files, int $maxBytes = JsonCodec::DEFAULT_MAX_BYTES): JsonFileSchemaSource
    {
        return new JsonFileSchemaSource($files, new JsonCodec(), $maxBytes);
    }
}
