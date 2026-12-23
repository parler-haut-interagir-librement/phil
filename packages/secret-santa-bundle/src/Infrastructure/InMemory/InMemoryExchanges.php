<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Infrastructure\InMemory;

use Override;
use Phil\SecretSantaBundle\Domain\Contract\ExchangeRepository;
use Phil\SecretSantaBundle\Domain\Exchange\Exchange;
use Phil\SecretSantaBundle\Domain\Exchange\Question;

/**
 * The exchanges in memory, for tests and demonstrations: gone at the end of the process.
 */
final class InMemoryExchanges implements ExchangeRepository
{
    /** @var array<string, Exchange> */
    private array $exchanges = [];

    /** @var array<string, array<string, string>> sealed addresses by exchange, then participant */
    private array $addresses = [];

    /** @var array<string, array<string, Question>> questions by exchange, then identifier */
    private array $questions = [];

    #[Override]
    public function add(Exchange $exchange): bool
    {
        if (isset($this->exchanges[$exchange->id])) {
            return false;
        }

        $this->exchanges[$exchange->id] = $exchange;

        return true;
    }

    #[Override]
    public function find(string $id): ?Exchange
    {
        return $this->exchanges[$id] ?? null;
    }

    #[Override]
    public function involving(string $person): array
    {
        $found = array_filter($this->exchanges, static fn (Exchange $exchange): bool => $exchange->organizer === $person || $exchange->takesPart($person));
        ksort($found, \SORT_STRING);

        return array_values($found);
    }

    #[Override]
    public function recordDraw(string $exchange, string $sealedDraw): bool
    {
        $found = $this->exchanges[$exchange] ?? null;

        if (null === $found || $found->isDrawn()) {
            return false;
        }

        $this->exchanges[$exchange] = new Exchange($found->id, $found->organizer, $found->participants, $found->delivery, $found->addressesFrom, $sealedDraw);

        return true;
    }

    #[Override]
    public function saveAddress(string $exchange, string $participant, string $sealedAddress): void
    {
        $this->addresses[$exchange][$participant] = $sealedAddress;
    }

    #[Override]
    public function address(string $exchange, string $participant): ?string
    {
        return $this->addresses[$exchange][$participant] ?? null;
    }

    #[Override]
    public function removeAddress(string $exchange, string $participant): void
    {
        unset($this->addresses[$exchange][$participant]);
    }

    #[Override]
    public function participantsWithAddress(string $exchange): array
    {
        // A numeric identifier became an integer key.
        return array_map(strval(...), array_keys($this->addresses[$exchange] ?? []));
    }

    #[Override]
    public function addQuestion(Question $question): bool
    {
        if (array_any($this->questionsFrom($question->exchange, $question->giver), static fn (Question $asked): bool => $asked->number === $question->number)) {
            return false;
        }

        $this->questions[$question->exchange][$question->id] = $question;

        return true;
    }

    #[Override]
    public function question(string $exchange, string $id): ?Question
    {
        return $this->questions[$exchange][$id] ?? null;
    }

    #[Override]
    public function questionsFrom(string $exchange, string $giver): array
    {
        $questions = array_filter(
            $this->questions[$exchange] ?? [],
            static fn (Question $question): bool => $question->giver === $giver,
        );
        usort($questions, static fn (Question $a, Question $b): int => $a->number <=> $b->number);

        return $questions;
    }

    #[Override]
    public function recordAnswer(string $exchange, string $id, string $sealedAnswer): bool
    {
        $question = $this->questions[$exchange][$id] ?? null;

        if (null === $question || null !== $question->sealedAnswer) {
            return false;
        }

        $this->questions[$exchange][$id] = $this->answered($question, $sealedAnswer);

        return true;
    }

    #[Override]
    public function removeQuestionsFrom(string $exchange, string $giver): void
    {
        foreach ($this->questionsFrom($exchange, $giver) as $question) {
            unset($this->questions[$exchange][$question->id]);
        }
    }

    #[Override]
    public function removeAnswersTo(string $exchange, string $giver): void
    {
        foreach ($this->questionsFrom($exchange, $giver) as $question) {
            $this->questions[$exchange][$question->id] = $this->answered($question, null);
        }
    }

    #[Override]
    public function remove(string $exchange): void
    {
        unset($this->exchanges[$exchange], $this->addresses[$exchange], $this->questions[$exchange]);
    }

    private function answered(Question $question, ?string $sealedAnswer): Question
    {
        return new Question($question->id, $question->exchange, $question->giver, $question->number, $question->sealedText, $question->askedAt, $sealedAnswer);
    }
}
