<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Revision;

use Phil\ContentArchive\Exception\InvalidConfiguration;
use Phil\ContentArchive\Exception\StalePurge;
use Phil\ContentArchive\Revision\Contract\RevisionStoreInterface;
use Phil\ContentTransfer\ItemRef;

/**
 * Removes the old drafts of a content, and keeps its landmarks: the current revision, those that were public, those a
 * person named, and a number of the latest drafts. Only a text counts in that number: a hundred saves that move a view
 * counter take one place, and the texts before them stay.
 */
final readonly class RevisionPurge
{
    public const int MAX_DRAFTS = 10_000;

    public function __construct(
        private RevisionStoreInterface $store,
        private Revisions $revisions = new Revisions(),
    ) {
    }

    /**
     * @param int $drafts how many texts to keep beside the landmarks
     */
    public function preview(ItemRef $ref, int $drafts = 20): PurgePlan
    {
        if ($drafts < 0 || $drafts > self::MAX_DRAFTS) {
            throw InvalidConfiguration::because(\sprintf('A purge keeps 0 to %d drafts.', self::MAX_DRAFTS));
        }

        $history = $this->store->history($ref);
        $saved = array_values(array_filter($history->revisions, static fn (Revision $revision): bool => !$revision->autosave || self::landmark($revision, $history) instanceof PurgeReason));
        $reasons = [];
        $left = $drafts;

        foreach (array_reverse($this->revisions->groups($history, $saved)) as $group) {
            $held = false;
            $others = [];

            foreach (array_reverse($group->revisions) as $revision) {
                $landmark = self::landmark($revision, $history);
                $held = $held || $landmark instanceof PurgeReason;

                if ($landmark instanceof PurgeReason) {
                    $reasons[$revision->id] = $landmark;
                } else {
                    $others[] = $revision;
                }
            }

            foreach ($others as $revision) {
                $reasons[$revision->id] = $held ? PurgeReason::Repeated : ($left > 0 ? PurgeReason::Recent : PurgeReason::OverQuota);

                if (!$held && $left > 0) {
                    $held = true;
                    --$left;
                }
            }
        }

        return new PurgePlan($ref, $drafts, array_map(
            static fn (Revision $revision): PurgeDecision => new PurgeDecision($revision, $reasons[$revision->id] ?? PurgeReason::Autosave),
            $history->revisions,
        ), self::signature($history));
    }

    /**
     * Carries out a preview, and gives the number of revisions removed.
     *
     * @throws StalePurge when the history changed since
     */
    public function apply(PurgePlan $plan): int
    {
        $ids = array_map(static fn (PurgeDecision $decision): string => $decision->revision->id, $plan->removed());

        if ([] === $ids) {
            return 0;
        }

        if (!hash_equals($plan->signature, self::signature($this->store->history($plan->ref)))) {
            throw StalePurge::of($plan->ref->key());
        }

        $this->store->remove($plan->ref, $ids);

        return \count($ids);
    }

    private static function landmark(Revision $revision, RevisionHistory $history): ?PurgeReason
    {
        return match (true) {
            $revision === $history->current => PurgeReason::Current,
            $revision->published => PurgeReason::Published,
            null !== $revision->label && '' !== $revision->label => PurgeReason::Labelled,
            default => null,
        };
    }

    private static function signature(RevisionHistory $history): string
    {
        return hash('sha256', json_encode([$history->ref->key(), $history->current->id, array_map(
            static fn (Revision $revision): array => [$revision->id, $revision->autosave, $revision->published, $revision->label],
            $history->revisions,
        )], \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
