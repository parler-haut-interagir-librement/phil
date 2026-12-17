<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Infrastructure\Organizations;

use Override;
use Phil\OrganizationsBundle\Application\Contract\OrganizationStore;
use Phil\OrganizationsBundle\Domain\Exception\InvalidOrganization;
use Phil\OrganizationsBundle\Domain\ValueObject\OrganizationId;
use Phil\VerificationMarks\SubjectRef;
use Phil\VerificationMarksBundle\Application\Contract\OrganizationNamesInterface;

/**
 * The names of phil/organizations-bundle: a subject of the configured type is an organization of its store, by its
 * identifier, archived or not. Another type, or an identifier the store cannot hold, has no name.
 */
final readonly class OrganizationsBundleNames implements OrganizationNamesInterface
{
    public function __construct(
        private OrganizationStore $store,
        private string $type = 'organization',
    ) {
    }

    #[Override]
    public function nameOf(SubjectRef $organization): ?string
    {
        if ($organization->type !== $this->type) {
            return null;
        }

        try {
            $id = OrganizationId::fromString($organization->id);
        } catch (InvalidOrganization) {
            return null;
        }

        return $this->store->organization($id)?->name->value;
    }
}
