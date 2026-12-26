<?php

declare(strict_types=1);

namespace Phil\ResourcePermissions;

use DateTimeImmutable;
use Phil\Resource\ResourceReference;
use Phil\ResourcePermissions\Contract\TupleStore;
use Phil\ResourcePermissions\Exception\InvalidRelation;
use Phil\ResourcePermissions\Model\Model;
use Phil\ResourcePermissions\Model\SubjectType;

/**
 * Writes tuples that the model accepts: the object's kind declares the relation, and one of the relation's direct
 * rewrites accepts the subject's type. A relation computed only from others takes no tuple.
 */
final readonly class RelationWriter
{
    public const int MAX_TUPLES = 1000;

    public function __construct(
        private Model $model,
        private TupleStore $store,
    ) {
    }

    /**
     * Gives `$subject` the relation on `$object`, until `$expiresAt` when it is given; giving it again replaces the
     * expiry.
     */
    public function grant(ResourceReference $object, string $relation, ResourceReference|Subject $subject, ?DateTimeImmutable $expiresAt = null): RelationTuple
    {
        $tuple = new RelationTuple($object, $relation, $subject instanceof Subject ? $subject : Subject::of($subject), $expiresAt);
        $this->update([], [$tuple]);

        return $tuple;
    }

    public function revoke(ResourceReference $object, string $relation, ResourceReference|Subject $subject): void
    {
        $this->update([new RelationTuple($object, $relation, $subject instanceof Subject ? $subject : Subject::of($subject))], []);
    }

    /**
     * Deletes `$revoke` and writes `$grant` at once, each checked against the model first.
     *
     * @param list<RelationTuple> $revoke
     * @param list<RelationTuple> $grant
     */
    public function update(array $revoke, array $grant): void
    {
        if (\count($revoke) + \count($grant) > self::MAX_TUPLES) {
            throw InvalidRelation::because(\sprintf('An update writes or deletes at most %d tuples.', self::MAX_TUPLES));
        }

        $this->check($grant);

        foreach ($revoke as $tuple) {
            $this->model->rewrite($tuple->object->key, $tuple->relation);
        }

        $this->store->update($revoke, $grant);
    }

    /**
     * Replaces what some relations of `$object` hold, as `TupleStore::replace()` does, `$grant` checked against the
     * model first.
     *
     * @param array<string, list<SubjectType>|null> $clear the relations cleared: of the subjects of these types only, or
     *                                                     of every subject when null
     * @param list<RelationTuple>                   $grant tuples on `$object`
     */
    public function replace(ResourceReference $object, array $clear, array $grant): void
    {
        $this->check($grant);

        foreach ($grant as $tuple) {
            if (!$tuple->object->equals($object)) {
                throw InvalidRelation::because(\sprintf('A replacement on %s writes no tuple on %s.', $object->toString(), $tuple->object->toString()));
            }
        }

        foreach (array_keys($clear) as $relation) {
            $this->model->rewrite($object->key, $relation);
        }

        $this->store->replace($object, $clear, $grant);
    }

    /**
     * Deletes every tuple on `$object` and given to it.
     */
    public function forget(ResourceReference $object): int
    {
        return $this->store->forget($object);
    }

    /**
     * @param list<RelationTuple> $grant
     */
    private function check(array $grant): void
    {
        foreach ($grant as $tuple) {
            if (!$this->model->accepts($tuple->object->key, $tuple->relation, $tuple->subject)) {
                throw InvalidRelation::because(\sprintf('The model does not accept %s on %s#%s.', $tuple->subject->toString(), $tuple->object->key, $tuple->relation));
            }
        }
    }
}
