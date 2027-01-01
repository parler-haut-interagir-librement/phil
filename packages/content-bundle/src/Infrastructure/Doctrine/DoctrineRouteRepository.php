<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\ContentBundle\Application\Contract\ContentTenant;
use Phil\ContentBundle\Domain\Repository\RouteRepository;
use Phil\ContentBundle\Domain\Routing\Route;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\LocaleDimensions\Locale;
use Phil\Slug\Slug;

/**
 * `RouteRepository` on the Doctrine ORM: a lookup by slug reads the unique index
 * `(tenant_key, resource_key, locale, slug)`, a lookup by content the index `(tenant_key, resource_key, resource_id,
 * locale)`. Each reads the routes of the tenant at work only, for a kind that belongs to tenants, and none outside any.
 */
final readonly class DoctrineRouteRepository implements RouteRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ContentTenant $tenants,
    ) {
    }

    #[Override]
    public function findBySlug(string $resourceKey, Locale $locale, Slug $slug): ?Route
    {
        return $this->find($resourceKey, ['locale' => $locale, 'slug' => $slug->value])[0] ?? null;
    }

    #[Override]
    public function findCurrent(ContentReference $content, Locale $locale): ?Route
    {
        return $this->find($content->resourceKey, ['resourceId' => $content->resourceId, 'locale' => $locale, 'history' => false])[0] ?? null;
    }

    /**
     * The identifiers in one `IN` list.
     *
     * @param list<string> $resourceIds
     *
     * @return list<Route>
     */
    #[Override]
    public function findCurrentAmong(string $resourceKey, Locale $locale, array $resourceIds): array
    {
        if ([] === $resourceIds) {
            return [];
        }

        return $this->find($resourceKey, ['resourceId' => $resourceIds, 'locale' => $locale, 'history' => false]);
    }

    /**
     * @return list<Route>
     */
    #[Override]
    public function findAllOf(ContentReference $content): array
    {
        return $this->find($content->resourceKey, ['resourceId' => $content->resourceId], ['locale' => 'ASC', 'history' => 'ASC', 'slug' => 'ASC']);
    }

    #[Override]
    public function add(Route $route): void
    {
        $this->entityManager->persist($route);
    }

    #[Override]
    public function remove(Route $route): void
    {
        $this->entityManager->remove($route);
    }

    /**
     * @param array<string, mixed>        $criteria
     * @param array<string, 'ASC'|'DESC'> $order
     *
     * @return list<Route>
     */
    private function find(string $resourceKey, array $criteria, array $order = []): array
    {
        $tenant = $this->tenants->of($resourceKey);

        if (null === $tenant) {
            return [];
        }

        return $this->entityManager->getRepository(Route::class)->findBy(['tenantKey' => $tenant, 'resourceKey' => $resourceKey, ...$criteria], $order);
    }
}
