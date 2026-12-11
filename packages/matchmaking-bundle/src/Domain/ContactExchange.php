<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain;

use DateTimeImmutable;
use Phil\Listings\MemberId;
use Phil\MatchmakingBundle\Domain\Exception\ExchangeRefused;

/**
 * Two members who swapped contacts by QR code: the offerer by showing their code, the scanner by confirming the
 * exchange. Each may keep a note on the other that only they read.
 */
final readonly class ContactExchange
{
    public const int MAX_NOTE_LENGTH = 500;

    private function __construct(
        public ExchangeId $id,
        public MemberId $offerer,
        public MemberId $scanner,
        public DateTimeImmutable $at,
        private ?string $offererNote,
        private ?string $scannerNote,
    ) {
    }

    public static function between(ExchangeId $id, MemberId $offerer, MemberId $scanner, DateTimeImmutable $at): self
    {
        return new self($id, $offerer, $scanner, $at, null, null);
    }

    /**
     * Rebuilds a stored exchange.
     */
    public static function restore(ExchangeId $id, MemberId $offerer, MemberId $scanner, DateTimeImmutable $at, ?string $offererNote, ?string $scannerNote): self
    {
        return new self($id, $offerer, $scanner, $at, $offererNote, $scannerNote);
    }

    public function involves(MemberId $member): bool
    {
        return $this->offerer->equals($member) || $this->scanner->equals($member);
    }

    /**
     * @throws ExchangeRefused when the member is not part of the exchange
     */
    public function partnerOf(MemberId $member): MemberId
    {
        return $this->isOfferer($member) ? $this->scanner : $this->offerer;
    }

    /**
     * The member's own note on their partner; nobody reads another's.
     *
     * @throws ExchangeRefused when the member is not part of the exchange
     */
    public function noteOf(MemberId $member): ?string
    {
        return $this->isOfferer($member) ? $this->offererNote : $this->scannerNote;
    }

    /**
     * The exchange with the member's note replaced; a blank note removes it.
     *
     * @throws ExchangeRefused when the member is not part of the exchange, or the note is too long
     */
    public function annotated(MemberId $member, string $note): self
    {
        $note = trim($note);

        if (mb_strlen($note, 'UTF-8') > self::MAX_NOTE_LENGTH) {
            throw ExchangeRefused::because(\sprintf('A note holds at most %d characters.', self::MAX_NOTE_LENGTH));
        }

        $note = '' === $note ? null : $note;

        return $this->isOfferer($member)
            ? new self($this->id, $this->offerer, $this->scanner, $this->at, $note, $this->scannerNote)
            : new self($this->id, $this->offerer, $this->scanner, $this->at, $this->offererNote, $note);
    }

    private function isOfferer(MemberId $member): bool
    {
        if (!$this->involves($member)) {
            throw ExchangeRefused::because(\sprintf('The member "%s" is not part of this exchange.', $member->value));
        }

        return $this->offerer->equals($member);
    }
}
