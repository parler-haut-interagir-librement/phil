<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Domain\ValueObject;

use Phil\BookmarksBundle\Domain\Identifier;

/**
 * What a bookmark points to, as the application names it: a type — a lesson, a forum topic, a wiki page — and an
 * identifier in that type. The bundle never reads the thing itself.
 */
final readonly class Target
{
    public string $type;

    public string $id;

    public function __construct(string $type, string $id)
    {
        $this->type = Identifier::type($type);
        $this->id = Identifier::targetId($id);
    }

    /**
     * The target as one string, `type:id`: a type never holds ":", so two targets never share a key.
     */
    public function key(): string
    {
        return $this->type.':'.$this->id;
    }
}
