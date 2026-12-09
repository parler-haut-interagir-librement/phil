<?php

declare(strict_types=1);

namespace Phil\CuratedLists;

use Phil\CuratedLists\Exception\InvalidCuratedList;

/**
 * What a member asks of a list: its title, a description, who sees it and adds to it, and whether its order is a rank.
 *
 * The title is 1 to 100 characters on one line, the description up to 1 000 characters, line breaks allowed; both are
 * trimmed, and neither holds a control character. A list is private and unranked unless its owner says otherwise.
 */
final readonly class ListDefinition
{
    public const int MAX_TITLE_LENGTH = 100;

    public const int MAX_DESCRIPTION_LENGTH = 1000;

    private const array KEYS = ['title', 'description', 'access', 'ranked'];

    public string $title;

    public string $description;

    public function __construct(
        string $title,
        string $description = '',
        public Access $access = Access::Private,
        public bool $ranked = false,
    ) {
        $this->title = Text::check($title, self::MAX_TITLE_LENGTH, false, 'title of a list');
        $this->description = Text::check($description, self::MAX_DESCRIPTION_LENGTH, true, 'description of a list');

        if ('' === $this->title) {
            throw InvalidCuratedList::because(\sprintf('The title of a list is 1 to %d characters.', self::MAX_TITLE_LENGTH));
        }
    }

    /**
     * Reads a list as a form, an API request or an import gives it, strictly: an unknown key, a missing title or a value
     * of the wrong type is refused.
     *
     * @param array<array-key, mixed> $data
     *
     * @throws InvalidCuratedList
     */
    public static function fromArray(array $data): self
    {
        if ([] !== array_diff(array_keys($data), self::KEYS)) {
            throw InvalidCuratedList::because(\sprintf('A list takes only: %s.', implode(', ', self::KEYS)));
        }

        $title = $data['title'] ?? null;
        $description = $data['description'] ?? '';
        $access = $data['access'] ?? Access::Private->value;
        $ranked = $data['ranked'] ?? false;

        if (!\is_string($title) || !\is_string($description)) {
            throw InvalidCuratedList::because('The "title" and the "description" of a list are strings.');
        }

        if (!\is_bool($ranked)) {
            throw InvalidCuratedList::because('The "ranked" of a list is true or false.');
        }

        $knownAccess = \is_string($access) ? Access::tryFrom($access) : null;

        if (!$knownAccess instanceof Access) {
            throw InvalidCuratedList::because('The "access" of a list is "private", "closed" or "open".');
        }

        return new self($title, $description, $knownAccess, $ranked);
    }

    /**
     * The list as `fromArray()` reads it, for an export or an API response.
     *
     * @return array{title: string, description: string, access: string, ranked: bool}
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'description' => $this->description,
            'access' => $this->access->value,
            'ranked' => $this->ranked,
        ];
    }
}
