<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application;

use DateTimeImmutable;
use DateTimeZone;
use Phil\PodcastBundle\Application\Contract\PodcastUrls;
use Phil\PodcastBundle\Domain\Contract\EpisodeRepository;
use Phil\PodcastBundle\Domain\Enum\Audience;
use Phil\PodcastBundle\Domain\Model\Episode;
use Phil\PodcastBundle\Domain\Model\Podcast;
use Phil\PodcastBundle\Domain\ValueObject\AudioFile;
use Phil\PodcastBundle\Domain\ValueObject\EpisodeDetails;
use Phil\PodcastBundle\Domain\ValueObject\Person;
use Phil\PodcastBundle\Domain\ValueObject\ShowDetails;
use Phil\TimedText\ChapterFormat;
use Phil\TimedText\TranscriptFormat;
use SensitiveParameter;
use XMLWriter;

/**
 * The feed of a podcast: RSS 2.0 with the iTunes and the Podcasting 2.0 namespaces.
 *
 * The public feed holds the episodes for everyone, and says nothing of the others. A private feed holds them all, with
 * its token in the addresses of its files; it asks the directories not to list it and leaves out `podcast:guid`, which
 * is the public feed's. The notes in HTML go in `content:encoded`, whose namespace is declared only when an episode has
 * some. No address of an owner is written: `itunes:owner` and the `owner` of `podcast:locked` would
 * publish an e-mail address.
 */
