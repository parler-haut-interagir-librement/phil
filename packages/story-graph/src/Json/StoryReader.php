<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Json;

use JsonException;
use Phil\Rules\Exception\RulesException;
use Phil\Rules\Json\RuleReader;
use Phil\Rules\Limits as RuleLimits;
use Phil\Rules\Rule;
use Phil\Rules\Type\ConditionTypes;
use Phil\StoryGraph\Choice;
use Phil\StoryGraph\Effect;
use Phil\StoryGraph\EffectKind;
use Phil\StoryGraph\Exception\InvalidStory;
use Phil\StoryGraph\Exception\LimitExceeded;
use Phil\StoryGraph\Limits;
use Phil\StoryGraph\Node;
use Phil\StoryGraph\NodeKind;
use Phil\StoryGraph\Story;
use Phil\StoryGraph\WhenLocked;

/**
 * Reads the versioned JSON form of a story, strictly: `{"version": 1, "story": {…}}`. An unknown member, a value of
 * the wrong kind, an unknown version, a condition `phil/rules` refuses or a bound of the limits crossed refuses the
 * whole story, with the JSON Pointer of the member at fault. Conditions are read with the condition types given, so a
 * story names only the types the application registers.
 */
final readonly class StoryReader
{
    private RuleReader $rules;

    public function __construct(
        ConditionTypes $types,
        private Limits $limits = new Limits(),
        RuleLimits $ruleLimits = new RuleLimits(),
    ) {
        $this->rules = new RuleReader($types, $ruleLimits);
    }

    /**
     * @throws InvalidStory  when the JSON is malformed or the story is refused
     * @throws LimitExceeded when the story crosses a bound of the limits
     */
    public function fromJson(string $json): Story
    {
        if (\strlen($json) > $this->limits->maxBytes) {
            throw LimitExceeded::of('bytes of the JSON source', $this->limits->maxBytes);
        }

        try {
            // A choice's condition sits six levels deep, and a rule takes at most 2 × 16 + 4 more.
            $decoded = json_decode($json, true, 64, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidStory::because('the source is not JSON within 64 levels', $jsonException);
        }

        if (!\is_array($decoded)) {
            throw InvalidStory::at('', 'a story is an object with "version" and "story"');
        }

        return $this->fromArray($decoded);
    }

    /**
     * The same form, already decoded, such as the body of an API request.
     *
     * @param array<array-key, mixed> $data
     *
     * @throws InvalidStory  when the story is refused
     * @throws LimitExceeded when the story crosses a bound of the limits
     */
    public function fromArray(array $data): Story
    {
        $this->members($data, '', ['version', 'story'], ['version', 'story']);

        if (StoryWriter::VERSION !== $data['version']) {
            throw InvalidStory::at('/version', \sprintf('only version %d is read', StoryWriter::VERSION));
        }

        $story = $data['story'];

        if (!\is_array($story)) {
            throw InvalidStory::at('/story', 'a story is an object');
        }

        $this->members($story, '/story', ['id', 'revision', 'title', 'start', 'variables', 'nodes'], ['id', 'start', 'nodes']);
        $nodes = $story['nodes'];

        if (!\is_array($nodes) || !array_is_list($nodes) || [] === $nodes) {
            throw InvalidStory::at('/story/nodes', 'the nodes are a list of one node or more');
        }

        if (\count($nodes) > $this->limits->maxNodes) {
            throw LimitExceeded::of('nodes of the story', $this->limits->maxNodes);
        }

        $variables = $story['variables'] ?? [];

        if (!\is_array($variables) || ([] !== $variables && array_is_list($variables))) {
            throw InvalidStory::at('/story/variables', 'the variables are an object of names and initial values');
        }

        $declared = [];

        foreach ($variables as $name => $value) {
            if (!\is_bool($value) && !\is_int($value) && !\is_string($value)) {
                throw InvalidStory::at('/story/variables/'.$name, 'an initial value is an integer, a boolean or a text');
            }

            $declared[(string) $name] = $value;
        }

        $read = [];

        foreach ($nodes as $position => $node) {
            $read[] = $this->node($node, '/story/nodes/'.$position);
        }

        return new Story(
            $this->text($story['id'], '/story/id'),
            $this->text($story['start'], '/story/start'),
            $read,
            $declared,
            \array_key_exists('title', $story) ? $this->text($story['title'], '/story/title') : null,
            \array_key_exists('revision', $story) ? $this->text($story['revision'], '/story/revision') : '1',
            $this->limits,
        );
    }

    private function node(mixed $node, string $path): Node
    {
        if (!\is_array($node)) {
            throw InvalidStory::at($path, 'a node is an object');
        }

        $this->members($node, $path, ['id', 'kind', 'title', 'body', 'tags', 'effects', 'outcome', 'choices'], ['id']);
        $kind = NodeKind::tryFrom($this->text($node['kind'] ?? NodeKind::Passage->value, $path.'/kind'));

        if (!$kind instanceof NodeKind) {
            throw InvalidStory::at($path.'/kind', 'a node is a "passage" or an "ending"');
        }

        $tags = [];

        foreach ($this->list($node['tags'] ?? [], $path.'/tags', $this->limits->maxTags) as $position => $tag) {
            $tags[] = $this->text($tag, \sprintf('%s/tags/%d', $path, $position));
        }

        $choices = [];

        foreach ($this->list($node['choices'] ?? [], $path.'/choices', $this->limits->maxChoices) as $position => $choice) {
            $choices[] = $this->choice($choice, \sprintf('%s/choices/%d', $path, $position));
        }

        return new Node(
            $this->text($node['id'], $path.'/id'),
            $kind,
            \array_key_exists('body', $node) ? $this->text($node['body'], $path.'/body') : '',
            \array_key_exists('title', $node) ? $this->text($node['title'], $path.'/title') : null,
            $tags,
            $choices,
            $this->effects($node['effects'] ?? [], $path.'/effects'),
            \array_key_exists('outcome', $node) ? $this->text($node['outcome'], $path.'/outcome') : null,
        );
    }

    private function choice(mixed $choice, string $path): Choice
    {
        if (!\is_array($choice)) {
            throw InvalidStory::at($path, 'a choice is an object');
        }

        $this->members($choice, $path, ['id', 'label', 'target', 'condition', 'once', 'whenLocked', 'fallback', 'effects'], ['id', 'label', 'target']);
        $whenLocked = WhenLocked::tryFrom($this->text($choice['whenLocked'] ?? WhenLocked::Hide->value, $path.'/whenLocked'));

        if (!$whenLocked instanceof WhenLocked) {
            throw InvalidStory::at($path.'/whenLocked', 'a locked choice is "hide" or "show"');
        }

        return new Choice(
            $this->text($choice['id'], $path.'/id'),
            $this->text($choice['label'], $path.'/label'),
            $this->text($choice['target'], $path.'/target'),
            \array_key_exists('condition', $choice) ? $this->condition($choice['condition'], $path.'/condition') : null,
            $this->flag($choice['once'] ?? false, $path.'/once'),
            $whenLocked,
            $this->flag($choice['fallback'] ?? false, $path.'/fallback'),
            $this->effects($choice['effects'] ?? [], $path.'/effects'),
        );
    }

    private function condition(mixed $condition, string $path): Rule
    {
        if (!\is_array($condition)) {
            throw InvalidStory::at($path, 'a condition is a rule object with "version" and "condition"');
        }

        try {
            return $this->rules->fromArray($condition);
        } catch (RulesException $rulesException) {
            throw InvalidStory::at($path, 'the rule is refused', $rulesException);
        }
    }

    /**
     * @return list<Effect>
     */
    private function effects(mixed $effects, string $path): array
    {
        $read = [];

        foreach ($this->list($effects, $path, $this->limits->maxEffects) as $position => $effect) {
            $at = \sprintf('%s/%d', $path, $position);

            if (!\is_array($effect) || 2 !== \count($effect) || !\array_key_exists('value', $effect)) {
                throw InvalidStory::at($at, 'an effect is an object of "set" or "add" and "value"');
            }

            $kind = \array_key_exists('set', $effect) ? EffectKind::Set : (\array_key_exists('add', $effect) ? EffectKind::Add : null);

            if (!$kind instanceof EffectKind) {
                throw InvalidStory::at($at, 'an effect is an object of "set" or "add" and "value"');
            }

            $value = $effect['value'];

            if (!\is_bool($value) && !\is_int($value) && !\is_string($value)) {
                throw InvalidStory::at($at.'/value', 'a value is an integer, a boolean or a text');
            }

            $read[] = new Effect($kind, $this->text($effect[$kind->value], $at.'/'.$kind->value), $value);
        }

        return $read;
    }

    /**
     * @return list<mixed>
     */
    private function list(mixed $value, string $path, int $limit): array
    {
        if (!\is_array($value) || !array_is_list($value)) {
            throw InvalidStory::at($path, 'a list is expected');
        }

        if (\count($value) > $limit) {
            throw LimitExceeded::of('members of '.$path, $limit);
        }

        return $value;
    }

    private function text(mixed $value, string $path): string
    {
        if (!\is_string($value)) {
            throw InvalidStory::at($path, 'a text is expected');
        }

        return $value;
    }

    private function flag(mixed $value, string $path): bool
    {
        if (!\is_bool($value)) {
            throw InvalidStory::at($path, 'a boolean is expected');
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $object
     * @param list<string>            $allowed
     * @param list<string>            $required
     */
    private function members(array $object, string $path, array $allowed, array $required): void
    {
        if ([] !== $object && array_is_list($object)) {
            throw InvalidStory::at($path, 'an object is expected');
        }

        foreach (array_keys($object) as $key) {
            if (!\in_array($key, $allowed, true)) {
                throw InvalidStory::at($path.'/'.$key, 'the member is unknown');
            }
        }

        foreach ($required as $key) {
            if (!\array_key_exists($key, $object)) {
                throw InvalidStory::at($path, \sprintf('the member "%s" is missing', $key));
            }
        }
    }
}
