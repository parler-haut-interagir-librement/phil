<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Tests\Unit\Infrastructure\CustomFields;

use Override;
use Phil\CommerceCatalogBundle\Domain\Exception\CatalogRefused;
use Phil\CommerceCatalogBundle\Infrastructure\CustomFields\CustomFieldsProductTypes;
use Phil\CustomFields\Exception\InvalidInput;
use Phil\CustomFields\Field;
use Phil\CustomFields\FieldSet;
use Phil\CustomFields\FieldType;
use Phil\CustomFields\Kit;
use Phil\CustomFields\Kits;
use Phil\CustomFields\Validator;
use Phil\CustomFieldsBundle\Application\Contract\SchemaSourceInterface;
use Phil\CustomFieldsBundle\Application\Exception\UnknownSchema;
use Phil\CustomFieldsBundle\Application\Schema;
use Phil\CustomFieldsBundle\Application\Schemas;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CustomFieldsProductTypes::class)]
final class CustomFieldsProductTypesTest extends TestCase
{
    private CustomFieldsProductTypes $types;

    #[Override]
    protected function setUp(): void
    {
        $this->types = new CustomFieldsProductTypes($this->schemas('product'), new Validator());
    }

    public function testAnAcceptedProductHasNoProblem(): void
    {
        self::assertSame([], $this->types->problemsOf('book', ['gtin' => '9780306406157', 'pages' => '320', 'format' => 'hardcover', 'themes' => 'horror, mystery', 'signed' => 'true']));
        self::assertSame([], $this->types->problemsOf('dice', ['gtin' => '4006381333931', 'faces' => '20', 'colour' => 'anything']));
    }

    public function testEachRefusedAttributeSaysWhy(): void
    {
        self::assertSame([
            'format' => 'not_a_choice',
            'gtin' => 'required',
            'pages' => 'invalid',
            'signed' => 'invalid',
            'themes' => 'not_a_choice',
        ], $this->types->problemsOf('book', ['pages' => 'many', 'format' => 'scroll', 'themes' => 'horror,romance', 'signed' => 'maybe']));
    }

    public function testTheKitOfAnotherTypeIsNotChecked(): void
    {
        self::assertSame(['gtin' => 'required'], $this->types->problemsOf('dice', ['pages' => 'many', 'format' => 'scroll']));
    }

    public function testAFormulaIsComputedNeverReadFromTheAttributes(): void
    {
        self::assertSame([], $this->types->problemsOf('book', ['gtin' => '9780306406157', 'pages' => '320', 'weight' => 'heavy']));
    }

    public function testAnUnknownTypeIsRefused(): void
    {
        try {
            $this->types->problemsOf('vinyl', []);
            self::fail('No kit is named vinyl.');
        } catch (CatalogRefused $catalogRefused) {
            self::assertSame('No product type is named vinyl.', $catalogRefused->getMessage());
            self::assertInstanceOf(InvalidInput::class, $catalogRefused->getPrevious());
        }
    }

    public function testTheSchemaIsNamedByTheConfiguration(): void
    {
        $types = new CustomFieldsProductTypes($this->schemas('goods'), new Validator(), 'goods');
        self::assertSame(['gtin' => 'required'], $types->problemsOf('dice', []));

        $this->expectException(UnknownSchema::class);

        new CustomFieldsProductTypes($this->schemas('goods'), new Validator())->problemsOf('dice', []);
    }

    private function schemas(string $name): Schemas
    {
        $schema = new Schema($name, new FieldSet([new Field('gtin', FieldType::Text, 'GTIN', required: true)]), new Kits([
            new Kit('book', 'Book', [
                new Field('pages', FieldType::Integer, 'Pages', min: 1),
                new Field('format', FieldType::Choice, 'Format', choices: ['hardcover', 'paperback']),
                new Field('themes', FieldType::MultiChoice, 'Themes', choices: ['horror', 'mystery']),
                new Field('signed', FieldType::Boolean, 'Signed'),
                new Field('weight', FieldType::Formula, 'Weight', formula: 'pages * 2'),
            ]),
            new Kit('dice', 'Dice', [new Field('faces', FieldType::Integer, 'Faces')]),
        ]));

        return new Schemas([new readonly class($schema) implements SchemaSourceInterface {
            public function __construct(private Schema $schema)
            {
            }

            #[Override]
            public function names(): array
            {
                return [$this->schema->name];
            }

            #[Override]
            public function schema(string $name): ?Schema
            {
                return $name === $this->schema->name ? $this->schema : null;
            }
        }]);
    }
}
