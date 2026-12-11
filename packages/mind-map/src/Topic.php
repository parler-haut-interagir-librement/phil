<?php

declare(strict_types=1);

namespace Phil\MindMap;

use Phil\MindMap\Exception\InvalidMindMap;

/**
 * A topic of a mind map: one line of plain text and the topics under it, in their order. A folded topic shows only
 * its own line until it is unfolded; its children stay in the map.
 */
final readonly class Topic
{
    public const int MAX_TEXT = 1000;

    /** The ids of UJO blocks and Freeplane nodes alike, so that a topic keeps its id through both. */
    private const string ID = '/^[A-Za-z0-9_-]{1,64}$/D';

    /**
     * @param list<Topic> $children
     *
     * @throws InvalidMindMap when the id or the text breaks its rule
     */
    public function __construct(
        public string $id,
        public string $text,
        public array $children = [],
        public bool $folded = false,
    ) {
        if (!self::isValidId($id)) {
            throw InvalidMindMap::at('id', 'an id is 1 to 64 letters, digits, "_" or "-"');
        }

        if ('' === $text) {
            throw InvalidMindMap::at('text', 'a topic has a text');
        }

        if (self::normalizeText($text) !== $text) {
            throw InvalidMindMap::at('text', 'a text is one line, its spaces single, none at either end');
        }

        if (mb_strlen($text) > self::MAX_TEXT) {
            throw InvalidMindMap::at('text', \sprintf('a text holds at most %d characters', self::MAX_TEXT));
        }
    }

    public static function isValidId(string $id): bool
    {
        return 1 === preg_match(self::ID, $id);
    }

    /**
     * The text as a topic holds it: every run of spaces, line breaks, control characters and the two characters XML
     * cannot hold, U+FFFE and U+FFFF, made one space, and none left at either end. Readers pass what they read through it; an application may pass what a writer typed.
     *
     * @throws InvalidMindMap when the text is not UTF-8
     */
    public static function normalizeText(string $text): string
    {
        $text = preg_replace('/[\p{Z}\p{Cc}\x{FFFE}\x{FFFF}]+/u', ' ', $text);

        if (null === $text) {
            throw InvalidMindMap::at('text', 'a text is UTF-8');
        }

        return trim($text, ' ');
    }

    public function isLeaf(): bool
    {
        return [] === $this->children;
    }

    /**
     * @throws InvalidMindMap when the text breaks its rule
     */
    public function withText(string $text): self
    {
        return new self($this->id, $text, $this->children, $this->folded);
    }

    /**
     * @param list<Topic> $children
     */
    public function withChildren(array $children): self
    {
        return new self($this->id, $this->text, $children, $this->folded);
    }

    public function withFolded(bool $folded): self
    {
        return new self($this->id, $this->text, $this->children, $folded);
    }
}
