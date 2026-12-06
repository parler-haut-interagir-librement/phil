<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Phil\WikiBundle\Domain\Identifier;

/**
 * A link from a page to a title of its wiki, as found in its latest revision: the slug it points to, whether a page
 * holds it or not, and the title as it was first written. The links of a page are replaced at each revision; they give
 * the pages that link to a page, the wanted pages and the orphans.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_wiki_link_target', columns: ['wiki', 'target_slug'])]
final class Link
{
    public const string TABLE = 'phil_wiki_link';

    #[ORM\Id]
    #[ORM\Column(name: 'page_id', length: 26, options: ['fixed' => true])]
    private string $pageId;

    #[ORM\Id]
    #[ORM\Column(name: 'target_slug', length: Identifier::MAX_SLUG_LENGTH)]
    private string $targetSlug;

    #[ORM\Column(name: 'wiki', length: Identifier::MAX_WIKI_LENGTH)]
    private string $wiki;

    #[ORM\Column(name: 'target_title', length: Identifier::MAX_TITLE_LENGTH)]
    private string $targetTitle;

    public function __construct(string $pageId, string $wiki, string $targetSlug, string $targetTitle)
    {
        $this->pageId = Identifier::id($pageId, 'page');
        $this->wiki = Identifier::wiki($wiki);
        $this->targetSlug = Identifier::slug($targetSlug);
        $this->targetTitle = Identifier::title($targetTitle);
    }

    public function pageId(): string
    {
        return $this->pageId;
    }

    public function wiki(): string
    {
        return $this->wiki;
    }

    public function targetSlug(): string
    {
        return $this->targetSlug;
    }

    public function targetTitle(): string
    {
        return $this->targetTitle;
    }
}
