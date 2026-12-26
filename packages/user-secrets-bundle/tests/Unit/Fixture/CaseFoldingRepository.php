<?php

declare(strict_types=1);

namespace Phil\UserSecretsBundle\Tests\Unit\Fixture;

use Override;
use Phil\UserSecretsBundle\Domain\Contract\StoredSecretRepository;
use Phil\UserSecretsBundle\Domain\Encryption\SealedFormat;
use Phil\UserSecretsBundle\Domain\Model\StoredSecret;
use Phil\UserSecretsBundle\Domain\ValueObject\Owner;
use Phil\UserSecretsBundle\Domain\ValueObject\SealedSecret;
use Phil\UserSecretsBundle\Domain\ValueObject\SecretName;

/**
 * A store whose collation folds case, as MySQL's default one does: a lookup by `alice` finds the rows of `Alice`.
 */
final class CaseFoldingRepository implements StoredSecretRepository
{
    private readonly DetachedRepository $rows;

    /**
     * @var array<string, true> the owners saved, by their exact value
     */
    private array $owners = [];

    public function __construct()
    {
        $this->rows = new DetachedRepository();
    }

    #[Override]
    public function get(Owner $owner, SecretName $name): ?StoredSecret
    {
        foreach ($this->folded($owner) as $saved) {
            $secret = $this->rows->get($saved, $name);

            if ($secret instanceof StoredSecret) {
                return $secret;
            }
        }

        return null;
    }

    #[Override]
    public function ofOwner(Owner $owner): array
    {
        return array_merge(...array_map($this->rows->ofOwner(...), $this->folded($owner)));
    }

    #[Override]
    public function toReseal(string $keyId, SealedFormat $format, int $limit, ?StoredSecret $after = null): array
    {
        return $this->rows->toReseal($keyId, $format, $limit, $after);
    }

    #[Override]
    public function countToReseal(string $keyId, SealedFormat $format): array
    {
        return $this->rows->countToReseal($keyId, $format);
    }

    #[Override]
    public function fresh(Owner $owner, SecretName $name): ?StoredSecret
    {
        return $this->get($owner, $name);
    }

    #[Override]
    public function replace(StoredSecret $secret, SealedSecret $previous): bool
    {
        return $this->rows->replace($secret, $previous);
    }

    #[Override]
    public function inTransaction(): bool
    {
        return false;
    }

    #[Override]
    public function save(StoredSecret ...$secrets): void
    {
        foreach ($secrets as $secret) {
            $this->owners[$secret->owner()->value] = true;
        }

        $this->rows->save(...$secrets);
    }

    #[Override]
    public function remove(StoredSecret ...$secrets): void
    {
        $this->rows->remove(...$secrets);
    }

    /**
     * @return list<Owner> the owners saved that fold to the same value, the exact one first
     */
    private function folded(Owner $owner): array
    {
        $owners = array_filter(array_keys($this->owners), static fn (string $saved): bool => strtolower($saved) === strtolower($owner->value));
        usort($owners, static fn (string $a, string $b): int => ($b === $owner->value) <=> ($a === $owner->value));

        return array_map(Owner::fromString(...), $owners);
    }
}
