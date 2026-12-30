<?php

declare(strict_types=1);

namespace Phil\FormsAutosaveBundle\Application;

use Phil\FormsAutosaveBundle\Application\Contract\DraftSealer;
use Phil\FormsAutosaveBundle\Application\Contract\DraftStore;
use Phil\FormsAutosaveBundle\Application\Exception\DraftTooLarge;
use Phil\FormsAutosaveBundle\Application\Exception\RevisionConflict;
use Phil\FormsAutosaveBundle\Domain\Exception\InvalidDraft;
use Phil\FormsAutosaveBundle\Domain\Model\Draft;
use Phil\FormsAutosaveBundle\Domain\ValueObject\DraftContent;
use Phil\FormsAutosaveBundle\Domain\ValueObject\DraftKey;
use Psr\Clock\ClockInterface;

/**
 * The drafts a user keeps on the server: read, saved by revision, discarded and purged once expired. A user is named
 * by their identifier, kept only as its keyed hash; each content is sealed in a context naming that hash and the key,
 * so that a sealed draft copied to another row does not open. A draft kept under a replaced secret of `DraftKeys` is found
 * too, then kept under the current one at its next save.
 */
final readonly class Drafts
{
    /** How long a draft is kept after its last save, by default: seven days. */
    public const int SECONDS = 604800;

    /** How large a draft may be, by default, once encoded: 64 KiB. */
    public const int MAX_BYTES = 65536;

    public function __construct(
        private DraftStore $store,
        private DraftSealer $sealer,
        private DraftKeys $keys,
        private ClockInterface $clock,
        private int $seconds = self::SECONDS,
        private int $maxBytes = self::MAX_BYTES,
    ) {
    }

    /**
     * The user's draft under a key, or null when none is kept, it has expired, or it no longer opens — then it is deleted,
     * unless another revision was saved meanwhile.
     */
    public function read(string $user, DraftKey $key): ?DraftCopy
    {
        $draft = $this->find($user, $key);

        if (!$draft instanceof Draft || $draft->hasExpired($this->clock->now())) {
            return null;
        }

        $content = $this->open($draft);

        if (!$content instanceof DraftContent) {
            $this->store->remove($draft);

            return null;
        }

        return new DraftCopy($draft->revision(), $draft->savedAt(), $content);
    }

    /**
     * Saves a content in place of the revision the browser read — null when it read none — and tells the new revision.
     * An expired draft counts as none: it is removed only if it is still the one read, so that of two saves that meet on
     * it, the second is a conflict instead of deleting the first. An absent draft always starts a new one, whatever the
     * revision named: the person is still typing there.
     *
     * @throws DraftTooLarge    when the encoded content is larger than the server keeps
     * @throws RevisionConflict when another revision was saved meanwhile
     */
    public function save(string $user, DraftKey $key, ?int $revision, DraftContent $content): int
    {
        $json = $content->toJson();

        if (\strlen($json) > $this->maxBytes) {
            throw DraftTooLarge::above($this->maxBytes);
        }

        $owner = $this->keys->owner($user);
        $now = $this->clock->now();
        $payload = $this->sealer->seal($json, $this->context($owner, $key));
        $read = $this->find($user, $key);

        if (!$read instanceof Draft || $read->hasExpired($now)) {
            $draft = Draft::first($owner, $key, $payload, $now, $this->seconds);

            if ($read instanceof Draft) {
                $this->store->remove($read);
            }

            return $this->store->insert($draft) ? $draft->revision() : throw $this->conflict($owner, $key);
        }

        if ($revision !== $read->revision()) {
            throw new RevisionConflict($read->revision());
        }

        $next = $read->next($payload, $now, $this->seconds, $owner);

        if ($owner !== $read->owner()) {
            // The row of the replaced secret leaves once the current one holds its next revision.
            if (!$this->store->insert($next)) {
                throw $this->conflict($owner, $key);
            }

            $this->store->remove($read);

            return $next->revision();
        }

        return $this->store->replace($read, $next) ? $next->revision() : throw $this->conflict($owner, $key);
    }

    public function discard(string $user, DraftKey $key): void
    {
        foreach ($this->keys->owners($user) as $owner) {
            $this->store->delete($owner, $key);
        }
    }

    /**
     * Deletes the draft sent with a form, only while it is still at the revision the page held: one saved since from
     * another tab or device was not in the form, and stays. The page may also name a save it had no answer to when the form
     * was sent: the draft of that save was in the form too.
     */
    public function discardSent(string $user, DraftKey $key, ?int $revision, ?string $save = null): void
    {
        $draft = $this->find($user, $key);

        if (!$draft instanceof Draft) {
            return;
        }

        if ($draft->revision() === $revision || (null !== $save && $this->open($draft)?->save === $save)) {
            $this->store->remove($draft);
        }
    }

    /**
     * Every draft of a user, for an access request, those expired that the purge has not deleted yet included. The copy of
     * one that does not open is null; nothing is deleted.
     *
     * @return list<array{draft: Draft, copy: ?DraftCopy}>
     */
    public function ofUser(string $user): array
    {
        $drafts = array_merge(...array_map($this->store->ofOwner(...), $this->keys->owners($user)));

        return array_map(function (Draft $draft): array {
            $content = $this->open($draft);

            return ['draft' => $draft, 'copy' => $content instanceof DraftContent ? new DraftCopy($draft->revision(), $draft->savedAt(), $content) : null];
        }, $drafts);
    }

    /**
     * Deletes every draft of a user, for an erasure request, and tells how many.
     */
    public function forgetUser(string $user): int
    {
        return array_sum(array_map($this->store->deleteOwner(...), $this->keys->owners($user)));
    }

    /**
     * Deletes every expired draft, and tells how many.
     */
    public function purge(): int
    {
        return $this->store->purge($this->clock->now());
    }

    /**
     * Another save came first: the revision the store then holds, or none.
     */
    private function conflict(string $owner, DraftKey $key): RevisionConflict
    {
        return new RevisionConflict($this->store->find($owner, $key)?->revision());
    }

    /**
     * The user's draft under a key, kept under the current secret or, failing that, the latest of the replaced ones.
     */
    private function find(string $user, DraftKey $key): ?Draft
    {
        foreach ($this->keys->owners($user) as $owner) {
            $draft = $this->store->find($owner, $key);

            if ($draft instanceof Draft) {
                return $draft;
            }
        }

        return null;
    }

    private function open(Draft $draft): ?DraftContent
    {
        $opened = $this->sealer->open($draft->payload(), $this->context($draft->owner(), $draft->key()));

        try {
            return null === $opened ? null : DraftContent::fromJson($opened);
        } catch (InvalidDraft) {
            return null;
        }
    }

    private function context(string $owner, DraftKey $key): string
    {
        return Draft::TABLE.':'.$owner.':'.$key->value;
    }
}
