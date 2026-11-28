<?php

declare(strict_types=1);

namespace Phil\StoryGraph;

use Phil\StoryGraph\Exception\InvalidStory;

/**
 * A page of the story: a passage left by one of its choices, or an ending.
 *
 * The body is the caller's text — Markdown, UJO (Universal JSON Output) as JSON, or plain text —, kept as given: the
 * library neither renders nor sanitises it, and a page escapes it as it would any text written by an author. An
 * ending holds no choice and may name an outcome, such as `passed` or `failed`, that a course reads to grade the
 * reading. The effects of a node are applied each time the reader enters it.
 */
final readonly class Node
{
    /** @var list<string> */
    public array $tags;

    /** @var list<Choice> */
    public array $choices;

    /**
     * @param list<string> $tags
     * @param list<Choice> $choices
     * @param list<Effect> $effects
     */
    public function __construct(
        public string $id,
        public NodeKind $kind = NodeKind::Passage,
        public string $body = '',
        public ?string $title = null,
        array $tags = [],
        array $choices = [],
        public array $effects = [],
        public ?string $outcome = null,
    ) {
        if (!Names::isNode($id)) {
            throw InvalidStory::because(\sprintf('"%s" is not a node identifier', $id));
        }

        if (null !== $title && !Names::isLine($title)) {
            throw InvalidStory::because(\sprintf('the title of the node "%s" is empty, longer than %d bytes or not one line of text', $id, Names::TEXT_BYTES));
        }

        if (!Names::isBody($body)) {
            throw InvalidStory::because(\sprintf('the body of the node "%s" is not UTF-8 text', $id));
        }

        $seen = [];

        foreach ($tags as $tag) {
            if (!Names::isTag($tag)) {
                throw InvalidStory::because(\sprintf('the node "%s" holds the tag "%s", which is not one word of up to 64 bytes', $id, $tag));
            }

            if (isset($seen[$tag])) {
                throw InvalidStory::because(\sprintf('the node "%s" holds the tag "%s" twice', $id, $tag));
            }

            $seen[$tag] = true;
        }

        $ids = [];

        foreach ($choices as $choice) {
            if (isset($ids[$choice->id])) {
                throw InvalidStory::because(\sprintf('the node "%s" holds the choice "%s" twice', $id, $choice->id));
            }

            $ids[$choice->id] = true;
        }

        if (NodeKind::Ending === $kind && [] !== $choices) {
            throw InvalidStory::because(\sprintf('the ending "%s" holds choices', $id));
        }

        if (null !== $outcome && (NodeKind::Ending !== $kind || !Names::isSymbol($outcome))) {
            throw InvalidStory::because(\sprintf('the node "%s" names an outcome: only an ending does, with a letter then letters, digits, "_", "." or "-"', $id));
        }

        $this->tags = $tags;
        $this->choices = $choices;
    }

    public function isEnding(): bool
    {
        return NodeKind::Ending === $this->kind;
    }

    public function choice(string $id): ?Choice
    {
        foreach ($this->choices as $choice) {
            if ($choice->id === $id) {
                return $choice;
            }
        }

        return null;
    }
}
