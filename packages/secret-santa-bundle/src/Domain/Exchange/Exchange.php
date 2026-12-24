<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Domain\Exchange;

use DateTimeImmutable;
use Phil\SecretSanta\Draw;
use Phil\SecretSantaBundle\Domain\Exception\InvalidRequest;

/**
 * A gift exchange: who organizes it, who takes part, how the gifts travel and, once drawn, its draw sealed so that
 * nobody reading the store learns the pairs.
 */
final readonly class Exchange
{
    public const int MAX_ID_BYTES = 255;

    /** @var list<string> the participants, each once, in byte order */
    public array $participants;

    /**
     * @param array<array-key, mixed> $participants  2 to `Draw::MAX_PARTICIPANTS` identifiers of the application
     * @param DateTimeImmutable|null  $addressesFrom when givers may read their receiver's address; at once when null
     */
    public function __construct(
        public string $id,
        public string $organizer,
        array $participants,
        public Delivery $delivery,
        public ?DateTimeImmutable $addressesFrom = null,
        public ?string $sealedDraw = null,
    ) {
        $this->identifier($id);
        $this->identifier($organizer);

        if (\count($participants) < 2 || \count($participants) > Draw::MAX_PARTICIPANTS) {
            throw InvalidRequest::because(\sprintf('An exchange has from 2 to %d participants.', Draw::MAX_PARTICIPANTS));
        }

        $checked = [];

        foreach ($participants as $participant) {
            if (!\is_string($participant)) {
                throw InvalidRequest::because('Each participant is an identifier, given once.');
            }

            $checked[] = $this->identifier($participant);
        }

        if (\count(array_unique($checked)) !== \count($checked)) {
            throw InvalidRequest::because('Each participant is an identifier, given once.');
        }

        sort($checked, \SORT_STRING);
        $this->participants = $checked;

        if (Delivery::InPerson === $delivery && $addressesFrom instanceof DateTimeImmutable) {
            throw InvalidRequest::because('An exchange in person asks for no address.');
        }
    }

    public function takesPart(string $participant): bool
    {
        return \in_array($participant, $this->participants, true);
    }

    public function isDrawn(): bool
    {
        return null !== $this->sealedDraw;
    }

    /**
     * The same identifiers as phil/secret-santa, for exchanges and organizers too: 1 to 255 bytes of UTF-8 without
     * control characters.
     */
    private function identifier(string $id): string
    {
        if (\strlen($id) > self::MAX_ID_BYTES || 1 !== preg_match('/\A[^\x00-\x1F\x7F]+\z/u', $id)) {
            throw InvalidRequest::because('An identifier is 1 to 255 bytes of UTF-8 without control characters.');
        }

        return $id;
    }
}
