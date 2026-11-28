<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Twee;

use JsonException;
use Phil\StoryGraph\Choice;
use Phil\StoryGraph\Exception\InvalidStory;
use Phil\StoryGraph\Exception\InvalidTwee;
use Phil\StoryGraph\Exception\LimitExceeded;
use Phil\StoryGraph\Limits;
use Phil\StoryGraph\Names;
use Phil\StoryGraph\Node;
use Phil\StoryGraph\NodeKind;
use Phil\StoryGraph\Story;

/**
 * Reads a Twee 3 source — the text form of a Twine story — into a story.
 *
 * Each passage becomes a node named after it, its tags kept; its links (`[[Target]]`, `[[Label|Target]]`,
 * `[[Label->Target]]`, `[[Target<-Label]]`) become its choices, `c1`, `c2`… in the order they appear. A line holding
 * only links leaves the body; a link inside a sentence leaves its label in place. A passage without a link is an
 * ending. `StoryTitle` gives the title, `StoryData` the identifier (its IFID) and the start, else the passage
 * `Start`. Macros of story formats are kept as text and never run: conditions and effects are the story's own,
 * written in its JSON form. What is left out is noted in the `TweeImport`.
 */
final readonly class TweeReader
{
    public function __construct(
        private Limits $limits = new Limits(),
    ) {
    }

    /**
     * @param ?string $id the story identifier when `StoryData` gives no IFID
     *
     * @throws InvalidTwee   when the source is refused
     * @throws LimitExceeded when it crosses a bound of the limits
     */
    public function read(string $source, ?string $id = null): TweeImport
    {
        if (\strlen($source) > $this->limits->maxBytes) {
            throw LimitExceeded::of('bytes of the Twee source', $this->limits->maxBytes);
        }

        if (1 !== preg_match('//u', $source)) {
            throw InvalidTwee::because('the source is not UTF-8');
        }

        $source = str_replace(["\r\n", "\r"], "\n", str_starts_with($source, "\u{FEFF}") ? substr($source, 3) : $source);
        $notes = [];
        $passages = $this->passages($source, $notes);
        $title = null;
        $start = null;
        $names = [];

        foreach ($passages as $passage) {
            if ('StoryTitle' === $passage['name']) {
                $title = trim($passage['body']);
            } elseif ('StoryData' === $passage['name']) {
                [$id, $start] = $this->storyData($passage['body'], $passage['line'], $id);
            } elseif (\in_array('script', $passage['tags'], true) || \in_array('stylesheet', $passage['tags'], true)) {
                $notes[] = \sprintf('line %d: the script or stylesheet passage "%s" is left out', $passage['line'], $passage['name']);
            } else {
                if (isset($names[$passage['name']])) {
                    throw InvalidTwee::atLine($passage['line'], \sprintf('the passage "%s" is named twice', $passage['name']));
                }

                if (!Names::isNode($passage['name'])) {
                    throw InvalidTwee::atLine($passage['line'], \sprintf('"%s" is not a node identifier: up to 200 bytes, without [, ], {, }, |, \\, -> or <-', $passage['name']));
                }

                $names[$passage['name']] = $passage;
            }
        }

        if (\count($names) > $this->limits->maxNodes) {
            throw LimitExceeded::of('passages of the Twee source', $this->limits->maxNodes);
        }

        if ([] === $names) {
            throw InvalidTwee::because('the source holds no story passage');
        }

        $start ??= isset($names['Start']) ? 'Start' : throw InvalidTwee::because('StoryData names no start and no passage is named "Start"');

        if (!isset($names[$start])) {
            throw InvalidTwee::because(\sprintf('the start "%s" is not a passage', $start));
        }

        if (null === $id) {
            throw InvalidTwee::because('StoryData gives no IFID and no identifier was given');
        }

        $nodes = [];

        foreach ($names as $passage) {
            $nodes[] = $this->node($passage, $names, $notes);
        }

        try {
            $story = new Story($id, $start, $nodes, [], '' === $title ? null : $title, '1', $this->limits);
        } catch (InvalidStory $invalidStory) {
            throw InvalidTwee::because($invalidStory->getMessage(), $invalidStory);
        }

        return new TweeImport($story, \array_slice($notes, 0, TweeImport::NOTES_KEPT), \count($notes));
    }

    /**
     * @param list<string> $notes
     *
     * @return list<array{name: string, tags: list<string>, body: string, line: int}>
     */
    private function passages(string $source, array &$notes): array
    {
        $passages = [];
        $current = null;
        $lines = explode("\n", $source);

        foreach ($lines as $number => $line) {
            if (str_starts_with($line, '::')) {
                if (null !== $current) {
                    $passages[] = $this->close($current);
                }

                [$name, $tags] = $this->header(substr($line, 2), $number + 1);
                $current = ['name' => $name, 'tags' => $tags, 'lines' => [], 'line' => $number + 1];

                continue;
            }

            if (null === $current) {
                if ('' !== trim($line)) {
                    $notes[] = \sprintf('line %d: text before the first passage is left out', $number + 1);
                }

                continue;
            }

            $current['lines'][] = str_starts_with($line, '\\::') ? substr($line, 1) : $line;
        }

        if (null !== $current) {
            $passages[] = $this->close($current);
        }

        return $passages;
    }

    /**
     * @param array{name: string, tags: list<string>, lines: list<string>, line: int} $passage
     *
     * @return array{name: string, tags: list<string>, body: string, line: int}
     */
    private function close(array $passage): array
    {
        return [
            'name' => $passage['name'],
            'tags' => $passage['tags'],
            'body' => rtrim(implode("\n", $passage['lines'])),
            'line' => $passage['line'],
        ];
    }

    /**
     * The name and the tags of a passage header; the metadata block, positions and sizes for the Twine editor, is
     * checked as JSON and set aside.
     *
     * @return array{string, list<string>}
     */
    private function header(string $header, int $line): array
    {
        $position = 0;
        $name = trim($this->scan($header, $position, ['[', '{'], $line));
        $tags = [];

        if ('' === $name) {
            throw InvalidTwee::atLine($line, 'the passage has no name');
        }

        if ('[' === ($header[$position] ?? '')) {
            ++$position;
            $block = $this->scan($header, $position, [']'], $line);

            if (']' !== ($header[$position] ?? '')) {
                throw InvalidTwee::atLine($line, 'the tag block is not closed');
            }

            ++$position;
            $words = preg_split('/\s+/', $block);
            $tags = false === $words ? [] : array_filter($words, static fn (string $tag): bool => '' !== $tag);
        }

        $rest = trim(substr($header, $position));

        if ('' !== $rest) {
            if (!str_starts_with($rest, '{')) {
                throw InvalidTwee::atLine($line, 'only a metadata object may follow the tags');
            }

            try {
                $metadata = json_decode($rest, true, 4, \JSON_THROW_ON_ERROR);
            } catch (JsonException $jsonException) {
                throw InvalidTwee::atLine($line, 'the metadata is not a JSON object', $jsonException);
            }

            if (!\is_array($metadata)) {
                throw InvalidTwee::atLine($line, 'the metadata is not a JSON object');
            }
        }

        return [$name, array_values(array_unique($tags))];
    }

    /**
     * Reads up to an unescaped stop character, removing the backslash of each escape.
     *
     * @param list<string> $stops
     */
    private function scan(string $text, int &$position, array $stops, int $line): string
    {
        $read = '';
        $length = \strlen($text);

        while ($position < $length) {
            $character = $text[$position];

            if ('\\' === $character) {
                if ($position + 1 >= $length) {
                    throw InvalidTwee::atLine($line, 'the header ends with a lone backslash');
                }

                $read .= $text[$position + 1];
                $position += 2;

                continue;
            }

            if (\in_array($character, $stops, true)) {
                break;
            }

            $read .= $character;
            ++$position;
        }

        return $read;
    }

    /**
     * @return array{?string, ?string} the identifier and the start
     */
    private function storyData(string $body, int $line, ?string $id): array
    {
        try {
            $data = json_decode($body, true, 8, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidTwee::atLine($line, 'StoryData is not a JSON object', $jsonException);
        }

        if (!\is_array($data)) {
            throw InvalidTwee::atLine($line, 'StoryData is not a JSON object');
        }

        $ifid = $data['ifid'] ?? null;
        $start = $data['start'] ?? null;

        if ((null !== $ifid && !\is_string($ifid)) || (null !== $start && !\is_string($start))) {
            throw InvalidTwee::atLine($line, 'the IFID and the start of StoryData are texts');
        }

        return [$ifid ?? $id, $start];
    }

    /**
     * @param array{name: string, tags: list<string>, body: string, line: int}                   $passage
     * @param array<array-key, array{name: string, tags: list<string>, body: string, line: int}> $names
     * @param list<string>                                                                       $notes
     */
    private function node(array $passage, array $names, array &$notes): Node
    {
        $choices = [];
        $body = [];

        foreach (explode("\n", $passage['body']) as $offset => $text) {
            $line = $passage['line'] + 1 + $offset;
            $onlyLinks = 1 === preg_match('/^\s*(?:\[\[.*?\]\]\s*)+$/u', $text);

            $text = preg_replace_callback('/\[\[(.*?)\]\]/u', function (array $match) use ($line, $names, &$choices, &$notes): string {
                [$label, $target] = $this->link($match[1], $line, $notes);
                $label = '' === $label ? $target : $label;

                if ('' === $target || !isset($names[$target])) {
                    $notes[] = \sprintf('line %d: the link to "%s" leads to no passage and is left out', $line, $target);

                    return $label;
                }

                if (\count($choices) >= $this->limits->maxChoices) {
                    throw LimitExceeded::of(\sprintf('links of the passage at line %d', $line), $this->limits->maxChoices);
                }

                if (!Names::isLine($label)) {
                    throw InvalidTwee::atLine($line, \sprintf('the label of the link to "%s" is empty or longer than %d bytes', $target, Names::TEXT_BYTES));
                }

                $choices[] = new Choice('c'.(\count($choices) + 1), $label, $target);

                return $label;
            }, $text) ?? $text;

            if (!$onlyLinks) {
                $body[] = $text;
            }
        }

        try {
            return new Node(
                $passage['name'],
                [] === $choices ? NodeKind::Ending : NodeKind::Passage,
                trim(implode("\n", $body), "\n"),
                null,
                $passage['tags'],
                $choices,
            );
        } catch (InvalidStory $invalidStory) {
            throw InvalidTwee::atLine($passage['line'], $invalidStory->getMessage(), $invalidStory);
        }
    }

    /**
     * The label and the target of a link: `Label|Target`, `Label->Target`, `Target<-Label` or `Target`. A setter
     * after `][` is left out.
     *
     * @param list<string> $notes
     *
     * @return array{string, string}
     */
    private function link(string $inner, int $line, array &$notes): array
    {
        $setter = strpos($inner, '][');

        if (false !== $setter) {
            $notes[] = \sprintf('line %d: the setter of a link is left out', $line);
            $inner = substr($inner, 0, $setter);
        }

        if (false !== ($at = strrpos($inner, '|'))) {
            return [trim(substr($inner, 0, $at)), trim(substr($inner, $at + 1))];
        }

        if (false !== ($at = strrpos($inner, '->'))) {
            return [trim(substr($inner, 0, $at)), trim(substr($inner, $at + 2))];
        }

        if (false !== ($at = strpos($inner, '<-'))) {
            return [trim(substr($inner, $at + 2)), trim(substr($inner, 0, $at))];
        }

        return [trim($inner), trim($inner)];
    }
}
