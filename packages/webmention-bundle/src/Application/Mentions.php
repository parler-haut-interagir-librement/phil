<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Application;

use Phil\Url\Exception\UrlException;
use Phil\Url\Url;
use Phil\WebmentionBundle\Domain\Contract\MentionStore;
use Phil\WebmentionBundle\Domain\Mention;
use Phil\WebmentionBundle\Domain\MentionStatus;

/**
 * The mentions as the site shows and moderates them: those shown beside a page, those held for a moderator, a
 * moderator's decision, and the erasure of a mention — its author's name and address with it.
 */
final readonly class Mentions
{
    public function __construct(
        private MentionStore $store,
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
        $mention = $this->store->find($id)?->decided($approved);

        if ($mention instanceof Mention) {
            $this->store->save($mention);
        }

        return $mention;
    }

    /**
     * Erases the mention. The same source may send it again; a moderator who wants it never shown refuses it instead.
     */
    public function forget(string $id): void
    {
        $this->store->remove($id);
    }
}
