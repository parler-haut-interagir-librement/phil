<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Domain\ValueObject;

use Phil\SeriesBundle\Domain\Identifier;

/**
 * What an entry of a series points to, as the application names it: a type — an article, a lesson, an episode — and
 * an identifier in that type. The bundle never reads the thing itself.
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
