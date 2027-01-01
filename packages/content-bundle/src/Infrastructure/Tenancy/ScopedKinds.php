<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Infrastructure\Tenancy;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Override;
use Phil\ContentBundle\Application\Contract\ContentTenant;
use Phil\ContentBundle\Infrastructure\Doctrine\ContentRoots;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Infrastructure\Doctrine\EntityTenant;
use Phil\TenancyBundle\Infrastructure\Doctrine\TenantColumn;

/**
 * The kinds whose root carries `#[TenantScoped]`, read as the Doctrine filter of `phil/tenancy-bundle` reads it, and the
 * tenant each of their roots belongs to.
 */
final readonly class ScopedKinds implements ContentTenant
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ContentRoots $roots,
        private TenantContext $tenants,
    ) {
    }

    #[Override]
    public function of(string $resourceKey): ?string
    {
        return $this->isScoped($resourceKey) ? $this->active() : '';
    }

    /**
     * A kind nobody declared is not: it has no content either.
     */
    public function isScoped(string $resourceKey): bool
    {
        return \in_array($resourceKey, $this->roots->resourceKeys(), true) && null !== $this->field($this->roots->classOf($resourceKey));
    }

    /**
     * The reference of the tenant at work, or `null` outside any.
     */
    public function active(): ?string
    {
        return $this->tenants->current()?->value;
    }

    /**
     * The reference of the tenant a root of a scoped kind belongs to, or `null` when it names none.
     */
    public function owner(object $root): ?string
    {
        $metadata = $this->entityManager->getClassMetadata($root::class);
        $field = $this->field($metadata->getName());

        if (null === $field) {
            return null;
        }

        $this->entityManager->initializeObject($root);

        return EntityTenant::of($this->entityManager, $metadata, $field, $root);
    }

    /**
     * The field that holds the tenant of a root class, read on the top of its inheritance hierarchy.
     *
     * @param class-string $class
     */
    private function field(string $class): ?string
    {
        /** @var ClassMetadata<object> $top */
        $top = $this->entityManager->getClassMetadata($this->entityManager->getClassMetadata($class)->rootEntityName);

        return TenantColumn::field($top);
    }
}
