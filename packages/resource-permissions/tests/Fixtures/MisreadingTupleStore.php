<?php

declare(strict_types=1);

namespace Phil\ResourcePermissions\Tests\Fixtures;

use Override;
use Phil\Resource\ResourceReference;
use Phil\ResourcePermissions\Contract\TupleStore;
use Phil\ResourcePermissions\Subject;

/**
 * A store that hands out the tuples of another object or relation for some it is asked about, as a database collation
 * that folds case or pads with spaces does: each misread, keyed `<object>#<relation>`, names what is read instead.
 */
final readonly class MisreadingTupleStore implements TupleStore
{
    /**
     * @param array<string, array{ResourceReference, string}> $misreads
     */
    public function __construct(private TupleStore $inner, private array $misreads)
    {
    }

    #[Override]
    public function update(array $delete, array $write): void
    {
        $this->inner->update($delete, $write);
    }

    #[Override]
    public function replace(ResourceReference $object, array $clear, array $write): void
    {
        $this->inner->replace($object, $clear, $write);
    }

    #[Override]
    public function matching(ResourceReference $object, array $relations, array $subjects): array
    {
        [$object, $relation] = $this->misreads[$object->toString().'#'.$relations[0]] ?? [$object, $relations[0]];

        return $this->inner->matching($object, [$relation], $subjects);
    }

    #[Override]
    public function subjects(ResourceReference $object, string $relation, int $limit, bool $setsOnly = false): array
    {
        [$object, $relation] = $this->misreads[$object->toString().'#'.$relation] ?? [$object, $relation];

        return $this->inner->subjects($object, $relation, $limit, $setsOnly);
    }

    #[Override]
    public function objects(string $kind, string $relation, Subject $subject, int $limit): array
    {
        return $this->inner->objects($kind, $relation, $subject, $limit);
    }

    #[Override]
    public function forget(ResourceReference $object): int
    {
        return $this->inner->forget($object);
    }

    #[Override]
    public function purgeExpired(): int
    {
        return $this->inner->purgeExpired();
    }
}
