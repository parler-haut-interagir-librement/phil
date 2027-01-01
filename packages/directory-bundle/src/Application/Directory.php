<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Application;

use DateTimeImmutable;
use DateTimeZone;
use Phil\ContentBundle\Application\ContentManager;
use Phil\ContentBundle\Application\Persistence\ContentTransaction;
use Phil\ContentBundle\Application\Publication\ContentPublisher;
use Phil\ContentBundle\Application\Publication\PublishedContent;
use Phil\ContentBundle\Application\Publication\PublishedContents;
use Phil\ContentBundle\Application\Routing\RouteMatch;
use Phil\ContentBundle\Application\Routing\RouteResolver;
use Phil\ContentBundle\Domain\Capability\ExcerptCapable;
use Phil\ContentBundle\Domain\Capability\WorkflowCapable;
use Phil\ContentBundle\Domain\Content\PublishedOrder;
use Phil\ContentBundle\Domain\Dimension\DimensionKey;
use Phil\ContentBundle\Domain\Dimension\DimensionLocales;
use Phil\ContentBundle\Domain\Dimension\Stage;
use Phil\ContentBundle\Domain\Exception\ContentNotFound;
use Phil\ContentBundle\Domain\Repository\ContentRootRepository;
use Phil\ContentBundle\Domain\Repository\DimensionContentRepository;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentBundle\Domain\ValueObject\PublishedRowQuery;
use Phil\Ddd\Exception\DomainError;
use Phil\DirectoryBundle\Application\Capability\RelatedPipeline;
use Phil\DirectoryBundle\Application\Event\DraftRefused;
use Phil\DirectoryBundle\Application\Import\ImportedListing;
use Phil\DirectoryBundle\Domain\Capability\EditedByCapable;
use Phil\DirectoryBundle\Domain\Capability\GenreDataCapable;
use Phil\DirectoryBundle\Domain\Capability\RelatedCapable;
use Phil\DirectoryBundle\Domain\Exception\ListingRefused;
use Phil\DirectoryBundle\Domain\Model\Listing;
use Phil\DirectoryBundle\Domain\Model\ListingDimension;
use Phil\DirectoryBundle\Domain\ValueObject\ListingContact;
use Phil\DirectoryBundle\Domain\ValueObject\Words;
use Phil\Geo\Coordinates;
use Phil\IndexingConsent\Indexing;
use Phil\IndexingConsent\Reader;
use Phil\LocaleDimensions\DeclaredLocales;
use Phil\LocaleDimensions\Version;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The directory: listings written by their author and editors, each change a version of the content that holds it.
 * An administrator's change is published at once; another's waits as a draft for an administrator to publish it,
 * unless the directory publishes every change.
 *
 * Listings are related by the relations of the configuration: written on the listing of the relation's first genre,
 * checked here — the relation is the genre's, its listings exist and are of the second genre —, shown on both.
 *
 * Each read of published listings asks for a reader of phil/indexing-consent: the list of a genre and the related
 * listings are the site's own listings, the sitemap is the sitemap; a listing its author withdrew is left out where
 * its choice says.
 */
