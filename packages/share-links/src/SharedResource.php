<?php

declare(strict_types=1);

namespace Phil\ShareLinks;

use Phil\ShareLinks\Exception\InvalidShareLink;

/**
 * What a link opens: a document, a page, a dashboard, named by the application's own type and identifier.
 */
final readonly class SharedResource
{
    /**
     * @throws InvalidShareLink when the type is not a lowercase name of at most 64 characters, or the identifier is
     *                          empty, longer than 255 characters, not UTF-8 or holds a control character
     */
    public function __construct(public string $type, public string $id)
    {
        if (1 !== preg_match('/\A[a-z][a-z0-9_.-]{0,63}\z/', $type)) {
            throw InvalidShareLink::because('a resource type is a lowercase name of at most 64 characters');
        }

        if (1 !== preg_match('/\A[^\x00-\x1F\x7F]{1,255}\z/u', $id)) {
            throw InvalidShareLink::because('a resource identifier holds 1 to 255 printable characters');
        }
    }

    public function equals(self $other): bool
    {
        return $this->type === $other->type && $this->id === $other->id;
    }
}
