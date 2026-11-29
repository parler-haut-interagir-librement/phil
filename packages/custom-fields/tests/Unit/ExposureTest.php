<?php

declare(strict_types=1);

namespace Phil\CustomFields\Tests\Unit;

use Phil\CustomFields\Audience;
use Phil\CustomFields\Exposure;
use Phil\CustomFields\Field;
use Phil\CustomFields\FieldSet;
use Phil\CustomFields\FieldType;
use Phil\CustomFields\PermissionCheckerInterface;
use Phil\CustomFields\Record;
use Phil\CustomFields\Validator;
use Phil\CustomFields\Visibility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Exposure::class)]
final class ExposureTest extends TestCase
{
    private FieldSet $set;

    protected function setUp(): void
    {
        $this->set = new FieldSet([
            new Field('title', FieldType::Text, 'Title'),
            new Field('cost', FieldType::Decimal, 'Cost', visibility: Visibility::Internal),
            new Field('salary', FieldType::Decimal, 'Salary', visibility: Visibility::Restricted, permission: 'hr'),
            new Field('token', FieldType::Text, 'Token', visibility: Visibility::Secret),
            new Field('double', FieldType::Formula, 'Double', formula: 'cost * 2', visibility: Visibility::Internal),
        ]);
    }

    public function testThePublicSeesPublicFields(): void
    {
        $exposure = new Exposure($this->permissions());

        self::assertSame(['title'], $this->keys($exposure->visibleFields($this->set)));
        self::assertSame(['title'], $this->keys($exposure->editableFields($this->set)));
        self::assertSame(['title' => 'Course'], $exposure->values($this->record()));
    }

    public function testAPermissionShowsARestrictedField(): void
    {
        $exposure = new Exposure($this->permissions('hr'), Audience::Public);

        self::assertSame(['title', 'salary'], $this->keys($exposure->visibleFields($this->set)));
        self::assertSame(['title', 'salary'], $this->keys($exposure->editableFields($this->set)));
        self::assertSame(['title' => 'Course', 'salary' => '50000.00'], $exposure->values($this->record()));
        self::assertSame(['title'], $this->keys(new Exposure($this->permissions('sales'))->visibleFields($this->set)));
    }

    public function testTheStaffSeesInternalFieldsAndWritesSecrets(): void
    {
        $exposure = new Exposure($this->permissions(), Audience::Staff);

        self::assertSame(['title', 'cost', 'double'], $this->keys($exposure->visibleFields($this->set)));
        self::assertSame(['title', 'cost', 'token'], $this->keys($exposure->editableFields($this->set)));
        self::assertSame(['title' => 'Course', 'cost' => '12.00', 'double' => 24.0], $exposure->values($this->record()));
        self::assertFalse($exposure->canSee($this->set->field('token')));
        self::assertTrue($exposure->canEdit($this->set->field('token')));
        self::assertFalse($exposure->canEdit($this->set->field('double')));
        self::assertTrue($exposure->canSee($this->set->field('double')));
    }

    private function record(): Record
    {
        return new Validator()->validate($this->set, ['title' => 'Course', 'cost' => '12', 'salary' => '50000', 'token' => 's3cret'])->record();
    }

    /**
     * @param list<Field> $fields
     *
     * @return list<string>
     */
    private function keys(array $fields): array
    {
        return array_map(static fn (Field $field): string => $field->key, $fields);
    }

    private function permissions(string ...$granted): PermissionCheckerInterface
    {
        return new readonly class(array_values($granted)) implements PermissionCheckerInterface {
            /**
             * @param list<string> $granted
             */
            public function __construct(
                private array $granted,
            ) {
            }

            public function isGranted(string $permission): bool
            {
                return \in_array($permission, $this->granted, true);
            }
        };
    }
}
