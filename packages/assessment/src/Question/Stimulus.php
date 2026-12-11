<?php

declare(strict_types=1);

namespace Phil\Assessment\Question;

/**
 * A text several questions share — a passage, a table, a case —, shown once above them. A corrected stimulus is a new
 * version of the same one; an attempt keeps the version it showed.
 */
final readonly class Stimulus
{
    public const int MAX_TITLE = 200;

    public const int MAX_TEXT = 50_000;

    public function __construct(
        public string $id,
        public int $version,
        public string $title,
        public string $text,
    ) {
        Identifier::assert($id, 'stimulus');
        Question::assertVersion($version);
        Identifier::text($title, 'title of a stimulus', self::MAX_TITLE, true);
        Identifier::text($text, 'text of a stimulus', self::MAX_TEXT);
    }

    public function withVersion(int $version): self
    {
        return new self($this->id, $version, $this->title, $this->text);
    }
}
