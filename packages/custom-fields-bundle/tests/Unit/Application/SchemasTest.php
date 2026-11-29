<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Tests\Unit\Application;

use Phil\CustomFields\Exception\InvalidEncoding;
use Phil\CustomFieldsBundle\Application\Contract\SchemaSourceInterface;
use Phil\CustomFieldsBundle\Application\Exception\ConflictingSchema;
use Phil\CustomFieldsBundle\Application\Exception\UnknownSchema;
use Phil\CustomFieldsBundle\Application\Exception\UnreadableSchema;
use Phil\CustomFieldsBundle\Application\Schema;
use Phil\CustomFieldsBundle\Application\Schemas;
use Phil\CustomFieldsBundle\Tests\Fixtures\CountingSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Schemas::class)]
#[CoversClass(UnknownSchema::class)]
#[CoversClass(ConflictingSchema::class)]
#[CoversClass(UnreadableSchema::class)]
final class SchemasTest extends TestCase
{
    public function testASchemaIsAskedOfEachSourceOncePerRequest(): void
    {
        $first = $this->source(['course']);
        $second = $this->source(['learner']);
        $schemas = new Schemas([$first, $second]);

        $course = $schemas->get('course');
        self::assertSame($course, $schemas->get('course'));
        self::assertSame('learner', $schemas->get('learner')->name);
        self::assertSame(['course' => 1, 'learner' => 1], $first->asked());
        self::assertSame(['course' => 1, 'learner' => 1], $second->asked());

        $schemas->reset();
        self::assertNotSame($course, $schemas->get('course'));
        self::assertSame(['course' => 2, 'learner' => 1], $first->asked());
    }

    public function testAnUnknownSchema(): void
    {
        $this->expectException(UnknownSchema::class);
        $this->expectExceptionMessageIsOrContains('No source gives the schema "nope".');

        new Schemas([$this->source(['course'])])->get('nope');
    }

    public function testANameGivenByTwoSources(): void
    {
        $this->expectException(ConflictingSchema::class);
        $this->expectExceptionMessageIsOrContains('Two sources give the schema "course"');

        new Schemas([$this->source(['course']), $this->source(['course'])])->get('course');
    }

    public function testASchemaGivenUnderAnotherName(): void
    {
        $this->expectException(ConflictingSchema::class);
        $this->expectExceptionMessageIsOrContains('A source asked for the schema "course" gave the schema "learner".');

        new Schemas([$this->source(['course'], 'learner')])->get('course');
    }

    public function testADefinitionTheLibraryRefusesIsUnreadable(): void
    {
        $refused = new InvalidEncoding('The text is not JSON.');
        $source = new readonly class($refused) implements SchemaSourceInterface {
            public function __construct(private InvalidEncoding $refused)
            {
            }

            public function names(): array
            {
                return ['course'];
            }

            public function schema(string $name): ?Schema
            {
                throw $this->refused;
            }
        };

        try {
            new Schemas([$source])->get('course');
            self::fail('A refused definition is unreadable.');
        } catch (UnreadableSchema $unreadableSchema) {
            self::assertSame('The schema "course" cannot be read: The text is not JSON.', $unreadableSchema->getMessage());
            self::assertSame($refused, $unreadableSchema->getPrevious());
        }
    }

    public function testTheNamesOfEverySourceSorted(): void
    {
        self::assertSame(['course', 'event', 'learner'], new Schemas([$this->source(['learner', 'course']), $this->source(['event'])])->names());
        self::assertSame([], new Schemas([])->names());
    }

    public function testANameListedByTwoSources(): void
    {
        $this->expectException(ConflictingSchema::class);
        $this->expectExceptionMessageIsOrContains('Two sources give the schema "event"');

        new Schemas([$this->source(['event', 'course']), $this->source(['learner', 'event'])])->names();
    }

    /**
     * @param list<string> $names
     */
    private function source(array $names, ?string $rename = null): CountingSource
    {
        return new CountingSource($names, $rename);
    }
}
