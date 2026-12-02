<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain\Enum;

/**
 * Why a member's peer recognized their contribution; each maps to a kind of recognition of the reputation.
 */
enum RecognitionReason: string
{
    case QuestionUpvoted = 'question_upvoted';

    case AnswerUpvoted = 'answer_upvoted';

    case AnswerAccepted = 'answer_accepted';
}
