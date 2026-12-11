<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Application;

use Phil\Url\Exception\UrlException;
use Phil\Url\Url;
use Phil\WebmentionBundle\Domain\Contract\MentionStore;
use Phil\WebmentionBundle\Domain\Mention;
use Phil\WebmentionBundle\Domain\MentionStatus;

/**
 * The mentions as the site shows and moderates them: those shown beside a page, alone or as threads of replies, those
 * held for a moderator, a moderator's decision, and the erasure of a mention — its author's name and address with it.
 */
final readonly class Mentions
{
    public function __construct(
        private MentionStore $store,
        private MentionEvents $events = new MentionEvents(),
    ) {
    }

    /**
     * The mentions shown beside a page, the oldest received first; none for an address that is not one.
     *
     * @return list<Mention>
     */
    public function shownFor(Url|string $target): array
    {
        if (\is_string($target)) {
            try {
                $target = Url::fromString($target, allowLocalhost: true);
            } catch (UrlException) {
                return [];
            }
        }

        return $this->store->forTarget($target, [MentionStatus::Approved]);
    }

    /**
     * The mentions shown beside a page as threads: a reply whose parent is the page of another shown mention is under
     * it, whichever arrived first; one whose parent is not shown — held, refused, gone, never received — stands alone.
     * Each mention appears once, a cycle of replies included, under its oldest.
     *
     * @return list<MentionThread>
     */
    public function threadsFor(Url|string $target): array
    {
        $shown = $this->shownFor($target);
        $bySource = [];

        foreach ($shown as $mention) {
            $bySource[$mention->source->toString()] = $mention->id;
        }

        $parents = [];

        foreach ($shown as $mention) {
            $parent = null === $mention->replyTo ? null : ($bySource[$mention->replyTo->toString()] ?? null);

            if (null !== $parent && $parent !== $mention->id) {
                $parents[$mention->id] = $parent;
            }
        }

        $placed = [];
        $threads = [];

        foreach ($shown as $mention) {
            if (!isset($parents[$mention->id])) {
                $threads[] = $this->branch($mention, $shown, $parents, $placed);
            }
        }

        foreach ($shown as $mention) {
            if (!isset($placed[$mention->id])) {
                $threads[] = $this->branch($mention, $shown, $parents, $placed);
            }
        }

        return $threads;
    }

    /**
     * The mentions waiting for a moderator, the oldest first.
     *
     * @param positive-int $limit
     *
     * @return list<Mention>
     */
    public function held(int $limit): array
    {
        return $this->store->withStatus(MentionStatus::Held, $limit);
    }

    public function find(string $id): ?Mention
    {
        return $this->store->find($id);
    }

    /**
     * A moderator approves the mention, or refuses it; null when there is none of this identifier.
     */
    public function decide(string $id, bool $approved): ?Mention
    {
        $before = $this->store->find($id);
        $mention = $before?->decided($approved);

        if ($mention instanceof Mention) {
            $this->store->save($mention);
            $this->events->dispatch($before, $mention);
        }

        return $mention;
    }

    /**
     * Erases the mention. The same source may send it again; a moderator who wants it never shown refuses it instead.
     */
    public function forget(string $id): void
    {
        $before = $this->store->find($id);
        $this->store->remove($id);
        $this->events->dispatch($before, null);
    }

    /**
     * @param list<Mention>         $shown
     * @param array<string, string> $parents the identifier of each reply's parent, by the reply's
     * @param array<string, true>   $placed  the mentions already in a thread
     */
    private function branch(Mention $mention, array $shown, array $parents, array &$placed): MentionThread
    {
        $placed[$mention->id] = true;
        $replies = [];

        foreach ($shown as $reply) {
            if (($parents[$reply->id] ?? null) === $mention->id && !isset($placed[$reply->id])) {
                $replies[] = $this->branch($reply, $shown, $parents, $placed);
            }
        }

        return new MentionThread($mention, $replies);
    }
}
