<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Domain\Contract;

use Phil\SecretSantaBundle\Domain\Exchange\Exchange;
use Phil\SecretSantaBundle\Domain\Exchange\Question;

/**
 * Where exchanges, their sealed draws, addresses and questions are kept. Every value it receives sealed it returns as
 * it was; the writes that may race — a draw, a question's number, an answer — succeed once.
 */
interface ExchangeRepository
{
    /**
     * @return bool false when an exchange already has this identifier
     */
    public function add(Exchange $exchange): bool;

    public function find(string $id): ?Exchange;

    /**
     * @return list<Exchange> those the person organizes or takes part in, by identifier in byte order
     */
    public function involving(string $person): array;

    /**
     * @return bool false when the exchange is already drawn
     */
    public function recordDraw(string $exchange, string $sealedDraw): bool;

    public function saveAddress(string $exchange, string $participant, string $sealedAddress): void;

    public function address(string $exchange, string $participant): ?string;

    public function removeAddress(string $exchange, string $participant): void;

    /**
     * @return list<string> the participants who gave an address, in any order
     */
    public function participantsWithAddress(string $exchange): array;

    /**
     * @return bool false when the giver already has a question of this number in the exchange
     */
    public function addQuestion(Question $question): bool;

    public function question(string $exchange, string $id): ?Question;

    /**
     * @return list<Question> the giver's questions, oldest first
     */
    public function questionsFrom(string $exchange, string $giver): array;

    /**
     * @return bool false when the question is unknown or already answered
     */
    public function recordAnswer(string $exchange, string $id, string $sealedAnswer): bool;

    public function removeQuestionsFrom(string $exchange, string $giver): void;

    /**
     * Keeps the giver's questions, unanswered.
     */
    public function removeAnswersTo(string $exchange, string $giver): void;

    /**
     * Forgets the exchange and everything kept with it.
     */
    public function remove(string $exchange): void;
}
