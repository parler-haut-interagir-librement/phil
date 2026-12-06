<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Unit\Fixture;

use Closure;
use DateTimeImmutable;
use LogicException;
use Override;
use Phil\IdeasBundle\Application\Contract\ConsultationPollsInterface;
use Phil\IdeasBundle\Domain\Enum\ConsultationBallot;
use Phil\IdeasBundle\Domain\ValueObject\ConsultationResult;

/**
 * Polls kept in memory: each opening is recorded, and a closing gives the scores set beforehand, the highest first.
 */
final class FakePolls implements ConsultationPollsInterface
{
    /** @var array<string, array{consultation: string, openedBy: string, question: string, ideas: array<string, string>, ballot: ConsultationBallot, closesAt: ?DateTimeImmutable}> */
    public array $opened = [];

    /** @var list<array{string, string}> */
    public array $closings = [];

    /** @var array<string, int> */
    public array $scores = [];

    public int $ballots = 0;

    /** @var ?Closure(): mixed what happens elsewhere while a poll closes, such as another closing */
    public ?Closure $meanwhile = null;

    #[Override]
    public function open(string $consultationId, string $openedBy, string $question, array $ideas, ConsultationBallot $ballot, ?DateTimeImmutable $closesAt): string
    {
        $pollId = 'poll-'.(\count($this->opened) + 1);
        $this->opened[$pollId] = ['consultation' => $consultationId, 'openedBy' => $openedBy, 'question' => $question, 'ideas' => $ideas, 'ballot' => $ballot, 'closesAt' => $closesAt];

        return $pollId;
    }

    #[Override]
    public function close(string $pollId, string $openedBy): ConsultationResult
    {
        $poll = $this->opened[$pollId] ?? throw new LogicException('No such poll.');
        $this->closings[] = [$pollId, $openedBy];

        if ($this->meanwhile instanceof Closure) {
            ($this->meanwhile)();
        }
        $scores = [];

        foreach (array_keys($poll['ideas']) as $idea) {
            $scores[$idea] = $this->scores[$idea] ?? 0;
        }

        arsort($scores);
        $standings = [];
        $place = 0;
        $previous = null;

        foreach (array_keys($scores) as $index => $idea) {
            if ($scores[$idea] !== $previous) {
                $place = $index + 1;
                $previous = $scores[$idea];
            }

            $standings[$idea] = ['score' => $scores[$idea], 'place' => $place];
        }

        return new ConsultationResult($this->ballots, $standings);
    }
}
