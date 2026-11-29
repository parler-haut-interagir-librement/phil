<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Tests\Fixtures;

use Phil\CustomFields\Field;
use Phil\CustomFields\FieldSet;
use Phil\CustomFields\FieldType;
use Phil\CustomFields\Kit;
use Phil\CustomFields\Kits;
use Phil\CustomFields\PermissionCheckerInterface;
use Phil\CustomFields\Visibility;
use Phil\CustomFieldsBundle\Application\Schema;

/**
 * The custom fields of a course, every type and every visibility.
 */
final class Courses
{
    public static function fieldSet(): FieldSet
    {
        return new FieldSet([
            new Field('hours', FieldType::Decimal, 'Training hours', required: true, min: 0, max: 100, scale: 1),
            new Field('level', FieldType::Choice, 'Level', choices: ['Beginner', 'Advanced'], default: 'Beginner'),
            new Field('summary', FieldType::LongText, 'Summary', max: 500, section: 'Description'),
            new Field('code', FieldType::Text, 'Code', required: true, max: 12, section: 'Description'),
            new Field('seats', FieldType::Integer, 'Seats', min: 1),
            new Field('online', FieldType::Boolean, 'Online'),
            new Field('starts', FieldType::Date, 'Starts', min: '2026-01-01'),
            new Field('topics', FieldType::MultiChoice, 'Topics', choices: ['Safety', 'Health', 'Law'], max: 2),
            new Field('rate', FieldType::Decimal, 'Hourly cost', visibility: Visibility::Internal, section: 'Budget'),
            new Field('cost', FieldType::Formula, 'Cost', formula: 'hours * rate', visibility: Visibility::Internal, section: 'Budget'),
            new Field('grade_note', FieldType::Text, 'Grading note', visibility: Visibility::Restricted, permission: 'ROLE_GRADER'),
        ]);
    }

    public static function withSecret(): FieldSet
    {
        return new FieldSet([
            new Field('title', FieldType::Text, 'Title', required: true),
            new Field('access_code', FieldType::Text, 'Access code', required: true, visibility: Visibility::Secret),
        ]);
    }

    public static function schema(): Schema
    {
        return new Schema('course', new FieldSet([new Field('title', FieldType::Text, 'Title', required: true)]), new Kits([
            new Kit('safety', 'Workplace safety', [new Field('certificate', FieldType::Date, 'Certificate expires')], categories: ['safety']),
            new Kit('translation', 'Translation', [new Field('translator', FieldType::Text, 'Translator')]),
        ]));
    }

    /**
     * @param list<string> $granted
     */
    public static function permissions(array $granted = []): PermissionCheckerInterface
    {
        return new readonly class($granted) implements PermissionCheckerInterface {
            /**
             * @param list<string> $granted
             */
            public function __construct(private array $granted)
            {
            }

            public function isGranted(string $permission): bool
            {
                return \in_array($permission, $this->granted, true);
            }
        };
    }
}
