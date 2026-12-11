<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain;

use Phil\MatchmakingBundle\Domain\Exception\InvalidQuery;

/**
 * The site's terms for the responses to a search: the acceptance mode of a search whose author chose none, and how
 * many days an author has to answer an application.
 */
final readonly class MatchmakingTerms
{
    public const int MAX_ANSWER_DAYS = 30;

    public const int DEFAULT_ANSWER_DAYS = 7;

    /**
     * @throws InvalidQuery when the answer deadline is out of bounds
     */
    public function __construct(
        public AcceptanceMode $defaultAcceptance = AcceptanceMode::Application,
        public int $answerDays = self::DEFAULT_ANSWER_DAYS,
    ) {
        if ($answerDays < 1 || $answerDays > self::MAX_ANSWER_DAYS) {
            throw InvalidQuery::because(\sprintf('An author answers an application within 1 to %d days; %d is out of bounds.', self::MAX_ANSWER_DAYS, $answerDays));
        }
    }
}
