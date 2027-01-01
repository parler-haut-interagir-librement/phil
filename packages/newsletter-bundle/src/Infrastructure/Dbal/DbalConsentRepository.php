<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Infrastructure\Dbal;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Override;
use Phil\NewsletterBundle\Domain\Contract\ConsentRepository;
use Phil\NewsletterBundle\Domain\Enum\ConsentAct;
use Phil\NewsletterBundle\Domain\Enum\ConsentSource;
use Phil\NewsletterBundle\Domain\Enum\ImpliedConsent;
use Phil\NewsletterBundle\Domain\ValueObject\ConsentEvidence;
use Phil\NewsletterBundle\Domain\ValueObject\ConsentRecord;
use Phil\NewsletterBundle\Domain\ValueObject\Site;
use SensitiveParameter;
use Symfony\Component\Uid\Uuid;

/**
 * The consent histories in the table `phil_newsletter_consent`, each address as an HMAC-SHA256 of the site and the
 * address under the application's key: whoever holds the address and the key finds its proof, and the table alone names
 * nobody. The ids are UUIDs of version 7, which order the records of one second.
 *
 * The history kept under a former key is still found. It moves under the current key with the next record of the address,
 * so that a withdrawal and the consent it ends stay one history, which the purge deletes whole.
 */
final readonly class DbalConsentRepository implements ConsentRepository
{
    /**
     * @param list<string> $previousKeys the keys the current one replaced
     */
    public function __construct(
        private Connection $connection,
        #[SensitiveParameter]
        private string $key,
        #[SensitiveParameter]
        private array $previousKeys = [],
    ) {
    }

    #[Override]
    public function add(Site $site, string $emailKey, ConsentRecord $record): void
    {
        $hash = self::hash($site, $emailKey, $this->key);

        $this->connection->transactional(function () use ($site, $emailKey, $record, $hash): void {
            if ([] !== $this->previousKeys) {
                $this->connection->executeStatement(
                    \sprintf('UPDATE %s SET email_hash = ? WHERE site = ? AND email_hash IN (?)', NewsletterSchema::CONSENTS),
                    [$hash, $site->key, $this->hashes($site, $emailKey, $this->previousKeys)],
                    [ParameterType::STRING, ParameterType::STRING, ArrayParameterType::STRING],
                );
            }

            $this->connection->insert(NewsletterSchema::CONSENTS, [
                'id' => Uuid::v7()->toRfc4122(),
                'site' => $site->key,
                'email_hash' => $hash,
                'list_id' => $record->listId,
                'list_name' => $record->listName,
                'act' => $record->act->value,
                'source' => $record->evidence->source->value,
                'wording' => $record->evidence->wording,
                'form_version' => $record->evidence->formVersion,
                'implied' => $record->evidence->implied?->value,
                'recorded_at' => $record->at->getTimestamp(),
            ]);
        });
    }

    #[Override]
    public function history(Site $site, string $emailKey): array
    {
        $rows = $this->connection->fetchAllAssociative(
            \sprintf('SELECT list_id, list_name, act, source, wording, form_version, implied, recorded_at FROM %s WHERE site = ? AND email_hash IN (?) ORDER BY recorded_at, id', NewsletterSchema::CONSENTS),
            [$site->key, $this->hashes($site, $emailKey, [$this->key, ...$this->previousKeys])],
            [ParameterType::STRING, ArrayParameterType::STRING],
        );

        return array_map(static fn (array $row): ConsentRecord => new ConsentRecord(
            Sql::string($row['list_id']),
            ConsentAct::from(Sql::string($row['act'])),
            self::evidence($row),
            Sql::instant($row['recorded_at']),
            Sql::nullableString($row['list_name']),
        ), $rows);
    }

    #[Override]
    public function purgeWithdrawnBefore(DateTimeImmutable $before, int $limit): int
    {
        $histories = $this->connection->createQueryBuilder()
            ->select('c.site', 'c.email_hash', 'c.list_id')
            ->from(NewsletterSchema::CONSENTS, 'c')
            ->where('c.act = :withdrawn')
            ->andWhere('c.recorded_at < :before')
            ->andWhere(\sprintf('NOT EXISTS (SELECT 1 FROM %s l WHERE l.site = c.site AND l.email_hash = c.email_hash AND l.list_id = c.list_id AND (l.recorded_at > c.recorded_at OR (l.recorded_at = c.recorded_at AND l.id > c.id)))', NewsletterSchema::CONSENTS))
            ->orderBy('c.recorded_at')
            ->addOrderBy('c.id')
            ->setMaxResults($limit)
            ->setParameter('withdrawn', ConsentAct::Withdrawn->value)
            ->setParameter('before', $before->getTimestamp(), ParameterType::INTEGER)
            ->executeQuery()
            ->fetchAllAssociative();

        foreach ($histories as $history) {
            // A consent given since the histories were read stays.
            $this->connection->executeStatement(
                \sprintf('DELETE FROM %s WHERE site = ? AND email_hash = ? AND list_id = ? AND recorded_at < ?', NewsletterSchema::CONSENTS),
                [$history['site'], $history['email_hash'], $history['list_id'], $before->getTimestamp()],
                [ParameterType::STRING, ParameterType::STRING, ParameterType::STRING, ParameterType::INTEGER],
            );
        }

        return \count($histories);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function evidence(array $row): ConsentEvidence
    {
        $implied = Sql::nullableString($row['implied']);

        return new ConsentEvidence(
            ConsentSource::from(Sql::string($row['source'])),
            Sql::nullableString($row['wording']),
            Sql::nullableString($row['form_version']),
            null === $implied ? null : ImpliedConsent::from($implied),
        );
    }

    /**
     * @param list<string> $keys
     *
     * @return list<string>
     */
    private function hashes(Site $site, string $emailKey, #[SensitiveParameter] array $keys): array
    {
        return array_map(static fn (string $key): string => self::hash($site, $emailKey, $key), $keys);
    }

    private static function hash(Site $site, string $emailKey, #[SensitiveParameter] string $key): string
    {
        return hash_hmac('sha256', $site->key."\0".$emailKey, $key);
    }
}
