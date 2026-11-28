<?php

declare(strict_types=1);

namespace Phil\Competencies;

use Countable;
use Override;
use Phil\Competencies\Exception\InvalidFramework;
use Phil\Competencies\Exception\UnknownCompetency;
use Phil\Url\Url;

/**
 * A competency framework: a tree of competencies with stable identifiers, siblings in the order given, the typed
 * associations between them, and the scale they are rated on. At most 10 000 competencies, 32 levels deep, and 50 000
 * associations; the identifiers are distinct, every parent is in the framework, the tree has no cycle, a rule
 * `at-least:N` has at least N children, and the ends of every association are in the framework.
 *
 * A framework is a value: a new version of a framework is another `Framework` with the same identifier.
 */
final readonly class Framework implements Countable
{
    public const int MAX_COMPETENCIES = 10_000;

    public const int MAX_DEPTH = 32;

    public const int MAX_ASSOCIATIONS = 50_000;

    public const int MAX_TITLE_BYTES = 1000;

    public const int MAX_VERSION_BYTES = 64;

    /** @var array<string, Competency> every competency by its identifier, in the order of the tree: a parent before its children */
    private array $competencies;

    /** @var array<string, list<string>> the children of each parent, in their order */
    private array $children;

    /** @var array<string, int> the depth of each competency, 0 for a root */
    private array $depths;

    /** @var list<Association> */
    public array $associations;

    /** @var array<string, list<Association>> the associations of each competency, as origin or destination */
    private array $associationsOf;

    /**
     * @param list<Competency>  $competencies in any order; siblings keep the order they are given in
     * @param list<Association> $associations
     */
    public function __construct(
        public string $id,
        public string $title,
        public Scale $scale,
        array $competencies,
        array $associations = [],
        public string $version = '',
        public ?Url $uri = null,
        public Origin $origin = Origin::Local,
    ) {
        $problem = Text::identifierProblem($id);
        $problem = null === $problem ? null : 'its identifier '.$problem;
        $problem ??= $this->textProblem('title', $title, self::MAX_TITLE_BYTES, true);
        $problem ??= $this->textProblem('version', $version, self::MAX_VERSION_BYTES, false);

        if (null !== $problem) {
            throw InvalidFramework::because($problem);
        }

        if (\count($competencies) > self::MAX_COMPETENCIES) {
            throw InvalidFramework::because(\sprintf('it holds %d competencies; a framework holds at most %d', \count($competencies), self::MAX_COMPETENCIES));
        }

        if (\count($associations) > self::MAX_ASSOCIATIONS) {
            throw InvalidFramework::because(\sprintf('it holds %d associations; a framework holds at most %d', \count($associations), self::MAX_ASSOCIATIONS));
        }

        $byId = [];
        $roots = [];
        $children = [];

        foreach ($competencies as $competency) {
            if (isset($byId[$competency->id])) {
                throw InvalidFramework::because(\sprintf('it holds the competency "%s" twice', $competency->id));
            }

            $byId[$competency->id] = $competency;
        }

        foreach ($byId as $id => $competency) {
            if (null === $competency->parentId) {
                $roots[] = $id;

                continue;
            }

            if (!isset($byId[$competency->parentId])) {
                throw InvalidFramework::because(\sprintf('the parent "%s" of the competency "%s" is not in the framework', $competency->parentId, $id));
            }

            $children[$competency->parentId][] = $id;
        }

        [$this->competencies, $this->depths] = $this->tree($byId, $roots, $children);
        $this->children = $children;

        foreach ($this->competencies as $id => $competency) {
            $rule = $competency->rule;

            if (AggregationKind::AtLeast === $rule->kind && $rule->count > \count($children[$id] ?? [])) {
                throw InvalidFramework::because(\sprintf('the competency "%s" asks for %d proficient children and has %d', $id, $rule->count, \count($children[$id] ?? [])));
            }
        }

        $seen = [];
        $associationsOf = [];

        foreach ($associations as $association) {
            foreach ([$association->originId, $association->destinationId] as $end) {
                if (!isset($byId[$end])) {
                    throw InvalidFramework::because(\sprintf('the association "%s" "%s" "%s" names a competency that is not in the framework', $association->originId, $association->type->value, $association->destinationId));
                }
            }

            if (isset($seen[$association->key()])) {
                throw InvalidFramework::because(\sprintf('it holds the association "%s" "%s" "%s" twice', $association->originId, $association->type->value, $association->destinationId));
            }

            $seen[$association->key()] = true;
            $associationsOf[$association->originId][] = $association;
            $associationsOf[$association->destinationId][] = $association;
        }

        $this->associations = $associations;
        $this->associationsOf = $associationsOf;
    }

    /**
     * Walks the tree from its roots, a parent before its children, and refuses a tree too deep or a cycle: the
     * competencies of a cycle are never reached from a root.
     *
     * @param array<string, Competency>   $byId
     * @param list<string>                $roots
     * @param array<string, list<string>> $children
     *
     * @return array{array<string, Competency>, array<string, int>}
     */
    private function tree(array $byId, array $roots, array $children): array
    {
        $ordered = [];
        $depths = [];
        $stack = [];

        foreach (array_reverse($roots) as $root) {
            $stack[] = [$root, 0];
        }

        while ([] !== $stack) {
            [$id, $depth] = array_pop($stack);

            if ($depth >= self::MAX_DEPTH) {
                throw InvalidFramework::because(\sprintf('the competency "%s" is deeper than %d levels', $id, self::MAX_DEPTH));
            }

            $ordered[$id] = $byId[$id];
            $depths[$id] = $depth;

            foreach (array_reverse($children[$id] ?? []) as $child) {
                $stack[] = [$child, $depth + 1];
            }
        }

        if (\count($ordered) < \count($byId)) {
            $cycle = array_key_first(array_diff_key($byId, $ordered));

            throw InvalidFramework::because(\sprintf('the competency "%s" is its own ancestor', $cycle));
        }

        return [$ordered, $depths];
    }

    private function textProblem(string $what, string $value, int $max, bool $required): ?string
    {
        $problem = Text::textProblem($value, $max, $required);

        return null === $problem ? null : \sprintf('its %s %s', $what, $problem);
    }

    #[Override]
    public function count(): int
    {
        return \count($this->competencies);
    }

    public function has(string $id): bool
    {
        return isset($this->competencies[$id]);
    }

    /**
     * @throws UnknownCompetency when the framework does not hold the competency
     */
    public function get(string $id): Competency
    {
        return $this->competencies[$id] ?? throw UnknownCompetency::in($this->id, $id);
    }

    /**
     * Every competency in the order of the tree: each root followed by its descendants, a parent before its children.
     *
     * @return list<Competency>
     */
    public function competencies(): array
    {
        return array_values($this->competencies);
    }

    /**
     * @return list<Competency>
     */
    public function roots(): array
    {
        return array_values(array_filter($this->competencies, static fn (Competency $competency): bool => null === $competency->parentId));
    }

    /**
     * The children of a competency, in their order.
     *
     * @return list<Competency>
     */
    public function children(string $id): array
    {
        $this->get($id);

        return array_map(fn (string $child): Competency => $this->competencies[$child], $this->children[$id] ?? []);
    }

    public function parent(string $id): ?Competency
    {
        $parentId = $this->get($id)->parentId;

        return null === $parentId ? null : $this->competencies[$parentId];
    }

    /**
     * The ancestors of a competency, from its parent to its root.
     *
     * @return list<Competency>
     */
    public function ancestors(string $id): array
    {
        $ancestors = [];

        for ($parent = $this->parent($id); $parent instanceof Competency; $parent = $this->parent($parent->id)) {
            $ancestors[] = $parent;
        }

        return $ancestors;
    }

    /**
     * The depth of a competency in the tree: 0 for a root.
     */
    public function depth(string $id): int
    {
        $this->get($id);

        return $this->depths[$id];
    }

    /**
     * The associations of a competency, as their origin or their destination, of one type or of all.
     *
     * @return list<Association>
     */
    public function associationsOf(string $id, ?AssociationType $type = null): array
    {
        $this->get($id);
        $associations = $this->associationsOf[$id] ?? [];

        return $type instanceof AssociationType ? array_values(array_filter($associations, static fn (Association $association): bool => $type === $association->type)) : $associations;
    }
}
