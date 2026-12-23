<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\FormsBundle\Domain\Contract\AttachmentStore;
use Phil\FormsBundle\Domain\Contract\EntryAttachments;
use Phil\FormsBundle\Domain\Exception\InvalidAttachment;
use Phil\FormsBundle\Domain\Model\Attachment;
use Phil\FormsBundle\Domain\Model\Entry;
use Phil\FormsBundle\Domain\Model\Form;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;
use Throwable;

/**
 * The files attached to entries, in the table of `Attachment`. An entry that leaves detaches its files in the same
 * transaction; the detached files are deleted afterwards, each row leaving once its file has, so that a store that fails
 * loses track of none.
 */
final readonly class DoctrineAttachments implements EntryAttachments
{
    /** How many files are read at once. */
    public const int BATCH = 100;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ?AttachmentStore $store = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    #[Override]
    public function attach(Entry $entry, string $reference): void
    {
        if (!$this->store instanceof AttachmentStore) {
            throw InvalidAttachment::because('No AttachmentStore is configured to delete the file with its entry: alias Phil\FormsBundle\Domain\Contract\AttachmentStore to a service of the application.');
        }

        if ('' === $reference || mb_strlen($reference) > 255) {
            throw InvalidAttachment::because('The reference of an attached file is 1 to 255 characters.');
        }

        try {
            $this->entityManager->getConnection()->insert($this->table(Attachment::class), ['id' => Uuid::v7()->toRfc4122(), 'entry' => $entry->id, 'reference' => $reference]);
        } catch (UniqueConstraintViolationException) {
            throw InvalidAttachment::because('This file is already attached: one attached to two entries would be deleted with the first.');
        }
    }

    #[Override]
    public function of(Entry $entry): array
    {
        /** @var list<string> */
        return $this->entityManager->getConnection()->fetchFirstColumn('SELECT reference FROM '.$this->table(Attachment::class).' WHERE entry = ? ORDER BY id ASC', [$entry->id]);
    }

    /**
     * Leaves the files of an entry, or of every entry of a form, to delete.
     */
    public function detach(Form|Entry $object): void
    {
        $entries = $object instanceof Form ? 'IN (SELECT id FROM '.$this->table(Entry::class).' WHERE form = ?)' : '= ?';
        $this->entityManager->getConnection()->executeStatement('UPDATE '.$this->table(Attachment::class).' SET entry = NULL WHERE entry '.$entries, [$object->id]);
    }

    #[Override]
    public function clean(): int
    {
        $connection = $this->entityManager->getConnection();
        $table = $this->table(Attachment::class);
        $left = 0;
        $after = '';

        do {
            /** @var array<string, string> $files the reference by row */
            $files = $connection->createQueryBuilder()
                ->select('id', 'reference')
                ->from($table)
                ->where('entry IS NULL AND id > :after')
                ->setParameter('after', $after)
                ->orderBy('id', 'ASC')
                ->setMaxResults(self::BATCH)
                ->fetchAllKeyValue();

            foreach ($files as $id => $reference) {
                $after = $id;

                if ($this->delete($id, $reference)) {
                    $connection->delete($table, ['id' => $id]);
                } else {
                    ++$left;
                }
            }
        } while (self::BATCH === \count($files));

        return $left;
    }

    /**
     * The reference is never logged, nor the store's message, which may hold it: a file's name may name a person.
     */
    private function delete(string $id, string $reference): bool
    {
        if (!$this->store instanceof AttachmentStore) {
            return false;
        }

        try {
            $this->store->delete($reference);

            return true;
        } catch (Throwable $throwable) {
            $this->logger?->error('The attached file {attachment} could not be deleted: {error}', ['attachment' => $id, 'error' => $throwable::class]);

            return false;
        }
    }

    /**
     * @param class-string $class
     */
    private function table(string $class): string
    {
        return $this->entityManager->getClassMetadata($class)->getTableName();
    }
}
