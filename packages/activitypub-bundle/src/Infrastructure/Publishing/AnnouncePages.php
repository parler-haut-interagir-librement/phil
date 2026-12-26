<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Publishing;

use Closure;
use LogicException;
use Phil\ActivitypubBundle\Application\Contract\LocalActors;
use Phil\ActivitypubBundle\Application\Contract\PageNotes;
use Phil\ActivitypubBundle\Application\LocalActor;
use Phil\ActivitypubBundle\Application\Publisher;
use Phil\ActivitypubBundle\Domain\Contract\ObjectStore;
use Phil\ActivitypubBundle\Domain\Exception\ActorNotFound;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Note;
use Phil\ActivitypubBundle\Domain\ValueObject\PublishedObject;
use Phil\Publishing\Contract\PageEvent;
use Phil\Publishing\PagePublished;
use Phil\Publishing\PageRetired;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Announces the pages of the site when phil/publishing says they went online, updates them, and deletes them once they
 * went offline. A page that search engines may not index is not announced either. A failure is logged: it never keeps a
 * page from being published.
 */
final readonly class AnnouncePages
{
    /** A page put back online takes a new address each time, since other servers never read a deleted one again. */
    private const int MAX_RETURNS = 100;

    public function __construct(
        private LocalActors $actors,
        private Publisher $publisher,
        private ObjectStore $objects,
        private PageNotes $notes,
        private string $username,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function published(PagePublished $event): void
    {
        $this->safely($event, function (LocalActor $author) use ($event): void {
            [$id, $known] = $this->place($author, $event);
            $note = $event->indexable ? $this->notes->noteOf($author, $id, Address::of($event->canonicalUrl->toString(), 'url'), $event->locale, $event->ownerId) : null;

            if ($note instanceof Note) {
                $known ? $this->publisher->update($author, $note) : $this->publisher->create($author, $note);
            } elseif ($known) {
                $this->publisher->delete($author, $id);
            }
        });
    }

    public function retired(PageRetired $event): void
    {
        $this->safely($event, function (LocalActor $author) use ($event): void {
            [$id, $known] = $this->place($author, $event);

            if ($known) {
                $this->publisher->delete($author, $id);
            }
        });
    }

    /**
     * @return array{Address, bool} the address of the page's text, and whether it is online
     */
    private function place(LocalActor $author, PageEvent $event): array
    {
        for ($return = 0; $return < self::MAX_RETURNS; ++$return) {
            $id = $this->publisher->address($author, hash('sha256', $event->ownerId."\n".$event->locale."\n".$return));
            $object = $this->objects->find($id);

            if (!$object instanceof PublishedObject || !$object->isDeleted()) {
                return [$id, $object instanceof PublishedObject];
            }
        }

        throw new LogicException(\sprintf('The page "%s" came back online more than %d times.', $event->ownerId, self::MAX_RETURNS));
    }

    /**
     * @param Closure(LocalActor): void $announce
     */
    private function safely(PageEvent $event, Closure $announce): void
    {
        try {
            $announce($this->actors->byUsername($this->username) ?? throw ActorNotFound::handle($this->username));
        } catch (Throwable $throwable) {
            $this->logger?->error('A page could not be announced to the Fediverse.', ['page' => $event->ownerId, 'exception' => $throwable]);
        }
    }
}
