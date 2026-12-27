<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Revision;

use DateTimeImmutable;
use Phil\ContentArchive\Exception\InvalidConfiguration;

/**
 * One saved version of a content: its identifier in the history, when and by whom it was saved, its fields, whether it was
 * saved on its own by the editor, whether it was ever public, and the name a person gave it.
 */
final readonly class Revision
{
    /**
     * @param string               $id     1 to 64 ASCII letters, digits, `.`, `_` or `-`
     * @param array<string, mixed> $fields
     */
    public function __construct(
        public string $id,
        public DateTimeImmutable $savedAt,
        public array $fields,
        public ?string $author = null,
        public bool $autosave = false,
        public bool $published = false,
        public ?string $label = null,
    ) {
        if (1 !== preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $id)) {
            throw InvalidConfiguration::because('The identifier of a revision is 1 to 64 letters, digits, ".", "_" or "-".');
        }
    }
}
