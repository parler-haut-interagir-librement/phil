<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Internal;

use DateTimeImmutable;
use Phil\ContentExpiry\Internal\Records;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\ContentExpiry\Rule\ExpiryRule;
use Phil\ContentExpiry\Rule\ExpiryRules;
use Phil\ContentExpiry\Store\InMemoryExpiryStore;
use Phil\ContentExpiry\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Records::class)]
final class RecordsTest extends TestCase
{
    /**
     * From the verification, else from when it is followed, else from now; its own delay before the one of its kind.
     */
    #[TestWith(['2027-01-02', '2027-01-01', null, '2027-01-12'])]
    #[TestWith([null, '2027-01-01', null, '2027-01-11'])]
    #[TestWith([null, null, null, '2027-03-11'])]
    #[TestWith([null, null, 3, '2027-03-04'])]
    public function testAVerificationEndsAfterItsDelay(?string $verified, ?string $tracked, ?int $every, string $end): void
    {
        $at = static fn (?string $day): ?DateTimeImmutable => null === $day ? null : World::at($day);
        $records = new Records(new InMemoryExpiryStore(), new ExpiryRules(new ExpiryRule('page', reviewEveryDays: 10)));
        $record = $records->dated(new ExpiryRecord(World::page(), trackedAt: $at($tracked), reviewEveryDays: $every, verifiedAt: $at($verified)), World::at('2027-03-01'));

        self::assertEquals(World::at($end), $record->nextReviewAt);
    }
}
