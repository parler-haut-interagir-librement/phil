<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Application\Linking;

/**
 * Finds the titles of the pages of a wiki in inline HTML: whole words, whatever their case, the longest title first
 * when two overlap, each title once, outside tags, links, code and the `[[ ]]` links already written.
 *
 * The matching is bounded: at most the most titles are looked for, in alternations of a hundred, and a text longer
 * than the longest read comes back without a match.
 */
final readonly class TitleMatcher
{
    public const int MAX_TITLES = 2_000;

    public const int MAX_LENGTH = 1_048_576;

    private const int CHUNK = 100;

    /** @var list<string> */
    private array $patterns;

    /** @var array<string, string> the slug of each title, by its escaped form in lowercase */
    private array $slugs;

    /**
     * @param array<int|string, string> $titles the title of each slug; a slug of digits only is an integer key
     */
    public function __construct(array $titles)
    {
        $escaped = [];

        foreach (\array_slice($titles, 0, self::MAX_TITLES, true) as $slug => $title) {
            $escaped[mb_strtolower(htmlspecialchars($title, \ENT_QUOTES | \ENT_HTML5, 'UTF-8'))] ??= (string) $slug;
        }

        uksort($escaped, static fn (string $a, string $b): int => [\strlen($b), $a] <=> [\strlen($a), $b]);
        $this->slugs = $escaped;
        $this->patterns = array_map(
            static fn (array $chunk): string => '/(?<![\p{L}\p{N}_])(?:'.implode('|', array_map(static fn (string $title): string => preg_quote($title, '/'), $chunk)).')(?![\p{L}\p{N}_])/iu',
            array_chunk(array_keys($escaped), self::CHUNK),
        );
    }

    public function isEmpty(): bool
    {
        return [] === $this->slugs;
    }

    /**
     * The titles found, each as its offset in bytes, the text matched and the slug of its page, in the order of the
     * text; a slug already in `$done` is not found again, and is added to it when found.
     *
     * @param array<string, true> $done
     *
     * @return list<array{int, string, string}>
     */
    public function find(string $html, array &$done = []): array
    {
        if ($this->isEmpty() || \strlen($html) > self::MAX_LENGTH || !mb_check_encoding($html, 'UTF-8')) {
            return [];
        }

        $hits = [];

        foreach (HtmlRuns::of($html) as [$start, $text]) {
            foreach ($this->inRun($text) as [$offset, $matched]) {
                $slug = $this->slugs[mb_strtolower($matched)] ?? null;

                if (null === $slug || isset($done[$slug])) {
                    continue;
                }

                $done[$slug] = true;
                $hits[] = [$start + $offset, $matched, $slug];
            }
        }

        return $hits;
    }

    /**
     * The matches of a run, without overlaps, the longest title winning at a position.
     *
     * @return list<array{int, string}>
     */
    private function inRun(string $text): array
    {
        $found = [];

        foreach ($this->patterns as $pattern) {
            preg_match_all($pattern, $text, $matches, \PREG_OFFSET_CAPTURE);

            foreach ($matches[0] as [$matched, $offset]) {
                $found[] = [$offset, $matched];
            }
        }

        usort($found, static fn (array $a, array $b): int => [$a[0], \strlen($b[1])] <=> [$b[0], \strlen($a[1])]);
        $kept = [];
        $end = 0;

        foreach ($found as [$offset, $matched]) {
            if ($offset >= $end) {
                $kept[] = [$offset, $matched];
                $end = $offset + \strlen($matched);
            }
        }

        return $kept;
    }
}
