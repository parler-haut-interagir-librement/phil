<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\WikiBundle\Domain\Exception\InvalidWiki;
use Phil\WikiBundle\Domain\Identifier;

/**
 * One revision of a page: the whole content as it was saved, in UJO (Universal JSON Output) JSON, with the title the
 * page had, its author, what the author said of it, and the revision it was restored from when it was. Revisions are
 * numbered from 1 in each page. Only the latest revision of an author changes, when that author saves again within the
 * window the application gives, by `amend()`.
 *
 * An erased revision keeps its number, its author and its dates, so that the history keeps its order and the restores
 * that name it; its content, title and summary are emptied in the row itself, never kept elsewhere (Québec's Law 25,
 * article 28; GDPR, article 17).
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\UniqueConstraint(name: 'phil_wiki_revision_number', columns: ['page_id', 'number'])]
#[ORM\Index(name: 'phil_wiki_revision_author', columns: ['author'])]
final class Revision
{
    public const string TABLE = 'phil_wiki_revision';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 26, options: ['fixed' => true])]
    private string $id;

    #[ORM\Column(name: 'page_id', length: 26, options: ['fixed' => true])]
    private string $pageId;

    #[ORM\Column(name: 'number', type: 'integer')]
    private int $number;

    #[ORM\Column(name: 'author', length: Identifier::MAX_MEMBER_LENGTH)]
    private string $author;

    #[ORM\Column(name: 'title', length: Identifier::MAX_TITLE_LENGTH)]
    private string $title;

    #[ORM\Column(name: 'content', type: 'text')]
    private string $content;

    #[ORM\Column(name: 'summary', length: Identifier::MAX_SUMMARY_LENGTH)]
    private string $summary;

    #[ORM\Column(name: 'restored_from', type: 'integer', nullable: true)]
    private ?int $restoredFrom;

    #[ORM\Column(name: 'saved_at', type: 'datetime_utc_immutable')]
    private DateTimeImmutable $savedAt;

    #[ORM\Column(name: 'erased_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $erasedAt = null;

    public function __construct(
        string $id,
        string $pageId,
        int $number,
        string $author,
        string $title,
        string $content,
        string $summary,
        #[ORM\Column(name: 'created_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $createdAt,
        ?int $restoredFrom = null,
    ) {
        if ($number < 1 || null !== $restoredFrom && ($restoredFrom < 1 || $restoredFrom >= $number)) {
            throw InvalidWiki::because('A revision is numbered from 1, and is restored from an earlier one.');
        }

        $this->id = Identifier::id($id, 'revision');
        $this->pageId = Identifier::id($pageId, 'page');
        $this->number = $number;
        $this->author = Identifier::member($author);
        $this->title = Identifier::title($title);
        $this->content = $this->checked($content);
        $this->summary = Identifier::summary($summary);
        $this->restoredFrom = $restoredFrom;
        $this->savedAt = $this->createdAt;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function pageId(): string
    {
        return $this->pageId;
    }

    public function number(): int
    {
        return $this->number;
    }

    public function author(): string
    {
        return $this->author;
    }

    public function title(): string
    {
        return $this->title;
    }

    /** The content, in UJO JSON; empty once erased. */
    public function content(): string
    {
        return $this->content;
    }

    /**
     * Tells one content of the revision from another: an amendment keeps the number and changes the fingerprint. An
     * editor sends it back with the edit made on that content.
     */
    public function fingerprint(): string
    {
        return hash('sha256', $this->content);
    }

    /** The size of the content, in bytes. */
    public function size(): int
    {
        return \strlen($this->content);
    }

    public function summary(): string
    {
        return $this->summary;
    }

    public function restoredFrom(): ?int
    {
        return $this->restoredFrom;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** When the content was last saved: the creation, or the latest amendment. */
    public function savedAt(): DateTimeImmutable
    {
        return $this->savedAt;
    }

    public function erasedAt(): ?DateTimeImmutable
    {
        return $this->erasedAt;
    }

    public function isErased(): bool
    {
        return $this->erasedAt instanceof DateTimeImmutable;
    }

    /**
     * Replaces the content of the latest revision of an author who saves again within the window.
     */
    public function amend(string $content, DateTimeImmutable $at): void
    {
        if ($this->isErased()) {
            throw InvalidWiki::because('An erased revision is never amended.');
        }

        $this->content = $this->checked($content);
        $this->savedAt = $at;
    }

    /**
     * Gives the revision to another member, when its author's account is erased.
     */
    public function reassign(string $author): void
    {
        $this->author = Identifier::member($author);
    }

    /**
     * Empties the content, the title and the summary; false when the revision was erased already.
     */
    public function erase(DateTimeImmutable $at): bool
    {
        if ($this->isErased()) {
            return false;
        }

        $this->content = '';
        $this->title = '';
        $this->summary = '';
        $this->erasedAt = $at;

        return true;
    }

    private function checked(string $content): string
    {
        if ('' === $content || \strlen($content) > Identifier::MAX_CONTENT_BYTES) {
            throw InvalidWiki::because(\sprintf('The content of a revision is 1 to %d bytes of UJO JSON.', Identifier::MAX_CONTENT_BYTES));
        }

        return $content;
    }
}
