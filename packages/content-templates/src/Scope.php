<?php

declare(strict_types=1);

namespace Phil\ContentTemplates;

use Phil\ContentTemplates\Exception\InvalidTemplate;

/**
 * Where a template is offered: everywhere, or in one container the application names — a book, a space, a forum, a
 * help-desk queue, a moderation team — by its type and identifier. A template of a container is offered there only;
 * a global one everywhere.
 */
final readonly class Scope
{
    public const int MAX_TYPE_BYTES = 64;

    public const int MAX_ID_BYTES = 255;

    private function __construct(
        public ?string $type,
        public ?string $id,
    ) {
    }

    public static function global(): self
    {
        return new self(null, null);
    }

    /**
     * @throws InvalidTemplate when the type is not 1 to 64 bytes of lower-case letters, digits, `-`, `_` or `.`, or the
     *                         identifier is empty, longer than 255 bytes or holds a control character
     */
    public static function container(string $type, string $id): self
    {
        if (1 !== preg_match('/^[a-z0-9][a-z0-9._-]{0,63}$/D', $type)) {
            throw InvalidTemplate::because('the container type is not 1 to 64 lower-case letters, digits, "-", "_" or "."');
        }

        if ('' === $id || \strlen($id) > self::MAX_ID_BYTES || 1 === preg_match('/[\x00-\x1F\x7F]/', $id)) {
            throw InvalidTemplate::because('the container identifier is empty, longer than 255 bytes or holds a control character');
        }

        return new self($type, $id);
    }

    public function isGlobal(): bool
    {
        return null === $this->type;
    }

    /**
     * One string per scope, for the keys of a store: `*` for the global scope, `<type>:<id>` for a container.
     */
    public function key(): string
    {
        return null === $this->type ? '*' : $this->type.':'.$this->id;
    }

    public function equals(self $other): bool
    {
        return $this->key() === $other->key();
    }
}
