<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Functional\App;

use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use Override;
use Phil\ContentExpiry\Tests\Functional\App\Entity\Article;
use Phil\ContentExpiry\Tests\Functional\App\Entity\ArticleDimension;
use Phil\ContentExpiry\Tests\Functional\App\Entity\ArticleId;
use Phil\Resource\ResourceReference;
use Phil\TrashBundle\Application\Captured;
use Phil\TrashBundle\Application\TrashHandler;
use Phil\TrashBundle\Domain\Model\TrashItem;

/**
 * The trash of the articles; the procedures have none.
 */
final readonly class ArticleTrash implements TrashHandler
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    #[Override]
    public function resourceKey(): string
    {
        return 'article';
    }

    #[Override]
    public function supports(object $resource): bool
    {
        return $resource instanceof Article;
    }

    #[Override]
    public function capture(object $resource): Captured
    {
        return new Captured($this->article($resource)->id()->toString(), 'An article', []);
    }

    #[Override]
    public function remove(object $resource): void
    {
        foreach ($this->entityManager->getRepository(ArticleDimension::class)->findAll() as $row) {
            if ($row->root() === $resource) {
                $this->entityManager->remove($row);
            }
        }

        $this->entityManager->remove($resource);
    }

    #[Override]
    public function parentExists(ResourceReference $parent): bool
    {
        return true;
    }

    #[Override]
    public function restore(TrashItem $item, ?ResourceReference $parent): Article
    {
        $article = new Article(ArticleId::fromString($item->resource()->id));
        $this->entityManager->persist($article);

        return $article;
    }

    #[Override]
    public function purge(TrashItem $item): void
    {
    }

    private function article(object $resource): Article
    {
        return $resource instanceof Article ? $resource : throw new LogicException('Only the articles have a trash.');
    }
}
