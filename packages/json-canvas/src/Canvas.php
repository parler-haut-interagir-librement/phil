<?php

declare(strict_types=1);

namespace Phil\JsonCanvas;

use Phil\JsonCanvas\Exception\InvalidCanvas;
use Phil\JsonCanvas\Node\GroupNode;
use Phil\JsonCanvas\Node\Node;
use Random\Randomizer;

/**
 * A JSON Canvas 1.0 document: nodes in stacking order, the first at the back, and the edges between them. Every
 * canvas is valid: the ids are unique across nodes and edges, and every edge joins two of its nodes.
 */
final readonly class Canvas
{
    private const array FIELDS = ['nodes', 'edges'];

    /**
     * @param list<Node>               $nodes
     * @param list<Edge>               $edges
     * @param array<int|string, mixed> $extra the fields beyond the format, written back after the others
     *
     * @throws InvalidCanvas when an id is taken twice, an edge names a node the canvas lacks, or an extension uses the
     *                       name of a field of the format
     */
    public function __construct(
        public array $nodes = [],
        public array $edges = [],
        public array $extra = [],
    ) {
        $taken = [];

        foreach ($nodes as $index => $node) {
            if (isset($taken[$node->id])) {
                throw InvalidCanvas::at(\sprintf('nodes[%d].id', $index), \sprintf('the id "%s" is already taken by %s', $node->id, $taken[$node->id]));
            }
            $taken[$node->id] = \sprintf('nodes[%d]', $index);
        }
        $nodeIds = $taken;

        foreach ($edges as $index => $edge) {
            if (isset($taken[$edge->id])) {
                throw InvalidCanvas::at(\sprintf('edges[%d].id', $index), \sprintf('the id "%s" is already taken by %s', $edge->id, $taken[$edge->id]));
            }
            $taken[$edge->id] = \sprintf('edges[%d]', $index);

            foreach (['fromNode' => $edge->fromNode, 'toNode' => $edge->toNode] as $field => $nodeId) {
                if (!isset($nodeIds[$nodeId])) {
                    throw InvalidCanvas::at(\sprintf('edges[%d].%s', $index, $field), \sprintf('no node has the id "%s"', $nodeId));
                }
            }
        }

        Extensions::check($extra, self::FIELDS);
    }

    /**
     * Reads a canvas decoded from JSON, as objects or as arrays with keys. The reading is lenient: a field or a node
     * type the format does not define is kept and written back; a field the format defines must be as it says.
     *
     * @throws InvalidCanvas
     */
    public static function fromArray(mixed $data): self
    {
        $fields = Fields::of($data, '');

        $nodes = [];
        foreach ($fields->optionalList('nodes') as $index => $node) {
            $nodes[] = Node::fromFields(Fields::of($node, \sprintf('nodes[%d]', $index)));
        }

        $edges = [];
        foreach ($fields->optionalList('edges') as $index => $edge) {
            $edges[] = Edge::fromFields(Fields::of($edge, \sprintf('edges[%d]', $index)));
        }

        return new self($nodes, $edges, $fields->extra(self::FIELDS));
    }

    /**
     * @return array<int|string, mixed>
     */
    public function toArray(): array
    {
        return [
            'nodes' => array_map(static fn (Node $node): array => $node->toArray(), $this->nodes),
            'edges' => array_map(static fn (Edge $edge): array => $edge->toArray(), $this->edges),
        ] + $this->extra;
    }

    /**
     * An id no node or edge of the canvas has: 16 hex digits, as Obsidian writes them.
     *
     * @param Randomizer|null $randomizer a secure one by default; a seeded one makes the ids of a test foreseeable
     */
    public function freshId(?Randomizer $randomizer = null): string
    {
        $randomizer ??= new Randomizer();

        do {
            $id = sodium_bin2hex($randomizer->getBytes(8));
        } while ($this->node($id) instanceof Node || $this->edge($id) instanceof Edge);

        return $id;
    }

    public function node(string $id): ?Node
    {
        return array_find($this->nodes, static fn (Node $node): bool => $id === $node->id);
    }

    public function edge(string $id): ?Edge
    {
        return array_find($this->edges, static fn (Edge $edge): bool => $id === $edge->id);
    }

    /**
     * @return list<Edge>
     */
    public function edgesFrom(string $nodeId): array
    {
        return array_values(array_filter($this->edges, static fn (Edge $edge): bool => $nodeId === $edge->fromNode));
    }

    /**
     * @return list<Edge>
     */
    public function edgesTo(string $nodeId): array
    {
        return array_values(array_filter($this->edges, static fn (Edge $edge): bool => $nodeId === $edge->toNode));
    }

    /**
     * The nodes that lie wholly inside a group, nested groups and their nodes included, in stacking order.
     *
     * @return list<Node>
     */
    public function nodesIn(GroupNode $group): array
    {
        return array_values(array_filter(
            $this->nodes,
            static fn (Node $node): bool => $node->id !== $group->id && $group->box->contains($node->box),
        ));
    }

    /**
     * The smallest rectangle that holds every node, or null for a canvas without nodes.
     */
    public function bounds(): ?Rectangle
    {
        return array_reduce(
            $this->nodes,
            static fn (?Rectangle $bounds, Node $node): Rectangle => $bounds?->union($node->box) ?? $node->box,
        );
    }

    /**
     * Adds a node in front of the others.
     *
     * @throws InvalidCanvas when its id is already taken
     */
    public function withNode(Node $node): self
    {
        return new self([...$this->nodes, $node], $this->edges, $this->extra);
    }

    /**
     * Puts a node in place of the one with the same id, at its place in the stacking order.
     *
     * @throws InvalidCanvas when no node has its id
     */
    public function replacingNode(Node $node): self
    {
        if (!$this->node($node->id) instanceof Node) {
            throw InvalidCanvas::at('nodes', \sprintf('no node has the id "%s"', $node->id));
        }

        return new self(
            array_map(static fn (Node $current): Node => $node->id === $current->id ? $node : $current, $this->nodes),
            $this->edges,
            $this->extra,
        );
    }

    /**
     * Removes a node and the edges that touch it; an unknown id changes nothing.
     */
    public function withoutNode(string $id): self
    {
        return new self(
            array_values(array_filter($this->nodes, static fn (Node $node): bool => $id !== $node->id)),
            array_values(array_filter($this->edges, static fn (Edge $edge): bool => !$edge->touches($id))),
            $this->extra,
        );
    }

    /**
     * @throws InvalidCanvas when its id is already taken or it names a node the canvas lacks
     */
    public function withEdge(Edge $edge): self
    {
        return new self($this->nodes, [...$this->edges, $edge], $this->extra);
    }

    /**
     * Puts an edge in place of the one with the same id.
     *
     * @throws InvalidCanvas when no edge has its id, or it names a node the canvas lacks
     */
    public function replacingEdge(Edge $edge): self
    {
        if (!$this->edge($edge->id) instanceof Edge) {
            throw InvalidCanvas::at('edges', \sprintf('no edge has the id "%s"', $edge->id));
        }

        return new self(
            $this->nodes,
            array_map(static fn (Edge $current): Edge => $edge->id === $current->id ? $edge : $current, $this->edges),
            $this->extra,
        );
    }

    /**
     * Removes an edge; an unknown id changes nothing.
     */
    public function withoutEdge(string $id): self
    {
        return new self(
            $this->nodes,
            array_values(array_filter($this->edges, static fn (Edge $edge): bool => $id !== $edge->id)),
            $this->extra,
        );
    }

    /**
     * Moves a node in front of the others; an unknown id changes nothing.
     */
    public function bringToFront(string $id): self
    {
        $node = $this->node($id);

        return $node instanceof Node ? new self([...$this->withoutNode($id)->nodes, $node], $this->edges, $this->extra) : $this;
    }

    /**
     * Moves a node behind the others; an unknown id changes nothing.
     */
    public function sendToBack(string $id): self
    {
        $node = $this->node($id);

        return $node instanceof Node ? new self([$node, ...$this->withoutNode($id)->nodes], $this->edges, $this->extra) : $this;
    }

    /**
     * @throws InvalidCanvas when the name carries no prefix, such as "mind-map:root"
     */
    public function withExtra(string $name, mixed $value): self
    {
        $extra = $this->extra;
        $extra[Extensions::name($name)] = $value;

        return new self($this->nodes, $this->edges, $extra);
    }

    public function withoutExtra(string $name): self
    {
        $extra = $this->extra;
        unset($extra[$name]);

        return new self($this->nodes, $this->edges, $extra);
    }
}
