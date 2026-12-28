<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Tests\Functional\App;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Phil\LivePreviewBundle\Tests\Functional\App\Entity\Article;

/**
 * @extends ServiceEntityRepository<Article>
 */
class ArticleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Article::class);
    }
}
