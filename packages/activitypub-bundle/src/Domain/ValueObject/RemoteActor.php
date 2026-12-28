<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\ValueObject;

use DateTimeImmutable;
use Phil\ActivitypubBundle\Domain\ActorType;
use Phil\ActivitypubBundle\Domain\Exception\InvalidDocument;

/**
 * An actor of another server, read from its document: where to deliver to it, and the key its signatures are checked
 * with.
 */
final readonly class RemoteActor
{
    public function __construct(
        public Address $id,
        public ActorType $type,
        public Address $inbox,
        public ?Address $sharedInbox = null,
        public ?PublicKey $publicKey = null,
    ) {
    }

    /**
     * @param array<array-key, mixed> $document the document as read
     * @param string                  $readAt   the address it was read at, which it must name as its id, so that
     *                                          a server cannot speak for an actor of another
     *
     * @throws InvalidDocument when the document is not an actor, or not the one read
     */
    public static function fromDocument(array $document, string $readAt): self
    {
        $id = Document::address($document, 'id');
        $expected = Address::of($readAt)->document();

        if ($id->value !== $expected) {
            throw InvalidDocument::idMismatch($expected, $id->value);
        }

        $type = \is_string($document['type'] ?? null) ? ActorType::tryFrom($document['type']) : null;

        if (null === $type) {
            throw InvalidDocument::missing('type');
        }

        $inbox = Document::address($document, 'inbox');

        // Blocking the server of an actor must block its inbox as well.
        if ($inbox->host !== $id->host) {
            throw InvalidDocument::foreignInbox($id->value, $inbox->value);
        }

        $endpoints = \is_array($document['endpoints'] ?? null) ? $document['endpoints'] : [];
        $sharedInbox = Document::optionalAddress($endpoints, 'sharedInbox');

        return new self(
            $id,
            $type,
            $inbox,
            // Only a shortcut: an actor whose shared inbox is on another server is reached at its own.
            $sharedInbox?->host === $id->host ? $sharedInbox : null,
            self::publicKey($document, $id),
        );
    }

    /**
     * Where an activity for this actor goes when several actors of its server receive it: the shared inbox delivers
     * it once for all of them.
     */
    public function deliveryInbox(): Address
    {
        return $this->sharedInbox ?? $this->inbox;
    }

    /**
     * @param array<array-key, mixed> $document
     */
    private static function publicKey(array $document, Address $owner): ?PublicKey
    {
        $key = $document['publicKey'] ?? null;

        if (!\is_array($key)) {
            return null;
        }

        $id = Document::address($key, 'id');

        if (!\is_string($key['publicKeyPem'] ?? null) || Document::address($key, 'owner')->value !== $owner->value) {
            throw InvalidDocument::invalidKey($id->value);
        }

        [$expires, $revoked] = self::endOf($key, $document, $id);

        return PublicKey::of($id, $owner, $key['publicKeyPem'], $expires, $revoked);
    }

    /**
     * When the key expires and was revoked, read on the key and on its twin under `assertionMethod` (FEP-521a), the
     * earliest of the two winning.
     *
     * @param array<array-key, mixed> $key
     * @param array<array-key, mixed> $document
     *
     * @return array{?DateTimeImmutable, ?DateTimeImmutable}
     */
    private static function endOf(array $key, array $document, Address $id): array
    {
        $methods = \is_array($document['assertionMethod'] ?? null) ? $document['assertionMethod'] : [];
        $twins = array_filter(array_is_list($methods) ? $methods : [$methods], static fn (mixed $method): bool => \is_array($method) && ($method['id'] ?? null) === $id->value);
        $expires = [];
        $revoked = [];

        foreach ([$key, ...$twins] as $written) {
            $expires[] = Document::instant($written, 'expires');
            $revoked[] = Document::instant($written, 'revoked');
        }

        return [self::earliest($expires), self::earliest($revoked)];
    }

    /**
     * @param list<?DateTimeImmutable> $dates
     */
    private static function earliest(array $dates): ?DateTimeImmutable
    {
        $dates = array_filter($dates);

        return [] === $dates ? null : min($dates);
    }
}
