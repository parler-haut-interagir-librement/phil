<?php

declare(strict_types=1);

namespace Phil\StoryGraph;

use Phil\StoryGraph\Exception\InvalidStory;
use Phil\StoryGraph\Exception\LimitExceeded;

/**
 * A branching story: its nodes in the order the author gave them, the node a reading starts at, and the variables a
 * reading carries, each with its initial value.
 *
 * A story is checked whole when it is built: unique node identifiers, a start and choice targets the story holds,
 * effects on declared variables with values of their kind, and the bounds of its `Limits`. What a story may hold
 * without being wrong — an unreachable node, a passage without a way out, a loop — is what `Check\GraphChecker`
 * reports. The revision names this version of the story; a reading keeps it, so that a reading begun on an earlier
 * revision is noticed and adopted rather than misread.
 */
final readonly class Story
{
    /** @var list<Node> */
    public array $nodes;

    /** @var array<string, bool|int|string> */
    public array $variables;

    /** @var array<array-key, Node> */
    private array $index;

    /**
     * @param list<Node>                        $nodes
     * @param array<array-key, bool|int|string> $variables a variable name is a text, though PHP keys `"7"` as an integer
     */
    public function __construct(
        public string $id,
        public string $start,
        array $nodes,
        array $variables = [],
        public ?string $title = null,
        public string $revision = '1',
        public Limits $limits = new Limits(),
    ) {
        if (!Names::isStory($id)) {
            throw InvalidStory::because(\sprintf('"%s" is not a story identifier', $id));
        }

        if (!Names::isRevision($revision)) {
            throw InvalidStory::because('the revision is not 1 to 64 printable ASCII characters without space');
        }

        if (null !== $title && !Names::isLine($title)) {
            throw InvalidStory::because(\sprintf('the title is empty, longer than %d bytes or not one line of text', Names::TEXT_BYTES));
        }

        if (\count($nodes) > $limits->maxNodes) {
            throw LimitExceeded::of('nodes of the story', $limits->maxNodes);
        }

        if (\count($variables) > $limits->maxVariables) {
            throw LimitExceeded::of('variables of the story', $limits->maxVariables);
        }

        $declared = [];

        foreach ($variables as $key => $value) {
            $name = (string) $key;

            if (!Names::isSymbol($name)) {
                throw InvalidStory::because(\sprintf('"%s" is not a variable name', $name));
            }

            if (!Names::isValue($value)) {
                throw InvalidStory::because(\sprintf('the initial value of "%s" is out of bounds', $name));
            }

            $declared[$name] = $value;
        }

        $index = [];

        foreach ($nodes as $node) {
            if (isset($index[$node->id])) {
                throw InvalidStory::because(\sprintf('the story holds the node "%s" twice', $node->id));
            }

            $index[$node->id] = $node;
        }

        if (!isset($index[$start])) {
            throw InvalidStory::because(\sprintf('the story starts at "%s", which it does not hold', $start));
        }

        foreach ($nodes as $node) {
            $this->checkNode($node, $index, $declared, $limits);
        }

        $this->nodes = $nodes;
        $this->variables = $declared;
        $this->index = $index;
    }

    public function node(string $id): ?Node
    {
        return $this->index[$id] ?? null;
    }

    public function has(string $id): bool
    {
        return isset($this->index[$id]);
    }

    public function startNode(): Node
    {
        return $this->index[$this->start];
    }

    /**
     * @param array<array-key, Node>         $index
     * @param array<string, bool|int|string> $variables
     */
    private function checkNode(Node $node, array $index, array $variables, Limits $limits): void
    {
        if (\count($node->choices) > $limits->maxChoices) {
            throw LimitExceeded::of(\sprintf('choices of the node "%s"', $node->id), $limits->maxChoices);
        }

        if (\count($node->tags) > $limits->maxTags) {
            throw LimitExceeded::of(\sprintf('tags of the node "%s"', $node->id), $limits->maxTags);
        }

        if (\strlen($node->body) > $limits->maxBodyBytes) {
            throw LimitExceeded::of(\sprintf('bytes of the body of the node "%s"', $node->id), $limits->maxBodyBytes);
        }

        $this->checkEffects($node->effects, \sprintf('the node "%s"', $node->id), $variables, $limits);

        foreach ($node->choices as $choice) {
            if (!isset($index[$choice->target])) {
                throw InvalidStory::because(\sprintf('the choice "%s" of the node "%s" leads to "%s", which the story does not hold', $choice->id, $node->id, $choice->target));
            }

            $this->checkEffects($choice->effects, \sprintf('the choice "%s" of the node "%s"', $choice->id, $node->id), $variables, $limits);
        }
    }

    /**
     * @param list<Effect>                   $effects
     * @param array<string, bool|int|string> $variables
     */
    private function checkEffects(array $effects, string $owner, array $variables, Limits $limits): void
    {
        if (\count($effects) > $limits->maxEffects) {
            throw LimitExceeded::of('effects of '.$owner, $limits->maxEffects);
        }

        foreach ($effects as $effect) {
            if (!\array_key_exists($effect->variable, $variables)) {
                throw InvalidStory::because(\sprintf('an effect of %s changes "%s", which the story does not declare', $owner, $effect->variable));
            }

            $declared = Names::kindOf($variables[$effect->variable]);

            if (EffectKind::Add === $effect->kind ? 'int' !== $declared : $declared !== Names::kindOf($effect->value)) {
                throw InvalidStory::because(\sprintf('an effect of %s gives the %s variable "%s" a value of another kind', $owner, $declared, $effect->variable));
            }
        }
    }
}
