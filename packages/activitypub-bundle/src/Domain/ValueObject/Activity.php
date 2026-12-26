<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\ValueObject;

use Phil\ActivitypubBundle\Domain\ActivityType;
use Phil\ActivitypubBundle\Domain\Exception\InvalidDocument;

/**
 * An activity sent or received: who does what to which object, for whom.
 */
final readonly class Activity
{
    public const string PUBLIC = 'https://www.w3.org/ns/activitystreams#Public';

    /**
     * @param string|array<array-key, mixed> $object   the address of the object, or the object itself
     * @param list<string>                   $to
     * @param list<string>                   $cc
     * @param array<array-key, mixed>        $document the document as received, for listeners that read more of it
     */
    private function __construct(
        public Address $id,
        public ActivityType $type,
        public Address $actor,
        public string|array $object,
        public array $to,
        public array $cc,
        public array $document,
    ) {
    }

    /**
     * @param string|array<array-key, mixed> $object
     * @param list<string>                   $to
     * @param list<string>                   $cc
     */
    public static function of(Address $id, ActivityType $type, Address $actor, string|array $object, array $to = [], array $cc = []): self
    {
        return new self($id, $type, $actor, $object, $to, $cc, []);
    }

    /**
     * @param array<array-key, mixed> $document
     *
     * @throws InvalidDocument when the document is not an activity the bundle handles
     */
    public static function fromArray(array $document): self
    {
        $type = $document['type'] ?? null;

        if (!\is_string($type)) {
            throw InvalidDocument::missing('type');
        }

        $object = $document['object'] ?? null;

        if (!\is_string($object) && !\is_array($object)) {
            throw InvalidDocument::missing('object');
        }

        return new self(
            Document::address($document, 'id'),
            ActivityType::tryFrom($type) ?? throw InvalidDocument::unsupportedType($type),
            Document::address($document, 'actor'),
            $object,
            Document::audience($document, 'to'),
            Document::audience($document, 'cc'),
            $document,
        );
    }

    /**
     * The address of the object, whether it was sent by address or whole; null when it has none.
     */
    public function objectId(): ?string
    {
        $id = \is_array($this->object) ? ($this->object['id'] ?? null) : $this->object;

        return \is_string($id) ? $id : null;
    }

    /**
     * The type of an object sent whole, such as the Follow an Undo takes back.
     */
    public function objectType(): ?string
    {
        $type = \is_array($this->object) ? ($this->object['type'] ?? null) : null;

        return \is_string($type) ? $type : null;
    }

    /**
     * Whether the activity, or the object sent whole in it, is addressed to the actor: Lemmy and Mbin name a group
     * under `audience`, Mastodon under `to` or `cc`.
     */
    public function isAddressedTo(Address $actor): bool
    {
        $audiences = [$this->to, $this->cc, Document::audience($this->document, 'audience')];

        if (\is_array($this->object)) {
            foreach (['to', 'cc', 'audience'] as $property) {
                $audiences[] = Document::audience($this->object, $property);
            }
        }

        return \in_array($actor->value, array_merge(...$audiences), true);
    }

    public function isPublic(): bool
    {
        return \in_array(self::PUBLIC, $this->to, true) || \in_array(self::PUBLIC, $this->cc, true);
    }

    /**
     * @return array<string, mixed>
     */
    public function toJsonLd(): array
    {
        $document = [
            '@context' => Actor::CONTEXT,
            'id' => $this->id->value,
            'type' => $this->type->value,
            'actor' => $this->actor->value,
            'object' => $this->object,
        ];

        if ([] !== $this->to) {
            $document['to'] = $this->to;
        }

        if ([] !== $this->cc) {
            $document['cc'] = $this->cc;
        }

        return $document;
    }
}
