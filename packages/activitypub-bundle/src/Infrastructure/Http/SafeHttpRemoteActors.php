<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Http;

use Phil\ActivitypubBundle\Application\Contract\RemoteActors;
use Phil\ActivitypubBundle\Application\Signature\FetchSigner;
use Phil\ActivitypubBundle\Domain\Exception\InvalidDocument;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Document;
use Phil\ActivitypubBundle\Domain\ValueObject\RemoteActor;
use Phil\SafeHttp\SafeHttpClient;

/**
 * Reads the actors of other servers through phil/safe-http, which refuses private addresses: an actor's address
 * comes from a stranger's request, and must never reach the site's own network.
 *
 * A key may be published apart, at an address of its own, as GoToSocial does: its document names the owner, whose own
 * document is then read and is the one believed.
 */
final readonly class SafeHttpRemoteActors implements RemoteActors
{
    public const string ACCEPT = 'application/activity+json, application/ld+json; profile="https://www.w3.org/ns/activitystreams"';

    public const array TYPES = ['application/activity+json', 'application/ld+json', 'application/json'];

    private SafeHttpDocuments $documents;

    public function __construct(
        SafeHttpClient $client,
        ?FetchSigner $signer = null,
        ?LocalhostHttp $localhost = null,
    ) {
        $this->documents = new SafeHttpDocuments($client, $signer, $localhost);
    }

    public function fetch(Address $address): RemoteActor
    {
        $document = $this->documents->read($address, self::ACCEPT, self::TYPES);
        $owner = $this->ownerOfKey($document, $address);

        return $owner instanceof Address
            ? RemoteActor::fromDocument($this->documents->read($owner, self::ACCEPT, self::TYPES), $owner->value)
            : RemoteActor::fromDocument($document, $address->document());
    }

    /**
     * The actor to read when the document is the one of a key published apart, whole or inside a stub of its actor;
     * null when it is an actor's own. The owner must be of the server that published the key.
     *
     * @param array<array-key, mixed> $document
     *
     * @throws InvalidDocument when the owner named is not an address
     */
    private function ownerOfKey(array $document, Address $address): ?Address
    {
        $key = \is_array($document['publicKey'] ?? null) ? $document['publicKey'] : $document;

        if (($key['id'] ?? null) !== $address->value || !isset($key['owner'])) {
            return null;
        }

        $owner = Document::address($key, 'owner');

        return $owner->host === $address->host && $owner->document() !== $address->document() ? $owner : null;
    }
}
