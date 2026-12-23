<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Application;

use DateTimeImmutable;
use Phil\SecretSanta\Constraints;
use Phil\SecretSanta\CyclePolicy;
use Phil\SecretSanta\Draw;
use Phil\SecretSanta\Drawer;
use Phil\SecretSanta\JsonCodec;
use Phil\SecretSantaBundle\Domain\Contract\ExchangeRepository;
use Phil\SecretSantaBundle\Domain\Exception\AccessDenied;
use Phil\SecretSantaBundle\Domain\Exception\ExchangeNotFound;
use Phil\SecretSantaBundle\Domain\Exception\InvalidRequest;
use Phil\SecretSantaBundle\Domain\Exception\NotAvailable;
use Phil\SecretSantaBundle\Domain\Exchange\Delivery;
use Phil\SecretSantaBundle\Domain\Exchange\Exchange;
use Phil\SecretSantaBundle\Domain\Exchange\Question;
use Psr\Clock\ClockInterface;
use SensitiveParameter;

/**
 * Gift exchanges in which each person learns only their own part: a giver reads their receiver, the receiver's
 * address when the exchange is by post and the time has come, and the answers to their anonymous questions; a
 * receiver reads the questions asked of them, never by whom; the organizer runs the draw and follows who is missing
 * an address, never who gives to whom.
 *
 * Every method takes the identifier of the person acting, as the application authenticated them; `partsOf()` and
 * `forget()`, that of the person whose request the application answers.
 */
