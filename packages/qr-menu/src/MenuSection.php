<?php

declare(strict_types=1);

namespace Phil\QrMenu;

use Phil\QrMenu\Exception\InvalidMenu;
use Phil\QrMenu\Internal\Rules;

/**
 * A heading of the menu and the items under it: starters, drinks, t-shirts.
 */
final readonly class MenuSection
{
    public const int MAX_TITLE_LENGTH = 200;

    public const int MAX_DESCRIPTION_LENGTH = 1000;

    public string $id;

    public string $title;

    public string $description;

    /**
     * @param list<MenuItem> $items
     *
     * @throws InvalidMenu when the id or a text breaks a rule
     */
    public function __construct(
        string $id,
        string $title,
        public array $items = [],
        string $description = '',
    ) {
        $this->id = Rules::id($id, 'a section');
        $this->title = Rules::text($title, \sprintf('the title of the section "%s"', $id), self::MAX_TITLE_LENGTH);
        $this->description = Rules::text($description, \sprintf('the description of the section "%s"', $id), self::MAX_DESCRIPTION_LENGTH, true);
    }

    /**
     * @param list<MenuItem> $items
     */
    public function withItems(array $items): self
    {
        return new self($this->id, $this->title, $items, $this->description);
    }
}
