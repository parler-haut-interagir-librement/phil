<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Domain\Model\Totp;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\IdentityProviderBundle\Domain\Model\Account\Account;

/**
 * The authenticator application of an account, as a row of `phil_identity_totp`: its secret, always encrypted by the
 * key management service, when its first code confirmed it, and the last counter accepted, so that a code is never
 * accepted twice. Until it is confirmed, it does not count as a second factor. Only its account is a read-only
 * property: the store reads the row again over the object before accepting a code, and the secret may have been
 * replaced by a new enrolment meanwhile.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
final class TotpCredential
{
    public const string TABLE = 'phil_identity_totp';

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'account_id', length: Account::ID_MAX_LENGTH)]
        private readonly string $accountId,
        #[ORM\Column(name: 'secret', type: 'text')]
        private string $ciphertext,
        #[ORM\Column(name: 'created_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $createdAt,
        #[ORM\Column(name: 'confirmed_at', type: 'datetime_utc_immutable', nullable: true)]
        private ?DateTimeImmutable $confirmedAt = null,
        #[ORM\Column(name: 'last_counter', type: 'bigint', nullable: true)]
        private ?int $lastCounter = null,
    ) {
    }

    /**
     * @param string $ciphertext the secret sealed by the `SecretCipher`
     */
    public static function enroll(string $accountId, string $ciphertext, DateTimeImmutable $now): self
    {
        return new self($accountId, $ciphertext, $now);
    }

    public function accountId(): string
    {
        return $this->accountId;
    }

    public function ciphertext(): string
    {
        return $this->ciphertext;
    }

    /**
     * The same secret sealed again, as the secrets kept in clear by an earlier version are once a key is set.
     */
    public function sealAgain(string $ciphertext): void
    {
        $this->ciphertext = $ciphertext;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function confirmedAt(): ?DateTimeImmutable
    {
        return $this->confirmedAt;
    }

    public function isConfirmed(): bool
    {
        return $this->confirmedAt instanceof DateTimeImmutable;
    }

    public function lastCounter(): ?int
    {
        return $this->lastCounter;
    }

    public function accept(int $counter, DateTimeImmutable $now): void
    {
        $this->lastCounter = $counter;
        $this->confirmedAt ??= $now;
    }
}
