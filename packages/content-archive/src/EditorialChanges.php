<?php

declare(strict_types=1);

namespace Phil\ContentArchive;

use Phil\ContentArchive\Internal\Canonical;
use Phil\Ujo\Ujo;

/**
 * What a person who reviews would see change between two versions of a content. The bookkeeping fields of its model never
 * count, nor do the identifiers of the blocks of the body, its time and its version, the order of the keys of a map, or
 * a field null in one and absent from the other.
 *
 * The same comparison decides what an import updates, what it shows, and which revisions of a history are the same text.
 */
final readonly class EditorialChanges
{
    private Canonical $canonical;

    public function __construct(
        private ContentModels $models = new ContentModels(),
        ?Ujo $ujo = null,
    ) {
        $this->canonical = new Canonical($ujo ?? new Ujo());
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     *
     * @return list<FieldChange> in the order of the fields of the new version, then of the old one
     */
    public function between(string $kind, array $before, array $after): array
    {
        $model = $this->models->for($kind);
        $changes = [];

        foreach (array_keys($after + $before) as $field) {
            if (!$model->isEditorial($field) || $this->canonical->field($model, $before, $field) === $this->canonical->field($model, $after, $field)) {
                continue;
            }

            $changes[] = new FieldChange($field, match (true) {
                !isset($before[$field]) => ChangeKind::Added,
                !isset($after[$field]) => ChangeKind::Removed,
                default => ChangeKind::Changed,
            }, $before[$field] ?? null, $after[$field] ?? null, $field === $model->body);
        }

        return $changes;
    }

    /**
     * The SHA-256 of what a reader sees of a version: two versions with the same one have no editorial change between
     * them.
     *
     * @param array<string, mixed> $fields
     * @param list<string>|null    $only   the fields to read; every editorial one by default
     */
    public function fingerprint(string $kind, array $fields, ?array $only = null): string
    {
        $model = $this->models->for($kind);
        $forms = [];

        foreach ($only ?? array_keys($fields) as $field) {
            $form = $model->isEditorial($field) ? $this->canonical->field($model, $fields, $field) : 'null';

            if ('null' !== $form) {
                $forms[$field] = $form;
            }
        }

        ksort($forms, \SORT_STRING);

        return hash('sha256', json_encode($forms, \JSON_THROW_ON_ERROR));
    }
}
