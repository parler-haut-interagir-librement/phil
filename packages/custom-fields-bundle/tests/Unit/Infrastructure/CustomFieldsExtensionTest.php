<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Tests\Unit\Infrastructure;

use Phil\CustomFields\Validator;
use Phil\CustomFieldsBundle\Application\Contract\SchemaSourceInterface;
use Phil\CustomFieldsBundle\Application\Exposures;
use Phil\CustomFieldsBundle\Application\FieldValues;
use Phil\CustomFieldsBundle\Application\Schema;
use Phil\CustomFieldsBundle\Application\Schemas;
use Phil\CustomFieldsBundle\Application\ShownValue;
use Phil\CustomFieldsBundle\Infrastructure\Twig\CustomFieldsExtension;
use Phil\CustomFieldsBundle\Tests\Fixtures\Courses;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Twig\Error\RuntimeError;

#[CoversClass(CustomFieldsExtension::class)]
final class CustomFieldsExtensionTest extends TestCase
{
    public function testTheFieldSetOfASchema(): void
    {
        self::assertSame(['title', 'certificate', 'translator'], array_keys($this->extension()->fieldSet('course', ['safety'], ['translation'])->fields));
        self::assertSame(['title', 'certificate'], array_keys($this->extension()->fieldSet('course', [3 => 'safety'])->fields));
        self::assertSame(['title', 'translator'], array_keys($this->extension()->fieldSet('course', [], [5 => 'translation'])->fields));
    }

    public function testTheValuesForAnAudience(): void
    {
        $stored = ['hours' => '7.5', 'code' => 'A1', 'rate' => '80'];

        self::assertSame(['hours', 'level', 'code'], array_map(static fn (ShownValue $shown): string => $shown->field->key, $this->extension()->values(Courses::fieldSet(), $stored)));
        self::assertSame(['hours', 'level', 'code', 'rate', 'cost'], array_map(static fn (ShownValue $shown): string => $shown->field->key, $this->extension(['ROLE_ADMIN'])->values(Courses::fieldSet(), $stored, 'staff')));
    }

    public function testAnUnknownAudience(): void
    {
        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessageIsOrContains('The audience is "public" or "staff", not "all".');

        $this->extension()->values(Courses::fieldSet(), [], 'all');
    }

    /**
     * @param list<string> $granted
     */
    private function extension(array $granted = []): CustomFieldsExtension
    {
        $source = new class implements SchemaSourceInterface {
            public function names(): array
            {
                return ['course'];
            }

            public function schema(string $name): Schema
            {
                return Courses::schema();
            }
        };

        return new CustomFieldsExtension(new Schemas([$source]), new FieldValues(new Validator(), new Exposures(Courses::permissions($granted))));
    }
}
