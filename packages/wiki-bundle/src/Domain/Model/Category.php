<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Phil\WikiBundle\Domain\Identifier;

/**
 * A category a page is filed under, as written, and its key — the name in lowercase — by which the pages of a
 * category are found whatever the case it was typed in.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_wiki_category_key', columns: ['wiki', 'category_key'])]
final class Category
{
    public const string TABLE = 'phil_wiki_category';

    #[ORM\Id]
    #[ORM\Column(name: 'page_id', length: 26, options: ['fixed' => true])]
    private string $pageId;

    #[ORM\Id]
    #[ORM\Column(name: 'category_key', length: Identifier::MAX_CATEGORY_LENGTH)]
    private string $key;

    #[ORM\Column(name: 'wiki', length: Identifier::MAX_WIKI_LENGTH)]
    private string $wiki;

    #[ORM\Column(name: 'name', length: Identifier::MAX_CATEGORY_LENGTH)]
    private string $name;

    public function __construct(string $pageId, string $wiki, string $name)
    {
        $this->pageId = Identifier::id($pageId, 'page');
        $this->wiki = Identifier::wiki($wiki);
        $this->name = Identifier::category($name);
        $this->key = self::keyOf($this->name);
    }

    /** The key of a category name: trimmed and in lowercase. */
    public static function keyOf(string $name): string
    {
        return mb_strtolower(trim($name));
    }

    public function pageId(): string
    {
        return $this->pageId;
    }

    public function wiki(): string
    {
        return $this->wiki;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function key(): string
    {
        return $this->key;
    }
}
