<?php

declare(strict_types=1);

namespace Phil\Assessment\Question;

use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Interaction\Interaction;

/**
 * One version of a question of the bank: its stem, its interaction — the type, the options and the expected answers —,
 * the feedback shown once it is answered, the stimulus it shares with others, and its tags. A corrected question is a
 * new version of the same identifier, never a change in place: an attempt keeps the version it showed.
 */
final readonly class Question
{
    public const int MAX_STEM = 10_000;

    public const int MAX_FEEDBACK = 10_000;

    public const int MAX_TAGS = 20;

    /**
     * @param list<string> $tags
     */
    public function __construct(
        public string $id,
        public int $version,
        public string $stem,
        public Interaction $interaction,
        public string $feedback = '',
        public ?string $stimulus = null,
        public array $tags = [],
    ) {
        Identifier::assert($id, 'question');
        self::assertVersion($version);
        Identifier::text($stem, 'stem of a question', self::MAX_STEM);
        Identifier::text($feedback, 'feedback of a question', self::MAX_FEEDBACK, true);

        if (null !== $stimulus) {
            Identifier::assert($stimulus, 'stimulus');
        }

        if (\count($tags) > self::MAX_TAGS || \count(array_unique($tags)) !== \count($tags)) {
            throw InvalidQuestion::because(\sprintf('A question has %d distinct tags at most.', self::MAX_TAGS));
        }

        foreach ($tags as $tag) {
            Identifier::assert($tag, 'tag');
        }
    }

    public function type(): QuestionType
    {
        return $this->interaction->type();
    }

    public function withVersion(int $version): self
    {
        return new self($this->id, $version, $this->stem, $this->interaction, $this->feedback, $this->stimulus, $this->tags);
    }

    /**
     * @throws InvalidQuestion when the version is not a positive whole number
     */
    public static function assertVersion(int $version): void
    {
        if ($version < 1) {
            throw InvalidQuestion::because('A version is a whole number from 1.');
        }
    }
}
