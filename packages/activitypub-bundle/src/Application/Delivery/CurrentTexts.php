<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application\Delivery;

use Phil\ActivitypubBundle\Application\Contract\LocalActors;
use Phil\ActivitypubBundle\Application\LocalActor;
use Phil\ActivitypubBundle\Application\Publisher;
use Phil\ActivitypubBundle\Domain\ActivityType;
use Phil\ActivitypubBundle\Domain\Contract\ObjectStore;
use Phil\ActivitypubBundle\Domain\Exception\InvalidDocument;
use Phil\ActivitypubBundle\Domain\ValueObject\Activity;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Document;
use Phil\ActivitypubBundle\Domain\ValueObject\PublishedObject;
use Psr\Clock\ClockInterface;

/**
 * Keeps a delivery that waited from sending a text its author deleted or corrected since, or left behind. A queue that
 * delivers later, or tries again, asks it before each try.
 */
final readonly class CurrentTexts
{
    /** What the mark of a corrected text of another server holds, in place of the text itself. */
    private const string DIGEST = 'sha256';

    public function __construct(
        private ObjectStore $objects,
        private ClockInterface $clock,
        private ?LocalActors $actors = null,
    ) {
    }

    /**
     * The delivery with the text as it is now; null when there is nothing left to send: the text was deleted, its author
     * left, its readers changed, or a correction the group relayed follows in a delivery of its own.
     */
    public function refresh(Delivery $delivery): ?Delivery
    {
        $activity = json_decode($delivery->body, true);

        if (!\is_array($activity)) {
            return $delivery;
        }

        $current = $this->current($activity, $delivery->actor->host);

        if ($current === $activity) {
            return $delivery;
        }

        return null === $current ? null : new Delivery($delivery->inbox, $delivery->actor, $this->encode($current), $delivery->servers);
    }

    /**
     * Marks an actor of the site as gone: none of its texts leaves any more, whoever sends them. The mark lies under the
     * address of the actor, so that Departure::erase() takes it away with the texts.
     */
    public function departed(Address $actor): void
    {
        $now = $this->clock->now();
        $this->objects->save(new PublishedObject($actor, $actor, [], false, $now, $now));
    }

    /**
     * Keeps the address of an author of another server whose text a group relays, by which departedElsewhere() knows that
     * one of its texts may wait.
     */
    public function relayedFrom(Address $author): void
    {
        if (!$this->objects->find($author) instanceof PublishedObject) {
            $this->objects->save(new PublishedObject($author, $author, [self::DIGEST => ''], false, $this->clock->now()));
        }
    }

    /**
     * Marks an actor of another server as gone: none of its texts a group relays leaves any more. Servers announce the
     * end of every account they had, and each mark is a row: an actor no group relayed is not marked.
     */
    public function departedElsewhere(Address $actor): void
    {
        if ($this->objects->find($actor) instanceof PublishedObject) {
            $this->departed($actor);
        }
    }

    /**
     * Marks what a group relays as corrected or deleted, without keeping the text. A text of the site needs no mark: the
     * Publisher keeps it.
     */
    public function relayed(Activity $activity): void
    {
        $id = $this->address($activity->objectId());

        if (!\in_array($activity->type, [ActivityType::Update, ActivityType::Delete], true) || !$id instanceof Address) {
            return;
        }

        $known = $this->objects->find($id);

        if ($known instanceof PublishedObject && ($known->isDeleted() || !isset($known->document[self::DIGEST]))) {
            return;
        }

        $now = $this->clock->now();
        $mark = new PublishedObject($id, $activity->actor, [self::DIGEST => $this->digest($activity->object)], false, $now);
        $this->objects->save(ActivityType::Delete === $activity->type ? $mark->delete($now) : $mark);
    }

    /**
     * @param array<array-key, mixed> $activity
     *
     * @return ?array<array-key, mixed>
     */
    private function current(array $activity, string $site): ?array
    {
        $type = $activity['type'] ?? null;
        $object = $activity['object'] ?? null;

        if (!\in_array($type, [ActivityType::Announce->value, ActivityType::Create->value, ActivityType::Update->value], true)) {
            return $activity;
        }

        $author = $this->address($activity['actor'] ?? null);

        if ($author instanceof Address && $this->isGone($author, $site)) {
            return null;
        }

        if (ActivityType::Announce->value === $type && \is_array($object)) {
            $object = $this->current($object, $site);

            return null === $object ? null : array_replace($activity, ['object' => $object]);
        }

        $id = $this->address(\is_array($object) ? $object['id'] ?? null : $object);

        if (!$id instanceof Address) {
            return $activity;
        }

        $known = $this->objects->find($id);

        if (!$known instanceof PublishedObject) {
            // The data of its author were erased: the Publisher keeps the address of every other text it deletes.
            $erased = \is_array($object) && $author?->host === $site && str_starts_with($id->value, $author->value.Publisher::OBJECTS);

            return $erased ? null : $activity;
        }

        if ($known->isDeleted() || $this->isGone($known->actor, $site)) {
            return null;
        }

        if (!\is_array($object)) {
            return $activity;
        }

        if (isset($known->document[self::DIGEST])) {
            return $known->document[self::DIGEST] === $this->digest($object) ? $activity : null;
        }

        foreach (['to', 'cc'] as $property) {
            // A reader the correction leaves out must not receive it.
            if (Document::audience($known->document, $property) !== Document::audience($object, $property)) {
                return null;
            }
        }

        return array_replace($activity, ['object' => $known->document]);
    }

    private function isGone(Address $author, string $site): bool
    {
        if (true === $this->objects->find($author)?->isDeleted()) {
            return true;
        }

        // Its mark went with its data, and the site no longer returns it.
        return $author->host === $site && $this->actors instanceof LocalActors && !$this->actors->byId($author) instanceof LocalActor;
    }

    private function address(mixed $value): ?Address
    {
        try {
            return \is_string($value) ? Address::of($value) : null;
        } catch (InvalidDocument) {
            return null;
        }
    }

    /**
     * @param string|array<array-key, mixed> $object
     */
    private function digest(string|array $object): string
    {
        return hash('sha256', $this->encode($object));
    }

    /**
     * @param string|array<array-key, mixed> $value
     */
    private function encode(string|array $value): string
    {
        return json_encode($value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }
}
