<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\FormsBundle\Domain\Contract\AddressDigests;
use Phil\FormsBundle\Domain\Contract\ChoicePlaces;
use Phil\FormsBundle\Domain\Contract\SentForms;
use Phil\FormsBundle\Domain\Exception\AlreadySent;
use Phil\FormsBundle\Domain\Model\AbandonmentCount;
use Phil\FormsBundle\Domain\Model\ChoiceCount;
use Phil\FormsBundle\Domain\Model\Entry;
use Phil\FormsBundle\Domain\Model\Form;
use Phil\FormsBundle\Domain\Repository\FormRepository;

/**
 * Forms, their entries and the places taken in their choices, with Doctrine. A place is counted in one statement,
 * `taken = taken + 1` under the capacity, so that the database settles two entries sent at once; an entry removed
 * gives its places back.
 */
final readonly class DoctrineFormRepository implements FormRepository, ChoicePlaces, SentForms, AddressDigests
{
    /** How many entries `entriesWithDigest()` holds in memory at once. */
    private const int BATCH = 100;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ?DoctrineAttachments $attachments = null,
    ) {
    }

    #[Override]
    public function save(Form|Entry ...$objects): void
    {
        foreach ($objects as $object) {
            $this->entityManager->persist($object);
        }

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $uniqueConstraintViolationException) {
            // An entry has no other unique value a visitor could repeat: its identifier is new.
            throw array_all($objects, static fn (Form|Entry $object): bool => $object instanceof Entry && null !== $object->sentKey) ? AlreadySent::meanwhile($uniqueConstraintViolationException) : $uniqueConstraintViolationException;
        }
    }

    #[Override]
    public function wasSent(string $sentKey): bool
    {
        return false !== $this->entityManager->getConnection()->fetchOne('SELECT 1 FROM '.$this->table(Entry::class).' WHERE sent_key = ?', [$sentKey]);
    }

    /**
     * A form leaves with its entries and its counts, whether or not the database enforces its foreign keys; an entry
     * gives back the places it took. The files attached to the entries are deleted once the database has let the entries
     * go: a transaction rolled back keeps both. Inside a transaction of the application, whose end is not known here,
     * they wait for the next `clean()`, which `phil:forms:purge` runs.
     */
    #[Override]
    public function remove(Form|Entry ...$objects): void
    {
        $connection = $this->entityManager->getConnection();

        $connection->transactional(function (Connection $connection) use ($objects): void {
            foreach ($objects as $object) {
                $this->attachments?->detach($object);

                if ($object instanceof Form) {
                    // By the table: the entries of a form are many, and none of them is loaded to be removed.
                    $connection->delete($this->table(Entry::class), ['form' => $object->id]);
                    $connection->delete($this->table(ChoiceCount::class), ['form' => $object->id]);
                    $connection->delete($this->table(AbandonmentCount::class), ['form' => $object->id]);
                } else {
                    $this->giveBack($object);
                }

                $this->entityManager->remove($object);
            }

            $this->entityManager->flush();
        });

        if (!$connection->isTransactionActive()) {
            $this->attachments?->clean();
        }
    }

    #[Override]
    public function take(Form $form, string $field, string $choice, int $capacity): bool
    {
        if ($capacity < 1) {
            return false;
        }

        if ($this->increment($form, $field, $choice, $capacity)) {
            return true;
        }

        try {
            $this->entityManager->getConnection()->insert($this->table(ChoiceCount::class), ['form' => $form->id, 'field_name' => $field, 'choice' => $choice, 'taken' => 1]);

            return true;
        } catch (UniqueConstraintViolationException) {
            // Another entry counted the first place meanwhile: the row is there now.
            return $this->increment($form, $field, $choice, $capacity);
        }
    }

    #[Override]
    public function release(Form $form, string $field, string $choice): void
    {
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE '.$this->table(ChoiceCount::class).' SET taken = taken - 1 WHERE form = ? AND field_name = ? AND choice = ? AND taken > 0',
            [$form->id, $field, $choice],
        );
    }

    #[Override]
    public function taken(Form $form, string $field, string $choice): int
    {
        $taken = $this->entityManager->getConnection()->fetchOne(
            'SELECT taken FROM '.$this->table(ChoiceCount::class).' WHERE form = ? AND field_name = ? AND choice = ?',
            [$form->id, $field, $choice],
        );

        return is_numeric($taken) ? (int) $taken : 0;
    }

    private function increment(Form $form, string $field, string $choice, int $capacity): bool
    {
        return 1 === $this->entityManager->getConnection()->executeStatement(
            'UPDATE '.$this->table(ChoiceCount::class).' SET taken = taken + 1 WHERE form = ? AND field_name = ? AND choice = ? AND taken < ?',
            [$form->id, $field, $choice, $capacity],
        );
    }

    private function giveBack(Entry $entry): void
    {
        foreach ($entry->form->fields() as $field) {
            $value = $entry->values[$field->name] ?? null;

            if (\is_string($value) && null !== $field->capacity($value)) {
                $this->release($entry->form, $field->name, $value);
            }
        }
    }

    /**
     * @param class-string $class
     */
    private function table(string $class): string
    {
        return $this->entityManager->getClassMetadata($class)->getTableName();
    }

    #[Override]
    public function get(string $id): ?Form
    {
        return $this->entityManager->find(Form::class, $id);
    }

    #[Override]
    public function byKey(string $key): ?Form
    {
        return $this->entityManager->getRepository(Form::class)->findOneBy(['key' => $key]);
    }

    #[Override]
    public function forms(): array
    {
        return $this->entityManager->getRepository(Form::class)->findBy([], ['key' => 'ASC']);
    }

    #[Override]
    public function entries(Form $form, int $limit = 50, int $offset = 0): array
    {
        return $this->entityManager->getRepository(Entry::class)->findBy(['form' => $form], ['submittedAt' => 'DESC', 'id' => 'DESC'], $limit, $offset);
    }

    #[Override]
    public function entry(string $id): ?Entry
    {
        return $this->entityManager->find(Entry::class, $id);
    }

    #[Override]
    public function expired(DateTimeImmutable $now, int $limit): array
    {
        /** @var list<Entry> */
        return $this->entityManager->createQueryBuilder()
            ->select('entry')
            ->from(Entry::class, 'entry')
            ->where('entry.purgeAfter <= :now')
            ->setParameter('now', $now->setTimezone(new DateTimeZone('UTC')), 'datetime_immutable')
            ->orderBy('entry.purgeAfter', 'ASC')
            ->addOrderBy('entry.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function about(string $subject, string ...$emailDigests): array
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('entry')
            ->from(Entry::class, 'entry')
            ->where('entry.subject = :subject')
            ->setParameter('subject', $subject)
            ->orderBy('entry.submittedAt', 'ASC')
            ->addOrderBy('entry.id', 'ASC');

        if ([] !== $emailDigests) {
            // An address proves only its mailbox: it never reaches an entry kept under an account's identifier.
            $query->orWhere('entry.subject IS NULL AND entry.emailDigest IN (:digests)')
                ->setParameter('digests', $emailDigests, ArrayParameterType::STRING);
        }

        /** @var list<Entry> */
        return $query->getQuery()->getResult();
    }

    #[Override]
    public function entriesWithDigest(): iterable
    {
        $after = '';

        do {
            /** @var list<Entry> $entries */
            $entries = $this->entityManager->createQueryBuilder()
                ->select('entry')
                ->from(Entry::class, 'entry')
                ->where('entry.emailDigest IS NOT NULL AND entry.id > :after')
                ->setParameter('after', $after)
                ->orderBy('entry.id', 'ASC')
                ->setMaxResults(self::BATCH)
                ->getQuery()
                ->getResult();

            foreach ($entries as $entry) {
                $after = $entry->id;

                yield $entry;

                $this->entityManager->detach($entry);
            }
        } while (self::BATCH === \count($entries));
    }

    #[Override]
    public function replaceDigest(Entry $entry, string $digest): void
    {
        $this->entityManager->getConnection()->update($this->table(Entry::class), ['email_digest' => $digest], ['id' => $entry->id, 'email_digest' => $entry->emailDigest]);
    }
}
