<?php

declare(strict_types=1);

namespace Phil\WatchedWords;

use Phil\WatchedWords\Exception\InvalidInput;

/**
 * What a scan found in a text: every hit in the order of the text, the outcome of the text as a whole, its tags and
 * its rewritten form.
 *
 * A scan is incomplete when a regex entry gave up on the text, when the text held more hits than the scanner keeps,
 * or when its words could not be read: an incomplete text is held for a moderator unless a block entry matched, so a text crafted to tire an
 * expression never slips through.
 */
final readonly class ScanResult
{
    /** The rewriting actions, the one that wins an overlap first. */
    private const array REWRITES = [Action::Censor, Action::Replace, Action::Link];

    /**
     * @param list<Hit>    $hits   in the order of the text, then of the entries
     * @param list<string> $failed the regex entries that gave up on the text
     */
    public function __construct(
        public string $text,
        public array $hits,
        public array $failed = [],
        public bool $truncated = false,
    ) {
    }

    public function outcome(): Outcome
    {
        if ([] !== $this->hitsFor(Action::Block)) {
            return Outcome::Block;
        }

        if ($this->isIncomplete() || [] !== $this->hitsFor(Action::Hold)) {
            return Outcome::Hold;
        }

        return Outcome::Publish;
    }

    /**
     * Whether a regex entry gave up, the hits were cut at the scanner's limit or the words could not be read.
     */
    public function isIncomplete(): bool
    {
        return $this->truncated || [] !== $this->failed;
    }

    /**
     * Whether the moderators should hear of the text.
     */
    public function isFlagged(): bool
    {
        return [] !== $this->hitsFor(Action::Flag);
    }

    /**
     * Whether nothing matched and nothing failed.
     */
    public function isClean(): bool
    {
        return [] === $this->hits && !$this->isIncomplete();
    }

    /**
     * The tags of the tag entries that matched, each once, in the order of the text.
     *
     * @return list<string>
     */
    public function tags(): array
    {
        /** @var list<string> $tags the argument of a tag entry is always set */
        $tags = array_column($this->hitsFor(Action::Tag), 'argument');

        return array_values(array_unique($tags));
    }

    /**
     * @return list<Hit>
     */
    public function hitsFor(Action $action): array
    {
        return array_values(array_filter($this->hits, static fn (Hit $hit): bool => $hit->action === $action));
    }

    /**
     * Whether a censor, replace or link entry matched.
     */
    public function rewrites(): bool
    {
        return array_any($this->hits, static fn (Hit $hit): bool => $hit->action->rewrites());
    }

    /**
     * The text cut into plain and link segments, censored words masked and replaced words replaced.
     *
     * Overlapping rewrites keep the one that starts first, then the longest, then censor before replace before link,
     * then the first entry of the list.
     *
     * @param string $mask what stands for each character of a censored word: 1 to 4 characters
     *
     * @return list<Segment>
     */
    public function segments(string $mask = '■'): array
    {
        if (!mb_check_encoding($mask, 'UTF-8') || '' === $mask || mb_strlen($mask, 'UTF-8') > 4) {
            throw InvalidInput::because('A mask holds 1 to 4 characters of UTF-8.');
        }

        $rewrites = [];

        foreach ($this->hits as $order => $hit) {
            if ($hit->action->rewrites()) {
                $rewrites[] = [$hit, $order];
            }
        }

        usort($rewrites, static fn (array $a, array $b): int => [$a[0]->offset, $b[0]->length, self::rank($a[0]->action), $a[1]]
            <=> [$b[0]->offset, $a[0]->length, self::rank($b[0]->action), $b[1]]);

        $segments = [];
        $plain = '';
        $cursor = 0;

        foreach ($rewrites as [$hit]) {
            if ($hit->offset < $cursor) {
                continue;
            }

            $plain .= substr($this->text, $cursor, $hit->offset - $cursor);
            $cursor = $hit->end();

            if (Action::Link === $hit->action) {
                if ('' !== $plain) {
                    $segments[] = new Segment($plain);
                }

                $segments[] = new Segment($hit->text, $hit->argument);
                $plain = '';

                continue;
            }

            $plain .= Action::Censor === $hit->action
                ? str_repeat($mask, (int) preg_match_all('/\X/u', $hit->text))
                : $hit->argument ?? '';
        }

        $plain .= substr($this->text, $cursor);

        if ('' !== $plain) {
            $segments[] = new Segment($plain);
        }

        return $segments;
    }

    /**
     * The rewritten text as plain text, links kept as their words.
     */
    public function rewritten(string $mask = '■'): string
    {
        return implode('', array_map(static fn (Segment $segment): string => $segment->text, $this->segments($mask)));
    }

    /**
     * The place of a rewriting action in the order of the overlapping rewrites: censor, replace, then link.
     */
    private static function rank(Action $action): int
    {
        return (int) array_search($action, self::REWRITES, true);
    }
}
