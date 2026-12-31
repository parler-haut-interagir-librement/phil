<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Infrastructure\Dbal;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Override;
use Phil\NewsletterBundle\Domain\Contract\SuppressionRepository;
use Phil\NewsletterBundle\Domain\Enum\SuppressionReason;
use Phil\NewsletterBundle\Domain\ValueObject\Site;
use Psr\Clock\ClockInterface;
use SensitiveParameter;

/**
 * The suppressed addresses in the table `phil_newsletter_suppression`, each as an HMAC-SHA256 of the site and the
 * address under the application's key: the table names no address, and cannot be matched against a list of addresses
 * without the key.
 *
 * An address suppressed under a former key stays so, with its first reason: its hash cannot be written again under the
 * current key, since the address of an erased subscriber is known no more.
 */
final readonly class DbalSuppressionRepository implements SuppressionRepository
{
    /**
     * @param list<string> $previousKeys the keys the current one replaced
     */
    public function __construct(
        private Connection $connection,
        private ClockInterface $clock,
        #[SensitiveParameter]
        private string $key,
        #[SensitiveParameter]
        private array $previousKeys = [],
    ) {
    }

    #[Override]
    public function suppress(Site $site, string $emailKey, SuppressionReason $reason): void
    {
        if ([] !== $this->previousKeys && $this->isSuppressed($site, $emailKey)) {
            return;
        }

        Sql::insertUnlessPresent($this->connection, NewsletterSchema::SUPPRESSIONS, [
            'site' => $site->key,
            'email_hash' => self::hash($site, $emailKey, $this->key),
            'reason' => $reason->value,
            'created_at' => $this->clock->now()->getTimestamp(),
        ], ['site', 'email_hash']);
    }

    #[Override]
    public function isSuppressed(Site $site, string $emailKey): bool
    {
        return null !== $this->stored($site, $emailKey);
    }

    #[Override]
    public function reason(Site $site, string $emailKey): ?SuppressionReason
    {
        return SuppressionReason::tryFrom($this->stored($site, $emailKey) ?? '');
    }

    private function stored(Site $site, string $emailKey): ?string
    {
        $reason = $this->connection->fetchOne(
            \sprintf('SELECT reason FROM %s WHERE site = ? AND email_hash IN (?) ORDER BY created_at', NewsletterSchema::SUPPRESSIONS),
            [$site->key, array_map(static fn (string $key): string => self::hash($site, $emailKey, $key), [$this->key, ...$this->previousKeys])],
            [ParameterType::STRING, ArrayParameterType::STRING],
        );

        return false === $reason ? null : Sql::string($reason);
    }

    private static function hash(Site $site, string $emailKey, #[SensitiveParameter] string $key): string
    {
        return hash_hmac('sha256', $site->key."\0".$emailKey, $key);
    }
}
