<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\LocaleBundle\Domain\Repository\AccountLocaleRepository;
use Phil\LocaleDimensions\Locale;

/**
 * The accounts' languages, in `phil_locale_account`, read and written by statements of their own, outside the unit of
 * work: choosing a language commits nothing else, and a row two requests insert at once is an update for one of them, not a
 * closed entity manager. The insert runs in a transaction of its own, a savepoint inside the application's, which
 * PostgreSQL would otherwise abort.
 */
final readonly class DoctrineAccountLocaleRepository implements AccountLocaleRepository
{
    private const string TABLE = 'phil_locale_account';

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function localeOf(string $account): ?string
    {
        $locale = $this->connection()->fetchOne('SELECT locale FROM '.self::TABLE.' WHERE account = ?', [$account]);

        return \is_string($locale) ? $locale : null;
    }

    #[Override]
    public function save(string $account, Locale $locale): void
    {
        $connection = $this->connection();

        try {
            $connection->transactional(static fn (Connection $connection): int|string => $connection->insert(self::TABLE, ['account' => $account, 'locale' => $locale->value]));
        } catch (UniqueConstraintViolationException) {
            $connection->update(self::TABLE, ['locale' => $locale->value], ['account' => $account]);
        }
    }

    #[Override]
    public function forget(string $account): void
    {
        $this->connection()->delete(self::TABLE, ['account' => $account]);
    }

    private function connection(): Connection
    {
        return $this->entityManager->getConnection();
    }
}
