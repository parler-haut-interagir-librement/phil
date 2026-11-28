<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Json;

use Phil\Rules\Json\RuleWriter;
use Phil\Rules\Rule;
use Phil\StoryGraph\Choice;
use Phil\StoryGraph\Effect;
use Phil\StoryGraph\Node;
use Phil\StoryGraph\NodeKind;
use Phil\StoryGraph\Story;
use Phil\StoryGraph\WhenLocked;
use stdClass;

/**
 * Writes a story in its versioned JSON form, which `StoryReader` reads back to the same story. Members are written in
 * a fixed order and members holding their default are left out, so that one story always writes the same text and
 * its fingerprint names its content.
 */
final readonly class StoryWriter
{
    public const int VERSION = 1;

    public function __construct(
        private RuleWriter $rules = new RuleWriter(),
    ) {
    }

    /**
     * @return array{version: int, story: array<string, mixed>}
     */
    public function toArray(Story $story): array
    {
        return ['version' => self::VERSION, 'story' => $this->story($story, false)];
    }

    public function toJson(Story $story): string
    {
        return json_encode(
            ['version' => self::VERSION, 'story' => $this->story($story, true)],
            \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION,
        );
    }

    /**
     * The SHA-256 of the story's JSON form: two stories with the same fingerprint say the same thing. An application
     * may use it as the revision of a story it stores.
     */
    public function fingerprint(Story $story): string
    {
        return hash('sha256', $this->toJson($story));
    }

    /**
     * @return array<string, mixed>
     */
    private function story(Story $story, bool $json): array
    {
        $data = ['id' => $story->id, 'revision' => $story->revision];

        if (null !== $story->title) {
            $data['title'] = $story->title;
        }

        $data['start'] = $story->start;

        if ([] !== $story->variables) {
            $data['variables'] = $story->variables;
        }

        $data['nodes'] = array_map(fn (Node $node): array => $this->node($node, $json), $story->nodes);

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function node(Node $node, bool $json): array
    {
        $data = ['id' => $node->id];

        if (NodeKind::Passage !== $node->kind) {
            $data['kind'] = $node->kind->value;
        }

        if (null !== $node->title) {
            $data['title'] = $node->title;
        }

        if ('' !== $node->body) {
            $data['body'] = $node->body;
        }

        if ([] !== $node->tags) {
            $data['tags'] = $node->tags;
        }

        if ([] !== $node->effects) {
            $data['effects'] = array_map($this->effect(...), $node->effects);
        }

        if (null !== $node->outcome) {
            $data['outcome'] = $node->outcome;
        }

        if ([] !== $node->choices) {
            $data['choices'] = array_map(fn (Choice $choice): array => $this->choice($choice, $json), $node->choices);
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function choice(Choice $choice, bool $json): array
    {
        $data = ['id' => $choice->id, 'label' => $choice->label, 'target' => $choice->target];

        if ($choice->condition instanceof Rule) {
            // The JSON text of the rule keeps empty operands as objects; the array form is the rule writer's own.
            $rule = $json ? json_decode($this->rules->toJson($choice->condition), flags: \JSON_THROW_ON_ERROR) : $this->rules->toArray($choice->condition);
            \assert($rule instanceof stdClass || \is_array($rule));
            $data['condition'] = $rule;
        }

        if ($choice->once) {
            $data['once'] = true;
        }

        if (WhenLocked::Hide !== $choice->whenLocked) {
            $data['whenLocked'] = $choice->whenLocked->value;
        }

        if ($choice->fallback) {
            $data['fallback'] = true;
        }

        if ([] !== $choice->effects) {
            $data['effects'] = array_map($this->effect(...), $choice->effects);
        }

        return $data;
    }

    /**
     * @return array<string, bool|int|string>
     */
    private function effect(Effect $effect): array
    {
        return [$effect->kind->value => $effect->variable, 'value' => $effect->value];
    }
}
