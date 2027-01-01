<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\IdeasBundle\Domain\Enum\IdeaSort;
use Phil\IdeasBundle\Domain\Enum\IdeaStatus;
use Phil\IdeasBundle\Domain\Model\Consultation;
use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\IdeasBundle\Domain\Model\IdeaUpdate;
use Phil\IdeasBundle\Domain\Model\Support;
use Phil\IdeasBundle\Domain\ValueObject\ConsultationResult;

/**
 * Where the ideas, their supports, their updates and the consultations are kept. Each write is done when the method
 * returns. A store in memory and a store in Doctrine implement it, held to the same tests.
 */
interface IdeaRepositoryInterface
{
    public function find(string $id): ?Idea;

    public function save(Idea $idea): void;

    /**
     * Changes the idea as the store holds it now, no one else changing it meanwhile: the callable is given the idea read
     * under a lock, and it is saved when the callable returns.
     *
     * @param callable(Idea): void $change
     *
     * @return ?Idea the idea changed, or null when it is gone
     */
    public function change(string $id, callable $change): ?Idea;

    /**
     * Removes the idea with its supports and its updates.
     */
    public function remove(Idea $idea): void;

    /**
     * The ideas of a board that are not merged, in the order asked, then the newest first.
     *
     * @param ?list<IdeaStatus> $statuses the statuses kept, every one when null
     *
     * @return list<Idea>
     */
    public function list(string $board, IdeaSort $sort, ?array $statuses, int $limit, int $offset): array;

    /**
     * The ideas of a board that reached the response threshold without a response since, the earliest first.
     *
     * @return list<Idea>
     */
    public function awaitingResponse(string $board, int $limit, int $offset): array;

    /**
     * The ideas whose stored Hot key still decays, the oldest refreshed first.
     *
     * @return list<Idea>
     */
    public function staleKeys(int $limit): array;

    /**
     * How many ideas point to this one as the idea they duplicate.
     */
    public function countMergedInto(string $ideaId): int;

    /**
     * Points the ideas merged into one idea to another, and returns how many.
     */
    public function retarget(string $fromIdeaId, string $toIdeaId): int;

    /**
     * The member's support of the idea, as the store holds it now: another request may have added or removed it since
     * the last read.
     *
     * @phpstan-impure
     */
    public function support(string $ideaId, string $member): ?Support;

    /**
     * Adds the support, unless the member already supports the idea: the key of the member and the idea keeps one, even
     * when two requests add it at once.
     *
     * @return bool false when the member already supported the idea, the support given left as it was
     */
    public function saveSupport(Support $support): bool;

    public function removeSupport(Support $support): void;

    /**
     * Every support of the idea, active or not.
     */
    public function countSupports(string $ideaId): int;

    /**
     * The supports of a member on a board that count against the budget: the active ones.
     */
    public function countActiveSupportsBy(string $member, string $board): int;

    /**
     * Makes every support of the idea active or not, in one update, and returns how many changed.
     */
    public function activateSupports(string $ideaId, bool $active): int;

    /**
     * Moves the supports of a duplicate to the idea it is merged into, once per member: the supports of the members
     * who already support that idea, or who wrote it, are deleted, by batches; the others move, active or not as asked.
     * Returns how many moved.
     */
    public function moveSupports(string $fromIdeaId, string $toIdeaId, string $toAuthor, bool $active): int;

    /**
     * The ideas among those given that the member supports, in the order given.
     *
     * @param list<string> $ideaIds
     *
     * @return list<string>
     */
    public function supportedAmong(string $member, array $ideaIds): array;

    /**
     * Supports of a member, the oldest first.
     *
     * @return list<Support>
     */
    public function supportsBy(string $member, int $limit): array;

    /**
     * The ideas of an author, merged or not, by identifier, from the one after `$after`.
     *
     * @return list<Idea>
     */
    public function ideasBy(string $author, int $limit, ?string $after = null): array;

    /**
     * The supports of a member, active or not, by idea, from the one after `$after`: a listing that ends, whereas
     * `supportsBy()` starts again from the oldest.
     *
     * @return list<Support>
     */
    public function supportsAfter(string $member, int $limit, ?string $after = null): array;

    /**
     * The changes of status and the responses of an author, by identifier, from the one after `$after`.
     *
     * @return list<IdeaUpdate>
     */
    public function updatesBy(string $author, int $limit, ?string $after = null): array;

    /**
     * The consultations a member opened or closed, by identifier, from the one after `$after`.
     *
     * @return list<Consultation>
     */
    public function consultationsBy(string $member, int $limit, ?string $after = null): array;

    /**
     * @param list<Support> $supports
     */
    public function removeSupports(array $supports): void;

    public function saveUpdate(IdeaUpdate $update): void;

    /**
     * The history of an idea, the oldest first.
     *
     * @return list<IdeaUpdate>
     */
    public function updatesOf(string $ideaId, int $limit, int $offset): array;

    public function findConsultation(string $id): ?Consultation;

    public function saveConsultation(Consultation $consultation): void;

    /**
     * Keeps the result of a consultation still open, in one conditional write, and tells whether this call kept it:
     * of two closings at once, the store lets only one through. The consultation, if loaded, is read again.
     */
    public function closeConsultation(string $id, ConsultationResult $result, ?string $closedBy, DateTimeImmutable $at): bool;

    /**
     * The consultations of a board still open, the earliest opened first.
     *
     * @return list<Consultation>
     */
    public function openConsultations(string $board, int $limit): array;

    /**
     * The consultations still open whose closing instant has come, the earliest due first.
     *
     * @return list<Consultation>
     */
    public function dueConsultations(DateTimeImmutable $now, int $limit): array;

    /**
     * Gives an erased member's ideas, updates, responses and consultations to a stand-in, and returns how many values
     * changed: an author, a responder, an opener or a closer.
     */
    public function reassign(string $member, string $replacement): int;
}