final readonly class Directory
{
    public const string RESOURCE_KEY = 'listing';

    public function __construct(
        private ContentManager $contents,
        private ContentRootRepository $roots,
        private DimensionContentRepository $rows,
        private ContentTransaction $transaction,
        private PublishedContents $published,
        private RouteResolver $routes,
        private DeclaredLocales $locales,
        private Genres $genres,
        private UserErasure $erasure,
        private RelatedLookup $relatedLookup,
        private ContentPublisher $publisher,
        private ClockInterface $clock,
        private bool $publishEveryChange = false,
        private Relations $relations = new Relations(),
        private GenreData $genreData = new GenreData(),
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * @param array<string, mixed> $data the keys of content-bundle and of the directory's capabilities
     */
    public function create(string $genre, string $locale, array $data, Actor $actor): ContentReference
    {
        $genre = $this->genres->get($genre);
        $user = $actor->user ?? throw ListingRefused::because('Only someone signed in writes a listing.');

        $data = $this->genreData->checked($genre, $this->checkedRelated($genre->key, null, $data), true);

        return $this->transaction->run(function () use ($genre, $locale, $data, $actor, $user): ContentReference {
            $reference = $this->contents->create(self::RESOURCE_KEY, $locale, ['editedBy' => $user] + $data);
            $listing = $this->listing($reference);
            $listing->assign($genre->key, $user, $this->clock->now());
            $listing->changeIndexing($genre->indexing());
            $this->publishFor($reference, $locale, $actor);

            return $reference;
        });
    }

    /**
     * Creates a listing as it was somewhere else, in one transaction: its addresses, its author, when it was written and
     * when it was last published. What the application calls to move its own tables here, whoever runs it;
     * `ListingImporter` does so for many, and leaves alone a key imported before, which the database refuses here.
     *
     * No page is announced as published — no feed, no follower is told of a listing that is years old.
     *
     * @throws DomainError when what it says is refused, an address is taken, or a date is still to come
     */
    public function import(ImportedListing $imported): ContentReference
    {
        $genre = $this->genres->get($imported->genre);
        $this->checkImport($imported);

        return $this->transaction->run(function () use ($imported, $genre): ContentReference {
            $reference = null;

            foreach ($imported->contents as $locale => $data) {
                $data = ['editedBy' => $imported->author] + $this->checkedRelated($genre->key, $reference, $data);

                if (!$reference instanceof ContentReference) {
                    $reference = $this->contents->create(self::RESOURCE_KEY, $locale, $this->genreData->checked($genre, $data, true));
                    $this->arrive($this->listing($reference), $genre, $imported);
                } else {
                    $this->contents->edit($reference, $locale, $this->genreData->checked($genre, $data, false));
                }
            }

            \assert($reference instanceof ContentReference);
            $this->transaction->flush();

            if ($imported->publishedAt instanceof DateTimeImmutable) {
                $this->publishAsOf($this->listing($reference), array_keys($imported->contents), $imported->publishedAt);
            }

            return $reference;
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function edit(ContentReference $reference, string $locale, array $data, Actor $actor): void
    {
        $listing = $this->listing($reference);

        if (!$this->mayEdit($listing, $actor)) {
            throw ListingRefused::because('Only the author of a listing, its editors and the administrators change it.');
        }

        $data = $this->checkedRelated((string) $listing->genre(), $reference, $data);
        $genre = $this->genres->find((string) $listing->genre());

        if ($genre instanceof Genre) {
            $data = $this->genreData->checked($genre, $data, false, $this->sharedFields($listing));
        }

        $this->transaction->run(function () use ($reference, $locale, $data, $actor): void {
            $this->contents->edit($reference, $locale, ['editedBy' => $actor->user] + $data);
            // What was refused has changed.
            $this->waitingDraft($reference, $locale)?->forgetRefusal();
            $this->publishFor($reference, $locale, $actor);
        });
    }

    public function publish(ContentReference $reference, string $locale, Actor $actor): void
    {
        if (!$actor->admin) {
            throw ListingRefused::because('Only an administrator publishes a listing.');
        }

        $this->transaction->run(function () use ($reference, $locale): void {
            $this->waitingDraft($reference, $locale)?->forgetRefusal();
            $this->contents->publish($reference, $locale);
        });
    }

    /**
     * Answers the draft of a listing with why it is not published: its author and its editors read it on its pages
     * until they change the draft. What is online stays.
     *
     * @throws ListingRefused when no draft waits, or the reason is not accepted
     */
    public function refuse(ContentReference $reference, string $locale, string $reason, Actor $actor): void
    {
        if (!$actor->admin) {
            throw ListingRefused::because('Only an administrator refuses the draft of a listing.');
        }

        $reason = Words::of($reason);
        $this->transaction->run(function () use ($reference, $locale, $reason): void {
            $draft = $this->waitingDraft($reference, $locale) ?? throw ListingRefused::because('No draft of this listing waits for an administrator.');
            $draft->refuse($reason, $this->clock->now());
        });
        $this->events?->dispatch(new DraftRefused($reference, $locale));
    }

    /**
     * Why the draft that waits in a locale was refused; `null` when it was not, or when none waits.
     */
    public function refusal(ContentReference $reference, string $locale): ?DraftRefusal
    {
        $draft = $this->waitingDraft($reference, $locale);

        return $draft instanceof ListingDimension ? DraftRefusal::of($draft) : null;
    }

    /**
     * Says that what a listing tells is still true, for its page to show since when: its author, its editors or an
     * administrator.
     */
    public function confirm(ContentReference $reference, Actor $actor): void
    {
        $listing = $this->listing($reference);

        if (!$this->mayEdit($listing, $actor)) {
            throw ListingRefused::because('Only the author of a listing, its editors and the administrators say that it is still true.');
        }

        $this->transaction->run(fn () => $listing->confirm($this->clock->now()));
    }

    /**
     * Whether visitors are served the page of a listing in a locale.
     */
    public function isOnline(ContentReference $reference, string $locale): bool
    {
        return null !== $this->served($reference, $locale) && !$this->listing($reference)->isHidden();
    }

    /**
     * What is published of a listing in a locale, along its fallback chain, even when the moderation hid it; `null`
     * when nothing is, or when the directory has no such listing. Of its contact cards, only the public ones.
     *
     * @return array<string, mixed>|null
     */
    public function served(ContentReference $reference, string $locale): ?array
    {
        try {
            return ListingContact::withoutReserved($this->contents->live($reference, $locale));
        } catch (DomainError) {
            return null;
        }
    }

    /**
     * The name of a listing in a locale: the one published, or that of its draft; `null` when it has none.
     */
    public function title(ContentReference $reference, string $locale): ?string
    {
        $data = $this->served($reference, $locale);

        if (null === $data) {
            try {
                $data = $this->draft($reference, $locale);
            } catch (DomainError) {
                return null;
            }
        }

        $title = $data['excerptTitle'] ?? null;

        return \is_string($title) ? $title : null;
    }

    /**
     * Hides a listing from everyone but those who write it, or shows it again: what the moderation of the application
     * decided, whoever ran it. Its author's choices stay.
     */
    public function moderate(ContentReference $reference, bool $hidden): void
    {
        $listing = $this->listing($reference);
        $this->transaction->run(static function () use ($listing, $hidden): void {
            $hidden ? $listing->hide() : $listing->unhide();
        });
    }

    /**
     * Changes who finds a listing — listed, kept out of search engines, or reachable only by its address —, at once:
     * the choice of its author, or of an administrator.
     */
    public function changeIndexing(ContentReference $reference, Indexing $indexing, Actor $actor): void
    {
        $listing = $this->listing($reference);

        if (!$this->mayManageEditors($listing, $actor)) {
            throw ListingRefused::because('Only the author of a listing and the administrators decide who finds it.');
        }

        $this->transaction->run(static fn () => $listing->changeIndexing($indexing));
    }

    /**
     * Says that what a listing lists is closed, since a day when that is known, at once: the choice of its author, or
     * of an administrator.
     */
    public function close(ContentReference $reference, ?DateTimeImmutable $on, Actor $actor): void
    {
        $this->checkClosing($on);
        $this->changeClosing($reference, $actor, static fn (Listing $listing) => $listing->close($on));
    }

    /**
     * The last day a listing may be said closed since: one that has begun somewhere on Earth, as whoever writes may be
     * ahead of the server's time zone.
     */
    public function latestClosing(): DateTimeImmutable
    {
        return $this->clock->now()->setTimezone(new DateTimeZone('+14:00'));
    }

    public function reopen(ContentReference $reference, Actor $actor): void
    {
        $this->changeClosing($reference, $actor, static fn (Listing $listing) => $listing->reopen());
    }

    public function addEditor(ContentReference $reference, string $editor, Actor $actor): void
    {
        $this->changeEditors($reference, $actor, static fn (Listing $listing) => $listing->addEditor($editor));
    }

    public function removeEditor(ContentReference $reference, string $editor, Actor $actor): void
    {
        $this->changeEditors($reference, $actor, static fn (Listing $listing) => $listing->removeEditor($editor));
    }

    /**
     * Erases a user from the directory, when its account is erased: its identifier leaves the listings it wrote or
     * edits and every version it wrote, and its claims and its contact cards are deleted. The listings and their versions stay; a listing it
     * wrote has no author left, and the administrators name its editors. What the application calls from its own erasure of an account.
     *
     * @return int how many listings and versions changed, and claims went
     */
    public function eraseUser(string $user): int
    {
        return $this->erasure->erase($user);
    }

    /**
     * The latest draft of a listing in a locale, normalized: what its editors change.
     *
     * @return array<string, mixed>
     */
    public function draft(ContentReference $reference, string $locale): array
    {
        $this->listing($reference);

        return $this->contents->draft($reference, $locale);
    }

    public function mayEdit(Listing $listing, Actor $actor): bool
    {
        return $actor->admin || $listing->mayEdit($actor->user);
    }

    public function mayManageEditors(Listing $listing, Actor $actor): bool
    {
        return $actor->admin || $listing->isAuthor($actor->user);
    }

    /**
     * The listing of a reference, as the store holds it now: who may change it and who finds it change between reads.
     *
     * @phpstan-impure
     */
    public function listing(ContentReference $reference): Listing
    {
        $listing = self::RESOURCE_KEY === $reference->resourceKey ? $this->roots->find($reference) : null;

        return $listing instanceof Listing ? $listing : throw ListingRefused::because(\sprintf('The directory has no listing %s.', $reference->toString()));
    }

    /**
     * The listings of a genre readers of a locale are served, in the order of their slugs, maybe a page of them: one
     * read of the published rows, whatever their number. A listing without a slug has no page, and is left out; so is
     * a listing whose author does not let the reader use it — the site's own listings by default. The rows hold the
     * reserved contact cards too: show them through {@see ListingContact::shown()}.
     *
     * @param string|null $category   the key of a category of the genre, to keep the listings in it or under it; one the
     *                                genre does not have keeps none
     * @param bool        $withClosed whether the listings that are closed are given
     *
     * @return list<PublishedContent>
     */
    public function published(string $genre, string $locale, int $offset = 0, ?int $limit = null, Reader $reader = Reader::SiteListings, ?string $category = null, bool $withClosed = true): array
    {
        $genre = $this->genres->get($genre);

        return $this->published->find(new PublishedRowQuery(
            self::RESOURCE_KEY,
            DimensionLocales::parse($locale),
            PublishedOrder::Slug,
            ['genre' => $genre->key] + $this->reach($reader) + ($withClosed ? [] : ['closed' => false]),
            null === $category ? null : $this->genreData->listingsIn($genre, $category) ?? [],
            withSlug: true,
            offset: $offset,
            limit: $limit,
        ));
    }

    /**
     * The listings of a genre that have a position, as its list shows them. From an origin, the
     * nearest first, each with its distance; without one, in the order of the list.
     *
     * @return list<NearbyListing>
     */
    public function nearby(string $genre, string $locale, ?Coordinates $origin, bool $withClosed): array
    {
        return NearbyListing::among($this->published($genre, $locale, withClosed: $withClosed), $origin);
    }

    /**
     * The listing of a genre at a slug, along the fallback chain of the locale: what readers are served, or the slug
     * an old one moved to; null when the genre has none there, or when it was taken offline or hidden. Of its contact
     * cards, only the public ones.
     */
    public function find(string $genre, string $slug, string $locale): ?ListingPage
    {
        $match = $this->routes->resolve(self::RESOURCE_KEY, DimensionLocales::chain($this->locales, DimensionLocales::parse($locale)), $slug);

        if (!$match instanceof RouteMatch) {
            return null;
        }

        $listing = $this->listing($match->route->content());

        if ($listing->genre() !== $this->genres->get($genre)->key || $listing->isHidden()) {
            return null;
        }

        if ($match->redirect) {
            return new ListingPage($match->route->content(), $listing, movedTo: $match->route->slug()->value);
        }

        try {
            return new ListingPage($match->route->content(), $listing, ListingContact::withoutReserved($this->contents->live($match->route->content(), $locale)));
        } catch (ContentNotFound) {
            // Taking a listing offline keeps its address, for when it goes online again.
            return null;
        }
    }

    /**
     * The published listings related to one, in a locale: first those it points at, by the relations of its genre, then
     * those that point at it; a relation with none is left out.
     *
     * The listing's own relations are read as its page is served, along the locale's fallback chain; the related
     * listings are those published in the locale, as the list of a genre shows them, read by their identifiers. Those
     * that point at it are the listings of the other genre whose live rows name it, found by `RelatedLookup`, then
     * read by their identifiers and kept when their published row names it: the cost follows the listings related,
     * not the size of the genre.
     *
     * @return list<RelatedListings>
     */
    public function related(ContentReference $reference, string $locale): array
    {
        $genre = (string) $this->listing($reference)->genre();
        $related = [];
        $own = $this->liveRelated($reference, $locale);

        foreach ($this->relations->from($genre) as $relation) {
            $ids = $own[$relation->key] ?? [];
            $listings = [] === $ids ? [] : $this->published->find(new PublishedRowQuery(
                self::RESOURCE_KEY,
                DimensionLocales::parse($locale),
                PublishedOrder::Slug,
                ['genre' => $relation->to] + $this->reach(Reader::SiteListings),
                $ids,
                withSlug: true,
            ));
            $related[] = new RelatedListings($relation, false, $this->genres->get($relation->to), $listings);
        }

        foreach ($this->relations->to($genre) as $relation) {
            $ids = $this->relatedLookup->pointingAt($relation->from, $relation->key, $reference->resourceId);
            $candidates = [] === $ids ? [] : $this->published->find(new PublishedRowQuery(
                self::RESOURCE_KEY,
                DimensionLocales::parse($locale),
                PublishedOrder::Slug,
                $this->reach(Reader::SiteListings),
                $ids,
                withSlug: true,
            ));
            // The published row decides: a draft that names the listing is not shown.
            $listings = array_values(array_filter($candidates, static fn (PublishedContent $content): bool => $content->content instanceof RelatedCapable && \in_array($reference->resourceId, $content->content->getRelated()[$relation->key] ?? [], true)));
            $related[] = new RelatedListings($relation, true, $this->genres->get($relation->from), $listings);
        }

        return array_values(array_filter($related, static fn (RelatedListings $group): bool => [] !== $group->listings));
    }

    /**
     * The fields of a listing a query keeps for a reader: its choice when only listed listings are allowed, else
     * whether the site lists it; never one the moderation hid.
     *
     * @return array<string, bool|string>
     */
    private function reach(Reader $reader): array
    {
        return ['hidden' => false] + ([Indexing::Listed] === Indexing::allowing($reader) ? ['indexing' => Indexing::Listed->value] : ['siteListed' => true]);
    }

    /**
     * The relations written on the listings of a genre, for their form.
     *
     * @return list<Relation>
     */
    public function relationsFrom(string $genre): array
    {
        return $this->relations->from($this->genres->get($genre)->key);
    }

    /**
     * Every version of a listing in a locale, the latest first.
     *
     * @return list<ListingVersion>
     */
    public function history(ContentReference $reference, string $locale): array
    {
        $versions = [];

        foreach ($this->rows->findVersions($this->listing($reference), Stage::Draft, DimensionLocales::parse($locale)) as $row) {
            $versions[] = new ListingVersion(
                $row->dimension()->version->number,
                $row instanceof ExcerptCapable ? $row->getExcerptTitle() : null,
                $row instanceof EditedByCapable ? $row->getEditedBy() : null,
                $row instanceof WorkflowCapable ? $row->getWorkflowPublished() : null,
            );
        }

        return $versions;
    }

    /**
     * The data with its related listings checked against the relations of the genre: each relation written on the
     * genre's listings, each listing there and of the relation's other genre, never the listing itself, one at most
     * unless the relation takes several. A relation the configuration does not declare is dropped.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     *
     * @throws ListingRefused
     */
    private function checkedRelated(string $genre, ?ContentReference $self, array $data): array
    {
        if (!\array_key_exists('related', $data) || null === $data['related']) {
            return $data;
        }

        $related = RelatedPipeline::shaped(\is_array($data['related']) ? $data['related'] : throw ListingRefused::because('The related listings are lists of identifiers by relation.'));

        foreach ($related as $key => $ids) {
            if (!$this->relations->has($key)) {
                // A relation the configuration no longer declares is dropped, as a removed genre is hidden.
                unset($related[$key]);

                continue;
            }

            $relation = $this->relations->get($key);

            if ($relation->from !== $genre) {
                throw ListingRefused::because(\sprintf('The relation "%s" is not written on a listing of the genre "%s".', $key, $genre));
            }

            if (!$relation->multiple && \count($ids) > 1) {
                throw ListingRefused::because(\sprintf('The relation "%s" relates one listing at most.', $key));
            }

            foreach ($ids as $id) {
                $this->checkTarget($relation, $self, $id);
            }
        }

        return ['related' => $related] + $data;
    }

    /**
     * @throws ListingRefused
     */
    private function checkTarget(Relation $relation, ?ContentReference $self, string $id): void
    {
        if ($self?->resourceId === $id) {
            throw ListingRefused::because('A listing is not related to itself.');
        }

        try {
            $target = $this->listing(ContentReference::of(self::RESOURCE_KEY, $id));
        } catch (DomainError) {
            throw ListingRefused::because(\sprintf('The directory has no listing %s.', $id));
        }

        if ($target->genre() !== $relation->to) {
            throw ListingRefused::because(\sprintf('The relation "%s" relates listings of the genre "%s".', $relation->key, $relation->to));
        }
    }

    /**
     * The values of the genre's fields in the latest version of a listing.
     *
     * @return array<string, mixed>
     */
    private function sharedFields(Listing $listing): array
    {
        $version = $this->rows->latestVersion($listing, Stage::Draft);
        $shared = $version instanceof Version ? $this->rows->find($listing, DimensionKey::unlocalized(Stage::Draft, $version)) : null;

        return $shared instanceof GenreDataCapable ? $shared->getFields() : [];
    }

    /**
     * The related listings of a listing as its page is served in a locale; none when it is not served there.
     *
     * @return array<string, list<string>>
     */
    private function liveRelated(ContentReference $reference, string $locale): array
    {
        try {
            $related = $this->contents->live($reference, $locale)['related'] ?? [];
        } catch (DomainError) {
            return [];
        }

        return \is_array($related) ? RelatedPipeline::shaped($related) : [];
    }

    /**
     * @param callable(Listing): void $change
     */
    private function changeEditors(ContentReference $reference, Actor $actor, callable $change): void
    {
        $listing = $this->listing($reference);

        if (!$this->mayManageEditors($listing, $actor)) {
            throw ListingRefused::because('Only the author of a listing and the administrators name its editors.');
        }

        $this->transaction->run(static fn () => $change($listing));
    }

    /**
     * @param callable(Listing): void $change
     */
    private function changeClosing(ContentReference $reference, Actor $actor, callable $change): void
    {
        $listing = $this->listing($reference);

        if (!$this->mayManageEditors($listing, $actor)) {
            throw ListingRefused::because('Only the author of a listing and the administrators say whether it is closed.');
        }

        $this->transaction->run(static function () use ($listing, $change): void {
            $change($listing);
        });
    }

    /**
     * @throws ListingRefused
     */
    private function checkClosing(?DateTimeImmutable $on): void
    {
        if ($on instanceof DateTimeImmutable && $on->format('Y-m-d') > $this->latestClosing()->format('Y-m-d')) {
            throw ListingRefused::because('A listing closes on a day that has come.');
        }
    }

    /**
     * @throws ListingRefused
     */
    private function checkImport(ImportedListing $imported): void
    {
        if ([] === $imported->contents) {
            throw ListingRefused::because('An imported listing says something in one locale at least.');
        }

        foreach ([$imported->createdAt, $imported->publishedAt] as $date) {
            if ($date instanceof DateTimeImmutable && $date > $this->clock->now()) {
                throw ListingRefused::because('An imported listing was written and published in the past.');
            }
        }

        $this->checkClosing($imported->closedOn);

        foreach ($imported->contents as $locale => $data) {
            if ($imported->publishedAt instanceof DateTimeImmutable && '' === trim(\is_string($data['slug'] ?? null) ? $data['slug'] : '')) {
                throw ListingRefused::because(\sprintf('An imported listing that is published keeps its address; "%s" has no slug.', $locale));
            }
        }
    }

    /**
     * What an imported listing keeps outside its versions.
     */
    private function arrive(Listing $listing, Genre $genre, ImportedListing $imported): void
    {
        $listing->assign($genre->key, $imported->author, $imported->createdAt ?? $this->clock->now());
        $listing->importedAs($imported->key);
        $listing->changeIndexing($imported->indexing ?? $genre->indexing());

        foreach ($imported->editors as $editor) {
            $listing->addEditor($editor);
        }

        if ($imported->closed || $imported->closedOn instanceof DateTimeImmutable) {
            $listing->close($imported->closedOn);
        }
    }

    /**
     * Publishes the first version of a listing in its locales, as of a date.
     *
     * @param list<string> $locales
     */
    private function publishAsOf(Listing $listing, array $locales, DateTimeImmutable $date): void
    {
        foreach ($locales as $locale) {
            $this->publisher->publish($listing, DimensionLocales::parse($locale));
        }

        foreach ([Stage::Draft, Stage::Live] as $stage) {
            foreach ($this->rows->findAll($listing, $stage, Version::first()) as $row) {
                if ($row instanceof WorkflowCapable) {
                    $row->setWorkflowPublished($date->setTimezone(new DateTimeZone('UTC')));
                }
            }
        }
    }

    /**
     * The latest draft of a listing in a locale, when it waits to be published.
     */
    private function waitingDraft(ContentReference $reference, string $locale): ?ListingDimension
    {
        $listing = $this->listing($reference);
        $locale = DimensionLocales::parse($locale);
        $version = $this->rows->latestLocalizedVersion($listing, Stage::Draft, $locale);
        $draft = $version instanceof Version ? $this->rows->find($listing, DimensionKey::localized($locale, Stage::Draft, $version)) : null;

        return $draft instanceof ListingDimension && !$draft->getWorkflowPublished() instanceof DateTimeImmutable ? $draft : null;
    }

    private function publishFor(ContentReference $reference, string $locale, Actor $actor): void
    {
        if ($actor->admin || $this->publishEveryChange) {
            $this->contents->publish($reference, $locale);
        }
    }
}
