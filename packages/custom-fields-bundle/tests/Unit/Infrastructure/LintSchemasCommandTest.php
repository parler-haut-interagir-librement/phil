<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Tests\Unit\Infrastructure;

use Phil\CustomFields\Exception\InvalidEncoding;
use Phil\CustomFields\Field;
use Phil\CustomFields\FieldSet;
use Phil\CustomFields\FieldType;
use Phil\CustomFields\Kit;
use Phil\CustomFields\Kits;
use Phil\CustomFieldsBundle\Application\Contract\SchemaSourceInterface;
use Phil\CustomFieldsBundle\Application\Schema;
use Phil\CustomFieldsBundle\Application\Schemas;
use Phil\CustomFieldsBundle\Infrastructure\Console\LintSchemasCommand;
use Phil\CustomFieldsBundle\Tests\Fixtures\Courses;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(LintSchemasCommand::class)]
final class LintSchemasCommandTest extends TestCase
{
    public function testEverySchemaOfEverySource(): void
    {
        $tester = $this->tester([$this->source(['course' => Courses::schema(), 'learner' => new Schema('learner', new FieldSet())])]);

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString("OK course\nOK learner\n", $tester->getDisplay());
        self::assertStringContainsString('2 schemas checked.', $tester->getDisplay());
    }

    public function testTheSchemasNamed(): void
    {
        $tester = $this->tester([$this->source(['course' => Courses::schema(), 'learner' => new Schema('learner', new FieldSet())])]);

        self::assertSame(Command::SUCCESS, $tester->execute(['names' => ['learner']]));
        self::assertStringNotContainsString('course', $tester->getDisplay());
        self::assertStringContainsString('1 schemas checked.', $tester->getDisplay());
    }

    public function testAKitThatBringsAKeyTwiceAndAnUnknownSchema(): void
    {
        $clash = new Schema('event', new FieldSet([new Field('title', FieldType::Text, 'Title')]), new Kits([
            new Kit('fine', 'Fine', [new Field('room', FieldType::Text, 'Room')]),
            new Kit('clash', 'Clash', [new Field('title', FieldType::Text, 'Title again')]),
        ]));
        $tester = $this->tester([$this->source(['course' => Courses::schema(), 'event' => $clash])]);

        self::assertSame(Command::FAILURE, $tester->execute(['names' => ['course', 'event', 'nope']]));
        $display = $tester->getDisplay();
        self::assertStringContainsString('OK course', $display);
        self::assertStringContainsString('KO event', $display);
        self::assertStringContainsString('Kit "clash": ', $display);
        self::assertStringNotContainsString('Kit "fine"', $display);
        self::assertStringContainsString('KO nope', $display);
        self::assertStringContainsString('No source gives the schema "nope".', $display);
        self::assertStringContainsString('2 of 3 schemas are refused.', $display);
    }

    public function testEveryKitThatClashesIsReported(): void
    {
        $clash = new Schema('event', new FieldSet([new Field('title', FieldType::Text, 'Title')]), new Kits([
            new Kit('first', 'First', [new Field('title', FieldType::Text, 'Title again')]),
            new Kit('second', 'Second', [new Field('title', FieldType::Text, 'Title once more')]),
        ]));
        $tester = $this->tester([$this->source(['event' => $clash])]);

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('Kit "first": ', $tester->getDisplay());
        self::assertStringContainsString('Kit "second": ', $tester->getDisplay());
    }

    public function testASchemaItsSourceCannotRead(): void
    {
        $broken = new class implements SchemaSourceInterface {
            public function names(): array
            {
                return ['broken'];
            }

            public function schema(string $name): ?Schema
            {
                throw new InvalidEncoding('The text is not JSON.');
            }
        };
        $tester = $this->tester([$broken]);

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('The schema "broken" cannot be read: The text is not JSON.', $tester->getDisplay());
    }

    public function testANameTwoSourcesGive(): void
    {
        $tester = $this->tester([$this->source(['course' => Courses::schema()]), $this->source(['course' => Courses::schema()])]);

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('Two sources give the schema "course"', $tester->getDisplay());
    }

    /**
     * @param list<SchemaSourceInterface> $sources
     */
    private function tester(array $sources): CommandTester
    {
        $application = new Application();
        $application->addCommand(new LintSchemasCommand(new Schemas($sources)));

        return new CommandTester($application->find('phil:custom-fields:lint'));
    }

    /**
     * @param array<string, Schema> $schemas
     */
    private function source(array $schemas): SchemaSourceInterface
    {
        return new readonly class($schemas) implements SchemaSourceInterface {
            /**
             * @param array<string, Schema> $schemas
             */
            public function __construct(private array $schemas)
            {
            }

            public function names(): array
            {
                return array_keys($this->schemas);
            }

            public function schema(string $name): ?Schema
            {
                return $this->schemas[$name] ?? null;
            }
        };
    }
}
