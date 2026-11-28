<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Twee;

use Phil\StoryGraph\Exception\InvalidTwee;
use Phil\StoryGraph\Story;

/**
 * Writes a story as Twee 3, to open it in Twine or another Twee tool.
 *
 * Twee carries the text, the links and the tags: the titles of nodes, the variables, the effects, the conditions,
 * the once-only, fallback and locked settings of choices, the outcomes of endings and the revision are not written —
 * the JSON form keeps them. A link is written on its own line after the body, `[[Target]]` when its label is the
 * target, else `[[Label->Target]]`. `StoryData` holds the story identifier as its IFID, which Twine expects to be a
 * UUID. A body or a label that Twee would read back otherwise, and a node named `StoryTitle` or `StoryData` or tagged
 * `script` or `stylesheet`, are refused rather than changed.
 */
final readonly class TweeWriter
{
    /**
     * @throws InvalidTwee when a body or a label cannot be written without changing what it says
     */
    public function write(Story $story): string
    {
        $data = json_encode(
            ['ifid' => $story->id, 'start' => $story->start],
            \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRETTY_PRINT,
        );
        $parts = [
            ":: StoryTitle\n".($story->title ?? $story->id),
            ":: StoryData\n".$data,
        ];

        foreach ($story->nodes as $node) {
            if (\in_array($node->id, ['StoryTitle', 'StoryData'], true) || [] !== array_intersect($node->tags, ['script', 'stylesheet'])) {
                throw InvalidTwee::cannotWrite(\sprintf('the node "%s" bears a name or a tag Twee keeps for itself', $node->id));
            }

            if (str_contains($node->body, '[[')) {
                throw InvalidTwee::cannotWrite(\sprintf('the body of the node "%s" holds "[[", which Twee reads as a link', $node->id));
            }

            $passage = ':: '.$node->id.([] === $node->tags ? '' : ' ['.implode(' ', $node->tags).']');
            $lines = [];

            foreach (explode("\n", $node->body) as $line) {
                $lines[] = str_starts_with($line, '::') ? '\\'.$line : $line;
            }

            $body = rtrim(implode("\n", $lines));
            $links = [];

            foreach ($node->choices as $choice) {
                if ($choice->label !== trim($choice->label) || 1 === preg_match('/\||\]\]|\]\[|\[\[/', $choice->label)) {
                    throw InvalidTwee::cannotWrite(\sprintf('the label of the choice "%s" of the node "%s" holds "|", "[[", "]]" or "][", or white space at an end', $choice->id, $node->id));
                }

                $links[] = $choice->label === $choice->target ? '[['.$choice->target.']]' : '[['.$choice->label.'->'.$choice->target.']]';
            }

            $parts[] = implode("\n", array_filter([$passage, $body, implode("\n", $links)], static fn (string $part): bool => '' !== $part));
        }

        return implode("\n\n", $parts)."\n";
    }
}
