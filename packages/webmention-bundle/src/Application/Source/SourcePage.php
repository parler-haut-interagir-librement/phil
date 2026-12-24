<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Application\Source;

use DateTimeImmutable;
use DateTimeZone;
use Dom\Element;
use Dom\HTMLDocument;
use Phil\SafeHttp\HtmlGuard;
use Phil\Url\Url;
use Phil\WebmentionBundle\Domain\Exception\UnreadablePage;
use Phil\WebmentionBundle\Domain\MentionKind;
use Phil\WebmentionBundle\Domain\ValueObject\Author;

/**
 * The page of a source, as its verification read it: whether it links to the target, and what its h-entry says.
 *
 * An HTML page is read by PHP's HTML5 parser, as a browser reads it, malformed or not. It links to the target when an
 * `a` or `area` names it by `href`, or an `img`, `video`, `audio`, `source` or `iframe` by `src`, once resolved against
 * the page; fragments are left out of the comparison. A plain text page links to the target when it holds its address
 * as written. Any other media type links to nothing. An HTML page whose tree would take too much memory or time is not
 * read at all, as HtmlGuard says.
 *
 * The facts come from the first h-entry of the page, and only from it: its `p-author` (an h-card's `p-name` and
 * `u-url`, or the property's own text and link), never another h-card of the page, which may be another author's; its
 * `e-content`, `p-content`, `p-summary` or `p-name` as an excerpt; its `dt-published`, read when it is an ISO 8601 date.
 * The kind is that of the first `u-in-reply-to`, `u-like-of`, `u-repost-of` or `u-bookmark-of` whose link is the target.
 *
 * The parent is the first `u-in-reply-to` that is neither the target nor the page itself: a reply to another reply,
 * such as a comment of a thread that Bridgy relays. The entry is then a reply, unless a link to the target says more.
 */
final readonly class SourcePage
{
    private const string LINKS = 'a[href], area[href], img[src], video[src], audio[src], source[src], iframe[src]';

    private const string KINDS = '.u-in-reply-to[href], .u-like-of[href], .u-repost-of[href], .u-bookmark-of[href]';

    private function __construct(
        private ?HTMLDocument $document,
        private string $text,
        private Url $page,
    ) {
    }

    /**
     * @param ?string $mediaType the media type of the answer, in lowercase, without parameters
     *
     * @throws UnreadablePage when the tree of an HTML page would cost too much
     */
    public static function of(?string $mediaType, string $body, Url $page): self
    {
        return match ($mediaType) {
            'text/html', 'application/xhtml+xml' => new self(self::document($body), '', $page),
            'text/plain' => new self(null, $body, $page),
            default => new self(null, '', $page),
        };
    }

    private static function document(string $body): HTMLDocument
    {
        if (!HtmlGuard::accepts($body)) {
            throw UnreadablePage::tooCostly();
        }

        return HTMLDocument::createFromString('' === $body ? '<html></html>' : $body, \LIBXML_NOERROR, 'UTF-8');
    }

    public function linksTo(Url $target): bool
    {
        if (!$this->document instanceof HTMLDocument) {
            return '' !== $this->text && str_contains($this->text, $target->toString());
        }

        foreach ($this->document->querySelectorAll(self::LINKS) as $element) {
            if ($this->isTarget($element->getAttribute($element->hasAttribute('href') ? 'href' : 'src'), $target)) {
                return true;
            }
        }

        return false;
    }

    public function facts(Url $target): EntryFacts
    {
        $entry = $this->document?->querySelector('.h-entry');

        if (!$entry instanceof Element) {
            return new EntryFacts();
        }

        $parent = $this->parent($entry, $target);
        $kind = $this->kind($entry, $target);

        return new EntryFacts(
            MentionKind::Mention === $kind && $parent instanceof Url ? MentionKind::Reply : $kind,
            $this->author($entry),
            $this->content($entry),
            $this->published($entry),
            $parent,
        );
    }

    private function parent(Element $entry, Url $target): ?Url
    {
        foreach ($entry->querySelectorAll('.u-in-reply-to[href]') as $link) {
            $parent = Addresses::resolve((string) $link->getAttribute('href'), $this->page);

            if ($parent instanceof Url && !$this->isTarget($parent->toString(), $target) && Addresses::withoutFragment($parent) !== Addresses::withoutFragment($this->page)) {
                return $parent;
            }
        }

        return null;
    }

    private function kind(Element $entry, Url $target): MentionKind
    {
        foreach ($entry->querySelectorAll(self::KINDS) as $link) {
            if (!$this->isTarget($link->getAttribute('href'), $target)) {
                continue;
            }

            foreach (explode(' ', (string) preg_replace('/\s+/', ' ', $link->className)) as $class) {
                $kind = MentionKind::ofClass($class);

                if ($kind instanceof MentionKind) {
                    return $kind;
                }
            }
        }

        return MentionKind::Mention;
    }

    private function author(Element $entry): ?Author
    {
        $author = $entry->querySelector('.p-author');

        if (!$author instanceof Element) {
            return null;
        }

        if ($author->classList->contains('h-card')) {
            $name = ($author->querySelector('.p-name') ?? $author)->textContent;
            $link = $author->querySelector('.u-url[href]') ?? $author;
        } else {
            $name = $author->textContent;
            $link = $author;
        }

        $href = 'a' === $link->localName ? $link->getAttribute('href') : null;

        return Author::of((string) $name, null === $href ? null : Addresses::resolve($href, $this->page)?->toString());
    }

    private function content(Element $entry): string
    {
        $content = $entry->querySelector('.e-content, .p-content') ?? $entry->querySelector('.p-summary') ?? $entry->querySelector('.p-name');

        return (string) $content?->textContent;
    }

    private function published(Element $entry): ?DateTimeImmutable
    {
        $published = $entry->querySelector('.dt-published');

        if (!$published instanceof Element) {
            return null;
        }

        $value = trim($published->getAttribute('datetime') ?? $published->textContent ?? '');

        if (1 !== preg_match('/^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d{1,6})?)?(?:Z|[+-]\d{2}:?\d{2})?)?$/D', $value)) {
            return null;
        }

        $date = date_create_immutable($value, new DateTimeZone('UTC'));

        return false === $date ? null : $date->setTimezone(new DateTimeZone('UTC'));
    }

    private function isTarget(?string $href, Url $target): bool
    {
        $resolved = null === $href ? null : Addresses::resolve($href, $this->page, allowLocalhost: true);

        return $resolved instanceof Url && Addresses::withoutFragment($resolved) === Addresses::withoutFragment($target);
    }
}
