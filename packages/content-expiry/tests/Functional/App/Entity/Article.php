<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Functional\App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Override;
use Phil\ContentBundle\Domain\Content\AbstractContentRoot;

#[ORM\Entity]
#[ORM\Table(name: 'test_article')]
class Article extends AbstractContentRoot
{
    #[ORM\Id]
    #[ORM\Column(name: 'id')]
    private ArticleId $id;

    public function __construct(?ArticleId $id = null)
    {
        $this->id = $id ?? ArticleId::generate();
    }

    #[Override]
    public static function dimensionContentClass(): string
    {
        return ArticleDimension::class;
    }

    public function id(): ArticleId
    {
        return $this->id;
    }
}
