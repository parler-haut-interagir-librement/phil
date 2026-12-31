<?php

declare(strict_types=1);

namespace Phil\Availability;

/**
 * Who takes a booking asked of a resource: itself when it is there, another when it is away, or nobody.
 */
final readonly class ForwardAnswer
{
    /**
     * @param ?string       $takenBy  the resource to ask instead, the same one when it is there, null for nobody
     * @param list<Absence> $absences those of the resource asked, by start; for the team, private notes included
     * @param list<string>  $path     the resources asked, in order; for the team, since it tells who else is away
     */
    public function __construct(
        public string $resourceId,
        public ?string $takenBy,
        public array $absences,
        public array $path,
    ) {
    }

    public function isAbsent(): bool
    {
        return [] !== $this->absences;
    }

    public function isForwarded(): bool
    {
        return null !== $this->takenBy && $this->takenBy !== $this->resourceId;
    }

    /**
     * What to tell the visitor.
     *
     * @return list<PublicAbsence>
     */
    public function forVisitors(): array
    {
        return array_map(static fn (Absence $absence): PublicAbsence => $absence->forVisitors(), $this->absences);
    }
}
