<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Tests\Unit\Application;

use Phil\CustomFields\Audience;
use Phil\CustomFields\Field;
use Phil\CustomFieldsBundle\Application\Exposures;
use Phil\CustomFieldsBundle\Tests\Fixtures\Courses;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Exposures::class)]
final class ExposuresTest extends TestCase
{
    public function testTheStaffAudienceNeedsTheStaffPermission(): void
    {
        self::assertSame(Audience::Public, new Exposures(Courses::permissions())->audience(Audience::Staff));
        self::assertSame(Audience::Staff, new Exposures(Courses::permissions(['ROLE_ADMIN']))->audience(Audience::Staff));
        self::assertSame(Audience::Public, new Exposures(Courses::permissions(['ROLE_ADMIN']), 'ROLE_STAFF')->audience(Audience::Staff));
        self::assertSame(Audience::Staff, new Exposures(Courses::permissions(['ROLE_STAFF']), 'ROLE_STAFF')->audience(Audience::Staff));
    }

    public function testWithoutStaffPermissionEveryPageChoosesItsAudience(): void
    {
        self::assertSame(Audience::Staff, new Exposures(Courses::permissions(), null)->audience(Audience::Staff));
    }

    public function testThePublicAudienceIsAlwaysGranted(): void
    {
        self::assertSame(Audience::Public, new Exposures(Courses::permissions())->audience(Audience::Public));
        self::assertSame(Audience::Public, new Exposures(Courses::permissions(['ROLE_ADMIN']))->audience(Audience::Public));
    }

    public function testTheExposureSeesWhatItsAudienceAndPermissionsSee(): void
    {
        $fieldSet = Courses::fieldSet();
        $keys = static fn (array $fields): array => array_map(static fn (Field $field): string => $field->key, $fields);

        self::assertSame(['hours', 'level', 'summary', 'code', 'seats', 'online', 'starts', 'topics'], $keys(new Exposures(Courses::permissions())->for(Audience::Staff)->visibleFields($fieldSet)));
        self::assertSame(['hours', 'level', 'summary', 'code', 'seats', 'online', 'starts', 'topics', 'rate', 'cost', 'grade_note'], $keys(new Exposures(Courses::permissions(['ROLE_ADMIN', 'ROLE_GRADER']))->for(Audience::Staff)->visibleFields($fieldSet)));
        self::assertSame(['hours', 'level', 'summary', 'code', 'seats', 'online', 'starts', 'topics', 'grade_note'], $keys(new Exposures(Courses::permissions(['ROLE_ADMIN', 'ROLE_GRADER']))->for(Audience::Public)->visibleFields($fieldSet)));
    }
}
