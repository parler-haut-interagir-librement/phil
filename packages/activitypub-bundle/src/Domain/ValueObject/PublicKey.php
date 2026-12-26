<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\ValueObject;

use DateTimeImmutable;
use OpenSSLAsymmetricKey;
use Phil\ActivitypubBundle\Domain\Exception\InvalidDocument;

/**
 * The public key of an actor, as Mastodon publishes it under `publicKey`: its id is the `keyId` of the signatures the
 * actor makes. A key may say, as FEP-521a writes it, when it expires or was revoked.
 */
final readonly class PublicKey
{
    private function __construct(
        public Address $id,
        public Address $owner,
        public string $pem,
        public ?DateTimeImmutable $expires,
        public ?DateTimeImmutable $revoked,
    ) {
    }

    /**
     * @throws InvalidDocument when the PEM text holds no public key
     */
    public static function of(Address $id, Address $owner, string $pem, ?DateTimeImmutable $expires = null, ?DateTimeImmutable $revoked = null): self
    {
        if (false === openssl_pkey_get_public($pem)) {
            throw InvalidDocument::invalidKey($id->value);
        }

        return new self($id, $owner, $pem, $expires, $revoked);
    }

    public function isUsableAt(DateTimeImmutable $now): bool
    {
        return (!$this->expires instanceof DateTimeImmutable || $now < $this->expires) && (!$this->revoked instanceof DateTimeImmutable || $now < $this->revoked);
    }

    public function key(): OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_get_public($this->pem);
        \assert($key instanceof OpenSSLAsymmetricKey);

        return $key;
    }

    public function isRsa(): bool
    {
        $details = openssl_pkey_get_details($this->key());

        return \is_array($details) && \OPENSSL_KEYTYPE_RSA === $details['type'];
    }

    /**
     * @return array{id: string, owner: string, publicKeyPem: string}
     */
    public function toJsonLd(): array
    {
        return ['id' => $this->id->value, 'owner' => $this->owner->value, 'publicKeyPem' => $this->pem];
    }
}
