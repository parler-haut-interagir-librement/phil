<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Internal;

use Phil\ContentArchive\ContentModels;
use Phil\ContentArchive\ContentTree;
use Phil\ContentArchive\Issue;
use Phil\ContentArchive\IssueCode;
use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\TransferPackage;
use Phil\Ujo\Exception\UjoException;
use Phil\Ujo\Ujo;

/**
 * The items of a package checked against the models of their kinds.
 *
 * @internal
 */
final readonly class ItemChecks
{
    public function __construct(
        private ContentModels $models,
        private Ujo $ujo,
    ) {
    }

    /**
     * @return list<Issue>
     */
    public function of(TransferPackage $package): array
    {
        $issues = [];

        foreach ($package->items() as $item) {
            foreach ($this->item($item) as $issue) {
                $issues[] = $issue;
            }
        }

        foreach (ContentTree::of($package, $this->models)->cyclic as $ref) {
            $issues[] = new Issue($ref, IssueCode::ParentCycle, 'The item is its own ancestor.', $this->models->for($ref->kind)->parent);
        }

        return $issues;
    }

    /**
     * @return list<Issue>
     */
    private function item(Item $item): array
    {
        $model = $this->models->for($item->ref->kind);
        $issues = [];

        foreach ($model->rules as $name => $rule) {
            $problem = $rule->problemOf($item->fields[$name] ?? null);

            if (null !== $problem) {
                $issues[] = new Issue($item->ref, IssueCode::InvalidField, $problem, $name);
            }
        }

        foreach ($model->closed ? array_keys($item->fields) : [] as $name) {
            if (!$model->names($name)) {
                $issues[] = new Issue($item->ref, IssueCode::InvalidField, \sprintf('The kind "%s" has no field "%s".', $model->kind, $name), $name);
            }
        }

        try {
            Body::read(null === $model->body ? null : $item->fields[$model->body] ?? null, $this->ujo);
        } catch (UjoException $ujoException) {
            $issues[] = new Issue($item->ref, IssueCode::InvalidBody, $ujoException->getMessage(), $model->body);
        }

        return $issues;
    }
}
