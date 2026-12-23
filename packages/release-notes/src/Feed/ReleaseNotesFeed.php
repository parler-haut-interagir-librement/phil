<?php

declare(strict_types=1);

namespace Phil\ReleaseNotes\Feed;

use Override;
use Phil\FeedBundle\Application\Contract\FeedSource;
use Phil\FeedBundle\Domain\ValueObject\Category;
use Phil\FeedBundle\Domain\ValueObject\Channel;
use Phil\FeedBundle\Domain\ValueObject\FeedItem;
use Phil\FeedBundle\Domain\ValueObject\FeedPage;
use Phil\FeedBundle\Domain\ValueObject\FeedQuery;
use Phil\Publishing\Contract\PageEvent;
use Phil\ReleaseNotes\Audience;
use Phil\ReleaseNotes\Contract\ReleaseNotesStore;
use Phil\ReleaseNotes\Exception\InvalidReleaseNote;
use Phil\ReleaseNotes\Locale;
use Phil\ReleaseNotes\ReleaseNote;

/**
 * The release notes of one locale as a feed of `phil/feed-bundle`: Atom, RSS and JSON Feed at
 * `/feeds/{name}.{format}`, the newest first, each note an entry of its category.
 *
 * Only the notes for members are in it: a feed is public, and the notes for administrators may tell what a visitor
 * should not read. Each entry points to the « What's new » page of the channel, at the fragment `#note-<id>`.
 */
final readonly class ReleaseNotesFeed implements FeedSource
{
    /**
     * @param string $name   the name of the feed in its address, such as `release-notes-fr`
     * @param string $locale the locale of its notes, as phil/migration writes it: `fr` or `fr_CA`
     *
     * @throws InvalidReleaseNote when the locale is malformed
     */
    public function __construct(
        private ReleaseNotesStore $store,
        private string $name,
        private string $locale,
        private Channel $channel,
    ) {
        Locale::check($locale);
    }

    #[Override]
    public function name(): string
    {
        return $this->name;
    }

    #[Override]
    public function channel(): Channel
    {
        return $this->channel;
    }

    /**
     * The store gives the latest notes only, without an offset: a page reads every note before it, and one more to
     * tell whether a page follows.
     */
    #[Override]
    public function items(FeedQuery $query): FeedPage
    {
        /** @var positive-int $read a query holds at least one entry */
        $read = $query->offset() + $query->limit + 1;
        $notes = $this->store->latest($this->locale, [Audience::Members], $read);
        $page = \array_slice($notes, $query->offset(), $query->limit);

        return new FeedPage(
            array_map($this->item(...), $page),
            \count($notes) > $query->offset() + $query->limit,
        );
    }

    /**
     * Notes are not pages of phil/publishing: no page that goes online or offline changes this feed.
     */
    #[Override]
    public function includes(PageEvent $page): bool
    {
        return false;
    }

    private function item(ReleaseNote $note): FeedItem
    {
        $url = $this->channel->homePage->resolve('#note-'.$note->id);

        return new FeedItem(
            $url->toString(),
            $note->line->text,
            $url,
            $note->publishedAt,
            categories: [new Category($note->line->category->value)],
            language: str_replace('_', '-', $this->locale),
        );
    }
}
