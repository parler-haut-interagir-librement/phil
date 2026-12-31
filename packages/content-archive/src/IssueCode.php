<?php

declare(strict_types=1);

namespace Phil\ContentArchive;

/**
 * Why an item, or a part of it, does not come through as it was. The value is a stable name an application translates.
 */
enum IssueCode: string
{
    /** A field does not hold what the model of its kind asks. */
    case InvalidField = 'invalid-field';

    /** The body is not a UJO document. */
    case InvalidBody = 'invalid-body';

    /** The item is, through its parents, its own ancestor. */
    case ParentCycle = 'parent-cycle';

    /** The front matter of an edited Markdown file is missing, or is not YAML within its bounds. */
    case InvalidFrontMatter = 'invalid-front-matter';

    /** The Markdown file simplifies a part of the document, which only the UJO document keeps whole. */
    case Simplified = 'simplified';

    /** The Markdown file was edited, and the item is read from it. */
    case ReadFromMarkdown = 'read-from-markdown';

    /** A link of an edited Markdown file points to a file the archive does not hold, or to an item without an address. */
    case UnresolvedLink = 'unresolved-link';

    /** The model of the kind does not name a field, which the archive holds all the same. */
    case UnlistedField = 'unlisted-field';

    /**
     * Whether the item stays out of the import.
     */
    public function blocks(): bool
    {
        return match ($this) {
            self::InvalidField, self::InvalidBody, self::ParentCycle, self::InvalidFrontMatter => true,
            self::Simplified, self::ReadFromMarkdown, self::UnresolvedLink, self::UnlistedField => false,
        };
    }
}
