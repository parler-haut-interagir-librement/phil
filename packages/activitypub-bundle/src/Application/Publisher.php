<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application;

use DateTimeZone;
use InvalidArgumentException;
use Phil\ActivitypubBundle\Domain\ActivityType;
use Phil\ActivitypubBundle\Domain\Contract\ObjectStore;
use Phil\ActivitypubBundle\Domain\Exception\UnknownObject;
use Phil\ActivitypubBundle\Domain\ValueObject\Activity;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Document;
use Phil\ActivitypubBundle\Domain\ValueObject\Note;
use Phil\ActivitypubBundle\Domain\ValueObject\PublishedObject;
use Phil\ActivitypubBundle\Domain\ValueObject\RemoteActor;
use Psr\Clock\ClockInterface;

/**
 * Publishes the texts of the actors of the site: each is kept, so that its address serves it and the outbox of its actor
 * lists it, then delivered to the followers and to the actors it mentions or answers.
 */
final readonly class Publisher
{
    public const string OBJECTS = '/objects/';

    public function __construct(
        private ObjectStore $objects,
        private Outbox $outbox,
        private ClockInterface $clock,
    ) {
    }

    /**
     * An address for a new text of the actor, which `GET /actors/{username}/objects/{key}` serves.
     *
     * @param ?string $key 1 to 64 letters, digits, dashes or underscores; drawn at random when null
     */
    public function address(LocalActor $author, ?string $key = null): Address
    {
        $key ??= sodium_bin2hex(random_bytes(16));

        if (1 !== preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $key)) {
            throw new InvalidArgumentException(\sprintf('The key "%s" is not 1 to 64 letters, digits, dashes or underscores.', $key));
        }

        return Address::of($author->actor->id->value.self::OBJECTS.$key);
    }

    /**
     * @param list<RemoteActor> $others the actors it mentions or answers, who may not follow the author
     *
     * @return int how many deliveries were queued
     */
    public function create(LocalActor $author, Note $note, array $others = []): int
    {
        $this->check($author, $note);

        if ($this->objects->find($note->id) instanceof PublishedObject) {
            throw new InvalidArgumentException(\sprintf('An object was published at "%s" already.', $note->id->value));
        }

        $object = new PublishedObject($note->id, $author->actor->id, $note->toJsonLd(), $note->isPublic(), $note->published);
        $this->objects->save($object);

        return $this->publish($author, self::creation($object), $note->isPublic(), $others);
    }

    /**
     * @param list<RemoteActor> $others those of its creation, and the new ones
     *
     * @return int how many deliveries were queued
     *
     * @throws UnknownObject            when the text was not published, or was deleted
     * @throws InvalidArgumentException when a public text would no longer be, or the reverse: the servers that hold it
     *                                  keep its first readers, so delete it and publish another
     */
    public function update(LocalActor $author, Note $note, array $others = []): int
    {
        $this->check($author, $note);
        $known = $this->known($author, $note->id);

        if ($known->public !== $note->isPublic()) {
            throw new InvalidArgumentException(\sprintf('The text "%s" cannot change from public to private, nor the reverse.', $note->id->value));
        }

        $document = ['updated' => $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'), ...$note->toJsonLd()];
        $document['published'] = $known->document['published'] ?? $document['published'];
        $this->objects->save(new PublishedObject($known->id, $known->actor, $document, $note->isPublic(), $known->publishedAt));

        return $this->publish($author, $this->activity($author, ActivityType::Update, $note->id, $document, $note->to, $note->cc), $note->isPublic(), $others);
    }

    /**
     * @param list<RemoteActor> $others those of its creation
     *
     * @return int how many deliveries were queued
     *
     * @throws UnknownObject when the text was not published, or was deleted
     */
    public function delete(LocalActor $author, Address $id, array $others = []): int
    {
        $known = $this->known($author, $id);
        $this->objects->save($known->delete($this->clock->now()));
        $activity = $this->activity($author, ActivityType::Delete, $id, ['id' => $id->value, 'type' => 'Tombstone'], Document::audience($known->document, 'to'), Document::audience($known->document, 'cc'));

        return $this->publish($author, $activity, $known->public, $others);
    }

    /**
     * The Create of an object, as its publication sends it and as the outbox lists it.
     */
    public static function creation(PublishedObject $object): Activity
    {
        return Activity::of(Address::of($object->id->value.'#create'), ActivityType::Create, $object->actor, $object->document, Document::audience($object->document, 'to'), Document::audience($object->document, 'cc'));
    }

    /**
     * A text that is neither public nor for the followers goes only to the actors named.
     *
     * @param list<RemoteActor> $others
     */
    private function publish(LocalActor $author, Activity $activity, bool $public, array $others): int
    {
        if ($public || $activity->isAddressedTo($author->actor->followers)) {
            return $this->outbox->publish($author, $activity, $others);
        }

        $deliveries = 0;

        foreach ($others as $other) {
            $deliveries += $this->outbox->send($author, $activity, $other) ? 1 : 0;
        }

        return $deliveries;
    }

    /**
     * @param array<string, mixed> $object
     * @param list<string>         $to
     * @param list<string>         $cc
     */
    private function activity(LocalActor $author, ActivityType $type, Address $id, array $object, array $to, array $cc): Activity
    {
        return Activity::of(Address::of($id->value.'#'.strtolower($type->value).'-'.sodium_bin2hex(random_bytes(8))), $type, $author->actor->id, $object, $to, $cc);
    }

    private function known(LocalActor $author, Address $id): PublishedObject
    {
        $known = $this->objects->find($id);

        if (!$known instanceof PublishedObject || $known->isDeleted() || !$known->actor->equals($author->actor->id)) {
            throw UnknownObject::at($id->value);
        }

        return $known;
    }

    private function check(LocalActor $author, Note $note): void
    {
        if (!$note->author->equals($author->actor->id) || !str_starts_with($note->id->value, $author->actor->id->value.self::OBJECTS)) {
            throw new InvalidArgumentException(\sprintf('The text "%s" is not one of "%s": take its address from Publisher::address().', $note->id->value, $author->actor->id->value));
        }
    }
}
