<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Domain\Model;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;
use Override;
use Phil\ContentBundle\Domain\Content\AbstractContentRoot;
use Phil\DirectoryBundle\Domain\Enum\FormerAuthor;
use Phil\DirectoryBundle\Domain\Exception\ListingRefused;
use Phil\DirectoryBundle\Domain\ValueObject\ListingId;
use Phil\IndexingConsent\Contract\HasIndexingConsent;
use Phil\IndexingConsent\Indexing;
use Phil\IndexingConsent\Reader;

/**
 * A listing of the directory: a content of content-bundle, whose versions keep its history, in a genre — a podcast,
 * an artist, a club —, written by its author and by the editors the author names. What a listing says lives in its
 * rows; who may change it, and who finds it, live here, outside the versions.
 *
 * Who finds it is the choice of its author, as phil/indexing-consent names it: listed everywhere, kept out of search
 * engines, or reachable only by its address. The choice takes effect at once, without waiting for a publication; it is
 * kept as its value and as whether the site lists the listing, the two fields a query of published rows filters on.
 *
 * What it lists may close: the listing says so, and since when if that is known, at once as well. Whoever writes it says
 * when they last found it true, and the moderation may hide it.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_directory_listing')]
#[ORM\Index(name: 'phil_directory_listing_genre', columns: ['genre'])]
#[ORM\UniqueConstraint(name: 'phil_directory_listing_import', columns: ['import_key'])]
final class Listing extends AbstractContentRoot implements HasIndexingConsent
{
    public const int MAX_EDITORS = 50;

    public const int MAX_USER_BYTES = 255;

    #[ORM\Id]
    #[ORM\Column(name: 'id')]
    private ListingId $id;

    #[ORM\Column(name: 'genre', length: 64, nullable: true)]
    private ?string $genre = null;

    #[ORM\Column(name: 'author', length: 255, nullable: true)]
    private ?string $author = null;

    /** @var list<string> */
    #[ORM\Column(name: 'editors', type: 'json')]
    private array $editors = [];

    #[ORM\Column(name: 'indexing', length: 16, enumType: Indexing::class, options: ['default' => 'listed'])]
    private Indexing $indexing = Indexing::Listed;

    #[ORM\Column(name: 'site_listed', options: ['default' => true])]
    private bool $siteListed = true;

    #[ORM\Column(name: 'closed', options: ['default' => false])]
    private bool $closed = false;

    #[ORM\Column(name: 'closed_on', type: 'date_immutable', nullable: true)]
    private ?DateTimeImmutable $closedOn = null;

    #[ORM\Column(name: 'created_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $createdAt = null;

    #[ORM\Column(name: 'hidden', options: ['default' => false])]
    private bool $hidden = false;

    #[ORM\Column(name: 'confirmed_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $confirmedAt = null;

    #[ORM\Column(name: 'import_key', length: 255, nullable: true)]
    private ?string $importKey = null;

    public function __construct()
    {
        $this->id = ListingId::generate();
    }

    #[Override]
    public static function dimensionContentClass(): string
    {
        return ListingDimension::class;
    }

    public function id(): ListingId
    {
        return $this->id;
    }

    /**
     * Puts a new listing in its genre and names its author, once; an imported listing may have none.
     */
    public function assign(string $genre, ?string $author, ?DateTimeImmutable $createdAt = null): void
    {
        if (null !== $this->genre) {
            throw ListingRefused::because('A listing is put in its genre once.');
        }

        $this->genre = self::genreKey($genre);
        $this->author = null === $author ? null : $this->user($author);
        $this->createdAt = $createdAt?->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * Keeps what named the listing where it was imported from.
     */
    public function importedAs(string $key): void
    {
        if (1 !== preg_match('/^[\x21-\x7e]{1,255}$/D', $key)) {
            throw ListingRefused::because('The key of an imported listing is 1 to 255 visible ASCII characters, without spaces.');
        }

        $this->importKey = $key;
    }

    public function importKey(): ?string
    {
        return $this->importKey;
    }

    /**
     * When the listing was first written; `null` for one written before this was kept.
     */
    public function createdAt(): ?DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Says that what it lists is closed, since a day of the calendar when that is known.
     */
    public function close(?DateTimeImmutable $on = null): void
    {
        $this->closed = true;
        $this->closedOn = $on instanceof DateTimeImmutable ? new DateTimeImmutable($on->format('Y-m-d')) : null;
    }

    public function reopen(): void
    {
        $this->closed = false;
        $this->closedOn = null;
    }

    public function isClosed(): bool
    {
        return $this->closed;
    }

    /**
     * The day it closed, at midnight; `null` when it is open, or closed on a day nobody knows.
     */
    public function closedOn(): ?DateTimeImmutable
    {
        return $this->closedOn;
    }

    /**
     * Takes the listing away from everyone but those who write it, as the moderation decides. The choice of its author
     * — who finds it — is left as it is, for when it is shown again.
     */
    public function hide(): void
    {
        $this->hidden = true;
    }

    public function unhide(): void
    {
        $this->hidden = false;
    }

    public function isHidden(): bool
    {
        return $this->hidden;
    }

    /**
     * Says that what the listing tells is still true.
     */
    public function confirm(DateTimeImmutable $now): void
    {
        $this->confirmedAt = $now->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * When its author or an editor last said that it is still true; `null` when none did.
     */
    public function confirmedAt(): ?DateTimeImmutable
    {
        return $this->confirmedAt;
    }

    #[Override]
    public function indexing(): Indexing
    {
        return $this->indexing;
    }

    /**
     * Changes who finds the listing: the choice of its author, or of an administrator.
     */
    public function changeIndexing(Indexing $indexing): void
    {
        $this->indexing = $indexing;
        $this->siteListed = $indexing->allows(Reader::SiteListings);
    }

    /**
     * Whether the site lists the listing: in the list of its genre, among the related listings of another.
     */
    public function isSiteListed(): bool
    {
        return $this->siteListed;
    }

    public function genre(): ?string
    {
        return $this->genre;
    }

    public function author(): ?string
    {
        return $this->author;
    }

    /**
     * @return list<string>
     */
    public function editors(): array
    {
        return $this->editors;
    }

    /**
     * Whether a user may change what the listing says: its author, or an editor the author named.
     */
    public function mayEdit(?string $user): bool
    {
        return null !== $user && ($user === $this->author || \in_array($user, $this->editors, true));
    }

    public function isAuthor(?string $user): bool
    {
        return null !== $user && $user === $this->author;
    }

    public function addEditor(string $user): void
    {
        $user = $this->user($user);

        if ($this->mayEdit($user)) {
            return;
        }

        if (\count($this->editors) >= self::MAX_EDITORS) {
            throw $this->tooManyEditors();
        }

        $this->editors[] = $user;
    }

    public function removeEditor(string $user): void
    {
        $this->editors = array_values(array_filter($this->editors, static fn (string $editor): bool => $editor !== $user));
    }

    /**
     * Gives the listing to another author.
     *
     * @param ?FormerAuthor $former what becomes of the one before; `null` only when there is none
     *
     * @throws ListingRefused when nobody said it, or when the one before would be an editor too many
     */
    public function handOver(string $user, ?FormerAuthor $former): void
    {
        $user = $this->user($user);

        if ($user === $this->author) {
            return;
        }

        if (null !== $this->author && !$former instanceof FormerAuthor) {
            throw ListingRefused::because('The listing has an author: say what becomes of them.');
        }

        $editors = array_values(array_diff($this->editors, [$user]));

        if (null !== $this->author && FormerAuthor::Editor === $former) {
            $editors[] = $this->author;
        }

        if (\count($editors) > self::MAX_EDITORS) {
            throw $this->tooManyEditors();
        }

        $this->author = $user;
        $this->editors = $editors;
    }

    /**
     * Forgets a user who is erased: no longer the author — the listing then has none, and only the administrators
     * name its editors —, no longer an editor. Whether the listing changed.
     */
    public function forget(string $user): bool
    {
        $changed = false;

        if ($user === $this->author) {
            $this->author = null;
            $changed = true;
        }

        if (\in_array($user, $this->editors, true)) {
            $this->removeEditor($user);
            $changed = true;
        }

        return $changed;
    }

    public static function genreKey(string $genre): string
    {
        if (1 !== preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $genre)) {
            throw ListingRefused::because(\sprintf('A genre is a lowercase letter followed by up to 63 lowercase letters, digits or underscores; "%s" is not.', $genre));
        }

        return $genre;
    }

    /**
     * @throws ListingRefused when a user is not named by 1 to `MAX_USER_BYTES` bytes
     */
    public static function checkUser(string $user): void
    {
        if ('' === trim($user) || \strlen($user) > self::MAX_USER_BYTES) {
            throw ListingRefused::because(\sprintf('A user is named by an identifier of 1 to %d bytes.', self::MAX_USER_BYTES));
        }
    }

    private function tooManyEditors(): ListingRefused
    {
        return ListingRefused::because(\sprintf('A listing has %d editors at most.', self::MAX_EDITORS));
    }

    private function user(string $user): string
    {
        self::checkUser($user);

        return $user;
    }
}
