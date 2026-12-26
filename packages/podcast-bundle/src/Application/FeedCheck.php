<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application;

use Dom\Node;
use Dom\XMLDocument;
use Dom\XPath;
use Phil\PodcastBundle\Domain\Enum\EpisodeType;
use Phil\PodcastBundle\Domain\Enum\FeedIssue;
use Phil\PodcastBundle\Domain\Enum\ShowType;
use Phil\PodcastBundle\Domain\Model\Podcast;

/**
 * Reads the public feed of a podcast against the standard PSP-1 of the Podcast Standards Project, before it is given to a
 * directory. The feed always has the tags the standard requires; what is checked is what depends on the author. The
 * images are not fetched: their size, 1400 to 3000 pixels, is to be checked by eye.
 */
final readonly class FeedCheck
{
    /** The bytes the standard allows a description, once written as HTML. */
    public const int MAX_DESCRIPTION_BYTES = 4_000;

    public function __construct(
        private PodcastFeed $feed,
    ) {
    }

    /**
     * @return list<FeedFinding> those of the podcast, then those of its episodes in the order of the feed; empty when
     *                           nothing is to correct
     */
    public function findings(Podcast $podcast): array
    {
        $document = XMLDocument::createFromString($this->feed->write($podcast), \LIBXML_NONET);

        $query = new XPath($document);

        $serial = ShowType::Serial === $podcast->details()->type;
        $findings = $this->common($query, $document->getElementsByTagName('channel')->item(0));
        $items = $document->getElementsByTagName('item');

        if (0 === $items->count()) {
            $findings[] = new FeedFinding(FeedIssue::NoEpisode);
        }

        foreach ($items as $item) {
            $title = $this->read($query, 'title', $item);
            array_push($findings, ...$this->common($query, $item, $title));

            if ($serial && '' === $this->read($query, 'itunes:episode', $item) && EpisodeType::Full->value === $this->read($query, 'itunes:episodeType', $item)) {
                $findings[] = new FeedFinding(FeedIssue::MissingNumber, $title);
            }
        }

        return $findings;
    }

    /**
     * What the podcast and an episode have in common.
     *
     * @return list<FeedFinding>
     */
    private function common(XPath $query, ?Node $of, ?string $episode = null): array
    {
        $findings = [];

        if (\strlen($this->read($query, 'description', $of)) > self::MAX_DESCRIPTION_BYTES) {
            $findings[] = new FeedFinding(FeedIssue::LongDescription, $episode);
        }

        $cover = $this->read($query, 'itunes:image/@href', $of);

        if ('' !== $cover && 1 !== preg_match('#^[^?\#]+\.(?:jpe?g|png)(?:[?\#]|$)#i', $cover)) {
            $findings[] = new FeedFinding(FeedIssue::CoverType, $episode);
        }

        return $findings;
    }

    private function read(XPath $query, string $path, ?Node $of): string
    {
        $value = $query->evaluate('string('.$path.')', $of);

        return \is_string($value) ? $value : '';
    }
}
