<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\Doctrine;

use Closure;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Override;
use Phil\Resource\ResourceReference;
use Phil\SpeakersBundle\Domain\Contract\SpeakerRepository;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Model\Speaker;
use Phil\SpeakersBundle\Domain\Text;

/**
 * The speakers in the table `phil_speakers_speaker`.
 */
final readonly class DoctrineSpeakerRepository implements SpeakerRepository
{
    private LockedRow $rows;

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
        $this->rows = new LockedRow($entityManager);
    }

    #[Override]
    public function add(Speaker $speaker): void
    {
        $this->checkUnique($speaker);

        try {
            $this->entityManager->persist($speaker);
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $uniqueConstraintViolationException) {
            throw $this->taken($uniqueConstraintViolationException);
        }
    }

    #[Override]
    public function get(string $id): ?Speaker
    {
        return $this->many([$id])[strtolower($id)] ?? null;
    }

    #[Override]
    public function many(array $ids): array
    {
        /** @var list<Speaker> $speakers */
        $speakers = $this->select()->where('s.id IN (:ids)')->setParameter('ids', array_map(strtolower(...), array_values(array_filter($ids, Text::isKey(...)))))->getQuery()->setHint(Query::HINT_REFRESH, true)->getResult();

        return array_column($speakers, null, 'id');
    }

    #[Override]
    public function byEmail(string $email): ?Speaker
    {
        $speaker = $this->one($this->select()->where('s.email = :email')->setParameter('email', $email));

        return $speaker?->email() === $email ? $speaker : null;
    }

    #[Override]
    public function byAccount(ResourceReference $account): ?Speaker
    {
        $speaker = $this->one($this->select()->where('s.account = :account')->setParameter('account', $account->toString()));

        // PostgreSQL reads the value no further than its first NUL byte, and would find the speaker of another account.
        return true === $speaker?->account()?->equals($account) ? $speaker : null;
    }

    #[Override]
    public function search(string $name, int $limit): array
    {
        if (!mb_check_encoding($name, 'UTF-8') || str_contains($name, "\0")) {
            return [];
        }

        /** @var list<Speaker> */
        return $this->select()
            ->where("LOWER(s.name) LIKE :name ESCAPE '!'")
            ->setParameter('name', '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($name)).'%')
            ->orderBy('s.name', 'ASC')
            ->addOrderBy('s.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();
    }

    #[Override]
    public function change(string $id, Closure $change): Speaker
    {
        try {
            return $this->rows->with(Speaker::class, strtolower($id), 'speaker', function (Speaker $speaker) use ($change): Speaker {
                $change($speaker);
                $this->checkUnique($speaker);

                return $speaker;
            });
        } catch (UniqueConstraintViolationException $uniqueConstraintViolationException) {
            throw $this->taken($uniqueConstraintViolationException);
        }
    }

    #[Override]
    public function remove(string $id): bool
    {
        $speaker = $this->get($id);

        if (!$speaker instanceof Speaker) {
            return false;
        }

        $this->entityManager->remove($speaker);
        $this->entityManager->flush();

        return true;
    }

    /**
     * What another request took between the check and the write: each server names the constraint or its column.
     */
    private function taken(UniqueConstraintViolationException $violation): InputRefused
    {
        return InputRefused::because(1 === preg_match('/phil_speakers_speaker[._]account/i', $violation->getMessage()) ? Refusal::AccountTaken : Refusal::EmailTaken);
    }

    /**
     * Said before the unique constraints do, which still decide between two requests at once.
     *
     * @throws InputRefused
     */
    private function checkUnique(Speaker $speaker): void
    {
        if (null !== $speaker->email() && $this->isTaken('email', $speaker->email(), $speaker->id)) {
            throw InputRefused::because(Refusal::EmailTaken);
        }

        $account = $speaker->account();

        if ($account instanceof ResourceReference && $this->isTaken('account', $account->toString(), $speaker->id)) {
            throw InputRefused::because(Refusal::AccountTaken);
        }
    }

    /**
     * @param 'account'|'email' $field
     */
    private function isTaken(string $field, string $value, string $by): bool
    {
        return 0 < (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(s.id)')
            ->from(Speaker::class, 's')
            ->where('s.'.$field.' = :value AND s.id <> :id')
            ->setParameter('value', $value)
            ->setParameter('id', $by)
            ->getQuery()
            ->getSingleScalarResult();
    }

    private function select(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('s')->from(Speaker::class, 's');
    }

    private function one(QueryBuilder $query): ?Speaker
    {
        $speaker = $query->getQuery()->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();

        return $speaker instanceof Speaker ? $speaker : null;
    }
}
