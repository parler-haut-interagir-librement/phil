<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\ValueObject;

use Phil\ActivitypubBundle\Domain\ActorType;

/**
 * An actor of the site, as its document shows it to other servers.
 */
final readonly class Actor
{
    public const string CONTEXT = 'https://www.w3.org/ns/activitystreams';

    public const string SECURITY_CONTEXT = 'https://w3id.org/security/v1';

    /**
     * @param bool $manuallyApprovesFollowers whether a Follow waits for the actor to accept it, which other servers show
     *                                        as a locked account
     */
    public function __construct(
        public Address $id,
        public ActorType $type,
        public string $preferredUsername,
        public string $name,
        public Address $inbox,
        public Address $outbox,
        public Address $followers,
        public PublicKey $publicKey,
        public ?Address $sharedInbox = null,
        public ?string $summary = null,
        public ?Address $url = null,
        public bool $manuallyApprovesFollowers = false,
    ) {
    }

    /**
     * An actor whose inbox, outbox, followers and key live under its own address, as most servers lay them out.
     *
     * @param string $keyFragment the fragment of the key's id, `ActorKey::fragment()` for a key of the KeyRing
     */
    public static function at(Address $id, ActorType $type, string $preferredUsername, string $name, string $publicKeyPem, ?Address $sharedInbox = null, string $keyFragment = 'main-key', bool $manuallyApprovesFollowers = false, ?string $summary = null, ?Address $url = null): self
    {
        return new self(
            $id,
            $type,
            $preferredUsername,
            $name,
            Address::of($id->value.'/inbox'),
            Address::of($id->value.'/outbox'),
            Address::of($id->value.'/followers'),
            PublicKey::of(Address::of($id->value.'#'.$keyFragment), $id, $publicKeyPem),
            $sharedInbox,
            $summary,
            $url,
            $manuallyApprovesFollowers,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toJsonLd(): array
    {
        $document = [
            '@context' => [self::CONTEXT, self::SECURITY_CONTEXT],
            'id' => $this->id->value,
            'type' => $this->type->value,
            'preferredUsername' => $this->preferredUsername,
            'name' => $this->name,
            'inbox' => $this->inbox->value,
            'outbox' => $this->outbox->value,
            'followers' => $this->followers->value,
            'publicKey' => $this->publicKey->toJsonLd(),
        ];

        if ($this->sharedInbox instanceof Address) {
            $document['endpoints'] = ['sharedInbox' => $this->sharedInbox->value];
        }

        if (null !== $this->summary) {
            $document['summary'] = $this->summary;
        }

        if ($this->url instanceof Address) {
            $document['url'] = $this->url->value;
        }

        if ($this->manuallyApprovesFollowers) {
            $document['@context'][] = ['manuallyApprovesFollowers' => 'as:manuallyApprovesFollowers'];
            $document['manuallyApprovesFollowers'] = true;
        }

        return $document;
    }
}
