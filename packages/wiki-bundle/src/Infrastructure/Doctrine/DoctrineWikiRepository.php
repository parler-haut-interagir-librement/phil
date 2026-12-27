<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Override;
use Phil\WikiBundle\Domain\Contract\PageLockInterface;
use Phil\WikiBundle\Domain\Contract\WikiRepositoryInterface;
use Phil\WikiBundle\Domain\Model\Category;
use Phil\WikiBundle\Domain\Model\Link;
use Phil\WikiBundle\Domain\Model\Page;
use Phil\WikiBundle\Domain\Model\Redirect;
use Phil\WikiBundle\Domain\Model\Revision;
use Phil\WikiBundle\Domain\ValueObject\WantedPage;

/**
 * The wiki in Doctrine: each write is flushed before the method returns, within the transaction of
 * `transactional()` when one runs, and the listings sort and filter in SQL on the indexed columns. An author is compared
 * with the length of the identifier too: `utf8mb4_bin` ignores final spaces, which PHP does not.
 */
final readonly class DoctrineWikiRepository implements WikiRepositoryInterface, PageLockInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function transactional(callable $work): mixed
    {
        return $this->entityManager->wrapInTransaction(static fn (): mixed => $work());
    }

    /**
     * Both rows are read for update: a plain read would answer from the snapshot MySQL keeps when the caller's
     * transaction began before the other save.
     */
    #[Override]
    public function lockLatest(Page $page): ?Revision
    {
        $locked = $this->current($this->pages()->where('p.id = :id')->setParameter('id', $page->id()));

        if (!$locked instanceof Page) {
            return null;
        }

        $revision = $this->current($this->entityManager->createQueryBuilder()
            ->select('r')
            ->from(Revision::class, 'r')
            ->where('r.pageId = :page')
            ->andWhere('r.number = :number')
            ->setParameter('page', $locked->id())
            ->setParameter('number', $locked->latestRevision()));

        return $revision instanceof Revision ? $revision : null;
    }

    #[Override]
    public function find(string $id): ?Page
    {
        return $this->entityManager->find(Page::class, $id);
    }

    #[Override]
    public function findBySlug(string $wiki, string $slug): ?Page
    {
        return $this->entityManager->getRepository(Page::class)->findOneBy(['wiki' => $wiki, 'slug' => $slug]);
    }

    #[Override]
    public function save(Page $page): void
    {
        $this->entityManager->persist($page);
        $this->entityManager->flush();
    }

    #[Override]
    public function remove(Page $page): void
    {
        $this->entityManager->wrapInTransaction(function () use ($page): void {
            $this->entityManager->flush();

            foreach ([Revision::class, Link::class, Category::class, Redirect::class] as $class) {
                $this->entityManager->createQueryBuilder()
                    ->delete($class, 'x')
                    ->where('x.pageId = :page')
                    ->setParameter('page', $page->id())
                    ->getQuery()
                    ->execute();
            }

            $this->entityManager->remove($page);
        });
    }

    #[Override]
    public function children(string $wiki, ?string $parentId, int $limit): array
    {
        $query = $this->pages()->where('p.wiki = :wiki')->setParameter('wiki', $wiki);
        null === $parentId ? $query->andWhere('p.parentId IS NULL') : $query->andWhere('p.parentId = :parent')->setParameter('parent', $parentId);

        /** @var list<Page> */
        return $query->orderBy('p.position')->addOrderBy('p.id')->setMaxResults($limit)->getQuery()->getResult();
    }

    #[Override]
    public function childrenOf(string $wiki, array $parentIds, int $limit): array
    {
        if ([] === $parentIds || $limit < 1) {
            return [];
        }

        /** @var list<Page> */
        return $this->pages()
            ->where('p.wiki = :wiki')
            ->andWhere('p.parentId IN (:parents)')
            ->setParameter('wiki', $wiki)
            ->setParameter('parents', $parentIds)
            ->orderBy('p.parentId')
            ->addOrderBy('p.position')
            ->addOrderBy('p.id')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function countChildren(string $wiki, ?string $parentId): int
    {
        $query = $this->entityManager->createQueryBuilder()->select('COUNT(p.id)')->from(Page::class, 'p')->where('p.wiki = :wiki')->setParameter('wiki', $wiki);
        null === $parentId ? $query->andWhere('p.parentId IS NULL') : $query->andWhere('p.parentId = :parent')->setParameter('parent', $parentId);

        return (int) $query->getQuery()->getSingleScalarResult();
    }

    #[Override]
    public function recent(string $wiki, int $limit, int $offset): array
    {
        /** @var list<Page> */
        return $this->pages()
            ->where('p.wiki = :wiki')
            ->setParameter('wiki', $wiki)
            ->orderBy('p.updatedAt', 'DESC')
            ->addOrderBy('p.id', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function titles(string $wiki, int $limit): array
    {
        /** @var list<array{slug: string, title: string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('p.slug', 'p.title')
            ->from(Page::class, 'p')
            ->where('p.wiki = :wiki')
            ->setParameter('wiki', $wiki)
            ->orderBy('p.slug')
            ->setMaxResults($limit)
            ->getQuery()
            ->getArrayResult();

        return array_column($rows, 'title', 'slug');
    }

    #[Override]
    public function existingSlugs(string $wiki, array $slugs): array
    {
        if ([] === $slugs) {
            return [];
        }

        $held = [];

        foreach ([[Page::class, 'p'], [Redirect::class, 'r']] as [$class, $alias]) {
            /** @var list<string> $found */
            $found = $this->entityManager->createQueryBuilder()
                ->select($alias.'.slug')
                ->from($class, $alias)
                ->where($alias.'.wiki = :wiki')
                ->andWhere($alias.'.slug IN (:slugs)')
                ->setParameter('wiki', $wiki)
                ->setParameter('slugs', $slugs)
                ->getQuery()
                ->getSingleColumnResult();
            $held = [...$held, ...$found];
        }

        return array_values(array_intersect($slugs, $held));
    }

    #[Override]
    public function orphans(string $wiki, int $limit, int $offset): array
    {
        /** @var list<Page> */
        return $this->pages()
            ->where('p.wiki = :wiki')
            ->andWhere(\sprintf('NOT EXISTS (SELECT l.pageId FROM %s l WHERE l.wiki = p.wiki AND l.targetSlug = p.slug)', Link::class))
            ->setParameter('wiki', $wiki)
            ->orderBy('p.title')
            ->addOrderBy('p.id')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function wanted(string $wiki, array $sourceIds, int $limit, int $offset): array
    {
        /** @var list<array{slug: string, title: string, links: int|string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('l.targetSlug AS slug', 'MIN(l.targetTitle) AS title', 'COUNT(l.pageId) AS links')
            ->from(Link::class, 'l')
            ->where('l.wiki = :wiki')
            ->andWhere('l.pageId IN (:sources)')
            ->andWhere($this->unheld('l'))
            ->setParameter('wiki', $wiki)
            ->setParameter('sources', $sourceIds)
            ->groupBy('l.targetSlug')
            ->orderBy('links', 'DESC')
            ->addOrderBy('l.targetSlug')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $row): WantedPage => new WantedPage($row['slug'], $row['title'], (int) $row['links']), $rows);
    }

    #[Override]
    public function wantedSources(string $wiki, int $limit, int $offset): array
    {
        /** @var list<Page> */
        return $this->pages()
            ->where('p.wiki = :wiki')
            ->andWhere(\sprintf('p.id IN (SELECT ls.pageId FROM %s ls WHERE ls.wiki = :wiki AND %s)', Link::class, $this->unheld('ls')))
            ->setParameter('wiki', $wiki)
            ->orderBy('p.id')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function bySlug(string $wiki, int $limit): array
    {
        /** @var list<Page> */
        return $this->pages()
            ->where('p.wiki = :wiki')
            ->setParameter('wiki', $wiki)
            ->orderBy('p.slug')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function revision(string $pageId, int $number): ?Revision
    {
        return $this->entityManager->getRepository(Revision::class)->findOneBy(['pageId' => $pageId, 'number' => $number]);
    }

    #[Override]
    public function saveRevision(Revision $revision): void
    {
        $this->entityManager->persist($revision);
        $this->entityManager->flush();
    }

    #[Override]
    public function history(string $pageId, int $limit, int $offset): array
    {
        /** @var list<Revision> */
        return $this->entityManager->createQueryBuilder()
            ->select('r')
            ->from(Revision::class, 'r')
            ->where('r.pageId = :page')
            ->setParameter('page', $pageId)
            ->orderBy('r.number', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function reassign(string $author, string $replacement): int
    {
        return $this->entityManager->wrapInTransaction(function () use ($author, $replacement): int {
            $this->entityManager->flush();
            $changed = $this->entityManager->createQueryBuilder()
                ->update(Revision::class, 'r')
                ->set('r.author', ':to')
                ->where('r.author = :from AND LENGTH(r.author) = LENGTH(:from)')
                ->setParameter('to', $replacement)
                ->setParameter('from', $author)
                ->getQuery()
                ->execute();
            $this->entityManager->clear();

            return \is_int($changed) ? $changed : 0;
        });
    }

    #[Override]
    public function replaceLinks(string $pageId, array $links): void
    {
        $this->replace(Link::class, $pageId, $links);
    }

    #[Override]
    public function linksFrom(string $pageId): array
    {
        /** @var list<Link> */
        return $this->entityManager->getRepository(Link::class)->findBy(['pageId' => $pageId], ['targetSlug' => 'ASC']);
    }

    #[Override]
    public function linking(string $wiki, array $slugs, int $limit, int $offset): array
    {
        if ([] === $slugs) {
            return [];
        }

        /** @var list<Page> */
        return $this->pages()
            ->where('p.wiki = :wiki')
            ->andWhere(\sprintf('p.id IN (SELECT l.pageId FROM %s l WHERE l.wiki = :wiki AND l.targetSlug IN (:slugs))', Link::class))
            ->setParameter('wiki', $wiki)
            ->setParameter('slugs', $slugs)
            ->orderBy('p.title')
            ->addOrderBy('p.id')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function redirect(string $wiki, string $slug): ?Redirect
    {
        return $this->entityManager->find(Redirect::class, ['wiki' => $wiki, 'slug' => $slug]);
    }

    #[Override]
    public function saveRedirect(Redirect $redirect): void
    {
        $this->entityManager->persist($redirect);
        $this->entityManager->flush();
    }

    #[Override]
    public function removeRedirect(Redirect $redirect): void
    {
        $this->entityManager->remove($redirect);
        $this->entityManager->flush();
    }

    #[Override]
    public function redirectsTo(string $pageId): array
    {
        /** @var list<Redirect> */
        return $this->entityManager->getRepository(Redirect::class)->findBy(['pageId' => $pageId], ['slug' => 'ASC']);
    }

    #[Override]
    public function replaceCategories(string $pageId, array $categories): void
    {
        $this->replace(Category::class, $pageId, $categories);
    }

    #[Override]
    public function categoriesOf(string $pageId): array
    {
        /** @var list<Category> */
        return $this->entityManager->getRepository(Category::class)->findBy(['pageId' => $pageId], ['key' => 'ASC']);
    }

    #[Override]
    public function inCategory(string $wiki, string $key, int $limit, int $offset): array
    {
        /** @var list<Page> */
        return $this->pages()
            ->where('p.wiki = :wiki')
            ->andWhere(\sprintf('p.id IN (SELECT c.pageId FROM %s c WHERE c.wiki = :wiki AND c.key = :key)', Category::class))
            ->setParameter('wiki', $wiki)
            ->setParameter('key', $key)
            ->orderBy('p.title')
            ->addOrderBy('p.id')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    /**
     * The DQL condition that no page nor redirect holds the target of the link aliased.
     */
    private function unheld(string $link): string
    {
        return \sprintf(
            'NOT EXISTS (SELECT hp.id FROM %1$s hp WHERE hp.wiki = %3$s.wiki AND hp.slug = %3$s.targetSlug) AND NOT EXISTS (SELECT hr.pageId FROM %2$s hr WHERE hr.wiki = %3$s.wiki AND hr.slug = %3$s.targetSlug)',
            Page::class,
            Redirect::class,
            $link,
        );
    }

    /**
     * The row as the store holds it now, locked for writing, read over the object already loaded.
     */
    private function current(QueryBuilder $query): mixed
    {
        return $query->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();
    }

    private function pages(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('p')->from(Page::class, 'p');
    }

    /**
     * Removes the rows of the page, flushed before the new ones are inserted: Doctrine inserts before it deletes, and
     * a new row may carry the key of a removed one.
     *
     * @param class-string<Link|Category> $class
     * @param list<Link|Category>         $rows
     */
    private function replace(string $class, string $pageId, array $rows): void
    {
        $this->entityManager->wrapInTransaction(function () use ($class, $pageId, $rows): void {
            foreach ($this->entityManager->getRepository($class)->findBy(['pageId' => $pageId]) as $old) {
                $this->entityManager->remove($old);
            }

            $this->entityManager->flush();

            foreach ($rows as $row) {
                $this->entityManager->persist($row);
            }
        });
    }
}
