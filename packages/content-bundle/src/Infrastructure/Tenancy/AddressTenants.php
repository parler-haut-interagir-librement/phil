<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Infrastructure\Tenancy;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Phil\ContentBundle\Application\Publication\PublishedContent;
use Phil\ContentBundle\Application\Publication\PublishedContents;
use Phil\ContentBundle\Domain\Capability\RoutableCapable;
use Phil\ContentBundle\Domain\Content\ContentRoot;
use Phil\ContentBundle\Domain\Content\SingleRoot;
use Phil\ContentBundle\Domain\Repository\ContentRootRepository;
use Phil\ContentBundle\Domain\Routing\Route;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentBundle\Infrastructure\Doctrine\ContentRoots;
use Phil\LocaleDimensions\DeclaredLocales;
use Phil\LocaleDimensions\Locale;
use Phil\Slug\Slug;

/**
 * Gives their tenant to the addresses and the single contents written before `tenant_key` existed, from the root each
 * one names; and finds the published contents whose address another tenant took meanwhile.
 *
 * Nothing is read through the tenant at work: the command runs for all of them.
 */
final readonly class AddressTenants
{
    private const int BATCH = 200;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ScopedKinds $kinds,
        private EveryTenant $everyTenant,
        private ContentRoots $contentRoots,
        private ContentRootRepository $roots,
        private PublishedContents $published,
        private DeclaredLocales $locales,
    ) {
    }

    /**
     * @return array{assigned: int, ownerless: list<string>, refused: list<string>} how many contents were given their
     *                                                                              tenant, and the references of those
     *                                                                              without one and of those whose address
     *                                                                              was published again meanwhile
     */
    public function assign(bool $dryRun = false): array
    {
        $assigned = [];
        $ownerless = [];
        $refused = [];

        foreach ($this->scopedKinds() as $resourceKey) {
            foreach ([$this->routeTable(), SingleRoot::TABLE] as $table) {
                foreach ($this->unassigned($table, $resourceKey) as $reference) {
                    $tenant = $this->owner($reference);

                    if (null === $tenant) {
                        $ownerless[] = $reference->toString();
                    } elseif ($dryRun || $this->give($table, $reference, $tenant)) {
                        $assigned[$reference->toString()] = true;
                    } else {
                        $refused[] = $reference->toString();
                    }
                }
            }
        }

        return ['assigned' => \count($assigned), 'ownerless' => array_values(array_unique($ownerless)), 'refused' => array_values(array_unique($refused))];
    }

    /**
     * The contents published under a slug in a locale, and without an address there: saving and publishing them again
     * gives it back.
     *
     * @return list<array{string, string}> the reference of each content, and the locale
     */
    public function withoutAddress(): array
    {
        return $this->everyTenant->read(function (): array {
            $missing = [];

            foreach ($this->scopedKinds() as $resourceKey) {
                foreach ($this->locales->all() as $locale) {
                    foreach ($this->published->chunks($resourceKey, $locale) as $chunk) {
                        $missing = [...$missing, ...$this->withoutRoute($resourceKey, $locale, $chunk)];
                    }
                }
            }

            return $missing;
        });
    }

    /**
     * @return list<string>
     */
    private function scopedKinds(): array
    {
        return array_values(array_filter($this->contentRoots->resourceKeys(), $this->kinds->isScoped(...)));
    }

    /**
     * Each content once, in batches that follow one another by identifier: a content without a tenant stays in the table.
     *
     * @return iterable<ContentReference>
     */
    private function unassigned(string $table, string $resourceKey): iterable
    {
        $last = '';

        do {
            /** @var list<string> $identifiers */
            $identifiers = $this->entityManager->getConnection()->createQueryBuilder()
                ->select('DISTINCT resource_id')
                ->from($table)
                ->where("tenant_key = ''", 'resource_key = :kind', 'resource_id > :last')
                ->orderBy('resource_id')
                ->setMaxResults(self::BATCH)
                ->setParameter('kind', $resourceKey)
                ->setParameter('last', $last)
                ->fetchFirstColumn();

            foreach ($identifiers as $identifier) {
                yield ContentReference::of($resourceKey, $identifier);
                $last = $identifier;
            }

            $this->entityManager->clear();
        } while (self::BATCH === \count($identifiers));
    }

    private function owner(ContentReference $reference): ?string
    {
        return $this->everyTenant->read(function () use ($reference): ?string {
            $root = $this->roots->find($reference);

            return $root instanceof ContentRoot ? $this->kinds->owner($root) : null;
        });
    }

    /**
     * Whether the rows of the content took its tenant: not when the tenant already holds the same address.
     */
    private function give(string $table, ContentReference $reference, string $tenant): bool
    {
        try {
            $this->entityManager->getConnection()->update($table, ['tenant_key' => $tenant], ['tenant_key' => '', 'resource_key' => $reference->resourceKey, 'resource_id' => $reference->resourceId]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    /**
     * @param list<PublishedContent> $contents
     *
     * @return list<array{string, string}>
     */
    private function withoutRoute(string $resourceKey, Locale $locale, array $contents): array
    {
        $addressed = array_filter($contents, static fn (PublishedContent $content): bool => $content->content instanceof RoutableCapable && $content->content->getSlug() instanceof Slug);

        if ([] === $addressed) {
            return [];
        }

        $held = $this->entityManager->getConnection()->createQueryBuilder()
            ->select('resource_id')
            ->from($this->routeTable())
            ->where('resource_key = :kind', 'locale = :locale', 'history = :history', 'resource_id IN (:contents)')
            ->setParameter('kind', $resourceKey)
            ->setParameter('locale', $locale->value)
            ->setParameter('history', false, ParameterType::BOOLEAN)
            ->setParameter('contents', array_values(array_map(static fn (PublishedContent $content): string => $content->reference->resourceId, $addressed)), ArrayParameterType::STRING)
            ->fetchFirstColumn();
        $missing = [];

        foreach ($addressed as $content) {
            if (!\in_array($content->reference->resourceId, $held, true)) {
                $missing[] = [$content->reference->toString(), $locale->value];
            }
        }

        return $missing;
    }

    private function routeTable(): string
    {
        return $this->entityManager->getClassMetadata(Route::class)->getTableName();
    }
}
