<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Application\Showcase;

/**
 * The README of a recipe, in the format of the Symfony UX Toolkit: a title, a description, an example marked
 * `{"preview":true}`, then the sections, whose Usage opens with an example.
 */
final readonly class RecipeReadme
{
    private const string PREVIEW = '/^```twig \{[^\n]*"preview":\s*true[^\n]*\}\n(.*?)\n```$/ms';

    private const string EXAMPLE = '/^```twig[^\n]*\n(.*?)\n```$/ms';

    /** What the showcase shows by itself, in English and in French. */
    private const string SHOWN = '/^## (?:Installation|Usage|Utilisation)$/m';

    public function __construct(
        private string $markdown,
    ) {
    }

    /**
     * The first paragraph, on one line.
     */
    public function description(): string
    {
        foreach (explode("\n\n", $this->markdown) as $paragraph) {
            if (1 === preg_match('/^(?!#|```)\S/', $paragraph)) {
                return str_replace("\n", ' ', trim($paragraph));
            }
        }

        return '';
    }

    public function preview(): string
    {
        return $this->first(self::PREVIEW, $this->markdown);
    }

    public function usage(): string
    {
        foreach ($this->sections() as $section) {
            if (1 === preg_match('/^## (?:Usage|Utilisation)$/m', $section)) {
                return $this->first(self::EXAMPLE, $section);
            }
        }

        return '';
    }

    /**
     * The other sections, cut at each example to render: a Markdown text and an example in turn, each possibly empty.
     *
     * @return list<array{markdown: string, preview: string}>
     */
    public function notes(): array
    {
        $sections = array_filter($this->sections(), static fn (string $section): bool => 1 !== preg_match(self::SHOWN, $section));
        // A relative link leads to a file of the kit, which the site does not serve: its text stays.
        $notes = preg_replace('/(?<!!)\[([^\]\n]+)\]\((?![a-z][a-z0-9+.-]*:|#|\/)[^)\s]*\)/', '$1', implode('', $sections));
        $cut = preg_split(self::PREVIEW, (string) $notes, flags: \PREG_SPLIT_DELIM_CAPTURE);
        $parts = [];

        foreach (array_chunk(false === $cut ? [] : $cut, 2) as $chunk) {
            $part = ['markdown' => trim($chunk[0]), 'preview' => $chunk[1] ?? ''];

            if (['markdown' => '', 'preview' => ''] !== $part) {
                $parts[] = $part;
            }
        }

        return $parts;
    }

    private function first(string $pattern, string $markdown): string
    {
        return 1 === preg_match($pattern, $markdown, $example) ? $example[1] : '';
    }

    /**
     * @return list<string>
     */
    private function sections(): array
    {
        $sections = preg_split('/^(?=## )/m', $this->markdown);

        return \array_slice(false === $sections ? [] : $sections, 1);
    }
}
