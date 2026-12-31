<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application\Import;

use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use DOMDocument;
use DOMDocumentType;
use DOMElement;
use Phil\Audio\AudioFormat;
use Phil\PodcastBundle\Domain\Enum\EpisodeType;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Enum\ShowType;
use Phil\PodcastBundle\Domain\Exception\InputRefused;
use Phil\PodcastBundle\Domain\Html;
use Phil\PodcastBundle\Domain\Text;
use Phil\PodcastBundle\Domain\ValueObject\AudioFile;
use Phil\PodcastBundle\Domain\ValueObject\Category;
use Phil\PodcastBundle\Domain\ValueObject\EpisodeDetails;
use Phil\PodcastBundle\Domain\ValueObject\Funding;
use Phil\PodcastBundle\Domain\ValueObject\Person;
use Phil\PodcastBundle\Domain\ValueObject\ShowDetails;
use Phil\Url\Url;

/**
 * Reads the RSS feed of a podcast with the iTunes and the Podcasting 2.0 tags. What is optional and does not follow the
 * rules of the bundle is left out; an item without what an episode needs is skipped, with the reason.
 */
final readonly class FeedReader
{
    private const string ATOM = 'atom';

    private const string CONTENT = 'content';

    private const string ITUNES = 'itunes';

    private const string PODCAST = 'podcast';

    /** The namespaces, in lowercase: the feeds write that of iTunes in several cases. */
    private const array NAMESPACES = [
        'http://www.w3.org/2005/atom' => self::ATOM,
        'http://purl.org/rss/1.0/modules/content/' => self::CONTENT,
        'http://www.itunes.com/dtds/podcast-1.0.dtd' => self::ITUNES,
        'https://podcastindex.org/namespace/1.0' => self::PODCAST,
        'https://github.com/podcastindex-org/podcast-namespace/blob/main/docs/1.0.md' => self::PODCAST,
    ];

    /**
     * @throws InputRefused when it is not the RSS feed of a podcast
     */
    public function read(string $xml, string $address): RemoteFeed
    {
        $channel = self::children($this->root($xml))['channel'][0] ?? throw InputRefused::because(Refusal::FeedUnreadable);
        $tags = self::children($channel);
        $items = [];
        $skipped = [];

        foreach ($tags['item'] ?? [] as $element) {
            $item = self::children($element);

            try {
                $items[] = $this->item($item);
            } catch (InputRefused $refused) {
                $skipped[] = new SkippedItem(self::tolerated(static fn (): string => Text::line(self::cut(self::text($item, 'title'), EpisodeDetails::MAX_TITLE), EpisodeDetails::MAX_TITLE)) ?? '', $refused->refusal);
            }
        }

        return new RemoteFeed(
            $address,
            self::tolerated(static fn (): string => Text::uuid(self::text($tags, 'podcast:guid'))),
            self::tolerated(static fn (): ShowDetails => self::details($tags)),
            'yes' === strtolower(self::text($tags, 'podcast:locked')),
            $items,
            $skipped,
            $this->next($tags),
        );
    }

    /**
     * @throws InputRefused
     */
    private function root(string $xml): DOMElement
    {
        $xml = ltrim($xml);

        if ('' === $xml) {
            throw InputRefused::because(Refusal::FeedUnreadable);
        }

        $document = new DOMDocument();
        $before = libxml_use_internal_errors(true);
        $read = $document->loadXML($xml, \LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($before);

        // A document type could declare entities, which a feed has no use for: refused before any text is read.
        if (!$read || $document->doctype instanceof DOMDocumentType || !$document->documentElement instanceof DOMElement) {
            throw InputRefused::because(Refusal::FeedUnreadable);
        }

        return $document->documentElement;
    }

    /**
     * @param array<string, list<DOMElement>> $tags
     *
     * @throws InputRefused
     */
    private static function details(array $tags): ShowDetails
    {
        $title = self::cut(self::text($tags, 'title'), ShowDetails::MAX_TITLE);
        $author = self::cut(self::text($tags, 'itunes:author'), ShowDetails::MAX_AUTHOR);
        $image = self::image($tags) ?? self::text(self::children($tags['image'][0] ?? null), 'url');

        return new ShowDetails(
            $title,
            self::plain(self::first($tags, 'description', 'itunes:summary'), ShowDetails::MAX_DESCRIPTION),
            self::text($tags, 'language'),
            '' === $author ? $title : $author,
            $image,
            self::categories($tags['itunes:category'] ?? []),
            self::explicit($tags) ?? false,
            ShowType::tryFrom(strtolower(self::text($tags, 'itunes:type'))) ?? ShowType::Episodic,
            self::address(self::text($tags, 'link')),
            self::cut(self::text($tags, 'copyright'), ShowDetails::MAX_COPYRIGHT),
            self::funding($tags['podcast:funding'] ?? []),
            self::persons($tags['podcast:person'] ?? [], ShowDetails::MAX_PERSONS),
        );
    }

    /**
     * @param array<string, list<DOMElement>> $tags
     *
     * @throws InputRefused
     */
    private function item(array $tags): RemoteItem
    {
        $enclosure = $tags['enclosure'][0] ?? throw InputRefused::because(Refusal::AudioMissing);
        $written = trim($enclosure->getAttribute('url'));
        $audio = Text::address($written);
        $segments = Url::fromString($audio)->segments();
        $guid = self::text($tags, 'guid');
        $bytes = filter_var($enclosure->getAttribute('length'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return new RemoteItem(
            Text::guid('' === $guid ? $written : $guid),
            new EpisodeDetails(
                self::cut(self::first($tags, 'title', 'itunes:title'), EpisodeDetails::MAX_TITLE),
                self::plain(self::first($tags, 'description', 'itunes:summary', 'content:encoded'), EpisodeDetails::MAX_NOTES),
                EpisodeType::tryFrom(strtolower(self::text($tags, 'itunes:episodeType'))) ?? EpisodeType::Full,
                $this->number(self::first($tags, 'itunes:season', 'podcast:season')),
                $this->number(self::first($tags, 'itunes:episode', 'podcast:episode')),
                self::explicit($tags),
                self::image($tags),
                self::persons($tags['podcast:person'] ?? [], EpisodeDetails::MAX_PERSONS),
                richNotes: self::tolerated(static fn (): ?string => Html::optional(self::text($tags, 'content:encoded'), EpisodeDetails::MAX_RICH_NOTES)),
            ),
            $this->date(self::text($tags, 'pubDate')),
            $audio,
            $this->format($enclosure->getAttribute('type'), (string) end($segments)),
            false === $bytes ? null : $bytes,
            $this->duration(self::text($tags, 'itunes:duration')),
            $this->texts($tags['podcast:transcript'] ?? []),
            $this->texts($tags['podcast:chapters'] ?? [])[0] ?? null,
        );
    }

    /**
     * @param array<string, list<DOMElement>> $tags
     */
    private function next(array $tags): ?string
    {
        $next = array_find($tags['atom:link'] ?? [], static fn (DOMElement $link): bool => 'next' === strtolower(trim($link->getAttribute('rel'))));

        // An address that cannot be read is refused when the page is asked for, so that no episode is lost in silence.
        return $next instanceof DOMElement ? trim($next->getAttribute('href')) : null;
    }

    /**
     * @param list<DOMElement> $elements
     *
     * @return list<Category>
     */
    private static function categories(array $elements): array
    {
        $categories = [];

        foreach ($elements as $element) {
            $name = trim($element->getAttribute('text'));
            $under = self::children($element)['itunes:category'] ?? [];
            $category = self::tolerated(static fn (): Category => new Category($name, [] === $under ? null : trim($under[0]->getAttribute('text'))))
                ?? self::tolerated(static fn (): Category => new Category($name));

            if ($category instanceof Category) {
                $categories[] = $category;
            }
        }

        return \array_slice($categories, 0, ShowDetails::MAX_CATEGORIES);
    }

    /**
     * @param list<DOMElement> $elements
     *
     * @return list<Funding>
     */
    private static function funding(array $elements): array
    {
        $funding = [];

        foreach ($elements as $element) {
            $url = $element->getAttribute('url');
            $label = trim($element->textContent);
            $one = self::tolerated(static fn (): Funding => new Funding($url, self::cut('' === $label ? $url : $label, Funding::MAX_LABEL)));

            if ($one instanceof Funding) {
                $funding[] = $one;
            }
        }

        return \array_slice($funding, 0, ShowDetails::MAX_FUNDING);
    }

    /**
     * @param list<DOMElement> $elements
     *
     * @return list<Person>
     */
    private static function persons(array $elements, int $max): array
    {
        $persons = [];

        foreach ($elements as $element) {
            $role = trim($element->getAttribute('role'));
            $group = trim($element->getAttribute('group'));
            $person = self::tolerated(static fn (): Person => new Person(
                self::cut(trim($element->textContent), Person::MAX_NAME),
                '' === $role ? 'host' : $role,
                '' === $group ? 'cast' : $group,
                self::address($element->getAttribute('href')),
                self::address($element->getAttribute('img')),
            ));

            if ($person instanceof Person) {
                $persons[] = $person;
            }
        }

        return \array_slice($persons, 0, $max);
    }

    /**
     * @param list<DOMElement> $elements
     *
     * @return list<RemoteText>
     */
    private function texts(array $elements): array
    {
        $texts = [];

        foreach ($elements as $element) {
            $address = self::address($element->getAttribute('url'));
            $language = trim($element->getAttribute('language'));

            if (null !== $address) {
                $texts[] = new RemoteText($address, trim($element->getAttribute('type')), '' === $language ? null : $language, 'captions' === strtolower(trim($element->getAttribute('rel'))));
            }
        }

        return $texts;
    }

    /**
     * @param array<string, list<DOMElement>> $tags
     */
    private static function image(array $tags): ?string
    {
        return self::address(($tags['itunes:image'][0] ?? null)?->getAttribute('href') ?? '');
    }

    /**
     * @param array<string, list<DOMElement>> $tags
     */
    private static function explicit(array $tags): ?bool
    {
        return match (strtolower(self::text($tags, 'itunes:explicit'))) {
            'true', 'yes', 'explicit' => true,
            'false', 'no', 'clean' => false,
            default => null,
        };
    }

    /**
     * The format the feed declares, else the one the name of the file ends with.
     *
     * @throws InputRefused when a podcast application would not play it everywhere
     */
    private function format(string $mediaType, string $name): AudioFormat
    {
        $format = AudioFormat::fromMediaType('audio/m4a' === strtolower(trim($mediaType)) ? 'audio/mp4' : $mediaType)
            ?? match (strtolower(pathinfo($name, \PATHINFO_EXTENSION))) {
                'mp3' => AudioFormat::Mp3,
                'm4a' => AudioFormat::Aac,
                default => null,
            };

        return $format instanceof AudioFormat && AudioFile::isAccepted($format) ? $format : throw InputRefused::because(Refusal::AudioType);
    }

    /**
     * A date of RFC 822, as RSS asks, its year of two digits or four, or of RFC 3339.
     *
     * @throws InputRefused
     */
    private function date(string $value): DateTimeImmutable
    {
        // The name of the day would move a date it does not match.
        $written = (string) preg_replace('/^[A-Za-z]+\.?,?\s+(?=\d)/', '', $value);

        // The year of two digits first: `Y` would read `17` as the year 17.
        foreach (['d M y H:i:s T', 'd M y H:i T', 'd M Y H:i:s T', 'd M Y H:i T', DateTimeInterface::ATOM, DateTimeInterface::RFC3339_EXTENDED] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $written, new DateTimeZone('UTC'));

            if ($date instanceof DateTimeImmutable && false === DateTimeImmutable::getLastErrors()) {
                return $date;
            }
        }

        throw InputRefused::because(Refusal::PublishedAt);
    }

    /**
     * The milliseconds of `3723`, `62:03` or `1:02:03`; null for none or for what is not a duration.
     */
    private function duration(string $value): ?int
    {
        if (1 !== preg_match('/^(?:(?:(\d{1,3}):)?(\d{1,4}):)?(\d{1,6})(?:\.\d+)?$/', $value, $parts)) {
            return null;
        }

        $seconds = (int) $parts[1] * 3600 + (int) $parts[2] * 60 + (int) $parts[3];

        return $seconds > 0 && $seconds * 1000 <= AudioFile::MAX_DURATION ? $seconds * 1000 : null;
    }

    private function number(string $value): ?int
    {
        return 1 === preg_match('/^\d{1,9}$/', $value) ? self::tolerated(static fn (): ?int => EpisodeDetails::number((int) $value)) : null;
    }

    private static function address(string $value): ?string
    {
        return self::tolerated(static fn (): ?string => Text::optionalAddress($value));
    }

    /**
     * The text of an HTML description, its links written after their words.
     */
    private static function plain(string $html, int $max): string
    {
        $text = (string) preg_replace_callback(
            '~<a\s[^<>]*?href\s*=\s*(["\'])(https?://[^"\'<>]*)\1[^<>]*>([^<]*)</a>~i',
            static fn (array $link): string => trim($link[3]) === trim($link[2]) || '' === trim($link[3]) ? $link[2] : $link[3].' ('.$link[2].')',
            $html,
        );
        $text = (string) preg_replace(['~<br\s*/?>\n?~i', '~</li\s*>\s*~i', '~</(?:p|div|h[1-6]|ul|ol)\s*>\s*~i', '~<li\b[^<>]*>~i'], ["\n", "\n", "\n\n", '- '], $text);
        $text = html_entity_decode(strip_tags($text), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');

        return self::cut(trim((string) preg_replace('/\n{3,}/', "\n\n", str_replace(["\r\n", "\r", "\u{A0}"], ["\n", "\n", ' '], $text))), $max);
    }

    private static function cut(string $text, int $max): string
    {
        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max - 1)).'…' : $text;
    }

    /**
     * @param array<string, list<DOMElement>> $tags
     */
    private static function first(array $tags, string ...$names): string
    {
        foreach ($names as $name) {
            $text = self::text($tags, $name);

            if ('' !== $text) {
                return $text;
            }
        }

        return '';
    }

    /**
     * @param array<string, list<DOMElement>> $tags
     */
    private static function text(array $tags, string $name): string
    {
        return trim(($tags[$name][0] ?? null)->textContent ?? '');
    }

    /**
     * The elements right under another, by name: `title`, `itunes:author`. Those of an unknown namespace are left out.
     *
     * @return array<string, list<DOMElement>>
     */
    private static function children(?DOMElement $parent): array
    {
        $children = [];

        foreach ($parent->childNodes ?? [] as $child) {
            if (!$child instanceof DOMElement) {
                continue;
            }

            $namespace = strtolower((string) $child->namespaceURI);
            $prefix = '' === $namespace ? '' : (self::NAMESPACES[$namespace] ?? null);

            if (null !== $prefix) {
                $children[('' === $prefix ? '' : $prefix.':').$child->localName][] = $child;
            }
        }

        return $children;
    }

    /**
     * @template T
     *
     * @param Closure(): T $read
     *
     * @return T|null null when the value is refused
     */
    private static function tolerated(Closure $read): mixed
    {
        try {
            return $read();
        } catch (InputRefused) {
            return null;
        }
    }
}
