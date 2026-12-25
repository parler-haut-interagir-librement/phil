<?php

declare(strict_types=1);

namespace Phil\FeedImport\Feed;

use DateTimeImmutable;
use DOMDocument;
use DOMElement;
use DOMNode;
use Phil\FeedImport\Exception\UnreadableFeed;
use Phil\Url\Url;

/**
 * Reads RSS 2.0, RSS 1.0 and Atom 1.0 feeds — and the RSS 0.9x they grew from — written by anyone, within bounds.
 *
 * - The feed is refused whole past the limits' bytes, before it is parsed; so is a feed that declares an entity or an
 *   internal document type: an entity is never expanded, so neither a billion laughs nor an external file can enter.
 *   The network is never read, not even for a DTD.
 * - Each element is found by its namespace and its local name: a feed may use any prefix.
 * - Relative addresses resolve against the `xml:base` of their element, then the address the feed was read from.
 * - Titles, authors and categories come out as plain text on one line, cut to a bound; summaries and contents as the
 *   HTML they are, an Atom text construct of type `text` escaped and one of type `xhtml` serialised. Nothing is
 *   purified here: the importer does it.
 * - An entry with no identifier, link, title nor text, or whose HTML passes the limits' content bytes, is left out and
 *   reported. Entries past the limits' count are not read, and the feed says it is truncated.
 */
