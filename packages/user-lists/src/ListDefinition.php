<?php

declare(strict_types=1);

namespace Phil\UserLists;

use Phil\UserLists\Exception\InvalidUserList;

/**
 * What a member asks of a list: its title, a description, who sees it, whether its members leave the home feed, and
 * which replies its feed shows.
 *
 * The title is 1 to 100 characters on one line, the description up to 500 characters, line breaks allowed; both are
 * trimmed, and neither holds a control character. A list is private unless its owner shares it.
 */
final readonly class ListDefinition
{
    public const int MAX_TITLE_LENGTH = 100;

    public const int MAX_DESCRIPTION_LENGTH = 500;

    private const array KEYS = ['title', 'description', 'visibility', 'exclusive', 'replies_policy'];

    public string $title;

    public string $description;

    public function __construct(
        string $title,
        string $description = '',
        public Visibility $visibility = Visibility::Private,
        public bool $exclusive = false,
        public RepliesPolicy $repliesPolicy = RepliesPolicy::List,
    ) {
        $this->title = $this->text($title, self::MAX_TITLE_LENGTH, false, 'title');
        $this->description = $this->text($description, self::MAX_DESCRIPTION_LENGTH, true, 'description');

        if ('' === $this->title) {
            throw InvalidUserList::because(\sprintf('The title of a list is 1 to %d characters.', self::MAX_TITLE_LENGTH));
        }
    }

    /**
     * Reads a list as a form, an API request or an import gives it, strictly: an unknown key, a missing title or a value
     * of the wrong type is refused.
     *
     * @param array<array-key, mixed> $data
     *
     * @throws InvalidUserList
     */
    public static function fromArray(array $data): self
    {
        $unknown = array_diff(array_keys($data), self::KEYS);

        if ([] !== $unknown) {
            throw InvalidUserList::because(\sprintf('A list takes only: %s.', implode(', ', self::KEYS)));
        }

        $title = $data['title'] ?? null;
        $description = $data['description'] ?? '';
        $visibility = $data['visibility'] ?? Visibility::Private->value;
        $exclusive = $data['exclusive'] ?? false;
        $repliesPolicy = $data['replies_policy'] ?? RepliesPolicy::List->value;

        if (!\is_string($title) || !\is_string($description)) {
            throw InvalidUserList::because('The "title" and the "description" of a list are strings.');
        }

        if (!\is_bool($exclusive)) {
            throw InvalidUserList::because('The "exclusive" of a list is true or false.');
        }

        $knownVisibility = \is_string($visibility) ? Visibility::tryFrom($visibility) : null;

        if (!$knownVisibility instanceof Visibility) {
            throw InvalidUserList::because('The "visibility" of a list is "private" or "shared".');
        }

        $knownPolicy = \is_string($repliesPolicy) ? RepliesPolicy::tryFrom($repliesPolicy) : null;

        if (!$knownPolicy instanceof RepliesPolicy) {
            throw InvalidUserList::because('The "replies_policy" of a list is "followed", "list" or "none".');
        }

        return new self($title, $description, $knownVisibility, $exclusive, $knownPolicy);
    }

    /**
     * The list as `fromArray()` reads it, for an export or an API response.
     *
     * @return array{title: string, description: string, visibility: string, exclusive: bool, replies_policy: string}
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'description' => $this->description,
            'visibility' => $this->visibility->value,
            'exclusive' => $this->exclusive,
            'replies_policy' => $this->repliesPolicy->value,
        ];
    }

    private function text(string $text, int $max, bool $multiline, string $name): string
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw InvalidUserList::because(\sprintf('The %s of a list is UTF-8.', $name));
        }

        $text = trim(str_replace("\r\n", "\n", $text));
        $controls = $multiline ? '/[^\P{C}\n]/u' : '/\p{C}/u';

        if (mb_strlen($text, 'UTF-8') > $max || 1 === preg_match($controls, $text)) {
            throw InvalidUserList::because(\sprintf('The %s of a list is at most %d characters, without a control character%s.', $name, $max, $multiline ? ' other than a line break' : ''));
        }

        return $text;
    }
}
