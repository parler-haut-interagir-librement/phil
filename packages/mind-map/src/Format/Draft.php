<?php

declare(strict_types=1);

namespace Phil\MindMap\Format;

use Phil\MindMap\Exception\InvalidMindMap;
use Phil\MindMap\FreshId;
use Phil\MindMap\MindMap;
use Phil\MindMap\Topic;
use Random\Randomizer;

/**
 * A topic as a reader finds it, before the map is checked: its text not yet normalized, its id, if the format has
 * one, not yet known to be free.
 *
 * @internal
 */
final class Draft
{
    /** @var list<Draft> */
    public array $children = [];

    public function __construct(
        public string $text,
        public string $path,
        TopicBudget $budget,
        public ?string $id = null,
        public bool $folded = false,
    ) {
        $budget->spend();
    }

    /**
     * The map of an outline: its one top item is the root; several need a title, which becomes the root above them.
     * Ids read are kept when they are valid and free, the first holder winning; the others get fresh ids.
     *
     * @param list<Draft> $tops
     *
     * @throws InvalidMindMap
     */
    public static function mindMap(array $tops, ?string $title, ?Randomizer $randomizer): MindMap
    {
        if (null !== $title) {
            $root = new self($title, 'title', new TopicBudget());
            $root->children = $tops;
        } elseif (1 === \count($tops)) {
            $root = $tops[0];
        } else {
            throw InvalidMindMap::because([] === $tops ? 'an outline holds a topic at least' : 'an outline of several top items needs a title, which becomes the root');
        }

        $taken = [];
        $root->claimIds($taken, 0);

        return new MindMap($root->topic($taken, $randomizer ?? new Randomizer()));
    }

    /**
     * Marks the ids read that the topics keep, walking no deeper than a map may go.
     *
     * @param array<string, self> $taken
     *
     * @param-out array<string, self> $taken
     */
    private function claimIds(array &$taken, int $depth): void
    {
        if ($depth >= MindMap::MAX_DEPTH) {
            throw InvalidMindMap::at($this->path, \sprintf('a mind map is at most %d levels deep', MindMap::MAX_DEPTH));
        }

        if (null !== $this->id && Topic::isValidId($this->id) && !isset($taken[$this->id])) {
            $taken[$this->id] = $this;
        }

        foreach ($this->children as $child) {
            $child->claimIds($taken, $depth + 1);
        }
    }

    /**
     * @param array<string, self> $taken
     *
     * @param-out array<string, self> $taken
     */
    private function topic(array &$taken, Randomizer $randomizer): Topic
    {
        $id = $this->id;

        if (null === $id || ($taken[$id] ?? null) !== $this) {
            $id = FreshId::draw($randomizer, $taken);
            $taken[$id] = $this;
        }

        $children = [];
        foreach ($this->children as $child) {
            $children[] = $child->topic($taken, $randomizer);
        }

        try {
            return new Topic($id, Topic::normalizeText($this->text), $children, $this->folded);
        } catch (InvalidMindMap $invalidMindMap) {
            throw InvalidMindMap::at($this->path, $invalidMindMap->reason);
        }
    }
}
