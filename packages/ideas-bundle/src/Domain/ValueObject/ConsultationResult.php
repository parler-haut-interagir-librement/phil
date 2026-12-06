<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Domain\ValueObject;

use Phil\IdeasBundle\Domain\Exception\InvalidIdea;
use Phil\IdeasBundle\Domain\Identifier;

/**
 * What a consultation's poll gave at its closing: the ballots counted, and every idea's score and place, the first
 * place shared by the ideas tied in it. The meaning of a score is the poll's counting method's.
 */
final readonly class ConsultationResult
{
    /**
     * @param array<string, array{score: int, place: int}> $standings the score and place of each idea, by identifier, the first place first
     */
    public function __construct(
        public int $ballots,
        public array $standings,
    ) {
        if ($ballots < 0) {
            throw InvalidIdea::because('A result counts 0 ballots or more.');
        }

        foreach ($standings as $idea => $standing) {
            Identifier::id($idea, 'idea');

            if ($standing['place'] < 1) {
                throw InvalidIdea::because('A place is 1 or more.');
            }
        }
    }

    /**
     * @param array{ballots: int, standings: list<array{idea: string, score: int, place: int}>} $stored
     */
    public static function fromArray(array $stored): self
    {
        $standings = [];

        foreach ($stored['standings'] as $standing) {
            $standings[$standing['idea']] = ['score' => $standing['score'], 'place' => $standing['place']];
        }

        return new self($stored['ballots'], $standings);
    }

    /**
     * The ideas in first place, several when they are tied; none while no ballot was counted.
     *
     * @return list<string>
     */
    public function winners(): array
    {
        if (0 === $this->ballots) {
            return [];
        }

        return array_keys(array_filter($this->standings, static fn (array $standing): bool => 1 === $standing['place']));
    }

    /**
     * @return array{ballots: int, standings: list<array{idea: string, score: int, place: int}>}
     */
    public function toArray(): array
    {
        $standings = [];

        foreach ($this->standings as $idea => $standing) {
            $standings[] = ['idea' => $idea, 'score' => $standing['score'], 'place' => $standing['place']];
        }

        return ['ballots' => $this->ballots, 'standings' => $standings];
    }
}
