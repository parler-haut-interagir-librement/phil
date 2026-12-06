<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Phil\WikiBundle\Domain\Identifier;

/**
 * A former slug of a renamed page, kept so that its old address and the links written to its old title still find it.
 * A page created later under that slug takes it back.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_wiki_redirect_page', columns: ['page_id'])]
final class Redirect
{
    public const string TABLE = 'phil_wiki_redirect';

    #[ORM\Id]
    #[ORM\Column(name: 'wiki', length: Identifier::MAX_WIKI_LENGTH)]
    private string $wiki;

    #[ORM\Id]
    #[ORM\Column(name: 'slug', length: Identifier::MAX_SLUG_LENGTH)]
    private string $slug;

    #[ORM\Column(name: 'page_id', length: 26, options: ['fixed' => true])]
    private string $pageId;

    public function __construct(string $wiki, string $slug, string $pageId)
    {
        $this->wiki = Identifier::wiki($wiki);
        $this->slug = Identifier::slug($slug);
        $this->pageId = Identifier::id($pageId, 'page');
    }

    public function wiki(): string
    {
        return $this->wiki;
    }

    public function slug(): string
    {
        return $this->slug;
    }

    public function pageId(): string
    {
        return $this->pageId;
    }
}
