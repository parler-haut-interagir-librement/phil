<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\Privacy;

use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\Expr\Join;
use Override;
use Phil\ContentBundle\Application\Pipeline\ContentNormalizer;
use Phil\DirectoryBundle\Application\UserErasure;
use Phil\DirectoryBundle\Domain\Model\Listing;
use Phil\DirectoryBundle\Domain\Model\ListingClaim;
use Phil\DirectoryBundle\Domain\Model\ListingDimension;
use Phil\DirectoryBundle\Domain\ValueObject\ListingContact;
use Phil\DirectoryBundle\Domain\ValueObject\ListingId;
use Phil\IndexingConsent\Indexing;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The directory's part of an access or erasure request of `phil/privacy-bundle`, the data subject being the identifier
 * the actor carries.
 *
 * The export gives the listings the person wrote or edits, without naming the others who do, and every version they
 * signed with what it says and why it was refused, the listings they claimed, and the contact cards that are theirs,
 * whoever wrote them. The erasure takes their identifier off the listings and the versions, which stay with what they
 * say, and deletes their claims and their contact cards, in every version.
 */
final readonly class DirectoryPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'directory';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserErasure $erasure,
        private ContentNormalizer $normalizer,
    ) {
    }

    #[Override]
    public function module(): ModuleName
    {
        return ModuleName::fromString(self::MODULE);
    }

    #[Override]
    public function export(DataSubject $subject): array
    {
        return array_filter([
            'listings' => $this->listings($subject->value),
            'versions' => $this->versions($subject->value),
            'claims' => $this->claims($subject->value),
            'contacts' => $this->contacts($subject->value),
        ], static fn (array $part): bool => [] !== $part);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $this->erasure->erase($subject->value);

        return ErasureReport::of(self::MODULE, [
            $this->entityManager->getClassMetadata(Listing::class)->getTableName() => ErasureEffect::Redacted,
            $this->entityManager->getClassMetadata(ListingDimension::class)->getTableName() => ErasureEffect::Redacted,
            $this->entityManager->getClassMetadata(ListingClaim::class)->getTableName() => ErasureEffect::Deleted,
        ]);
    }

    /**
     * Every listing is read, as columns: the editors are a JSON list, which no portable query searches.
     *
     * @return list<array{id: string, genre: string|null, role: string, indexing: string, closed: bool, closedOn: string|null, hidden: bool, confirmedAt: string|null}>
     */
    private function listings(string $user): array
    {
        $listings = [];
        $query = $this->entityManager->createQueryBuilder()
            ->select('l.id', 'l.genre', 'l.author', 'l.editors', 'l.indexing', 'l.closed', 'l.closedOn', 'l.hidden', 'l.confirmedAt')
            ->from(Listing::class, 'l')
            ->orderBy('l.id')
            ->getQuery();

        /** @var array{id: ListingId, genre: string|null, author: string|null, editors: list<string>, indexing: Indexing, closed: bool, closedOn: DateTimeImmutable|null, hidden: bool, confirmedAt: DateTimeImmutable|null} $listing */
        foreach ($query->toIterable([], AbstractQuery::HYDRATE_ARRAY) as $listing) {
            $author = $user === $listing['author'];

            if ($author || \in_array($user, $listing['editors'], true)) {
                $listings[] = [
                    'id' => $listing['id']->toString(),
                    'genre' => $listing['genre'],
                    'role' => $author ? 'author' : 'editor',
                    'indexing' => $listing['indexing']->value,
                    'closed' => $listing['closed'],
                    'closedOn' => $listing['closedOn']?->format('Y-m-d'),
                    'hidden' => $listing['hidden'],
                    'confirmedAt' => $listing['confirmedAt']?->format(DateTimeInterface::ATOM),
                ];
            }
        }

        return $listings;
    }

    /**
     * @return list<array{listing: string, locale: string|null, stage: string, version: int, content: array<string, mixed>, refusal: string|null}>
     */
    private function versions(string $user): array
    {
        /** @var list<array{0: ListingDimension, listing: ListingId}> $versions */
        $versions = $this->entityManager->createQueryBuilder()
            ->select('d', 'l.id AS listing')
            ->from(ListingDimension::class, 'd')
            ->join(Listing::class, 'l', Join::ON, 'l = d.root')
            ->where('d.editedBy = :user')
            ->orderBy('d.id')
            ->setParameter('user', $user)
            ->getQuery()
            ->getResult();

        return array_map(fn (array $version): array => [
            'listing' => $version['listing']->toString(),
            'locale' => $version[0]->dimension()->locale?->toString(),
            'stage' => $version[0]->dimension()->stage->value,
            'version' => $version[0]->dimension()->version->number,
            'content' => $this->withoutAccounts($this->normalizer->normalize($version[0]), $user),
            'refusal' => $version[0]->refusalReason(),
        ], $versions);
    }

    /**
     * What a version says, its contact cards without the accounts of the others.
     *
     * @param array<string, mixed> $content
     *
     * @return array<string, mixed>
     */
    private function withoutAccounts(array $content, string $user): array
    {
        if (\is_array($content['contacts'] ?? null)) {
            $content['contacts'] = array_map(static fn (mixed $contact): mixed => \is_array($contact) && $user !== ($contact['account'] ?? null) ? ['account' => null] + $contact : $contact, $content['contacts']);
        }

        return $content;
    }

    /**
     * The contact cards of the person, each once per listing: those of every version are searched in PHP, a JSON column
     * having no portable query.
     *
     * @return list<array{listing: string, public: bool, card: mixed}>
     */
    private function contacts(string $user): array
    {
        $contacts = [];
        $query = $this->entityManager->createQueryBuilder()
            ->select('l.id', 'd.contacts')
            ->from(ListingDimension::class, 'd')
            ->join(Listing::class, 'l', Join::ON, 'l = d.root')
            ->where('d.contacts IS NOT NULL')
            ->orderBy('d.id')
            ->getQuery();

        /** @var array{id: ListingId, contacts: list<array<string, mixed>>} $version */
        foreach ($query->toIterable([], AbstractQuery::HYDRATE_ARRAY) as $version) {
            foreach ($version['contacts'] as $contact) {
                if (ListingContact::isOf($contact, $user)) {
                    $found = ['listing' => $version['id']->toString(), 'public' => true === ($contact['public'] ?? null), 'card' => $contact['card'] ?? null];
                    $contacts[json_encode($found, \JSON_THROW_ON_ERROR)] = $found;
                }
            }
        }

        return array_values($contacts);
    }

    /**
     * @return list<array{listing: string, status: string, askedAt: string, decidedAt: string|null, proof: string|null, reason: string|null}>
     */
    private function claims(string $user): array
    {
        return array_map(static fn (ListingClaim $claim): array => [
            'listing' => $claim->listing()->toString(),
            'status' => $claim->status()->value,
            'askedAt' => $claim->askedAt()->format(DateTimeInterface::ATOM),
            'decidedAt' => $claim->decidedAt()?->format(DateTimeInterface::ATOM),
            'proof' => $claim->proof(),
            'reason' => $claim->reason(),
        ], $this->entityManager->getRepository(ListingClaim::class)->findBy(['claimant' => $user], ['id' => 'ASC']));
    }
}
