<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Application\Linking;

use Phil\WikiBundle\Application\Contract\PageUrlsInterface;
use Phil\WikiBundle\Domain\Contract\WikiRepositoryInterface;
use Phil\WikiBundle\Domain\Identifier;
use Phil\WikiBundle\Domain\LinkSyntax;

/**
 * Turns the `[[ ]]` links of rendered HTML into anchors: a page or a redirect of the wiki that holds the slug gives
 * `<a class="wiki-link" href="…">`, a missing one `<a class="wiki-link is-wanted" href="…" rel="nofollow">` to the
 * address where it is created. The label is the one written, or else the title, escaped again.
 *
 * The links inside tags, anchors, code and preformatted text stay as written; so does any link past the most links, and
 * a text longer than the longest content, or not UTF-8, comes back as it is. The existence of the pages is read in one
 * query per text. The service holds no state between calls.
 */
final readonly class WikiLinkRenderer
{
    public function __construct(
        private WikiRepositoryInterface $repository,
        private PageUrlsInterface $urls,
    ) {
    }

    public function render(string $html, string $wiki): string
    {
        if (!str_contains($html, '[[') || \strlen($html) > Identifier::MAX_CONTENT_BYTES || !mb_check_encoding($html, 'UTF-8')) {
            return $html;
        }

        $wiki = Identifier::wiki($wiki);
        $found = [];

        foreach (HtmlRuns::of($html, true) as [$start, $text]) {
            if (!str_starts_with($text, '[[')) {
                continue;
            }

            foreach (LinkSyntax::find($text, true) as $link) {
                $found[] = [$start, $link];
            }

            if (\count($found) >= LinkSyntax::MAX_LINKS) {
                break;
            }
        }

        if ([] === $found) {
            return $html;
        }

        $existing = array_flip($this->repository->existingSlugs($wiki, array_values(array_unique(array_map(static fn (array $hit): string => $hit[1]->slug, $found)))));

        foreach (array_reverse($found) as [$start, $link]) {
            $label = htmlspecialchars($link->text(), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
            $anchor = isset($existing[$link->slug])
                ? \sprintf('<a class="wiki-link" href="%s">%s</a>', $this->attribute($this->urls->page($wiki, $link->slug, $link->anchor)), $label)
                : \sprintf('<a class="wiki-link is-wanted" href="%s" rel="nofollow">%s</a>', $this->attribute($this->urls->create($wiki, $link->title)), $label);
            $html = substr_replace($html, $anchor, $start + $link->offset, $link->length);
        }

        return $html;
    }

    private function attribute(string $value): string
    {
        return htmlspecialchars($value, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
    }
}
