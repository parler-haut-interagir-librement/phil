<?php

declare(strict_types=1);

namespace Phil\AccessBundle\Tests\Fixtures;

use Closure;
use Override;
use Phil\Resource\ResourceReference;
use Phil\ResourcePermissions\Contract\TupleStore;
use Phil\ResourcePermissions\Subject;

/**
 * A store where another request writes just before the first write of the one under test, after everything it read.
 */
final class RacingTupleStore implements TupleStore
{
    /**
     * @param ?Closure(): void $race
     */
    public function __construct(
        private readonly TupleStore $inner,
        private ?Closure $race,
    ) {
    }

    #[Override]
    public function update(array $delete, array $write): void
    {
        $this->race();
        $this->inner->update($delete, $write);
    }

    #[Override]
    public function replace(ResourceReference $object, array $clear, array $write): void
    {
        $this->race();
        $this->inner->replace($object, $clear, $write);
    }

    #[Override]
    public function matching(ResourceReference $object, array $relations, array $subjects): array
    {
        return $this->inner->matching($object, $relations, $subjects);
    }

    #[Override]
    public function subjects(ResourceReference $object, string $relation, int $limit, bool $setsOnly = false): array
    {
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

    private function race(): void
    {
        $race = $this->race;
        $this->race = null;

        if ($race instanceof Closure) {
            $race();
        }
    }
}
