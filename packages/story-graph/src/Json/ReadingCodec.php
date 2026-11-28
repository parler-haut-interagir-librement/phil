<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Json;

use JsonException;
use Phil\StoryGraph\Exception\InvalidReading;
use Phil\StoryGraph\Exception\LimitExceeded;
use Phil\StoryGraph\Limits;
use Phil\StoryGraph\Reading;
use Phil\StoryGraph\Step;
use stdClass;

/**
 * A reading as versioned JSON, to store it between two requests:
 * `{"version": 1, "reading": {"story", "revision", "node", "variables", "visits", "used", "turns", "history"}}`.
 *
 * Nodes are keyed in lists of pairs rather than objects, so that a node named `7` reads back as the text it is. The
 * decoder checks every member and the bounds of the limits; it does not need the story, which `Navigator` checks the
 * reading against when it is used.
 */
final readonly class ReadingCodec
{
    public const int VERSION = 1;

    public function __construct(
        private Limits $limits = new Limits(),
    ) {
    }

    public function encode(Reading $reading): string
    {
        $visits = [];

        foreach ($reading->visits() as $node => $count) {
            $visits[] = [(string) $node, $count];
        }

        $used = [];

        foreach ($reading->used() as $node => $choices) {
            $used[] = [(string) $node, $choices];
        }

        return json_encode(
            [
                'version' => self::VERSION,
                'reading' => [
                    'story' => $reading->storyId,
                    'revision' => $reading->revision,
                    'node' => $reading->node,
                    'variables' => [] === $reading->variables ? new stdClass() : $reading->variables,
                    'visits' => $visits,
                    'used' => $used,
                    'turns' => $reading->turns,
                    'history' => array_map(static fn (Step $step): array => [$step->from, $step->choice, $step->to], $reading->history),
                ],
            ],
            \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE,
        );
    }

    /**
     * @throws InvalidReading when the text is not a reading
     * @throws LimitExceeded  when the reading crosses a bound of the limits
     */
    public function decode(string $json): Reading
    {
        if (\strlen($json) > $this->limits->maxBytes) {
            throw LimitExceeded::of('bytes of the stored reading', $this->limits->maxBytes);
        }

        try {
            $data = json_decode($json, true, 8, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidReading::because('the text is not JSON within 8 levels', $jsonException);
        }

        if (!\is_array($data) || ['version', 'reading'] !== array_keys($data) || !\is_array($data['reading'])) {
            throw InvalidReading::at('', 'a reading is an object of "version" and "reading", in that order');
        }

        if (self::VERSION !== $data['version']) {
            throw InvalidReading::at('/version', \sprintf('only version %d is read', self::VERSION));
        }

        $reading = $data['reading'];

        if (['story', 'revision', 'node', 'variables', 'visits', 'used', 'turns', 'history'] !== array_keys($reading)) {
            throw InvalidReading::at('/reading', 'a reading holds "story", "revision", "node", "variables", "visits", "used", "turns" and "history", in that order');
        }

        if (!\is_string($reading['story']) || !\is_string($reading['revision']) || !\is_string($reading['node']) || !\is_int($reading['turns'])) {
            throw InvalidReading::at('/reading', 'the story, the revision and the node are texts, the turns an integer');
        }

        return new Reading(
            $reading['story'],
            $reading['revision'],
            $reading['node'],
            $this->variables($reading['variables']),
            $this->visits($reading['visits']),
            $this->used($reading['used']),
            $reading['turns'],
            $this->history($reading['history']),
        );
    }

    /**
     * @return array<string, bool|int|string>
     */
    private function variables(mixed $variables): array
    {
        if (!\is_array($variables) || ([] !== $variables && array_is_list($variables))) {
            throw InvalidReading::at('/reading/variables', 'the variables are an object');
        }

        if (\count($variables) > $this->limits->maxVariables) {
            throw LimitExceeded::of('variables of the reading', $this->limits->maxVariables);
        }

        $read = [];

        foreach ($variables as $name => $value) {
            if (!\is_bool($value) && !\is_int($value) && !\is_string($value)) {
                throw InvalidReading::at('/reading/variables', 'a value is an integer, a boolean or a text');
            }

            $read[(string) $name] = $value;
        }

        return $read;
    }

    /**
     * @return array<array-key, int>
     */
    private function visits(mixed $visits): array
    {
        $read = [];

        foreach ($this->pairs($visits, '/reading/visits', $this->limits->maxNodes) as $position => [$node, $count]) {
            if (!\is_int($count) || \array_key_exists($node, $read)) {
                throw InvalidReading::at('/reading/visits/'.$position, 'a visit is a node not listed before and an integer');
            }

            $read[$node] = $count;
        }

        return $read;
    }

    /**
     * @return array<array-key, list<string>>
     */
    private function used(mixed $used): array
    {
        $read = [];

        foreach ($this->pairs($used, '/reading/used', $this->limits->maxNodes) as $position => [$node, $choices]) {
            if (!\is_array($choices) || !array_is_list($choices) || \count($choices) > $this->limits->maxChoices || \array_key_exists($node, $read)) {
                throw InvalidReading::at('/reading/used/'.$position, 'the choices used are a node not listed before and a list of choices');
            }

            $list = [];

            foreach ($choices as $choice) {
                if (!\is_string($choice)) {
                    throw InvalidReading::at('/reading/used/'.$position, 'a choice is a text');
                }

                $list[] = $choice;
            }

            $read[$node] = $list;
        }

        return $read;
    }

    /**
     * @return list<Step>
     */
    private function history(mixed $history): array
    {
        if (!\is_array($history) || !array_is_list($history)) {
            throw InvalidReading::at('/reading/history', 'the history is a list');
        }

        if (\count($history) > $this->limits->maxHistory) {
            throw LimitExceeded::of('steps of the history', $this->limits->maxHistory);
        }

        $read = [];

        foreach ($history as $position => $step) {
            if (!\is_array($step) || !array_is_list($step) || 3 !== \count($step) || !\is_string($step[0]) || !\is_string($step[1]) || !\is_string($step[2])) {
                throw InvalidReading::at('/reading/history/'.$position, 'a step is a list of the node left, the choice and the node entered');
            }

            $read[] = new Step($step[0], $step[1], $step[2]);
        }

        return $read;
    }

    /**
     * @return array<int, array{string, mixed}>
     */
    private function pairs(mixed $pairs, string $path, int $limit): array
    {
        if (!\is_array($pairs) || !array_is_list($pairs)) {
            throw InvalidReading::at($path, 'a list of pairs is expected');
        }

        if (\count($pairs) > $limit) {
            throw LimitExceeded::of('members of '.$path, $limit);
        }

        $read = [];

        foreach ($pairs as $position => $pair) {
            if (!\is_array($pair) || !array_is_list($pair) || 2 !== \count($pair) || !\is_string($pair[0])) {
                throw InvalidReading::at($path.'/'.$position, 'a pair is a list of a node and its value');
            }

            $read[$position] = [$pair[0], $pair[1]];
        }

        return $read;
    }
}
