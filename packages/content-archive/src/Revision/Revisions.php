<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Revision;

use Phil\ContentArchive\ContentModels;
use Phil\ContentArchive\EditorialChanges;
use Phil\ContentArchive\FieldChange;

/**
 * Reads the history of a content as an editor does, by what changed for a reader.
 */
final readonly class Revisions
{
    private EditorialChanges $changes;

    public function __construct(
        private ContentModels $models = new ContentModels(),
        ?EditorialChanges $changes = null,
    ) {
        $this->changes = $changes ?? new EditorialChanges($models);
    }

    /**
     * The history with each run of identical saves as one group. A text brought back stays apart from its first
     * appearance: A, B, A makes three groups, the last one returning to the first.
     *
     * @param list<Revision>|null $only these revisions of the history; all of them by default
     *
     * @return list<RevisionGroup> the oldest first
     */
    public function groups(RevisionHistory $history, ?array $only = null): array
    {
        $groups = [];
        $run = [];
        $held = '';
        $last = [];

        foreach ($only ?? $history->revisions as $revision) {
            $print = $this->changes->fingerprint($history->ref->kind, $revision->fields);

            if ($print !== $held && [] !== $run) {
                $groups[] = new RevisionGroup($run, $last[$held] ?? null);
                $last[$held] = $run[\count($run) - 1];
                $run = [];
            }

            $held = $print;
            $run[] = $revision;
        }

        if ([] !== $run) {
            $groups[] = new RevisionGroup($run, $last[$held] ?? null);
        }

        return $groups;
    }

    /**
     * The older revisions whose text is the current one again.
     *
     * @param list<string>|null $covered the fields compared: the title and the body of the model by default
     *
     * @return list<RevisionMatch> the oldest first
     */
    public function matchingCurrent(RevisionHistory $history, ?array $covered = null): array
    {
        $kind = $history->ref->kind;
        $model = $this->models->for($kind);
        $covered ??= [$model->title, ...null === $model->body ? [] : [$model->body]];
        $current = $this->changes->fingerprint($kind, $history->current->fields, $covered);
        $matches = [];

        foreach ($history->revisions as $revision) {
            if ($revision !== $history->current && $this->changes->fingerprint($kind, $revision->fields, $covered) === $current) {
                $matches[] = new RevisionMatch($revision, $covered, array_values(array_filter(
                    $this->changes->between($kind, $revision->fields, $history->current->fields),
                    static fn (FieldChange $change): bool => !\in_array($change->field, $covered, true),
                )));
            }
        }

        return $matches;
    }

    /**
     * The revision a review link points to, or null when it is no longer in the history.
     */
    public function review(RevisionHistory $history, RevisionRef $ref): ?Review
    {
        $revision = $history->ref->equals($ref->ref) ? $history->revision($ref->revisionId) : null;

        if (!$revision instanceof Revision) {
            return null;
        }

        $newer = array_values(array_filter($history->after($revision), static fn (Revision $later): bool => !$later->autosave));
        $latest = $newer[\count($newer) - 1] ?? $revision;

        return new Review($revision, $revision === $history->current, $newer, $this->changes->between($history->ref->kind, $revision->fields, $latest->fields));
    }
}