final readonly class FeedReader
{
    public const string ATOM = 'http://www.w3.org/2005/Atom';

    public const string RSS1 = 'http://purl.org/rss/1.0/';

    public const string RSS090 = 'http://my.netscape.com/rdf/simple/0.9/';

    public const string RDF = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#';

    public const string CONTENT = 'http://purl.org/rss/1.0/modules/content/';

    public const string DC = 'http://purl.org/dc/elements/1.1/';

    public const string XHTML = 'http://www.w3.org/1999/xhtml';

    /** The longest title kept, in characters. */
    public const int TITLE_CHARS = 300;

    /** The longest author name or category kept, in characters. */
    public const int NAME_CHARS = 100;

    /** The most authors, categories or enclosures kept for one entry. */
    public const int MAX_LIST = 20;

    public function __construct(
        private ReaderLimits $limits = new ReaderLimits(),
    ) {
    }

    /**
     * @param ?Url $base the address the feed was read from, against which its relative addresses resolve
     *
     * @throws UnreadableFeed when the text is too large, declares entities, is not well-formed or is not a feed
     */
    public function read(string $xml, ?Url $base = null): Feed
    {
        if (\strlen($xml) > $this->limits->bytes) {
            throw UnreadableFeed::tooLarge(\strlen($xml), $this->limits->bytes);
        }

        if (1 === preg_match('/<!ENTITY|<!DOCTYPE[^>\[]*\[/i', $xml)) {
            throw UnreadableFeed::entities();
        }

        $document = $this->parse($xml);

        if ($base instanceof Url) {
            $document->documentURI = $base->toString();
        }

        $root = $document->documentElement;
        \assert($root instanceof DOMElement);

        if ('rss' === $root->localName && null === $root->namespaceURI) {
            $channel = $this->child($root, null, 'channel');

            if ($channel instanceof DOMElement) {
                return $this->feed(FeedFormat::Rss2, $channel, $this->children($channel, null, 'item'));
            }
        }

        if ('RDF' === $root->localName && self::RDF === $root->namespaceURI) {
            $channel = $this->child($root, self::RSS1, 'channel') ?? $this->child($root, self::RSS090, 'channel');

            if ($channel instanceof DOMElement) {
                return $this->feed(FeedFormat::Rss1, $channel, $this->children($root, $channel->namespaceURI, 'item'));
            }
        }

        if ('feed' === $root->localName && self::ATOM === $root->namespaceURI) {
            return $this->feed(FeedFormat::Atom, $root, $this->children($root, self::ATOM, 'entry'));
        }

        throw UnreadableFeed::notAFeed((string) $root->localName);
    }

    private function parse(string $xml): DOMDocument
    {
        if ('' === trim($xml)) {
            throw UnreadableFeed::malformed('the text is empty.');
        }

        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument();

        // A warning the parser recovers from, such as a relative namespace, leaves a document: only a fatal error refuses.
        $loaded = $document->loadXML($xml, \LIBXML_NONET);
        $error = libxml_get_last_error();
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$loaded) {
            throw UnreadableFeed::malformed(false === $error ? '' : trim($error->message).'.');
        }

        // Checked again on the tree: a feed in UTF-16 or UTF-32 hides its declarations from the search of `read()`.
        if ('' !== (string) $document->doctype?->internalSubset) {
            throw UnreadableFeed::entities();
        }

        return $document;
    }

    /**
     * @param list<DOMElement> $items
     */
    private function feed(FeedFormat $format, DOMElement $channel, array $items): Feed
    {
        $atom = FeedFormat::Atom === $format;
        $base = $this->base($channel);
        $authors = $atom ? $this->atomAuthors($channel) : [];
        $entries = [];
        $rejected = [];

        foreach (\array_slice($items, 0, $this->limits->entries) as $position => $item) {
            $entry = $atom ? $this->atomEntry($position, $item, $authors) : $this->rssEntry($format, $position, $item);

            if ($entry instanceof RejectedEntry) {
                $rejected[] = $entry;
            } else {
                $entries[] = $entry;
            }
        }

        $minutes = $atom ? null : $this->integer((string) $this->text($this->child($channel, null, 'ttl')), 999_999);

        return new Feed(
            $format,
            $atom ? $this->atomText($this->child($channel, self::ATOM, 'title'), self::TITLE_CHARS) : $this->line($this->text($this->child($channel, $channel->namespaceURI, 'title')), self::TITLE_CHARS),
            $atom ? $this->atomLink($channel, 'alternate') : Links::web($this->text($this->child($channel, $channel->namespaceURI, 'link')), $base) ?? $this->atomLink($channel, 'alternate'),
            $this->atomLink($channel, 'self'),
            $this->atomLinks($channel, 'hub'),
            null === $minutes ? null : $minutes * 60,
            $entries,
            $rejected,
            \count($items) > $this->limits->entries,
        );
    }

    private function rssEntry(FeedFormat $format, int $position, DOMElement $item): FeedEntry|RejectedEntry
    {
        $own = $item->namespaceURI;
        $base = $this->base($item);
        $guid = $this->child($item, null, 'guid');
        $id = FeedFormat::Rss1 === $format ? $this->nonEmpty($item->getAttributeNS(self::RDF, 'about')) : $this->text($guid);
        $permalink = $guid instanceof DOMElement && 'false' !== strtolower(trim($guid->getAttribute('isPermaLink'))) ? Links::web($id, $base) : null;
        $authors = [];

        foreach ([...$this->children($item, null, 'author'), ...$this->children($item, self::DC, 'creator')] as $author) {
            $authors[] = $this->line($this->text($author), self::NAME_CHARS);
        }

        $categories = [];

        foreach ([...$this->children($item, $own, 'category'), ...$this->children($item, self::DC, 'subject')] as $category) {
            $categories[] = $this->line($this->text($category), self::NAME_CHARS);
        }

        $enclosures = [];

        foreach ($this->children($item, null, 'enclosure') as $enclosure) {
            $read = $this->enclosure($enclosure->getAttribute('url'), $enclosure->getAttribute('type'), $enclosure->getAttribute('length'), $base);

            if ($read instanceof Enclosure && array_push($enclosures, $read) >= self::MAX_LIST) {
                break;
            }
        }

        return $this->entry(
            $position,
            $id,
            Links::web($this->text($this->child($item, $own, 'link')), $base) ?? $permalink ?? $this->atomLink($item, 'alternate'),
            $this->line($this->text($this->child($item, $own, 'title')), self::TITLE_CHARS),
            $this->text($this->child($item, $own, 'description')),
            $this->text($this->child($item, self::CONTENT, 'encoded')),
            $authors,
            Dates::parse($this->text($this->child($item, null, 'pubDate'))) ?? Dates::parse($this->text($this->child($item, self::DC, 'date'))),
            Dates::parse($this->text($this->child($item, self::ATOM, 'updated'))),
            $categories,
            $enclosures,
            $base,
        );
    }

    /**
     * @param list<string> $feedAuthors the authors of the feed, which an entry without its own inherits
     */
    private function atomEntry(int $position, DOMElement $entry, array $feedAuthors): FeedEntry|RejectedEntry
    {
        $base = $this->base($entry);
        $content = $this->child($entry, self::ATOM, 'content');
        $categories = [];

        foreach ($this->children($entry, self::ATOM, 'category') as $category) {
            $label = trim($category->getAttribute('label'));
            $categories[] = $this->line('' === $label ? $category->getAttribute('term') : $label, self::NAME_CHARS);
        }

        $enclosures = [];

        foreach ($this->children($entry, self::ATOM, 'link') as $link) {
            if ('enclosure' === strtolower(trim($link->getAttribute('rel')))) {
                $read = $this->enclosure($link->getAttribute('href'), $link->getAttribute('type'), $link->getAttribute('length'), $this->base($link));

                if ($read instanceof Enclosure && array_push($enclosures, $read) >= self::MAX_LIST) {
                    break;
                }
            }
        }

        return $this->entry(
            $position,
            $this->text($this->child($entry, self::ATOM, 'id')),
            $this->atomLink($entry, 'alternate'),
            $this->atomText($this->child($entry, self::ATOM, 'title'), self::TITLE_CHARS),
            $this->atomHtml($this->child($entry, self::ATOM, 'summary')),
            $content instanceof DOMElement && !$content->hasAttribute('src') ? $this->atomHtml($content) : null,
            [] === $this->atomAuthors($entry) ? $feedAuthors : $this->atomAuthors($entry),
            Dates::parse($this->text($this->child($entry, self::ATOM, 'published'))),
            Dates::parse($this->text($this->child($entry, self::ATOM, 'updated'))),
            $categories,
            $enclosures,
            $base,
        );
    }

    /**
     * @param list<?string>   $authors
     * @param list<?string>   $categories
     * @param list<Enclosure> $enclosures
     */
    private function entry(int $position, ?string $id, ?Url $link, ?string $title, ?string $summary, ?string $content, array $authors, ?DateTimeImmutable $published, ?DateTimeImmutable $updated, array $categories, array $enclosures, ?string $base): FeedEntry|RejectedEntry
    {
        if (null === $id && !$link instanceof Url && null === $title && null === $summary && null === $content) {
            return new RejectedEntry($position, RejectedEntry::EMPTY);
        }

        if (\strlen((string) $summary) > $this->limits->contentBytes || \strlen((string) $content) > $this->limits->contentBytes) {
            return new RejectedEntry($position, RejectedEntry::TOO_LARGE);
        }

        return new FeedEntry(
            $position,
            $this->line($id, Url::MAX_LENGTH),
            $link,
            $title,
            $summary,
            $content,
            $this->kept($authors),
            $published,
            $updated,
            $this->kept($categories),
            $enclosures,
            $base,
        );
    }

    /**
     * @template T
     *
     * @param list<?T> $values
     *
     * @return list<T>
     */
    private function kept(array $values): array
    {
        return \array_slice(array_unique(array_filter($values, static fn (mixed $value): bool => null !== $value), \SORT_REGULAR), 0, self::MAX_LIST);
    }

    private function enclosure(string $href, string $type, string $length, ?string $base): ?Enclosure
    {
        $url = Links::web($href, $base);
        $type = strtolower(trim($type));

        return $url instanceof Url ? new Enclosure(
            $url,
            1 === preg_match('{^[a-z0-9!#$&^_.+-]{1,127}/[a-z0-9!#$&^_.+-]{1,127}$}D', $type) ? $type : null,
            $this->integer($length, 999_999_999_999_999),
        ) : null;
    }

    /**
     * @return list<string>
     */
    private function atomAuthors(DOMElement $parent): array
    {
        $authors = [];

        foreach ($this->children($parent, self::ATOM, 'author') as $author) {
            $authors[] = $this->line($this->text($this->child($author, self::ATOM, 'name')), self::NAME_CHARS);
        }

        return $this->kept($authors);
    }

    private function atomLink(DOMElement $parent, string $rel): ?Url
    {
        return $this->atomLinks($parent, $rel)[0] ?? null;
    }

    /**
     * The addresses of the first `MAX_LIST` Atom links of a relation, those of an HTML page first for `alternate`,
     * which is also the relation of a link that names none. Only the links of the relation are resolved, and no more
     * than are kept.
     *
     * @return list<Url>
     */
    private function atomLinks(DOMElement $parent, string $rel): array
    {
        $pages = [];
        $others = [];

        foreach ($this->children($parent, self::ATOM, 'link') as $link) {
            $relation = strtolower(trim($link->getAttribute('rel')));

            if ($relation !== $rel && ('' !== $relation || 'alternate' !== $rel)) {
                continue;
            }

            $url = Links::web($link->getAttribute('href'), $this->base($link));

            if (!$url instanceof Url) {
                continue;
            }

            $type = strtolower(trim($link->getAttribute('type')));

            if (\in_array($type, ['', 'text/html', 'application/xhtml+xml'], true)) {
                $pages[] = $url;
            } else {
                $others[] = $url;
            }

            if (\count($pages) + \count($others) >= self::MAX_LIST) {
                break;
            }
        }

        return [...$pages, ...$others];
    }

    /**
     * An Atom text construct as plain text on one line.
     */
    private function atomText(?DOMElement $element, int $chars): ?string
    {
        $html = $this->atomHtml($element);

        return null === $html ? null : $this->line(html_entity_decode(strip_tags($html), \ENT_QUOTES | \ENT_HTML5, 'UTF-8'), $chars);
    }

    /**
     * An Atom text construct as HTML: `text`, and any other text type, escaped; `html` as written; `xhtml` the
     * markup inside its `div`, serialised.
     */
    private function atomHtml(?DOMElement $element): ?string
    {
        if (!$element instanceof DOMElement) {
            return null;
        }

        $type = strtolower(trim($element->getAttribute('type')));

        if ('xhtml' === $type) {
            $div = $this->child($element, self::XHTML, 'div');
            $document = $element->ownerDocument;
            \assert($document instanceof DOMDocument);
            $markup = [];

            foreach ($div instanceof DOMElement ? $div->childNodes : [] as $node) {
                $markup[] = $document->saveXML($node);
            }

            return $this->nonEmpty(trim(implode('', $markup)));
        }

        $text = $this->text($element);

        return 'html' === $type || null === $text ? $text : htmlspecialchars($text, \ENT_QUOTES | \ENT_HTML5 | \ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * The address an element's relative addresses resolve against, its `xml:base` resolved by its ancestors' and the
     * document's address.
     */
    private function base(DOMNode $element): ?string
    {
        $base = $element->baseURI ?? '';

        // Without an address to start from, libxml resolves a relative base against the working directory of the
        // process: only a web address is a base.
        $lower = strtolower($base);

        return str_starts_with($lower, 'https://') || str_starts_with($lower, 'http://') ? $base : null;
    }

    private function text(?DOMElement $element): ?string
    {
        return $this->nonEmpty(trim((string) $element?->textContent));
    }

    /**
     * A text on one line — XML holds no control character but tabs and line breaks —, its spaces collapsed, cut to a
     * number of characters.
     */
    private function line(?string $text, int $chars): ?string
    {
        $line = trim((string) preg_replace('/\s+/u', ' ', (string) $text));

        return $this->nonEmpty(mb_substr($line, 0, $chars));
    }

    /**
     * A whole number from 0 to a maximum, written in decimal, spaces around allowed; null for anything else.
     */
    private function integer(string $text, int $max): ?int
    {
        $value = filter_var($text, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => $max]]);

        return false === $value ? null : $value;
    }

    private function nonEmpty(string $text): ?string
    {
        return '' === $text ? null : $text;
    }

    private function child(DOMElement $parent, ?string $namespace, string $name): ?DOMElement
    {
        return $this->children($parent, $namespace, $name)[0] ?? null;
    }

    /**
     * @return list<DOMElement>
     */
    private function children(DOMElement $parent, ?string $namespace, string $name): array
    {
        $found = [];

        foreach ($parent->childNodes as $node) {
            if ($node instanceof DOMElement && $name === $node->localName && $namespace === $node->namespaceURI) {
                $found[] = $node;
            }
        }

        return $found;
    }
}
