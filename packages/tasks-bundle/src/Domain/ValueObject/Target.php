<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Domain\ValueObject;

use Phil\TasksBundle\Domain\Identifier;

/**
 * What a task is linked to, as the application names it: a type — a session, a room, a supplier, a member — and an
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
