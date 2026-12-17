<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Tests\Unit\Integrations;

use DateTimeImmutable;
use Phil\OrganizationsBundle\Domain\Model\Organization;
use Phil\OrganizationsBundle\Domain\ValueObject\OrganizationId;
use Phil\OrganizationsBundle\Domain\ValueObject\OrganizationName;
use Phil\OrganizationsBundle\Infrastructure\Memory\InMemoryOrganizationStore;
use Phil\Slug\Slug;
use Phil\VerificationMarks\SubjectRef;
use Phil\VerificationMarksBundle\Infrastructure\Organizations\OrganizationsBundleNames;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(OrganizationsBundleNames::class)]
final class OrganizationsBundleNamesTest extends TestCase
{
    public function testAnOrganizationOfTheStoreIsNamed(): void
    {
        $store = new InMemoryOrganizationStore();
        $organization = Organization::create(OrganizationId::fromString('o1'), OrganizationName::fromString('Les Amis du Livre'), Slug::fromString('amis'), new DateTimeImmutable('2026-06-01 10:00:00 UTC'));
        $store->saveOrganization($organization);
        $organization->archive(new DateTimeImmutable('2026-06-02 10:00:00 UTC'));
        $store->saveOrganization($organization);

        $names = new OrganizationsBundleNames($store);

        self::assertSame('Les Amis du Livre', $names->nameOf(new SubjectRef('organization', 'o1')));
        self::assertNull($names->nameOf(new SubjectRef('organization', 'o2')));
        self::assertNull($names->nameOf(new SubjectRef('team', 'o1')));
        self::assertNull($names->nameOf(new SubjectRef('organization', 'o 1')));
        self::assertSame('Les Amis du Livre', new OrganizationsBundleNames($store, 'org')->nameOf(new SubjectRef('org', 'o1')));
        self::assertNull(new OrganizationsBundleNames($store, 'org')->nameOf(new SubjectRef('organization', 'o1')));
    }
}
