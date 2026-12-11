<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Format\QuestionFormat;
use Phil\Assessment\Question\Question;
use Phil\Assessment\Question\Stimulus;
use Phil\AssessmentBundle\Domain\Repository\QuestionBankRepository;
use Psr\Clock\ClockInterface;

/**
 * The versions of the questions and of the stimuli through Doctrine DBAL, one row per version, as the fields of the
 * exchange format. The primary key refuses a version written twice, so that two corrections saved at once never
 * overwrite each other: the second is refused and saved again as the next version.
 */
final readonly class DbalQuestionBankRepository implements QuestionBankRepository
{
    public function __construct(
        private Connection $connection,
        private ClockInterface $clock,
    ) {
    }

    #[Override]
    public function latest(string $id): ?Question
    {
        $row = $this->connection->fetchOne('SELECT definition FROM '.AssessmentTables::QUESTIONS.' WHERE question_id = ? ORDER BY version DESC LIMIT 1', [$id]);

        return false === $row ? null : QuestionFormat::fromArray(Json::decode($row), 'stored question');
    }

    #[Override]
    public function find(string $id, int $version): ?Question
    {
        $row = $this->connection->fetchOne('SELECT definition FROM '.AssessmentTables::QUESTIONS.' WHERE question_id = ? AND version = ?', [$id, $version], [ParameterType::STRING, ParameterType::INTEGER]);

        return false === $row ? null : QuestionFormat::fromArray(Json::decode($row), 'stored question');
    }

    #[Override]
    public function add(Question $question): void
    {
        try {
            $this->connection->insert(AssessmentTables::QUESTIONS, [
                'question_id' => $question->id,
                'version' => $question->version,
                'question_type' => $question->type()->value,
                'definition' => Json::encode(QuestionFormat::toArray($question)),
                'created_at' => $this->clock->now(),
            ], ['version' => Types::INTEGER, 'definition' => Types::TEXT, 'created_at' => Types::DATETIME_UTC_IMMUTABLE]);
        } catch (UniqueConstraintViolationException) {
            throw InvalidQuestion::because(\sprintf('The version %d of the question "%s" exists.', $question->version, $question->id));
        }
    }

    #[Override]
    public function latestStimulus(string $id): ?Stimulus
    {
        $row = $this->connection->fetchOne('SELECT definition FROM '.AssessmentTables::STIMULI.' WHERE stimulus_id = ? ORDER BY version DESC LIMIT 1', [$id]);

        return false === $row ? null : QuestionFormat::stimulusFromArray(Json::decode($row), 'stored stimulus');
    }

    #[Override]
    public function findStimulus(string $id, int $version): ?Stimulus
    {
        $row = $this->connection->fetchOne('SELECT definition FROM '.AssessmentTables::STIMULI.' WHERE stimulus_id = ? AND version = ?', [$id, $version], [ParameterType::STRING, ParameterType::INTEGER]);

        return false === $row ? null : QuestionFormat::stimulusFromArray(Json::decode($row), 'stored stimulus');
    }

    #[Override]
    public function addStimulus(Stimulus $stimulus): void
    {
        try {
            $this->connection->insert(AssessmentTables::STIMULI, [
                'stimulus_id' => $stimulus->id,
                'version' => $stimulus->version,
                'definition' => Json::encode(QuestionFormat::stimulusToArray($stimulus)),
                'created_at' => $this->clock->now(),
            ], ['version' => Types::INTEGER, 'definition' => Types::TEXT, 'created_at' => Types::DATETIME_UTC_IMMUTABLE]);
        } catch (UniqueConstraintViolationException) {
            throw InvalidQuestion::because(\sprintf('The version %d of the stimulus "%s" exists.', $stimulus->version, $stimulus->id));
        }
    }

    #[Override]
    public function latestOfEach(int $limit = 200, int $offset = 0): array
    {
        $rows = $this->connection->fetchFirstColumn(
            'SELECT q.definition FROM '.AssessmentTables::QUESTIONS.' q WHERE q.version = (SELECT MAX(v.version) FROM '.AssessmentTables::QUESTIONS.' v WHERE v.question_id = q.question_id) ORDER BY q.question_id LIMIT ? OFFSET ?',
            [max(1, min($limit, 1000)), max(0, $offset)],
            [ParameterType::INTEGER, ParameterType::INTEGER],
        );

        return array_map(static fn (mixed $row): Question => QuestionFormat::fromArray(Json::decode($row), 'stored question'), $rows);
    }

    #[Override]
    public function versions(string $id): array
    {
        $rows = $this->connection->fetchFirstColumn('SELECT definition FROM '.AssessmentTables::QUESTIONS.' WHERE question_id = ? ORDER BY version DESC', [$id]);

        return array_map(static fn (mixed $row): Question => QuestionFormat::fromArray(Json::decode($row), 'stored question'), $rows);
    }
}