final readonly class PodcastFeed
{
    public const string MEDIA_TYPE = 'application/rss+xml';

    public const string ATOM = 'http://www.w3.org/2005/Atom';

    public const string ITUNES = 'http://www.itunes.com/dtds/podcast-1.0.dtd';

    public const string PODCAST = 'https://podcastindex.org/namespace/1.0';

    public const string CONTENT = 'http://purl.org/rss/1.0/modules/content/';

    /** The formats a transcript is offered in, the preferred one first. */
    public const array TRANSCRIPT_FORMATS = [TranscriptFormat::WebVtt, TranscriptFormat::Srt, TranscriptFormat::Json];

    private const string NOT_XML = '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u';

    /**
     * @param int $items the most episodes a feed holds, the newest ones
     */
    public function __construct(
        private EpisodeGate $gate,
        private EpisodeRepository $episodes,
        private PodcastUrls $urls,
        private int $items,
    ) {
    }

    /**
     * @param string|null $token the token of a private feed the gate opened
     */
    public function write(Podcast $podcast, #[SensitiveParameter] ?string $token = null): string
    {
        $episodes = $this->gate->episodes($podcast, null !== $token, $this->items);
        $ids = array_map(static fn (Episode $episode): string => $episode->id, $episodes);
        $captions = $this->episodes->captionsByLanguage($ids);
        $details = array_map(static fn (Episode $episode): EpisodeDetails => $episode->details(), $episodes);
        $rich = array_any($details, static fn (EpisodeDetails $one): bool => null !== $one->richNotes);
        $withChapters = array_fill_keys($this->episodes->withChapters($ids), true);

        $xml = new XMLWriter();
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->setIndentString('  ');
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('rss');
        $this->attributes($xml, ['version' => '2.0', 'xmlns:atom' => self::ATOM, 'xmlns:itunes' => self::ITUNES, 'xmlns:podcast' => self::PODCAST, 'xmlns:content' => $rich ? self::CONTENT : null]);
        $xml->startElement('channel');
        $this->channel($xml, $podcast, $episodes, $token);

        $explicit = $podcast->details()->explicit;

        foreach ($episodes as $index => $episode) {
            $this->item($xml, $podcast, $explicit, $episode, $details[$index], $captions[$episode->id] ?? [], isset($withChapters[$episode->id]), $token);
        }

        $xml->endDocument();

        return $xml->outputMemory();
    }

    /**
     * @param list<Episode> $episodes
     */
    private function channel(XMLWriter $xml, Podcast $podcast, array $episodes, ?string $token): void
    {
        $details = $podcast->details();
        $this->element($xml, 'title', $details->title);
        $this->element($xml, 'link', $details->website ?? $this->urls->show($podcast->slug));
        $this->element($xml, 'description', $this->html($details->description));
        $this->element($xml, 'language', strtolower($details->language));
        $this->element($xml, 'lastBuildDate', $this->date($this->lastChange($podcast, $episodes)));

        if (null !== $details->copyright) {
            $this->element($xml, 'copyright', $details->copyright);
        }

        $this->element($xml, 'atom:link', null, ['rel' => 'self', 'type' => self::MEDIA_TYPE, 'href' => $this->urls->feed($podcast->slug, $token)]);
        $this->element($xml, 'itunes:author', $details->author);
        $this->element($xml, 'itunes:type', $details->type->value);
        $this->element($xml, 'itunes:image', null, ['href' => $details->image]);
        $this->element($xml, 'itunes:explicit', $details->explicit ? 'true' : 'false');
        $this->categories($xml, $details);

        if (null !== $token) {
            $this->element($xml, 'itunes:block', 'Yes');
        } else {
            $this->element($xml, 'podcast:guid', $podcast->guid);

            // Apple asks for it in the new feed, at its own address.
            if (null !== $podcast->movedFrom) {
                $this->element($xml, 'itunes:new-feed-url', $this->urls->feed($podcast->slug));
            }
        }

        $this->element($xml, 'podcast:locked', $details->locked || null !== $token ? 'yes' : 'no');

        foreach ($details->funding as $funding) {
            $this->element($xml, 'podcast:funding', $funding->label, ['url' => $funding->url]);
        }

        $this->persons($xml, $details->persons);
    }

    /**
     * @param bool                $explicit what the podcast says, for an episode that does not
     * @param array<string, bool> $captions whether each of its transcripts is captions, by language
     */
    private function item(XMLWriter $xml, Podcast $podcast, bool $explicit, Episode $episode, EpisodeDetails $details, array $captions, bool $hasChapters, ?string $token): void
    {
        $audio = $episode->audio();

        if (!$audio instanceof AudioFile) {
            return;
        }

        $xml->startElement('item');
        $this->element($xml, 'title', $details->title);
        // The page of an episode for the subscribers opens only to who signed in, which a podcast application is not.
        $this->element($xml, 'link', Audience::Everyone === $details->audience ? $this->urls->episode($podcast, $episode) : $this->urls->show($podcast->slug));
        $this->element($xml, 'guid', $episode->guid(), ['isPermaLink' => 'false']);
        $this->element($xml, 'pubDate', $this->date($episode->publishedAt() ?? $episode->updatedAt()));
        // Without plain notes, the HTML ones: not every application reads `content:encoded`.
        $this->element($xml, 'description', null === $details->notes && null !== $details->richNotes ? $details->richNotes : $this->html($details->notes ?? $details->title));

        if (null !== $details->richNotes) {
            $this->element($xml, 'content:encoded', $details->richNotes);
        }

        $this->element($xml, 'enclosure', null, ['url' => $this->urls->audio($podcast, $episode, $token), 'length' => (string) $audio->bytes, 'type' => $this->audioType($audio->format->mediaType())]);
        $this->element($xml, 'itunes:duration', (string) max(1, (int) round($audio->duration / 1000)));
        $this->element($xml, 'itunes:episodeType', $details->type->value);
        $this->element($xml, 'itunes:explicit', $details->explicit ?? $explicit ? 'true' : 'false');

        if (null !== $details->season) {
            $this->element($xml, 'itunes:season', (string) $details->season);
        }

        if (null !== $details->number) {
            $this->element($xml, 'itunes:episode', (string) $details->number);
        }

        if (null !== $details->image) {
            $this->element($xml, 'itunes:image', null, ['href' => $details->image]);
        }

        foreach ($captions as $language => $areCaptions) {
            foreach (self::TRANSCRIPT_FORMATS as $format) {
                $this->element($xml, 'podcast:transcript', null, ['url' => $this->urls->transcript($podcast, $episode, $language, $format, $token), 'type' => self::transcriptType($format), 'language' => $language, 'rel' => $areCaptions ? 'captions' : null]);
            }
        }

        if ($hasChapters) {
            $this->element($xml, 'podcast:chapters', null, ['url' => $this->urls->chapters($podcast, $episode, $token), 'type' => ChapterFormat::Json->value]);
        }

        $this->persons($xml, $details->persons);
        $xml->endElement();
    }

    private function categories(XMLWriter $xml, ShowDetails $details): void
    {
        foreach ($details->categories as $category) {
            $xml->startElement('itunes:category');
            $this->attributes($xml, ['text' => $category->name]);

            if (null !== $category->subcategory) {
                $this->element($xml, 'itunes:category', null, ['text' => $category->subcategory]);
            }

            $xml->endElement();
        }
    }

    /**
     * @param list<Person> $persons
     */
    private function persons(XMLWriter $xml, array $persons): void
    {
        foreach ($persons as $person) {
            $this->element($xml, 'podcast:person', $person->name, ['role' => $person->role, 'group' => $person->group, 'img' => $person->image, 'href' => $person->url]);
        }
    }

    /**
     * @param list<Episode> $episodes
     */
    private function lastChange(Podcast $podcast, array $episodes): DateTimeImmutable
    {
        $last = $podcast->updatedAt();

        foreach ($episodes as $episode) {
            $last = max($last, $episode->updatedAt(), $episode->publishedAt() ?? $last);
        }

        return $last;
    }

    /**
     * The media type of a transcript: Podcasting 2.0 names SRT `application/x-subrip`, the only name some applications
     * know.
     */
    public static function transcriptType(TranscriptFormat $format): string
    {
        return TranscriptFormat::Srt === $format ? 'application/x-subrip' : $format->value;
    }

    /**
     * Apple names the AAC of an .m4a `audio/x-m4a`.
     */
    private function audioType(string $mediaType): string
    {
        return 'audio/mp4' === $mediaType ? 'audio/x-m4a' : $mediaType;
    }

    private function date(DateTimeImmutable $moment): string
    {
        return $moment->setTimezone(new DateTimeZone('UTC'))->format(\DATE_RSS);
    }

    /**
     * A plain text as the HTML a description is read as.
     */
    private function html(string $text): string
    {
        return str_replace("\n", "<br>\n", htmlspecialchars($text, \ENT_QUOTES));
    }

    /**
     * @param array<string, string|null> $attributes
     */
    private function element(XMLWriter $xml, string $name, ?string $text, array $attributes = []): void
    {
        $xml->startElement($name);
        $this->attributes($xml, $attributes);

        if (null !== $text) {
            $xml->text($this->clean($text));
        }

        $xml->endElement();
    }

    /**
     * @param array<string, string|null> $attributes a null one is left out
     */
    private function attributes(XMLWriter $xml, array $attributes): void
    {
        foreach ($attributes as $name => $value) {
            if (null !== $value) {
                $xml->writeAttribute($name, $this->clean($value));
            }
        }
    }

    /**
     * XMLWriter escapes the markup, but writes a control character as it is, which no parser reads.
     */
    private function clean(string $text): string
    {
        return (string) preg_replace(self::NOT_XML, '', $text);
    }
}
