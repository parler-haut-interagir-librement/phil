<?php

declare(strict_types=1);

namespace Phil\MindMap;

use Closure;
use Phil\MindMap\Exception\InvalidMindMap;
use Phil\MindMap\Exception\UnknownTopic;
use Random\Randomizer;

/**
 * A mind map: a tree of topics under one root. Every mind map is valid: its ids are unique, it is at most
 * `MAX_DEPTH` levels deep and holds at most `MAX_TOPICS` topics. A change returns a new map; each one names the topics
 * it touches by id, so that writers who lease topics one by one never change a topic another holds.
 */
final readonly class MindMap
{
    public const int MAX_DEPTH = 64;

    public const int MAX_TOPICS = 10_000;

    /** @var array<string, Topic> every topic by id, in document order: the root, then each subtree in turn */
    private array $topics;

    /** @var array<string, string|null> the id of each topic's parent, null for the root */
    private array $parents;

    /**
     * @throws InvalidMindMap when an id is taken twice, or the map is too deep or too large
     */
    public function __construct(
        public Topic $root,
    ) {
        $topics = [];
        $parents = [];
        $paths = [];
        self::index($root, null, 'root', 0, $topics, $parents, $paths);

        $this->topics = $topics;
        $this->parents = $parents;
    }

    public function topic(string $id): ?Topic
    {
        return $this->topics[$id] ?? null;
    }

    public function has(string $id): bool
    {
        return isset($this->topics[$id]);
    }

    /**
     * The topic directly above, or null for the root.
     *
     * @throws UnknownTopic
     */
    public function parentOf(string $id): ?Topic
    {
        $parent = $this->parentIdOf($id);

        return null === $parent ? null : $this->topics[$parent];
    }

    /**
     * How many levels below the root the topic is: 0 for the root.
     *
     * @throws UnknownTopic
     */
    public function depthOf(string $id): int
    {
        $depth = 0;

        while (null !== ($id = $this->parentIdOf($id))) {
            ++$depth;
        }

        return $depth;
    }

    /**
     * @return list<Topic> every topic in document order: the root, then each subtree in turn
     */
    public function topics(): array
    {
        return array_values($this->topics);
    }

    public function count(): int
    {
        return \count($this->topics);
    }

    /**
     * The ids of the topic and of every topic under it, in document order: what a writer leases before moving or
     * removing the topic.
     *
     * @return list<string>
     *
     * @throws UnknownTopic
     */
    public function idsUnder(string $id): array
    {
        $ids = [];
        $pending = [$this->existing($id)];

        while (null !== ($topic = array_pop($pending))) {
            $ids[] = $topic->id;
            array_push($pending, ...array_reverse($topic->children));
        }

        return $ids;
    }

    /**
     * An id no topic of the map has: 16 hex digits, as JSON Canvas nodes are named.
     *
     * @param Randomizer|null $randomizer a secure one by default; a seeded one makes the ids of a test foreseeable
     */
    public function freshId(?Randomizer $randomizer = null): string
    {
        return FreshId::draw($randomizer ?? new Randomizer(), $this->topics);
    }

    /**
     * The map with the topic, and the topics it carries, placed under a parent: at the given position among its
     * children, or last.
     *
     * @throws UnknownTopic   when the parent is not in the map
     * @throws InvalidMindMap when the position is out of the children's range, an id is taken, or the map grows too
     *                        deep or too large
     */
    public function withTopic(string $parentId, Topic $topic, ?int $position = null): self
    {
        return $this->changing($parentId, static fn (Topic $parent): Topic => $parent->withChildren(self::inserted($parent->children, $topic, $position)));
    }

    /**
     * @throws UnknownTopic
     * @throws InvalidMindMap when the text breaks its rule
     */
    public function withText(string $id, string $text): self
    {
        return $this->changing($id, static fn (Topic $topic): Topic => $topic->withText($text));
    }

    /**
     * @throws UnknownTopic
     */
    public function withFolded(string $id, bool $folded): self
    {
        return $this->changing($id, static fn (Topic $topic): Topic => $topic->withFolded($folded));
    }

    /**
     * The map with the topic, and the topics under it, taken from its place and put under another parent: at the
     * given position among that parent's children once the topic is taken out, or last.
     *
     * @throws UnknownTopic   when the topic or the parent is not in the map
     * @throws InvalidMindMap when the topic is the root, the parent is the topic or under it, the position is out of
     *                        range, or the map grows too deep
     */
    public function moving(string $id, string $parentId, ?int $position = null): self
    {
        $topic = $this->existing($id);
        $this->existing($parentId);

        if (\in_array($parentId, $this->idsUnder($id), true)) {
            throw InvalidMindMap::at($id, 'a topic never moves under itself');
        }

        return $this->withoutTopic($id)->withTopic($parentId, $topic, $position);
    }

    /**
     * The map without the topic and the topics under it.
     *
     * @throws UnknownTopic
     * @throws InvalidMindMap when the topic is the root
     */
    public function withoutTopic(string $id): self
    {
        $parent = $this->parentIdOf($id);

        if (null === $parent) {
            throw InvalidMindMap::at($id, 'the root is never removed');
        }

        return $this->changing($parent, static fn (Topic $topic): Topic => $topic->withChildren(array_values(array_filter(
            $topic->children,
            static fn (Topic $child): bool => $child->id !== $id,
        ))));
    }

    /**
     * @param array<string, Topic>       $topics
     * @param array<string, string|null> $parents
     * @param array<string, string>      $paths   where each id was first met, to name it when it comes again
     *
     * @param-out array<string, Topic> $topics
     * @param-out array<string, string|null> $parents
     * @param-out array<string, string> $paths
     */
    private static function index(Topic $topic, ?string $parent, string $path, int $depth, array &$topics, array &$parents, array &$paths): void
    {
        if ($depth >= self::MAX_DEPTH) {
            throw InvalidMindMap::at($path, \sprintf('a mind map is at most %d levels deep', self::MAX_DEPTH));
        }

        if (isset($paths[$topic->id])) {
            throw InvalidMindMap::at($path.'.id', \sprintf('the id "%s" is already taken by %s', $topic->id, $paths[$topic->id]));
        }

        if (\count($topics) >= self::MAX_TOPICS) {
            throw InvalidMindMap::because(\sprintf('a mind map holds at most %d topics', self::MAX_TOPICS));
        }

        $topics[$topic->id] = $topic;
        $parents[$topic->id] = $parent;
        $paths[$topic->id] = $path;

        foreach ($topic->children as $index => $child) {
            self::index($child, $topic->id, \sprintf('%s.children[%d]', $path, $index), $depth + 1, $topics, $parents, $paths);
        }
    }

    /**
     * @param list<Topic> $children
     *
     * @return list<Topic>
     */
    private static function inserted(array $children, Topic $topic, ?int $position): array
    {
        $position ??= \count($children);

        if ($position < 0 || $position > \count($children)) {
            throw InvalidMindMap::at('position', \sprintf('a position is from 0 to %d', \count($children)));
        }

        array_splice($children, $position, 0, [$topic]);

        return $children;
    }

    /**
     * @throws UnknownTopic
     */
    private function existing(string $id): Topic
    {
        return $this->topics[$id] ?? throw new UnknownTopic($id);
    }

    /**
     * @throws UnknownTopic
     */
    private function parentIdOf(string $id): ?string
    {
        $this->existing($id);

        return $this->parents[$id];
    }

    /**
     * The map with one topic changed, and each topic above it rebuilt to hold the change.
     *
     * @param Closure(Topic): Topic $change
     */
    private function changing(string $id, Closure $change): self
    {
        $changed = $change($this->existing($id));

        while (null !== ($parentId = $this->parents[$id])) {
            $parent = $this->topics[$parentId];
            $changed = $parent->withChildren(array_map(
                static fn (Topic $child): Topic => $child->id === $id ? $changed : $child,
                $parent->children,
            ));
            $id = $parentId;
        }

        return new self($changed);
    }
}