final readonly class GiftExchanges
{
    public const int MAX_QUESTION = 500;

    public const int MAX_ANSWER = 1000;

    public const int MAX_ADDRESS = 1000;

    public const int MAX_QUESTIONS_PER_GIVER = 20;

    private JsonCodec $codec;

    public function __construct(
        private ExchangeRepository $exchanges,
        private Sealer $sealer,
        private ClockInterface $clock,
        private Drawer $drawer = new Drawer(),
        private int $maxQuestionsPerGiver = self::MAX_QUESTIONS_PER_GIVER,
    ) {
        if ($maxQuestionsPerGiver < 1) {
            throw InvalidRequest::because('A giver may ask at least one question.');
        }

        $this->codec = new JsonCodec();
    }

    /**
     * @param array<array-key, mixed> $participants the identifiers of the participants; the organizer is one only if listed
     */
    public function open(string $exchange, string $organizer, array $participants, Delivery $delivery, ?DateTimeImmutable $addressesFrom = null): void
    {
        if (!$this->exchanges->add(new Exchange($exchange, $organizer, $participants, $delivery, $addressesFrom))) {
            throw InvalidRequest::because(\sprintf('An exchange "%s" already exists.', $exchange));
        }
    }

    /**
     * Draws and seals the pairs; nothing of the draw comes back, to the organizer or anyone.
     */
    public function draw(string $exchange, string $organizer, ?Constraints $constraints = null, CyclePolicy $policy = CyclePolicy::PreferSingleCycle): void
    {
        $draw = $this->drawer->draw($this->organized($exchange, $organizer)->participants, $constraints, $policy);

        // Written only where no draw is yet: a second draw, or two at once, leaves the first.
        if (!$this->exchanges->recordDraw($exchange, $this->sealer->seal($this->codec->encodeDraw($draw), $exchange, 'draw'))) {
            throw NotAvailable::alreadyDrawn();
        }
    }

    public function overview(string $exchange, string $organizer): ExchangeOverview
    {
        $found = $this->organized($exchange, $organizer);
        $withoutAddress = Delivery::ByPost === $found->delivery
            ? array_values(array_diff($found->participants, $this->exchanges->participantsWithAddress($exchange)))
            : [];

        return new ExchangeOverview($exchange, $found->participants, $found->delivery, $found->addressesFrom, $found->isDrawn(), $withoutAddress);
    }

    public function receiverOf(string $exchange, string $giver): string
    {
        return $this->drawOf($this->participatedIn($exchange, $giver))->receiverOf($giver);
    }

    /**
     * Keeps the participant's own address, replacing the one given before.
     */
    public function giveAddress(string $exchange, string $participant, #[SensitiveParameter] string $address): void
    {
        if (Delivery::ByPost !== $this->participatedIn($exchange, $participant)->delivery) {
            throw NotAvailable::inPerson();
        }

        $this->exchanges->saveAddress($exchange, $participant, $this->sealer->seal($this->text($address, self::MAX_ADDRESS), $exchange, $participant, 'address'));
    }

    /**
     * Forgets the participant's own address: their giver no longer reads it.
     */
    public function withdrawAddress(string $exchange, string $participant): void
    {
        $this->participatedIn($exchange, $participant);
        $this->exchanges->removeAddress($exchange, $participant);
    }

    /**
     * The address of the giver's own receiver, once the exchange is drawn and its time for addresses has come.
     */
    public function addressOfReceiver(string $exchange, string $giver): string
    {
        $found = $this->participatedIn($exchange, $giver);

        if (Delivery::ByPost !== $found->delivery) {
            throw NotAvailable::inPerson();
        }

        $receiver = $this->drawOf($found)->receiverOf($giver);

        if ($found->addressesFrom instanceof DateTimeImmutable && $this->clock->now() < $found->addressesFrom) {
            throw NotAvailable::addressNotYet();
        }

        $sealed = $this->exchanges->address($exchange, $receiver) ?? throw NotAvailable::noAddress();

        return $this->sealer->open($sealed, $exchange, $receiver, 'address');
    }

    /**
     * Asks the giver's receiver a question, without saying who asks.
     *
     * @return string the question's identifier
     */
    public function ask(string $exchange, string $giver, #[SensitiveParameter] string $question): string
    {
        $this->drawOf($this->participatedIn($exchange, $giver));
        $text = $this->text($question, self::MAX_QUESTION);

        $id = sodium_bin2hex(random_bytes(16));
        $number = \count($this->exchanges->questionsFrom($exchange, $giver));

        // Another request may take the number first: this question then takes the next one, within the same limit.
        do {
            if (++$number > $this->maxQuestionsPerGiver) {
                throw NotAvailable::tooManyQuestions($this->maxQuestionsPerGiver);
            }
        } while (!$this->exchanges->addQuestion(new Question($id, $exchange, $giver, $number, $this->sealer->seal($text, $exchange, $giver, $id, 'question'), $this->clock->now())));

        return $id;
    }

    /**
     * @return list<QuestionView> the questions the receiver's giver asked them, oldest first
     */
    public function questionsReceived(string $exchange, string $receiver): array
    {
        $giver = $this->drawOf($this->participatedIn($exchange, $receiver))->giverOf($receiver);

        return $this->views($exchange, $giver);
    }

    /**
     * @return list<QuestionView> the giver's own questions with their answers, oldest first
     */
    public function questionsAsked(string $exchange, string $giver): array
    {
        $this->participatedIn($exchange, $giver);

        return $this->views($exchange, $giver);
    }

    public function answer(string $exchange, string $receiver, string $questionId, #[SensitiveParameter] string $answer): void
    {
        $giver = $this->drawOf($this->participatedIn($exchange, $receiver))->giverOf($receiver);
        $question = $this->exchanges->question($exchange, $questionId);

        if (!$question instanceof Question || $question->giver !== $giver) {
            throw AccessDenied::notYourQuestion();
        }

        $text = $this->text($answer, self::MAX_ANSWER);

        if (!$this->exchanges->recordAnswer($exchange, $questionId, $this->sealer->seal($text, $exchange, $giver, $questionId, 'answer'))) {
            throw NotAvailable::alreadyAnswered();
        }
    }

    /**
     * Forgets the exchange with its draw, addresses and questions.
     */
    public function close(string $exchange, string $organizer): void
    {
        $this->organized($exchange, $organizer);
        $this->exchanges->remove($exchange);
    }

    /**
     * Everything the exchanges keep on a person, to answer their access request.
     *
     * @return list<PersonalPart> by identifier of the exchange
     */
    public function partsOf(string $person): array
    {
        return array_map(function (Exchange $exchange) use ($person): PersonalPart {
            $takesPart = $exchange->takesPart($person);
            $address = $takesPart ? $this->exchanges->address($exchange->id, $person) : null;

            return new PersonalPart(
                $exchange->id,
                $exchange->organizer === $person,
                $takesPart,
                null === $address ? null : $this->sealer->open($address, $exchange->id, $person, 'address'),
                $takesPart ? $this->views($exchange->id, $person) : [],
                $takesPart && $exchange->isDrawn() ? $this->views($exchange->id, $this->drawOf($exchange)->giverOf($person)) : [],
            );
        }, $this->involving($person));
    }

    /**
     * Takes a person's address, questions and answers out of every exchange. Their identifier stays in the exchange and
     * its draw until `close()`, so that the others keep their receivers.
     */
    public function forget(string $person): void
    {
        foreach ($this->involving($person) as $exchange) {
            if (!$exchange->takesPart($person)) {
                continue;
            }

            $this->exchanges->removeAddress($exchange->id, $person);
            $this->exchanges->removeQuestionsFrom($exchange->id, $person);

            if ($exchange->isDrawn()) {
                $this->exchanges->removeAnswersTo($exchange->id, $this->drawOf($exchange)->giverOf($person));
            }
        }
    }

    /**
     * @return list<Exchange>
     */
    private function involving(string $person): array
    {
        return array_values(array_filter(
            $this->exchanges->involving($person),
            static fn (Exchange $exchange): bool => $exchange->organizer === $person || $exchange->takesPart($person),
        ));
    }

    private function find(string $exchange): Exchange
    {
        $found = $this->exchanges->find($exchange);

        // A store may compare without case: what is sealed under another writing of the identifier would never open.
        if ($found?->id !== $exchange) {
            throw ExchangeNotFound::withId($exchange);
        }

        return $found;
    }

    private function organized(string $exchange, string $organizer): Exchange
    {
        $found = $this->find($exchange);

        if ($found->organizer !== $organizer) {
            throw AccessDenied::notOrganizer();
        }

        return $found;
    }

    private function participatedIn(string $exchange, string $participant): Exchange
    {
        $found = $this->find($exchange);

        if (!$found->takesPart($participant)) {
            throw AccessDenied::notParticipant();
        }

        return $found;
    }

    private function drawOf(Exchange $exchange): Draw
    {
        if (null === $exchange->sealedDraw) {
            throw NotAvailable::notDrawn();
        }

        return $this->codec->decodeDraw($this->sealer->open($exchange->sealedDraw, $exchange->id, 'draw'));
    }

    /**
     * @return list<QuestionView>
     */
    private function views(string $exchange, string $giver): array
    {
        return array_map(
            fn (Question $question): QuestionView => new QuestionView(
                $question->id,
                $this->sealer->open($question->sealedText, $exchange, $giver, $question->id, 'question'),
                null === $question->sealedAnswer ? null : $this->sealer->open($question->sealedAnswer, $exchange, $giver, $question->id, 'answer'),
            ),
            $this->exchanges->questionsFrom($exchange, $giver),
        );
    }

    /**
     * A text a person typed: trimmed, 1 to `$max` characters of UTF-8, line breaks as its only control characters.
     */
    private function text(#[SensitiveParameter] string $value, int $max): string
    {
        $text = trim(str_replace("\r\n", "\n", $value));

        if ('' === $text || 1 !== preg_match('/\A[^\x00-\x09\x0B-\x1F\x7F]+\z/u', $text) || mb_strlen($text) > $max) {
            throw InvalidRequest::because(\sprintf('A text is 1 to %d characters, with line breaks as its only control characters.', $max));
        }

        return $text;
    }
}
