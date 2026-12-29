<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Application\Publication;

use Phil\ContentBundle\Application\Editing\DraftRevisions;
use Phil\ContentBundle\Application\Persistence\ContentTransaction;
use Phil\ContentBundle\Domain\Content\ContentRoot;
use Phil\ContentBundle\Domain\Contract\ApprovedDraftRepository;
use Phil\ContentBundle\Domain\Draft\ApprovedDraft;
use Phil\ContentBundle\Domain\Exception\ContentNotFound;
use Phil\ContentBundle\Domain\Exception\DraftChanged;
use Phil\ContentBundle\Domain\Repository\ContentRootRepository;

/**
 * What a scheduled publication may put online: the draft as it was when it was scheduled. Without that, whoever may save
 * the draft, and not publish it, would choose what goes online at the set moment.
 */
final readonly class ApprovedDrafts
{
    public function __construct(
        private ContentRootRepository $roots,
        private DraftRevisions $revisions,
        private ApprovedDraftRepository $approvals,
        private ContentTransaction $transaction,
    ) {
    }

    /**
     * Schedules the publication and approves the draft of the moment, in one transaction that holds the content.
     *
     * @param callable(): string $schedule schedules the publication, and gives the identifier of its transition
     *
     * @throws ContentNotFound
     * @throws DraftChanged    when the publication names a revision, and the draft is another one by now
     */
    public function approve(Publication $publication, callable $schedule): void
    {
        $root = $this->root($publication);

        $this->transaction->run(function () use ($publication, $schedule, $root): void {
            $this->roots->lock($root);
            $revision = $this->revisions->stored($root, $publication->locale);

            if (null !== $publication->revision && !hash_equals($revision, $publication->revision)) {
                throw DraftChanged::since($publication->reference, $publication->locale);
            }

            $this->approvals->record(ApprovedDraft::of($publication->reference, $publication->locale, $revision, $schedule()));
        });
    }

    /**
     * The publication held to the draft approved for the transition, or as it is when nothing was approved for it.
     */
    public function approvedFor(Publication $publication, string $transitionId): Publication
    {
        $approved = $this->approvals->find($publication->reference, $publication->locale);

        return $approved?->transitionId === $transitionId ? $publication->approving($approved->revision) : $publication;
    }

    /**
     * Whether the draft is still the one the publication names; always so when it names none.
     *
     * @throws ContentNotFound
     */
    public function holds(Publication $publication): bool
    {
        return null === $publication->revision || hash_equals($this->revisions->of($this->root($publication), $publication->locale), $publication->revision);
    }

    public function forget(Publication $publication): void
    {
        $this->approvals->forget($publication->reference, $publication->locale);
    }

    private function root(Publication $publication): ContentRoot
    {
        return $this->roots->find($publication->reference) ?? throw ContentNotFound::forReference($publication->reference);
    }
}
