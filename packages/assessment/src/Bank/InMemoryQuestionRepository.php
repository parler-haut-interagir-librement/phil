<?php

declare(strict_types=1);

namespace Phil\Assessment\Bank;

use Override;
use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Question\Question;
use Phil\Assessment\Question\Stimulus;

/**
 * The versions in memory, for the tests and for a bank read from a document.
 */
final class InMemoryQuestionRepository implements QuestionRepository
{
    /** @var array<array-key, array<int, Question>> */
    private array $questions = [];

    /** @var array<array-key, array<int, Stimulus>> */
    private array $stimuli = [];

    #[Override]
    public function latest(string $id): ?Question
    {
        $versions = $this->questions[$id] ?? [];

        return [] === $versions ? null : $versions[max(array_keys($versions))];
    }

    #[Override]
    public function find(string $id, int $version): ?Question
    {
        return $this->questions[$id][$version] ?? null;
    }

    #[Override]
    public function add(Question $question): void
    {
        if (isset($this->questions[$question->id][$question->version])) {
            throw InvalidQuestion::because(\sprintf('The version %d of the question "%s" exists.', $question->version, $question->id));
        }

        $this->questions[$question->id][$question->version] = $question;
    }

    #[Override]
    public function latestStimulus(string $id): ?Stimulus
    {
        $versions = $this->stimuli[$id] ?? [];

        return [] === $versions ? null : $versions[max(array_keys($versions))];
    }

    #[Override]
    public function findStimulus(string $id, int $version): ?Stimulus
    {
        return $this->stimuli[$id][$version] ?? null;
    }

    #[Override]
    public function addStimulus(Stimulus $stimulus): void
    {
        if (isset($this->stimuli[$stimulus->id][$stimulus->version])) {
            throw InvalidQuestion::because(\sprintf('The version %d of the stimulus "%s" exists.', $stimulus->version, $stimulus->id));
        }

        $this->stimuli[$stimulus->id][$stimulus->version] = $stimulus;
    }

    /**
     * The latest version of every question, by identifier.
     *
     * @return list<Question>
     */
    public function all(): array
    {
        $latest = [];

        foreach (array_keys($this->questions) as $id) {
            $question = $this->latest((string) $id);

            if ($question instanceof Question) {
                $latest[] = $question;
            }
        }

        return $latest;
    }
}
