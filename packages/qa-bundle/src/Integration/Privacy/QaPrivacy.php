<?php

declare(strict_types=1);

namespace Phil\QaBundle\Integration\Privacy;

use DateTimeInterface;
use Override;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Phil\QaBundle\Application\QaMaintenance;
use Phil\QaBundle\Domain\Contract\AuthoredPostsInterface;
use Phil\QaBundle\Domain\Contract\QuestionRepositoryInterface;
use Phil\QaBundle\Domain\Exception\InvalidQa;
use Phil\QaBundle\Domain\Identifier;
use Phil\QaBundle\Domain\Model\Answer;
use Phil\QaBundle\Domain\Model\Question;
use Phil\QaBundle\Domain\Model\Vote;

/**
 * The questions' part of an access or erasure request, the data subject being the member: the export gives their
 * questions, their answers and their votes; the erasure is `QaMaintenance::forgetMember()`. A subject that cannot be a
 * member has nothing here. Run twice, the erasure reports the same.
 */
final readonly class QaPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'qa';

    public function __construct(
        private AuthoredPostsInterface $posts,
        private QuestionRepositoryInterface $repository,
        private QaMaintenance $maintenance,
    ) {
    }

    #[Override]
    public function module(): ModuleName
    {
        return ModuleName::fromString(self::MODULE);
    }

    #[Override]
    public function export(DataSubject $subject): array
    {
        $member = $this->member($subject);

        if (null === $member) {
            return [];
        }

        return array_filter([
            'questions' => array_map(static fn (Question $question): array => [
                'id' => $question->id(),
                'section' => $question->section(),
                'title' => $question->title(),
                'body' => $question->body(),
                'asked_at' => $question->createdAt()->format(DateTimeInterface::ATOM),
                'edited_at' => $question->editedAt()?->format(DateTimeInterface::ATOM),
            ], $this->posts->questionsBy($member)),
            'answers' => array_map(static fn (Answer $answer): array => [
                'id' => $answer->id(),
                'question' => $answer->questionId(),
                'body' => $answer->body(),
                'answered_at' => $answer->createdAt()->format(DateTimeInterface::ATOM),
                'edited_at' => $answer->editedAt()?->format(DateTimeInterface::ATOM),
            ], $this->posts->answersBy($member)),
            'votes' => array_map(static fn (Vote $vote): array => [
                'question' => $vote->questionId(),
                'post' => $vote->postId(),
                'voted_at' => $vote->createdAt()->format(DateTimeInterface::ATOM),
            ], $this->repository->votesBy($member, \PHP_INT_MAX)),
        ]);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $member = $this->member($subject);

        if (null !== $member) {
            $this->maintenance->forgetMember($member);
        }

        return ErasureReport::of(self::MODULE, [
            Question::TABLE => ErasureEffect::Pseudonymised,
            Answer::TABLE => ErasureEffect::Pseudonymised,
            Vote::TABLE => ErasureEffect::Deleted,
        ]);
    }

    private function member(DataSubject $subject): ?string
    {
        try {
            return Identifier::member($subject->value);
        } catch (InvalidQa) {
            return null;
        }
    }
}
