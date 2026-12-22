<?php

declare(strict_types=1);

namespace Phil\NaturalDates;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use Phil\NaturalDates\Exception\ImpreciseDate;
use Phil\NaturalDates\Exception\InvalidChoice;
use Phil\NaturalDates\Exception\StaleConfirmation;
use Phil\NaturalDates\Internal\Calendar;

/**
 * What a text was read as, not yet confirmed: a period from its start to its end, excluded, as precise as the text.
 * Show its question, then confirm it with the fingerprint shown alongside.
 */
final readonly class Reading
{
    public function __construct(
        public string $text,
        public DateTimeImmutable $start,
        public DateTimeImmutable $end,
        public Precision $precision,
        public bool $isInterval,
        public Language $language,
        public DateTimeImmutable $reference,
    ) {
        if ($end <= $start) {
            throw new InvalidChoice('A reading ends after it starts.');
        }
    }

    /**
     * Whether the reading names one minute, as an appointment needs.
     */
    public function isMoment(): bool
    {
        return Precision::Minute === $this->precision && !$this->isInterval;
    }

    public function moment(): DateTimeImmutable
    {
        if (!$this->isMoment()) {
            throw new ImpreciseDate(\sprintf('"%s" names a period, not a moment: ask for a day and a time within it.', $this->text));
        }

        return $this->start;
    }

    public function describe(): string
    {
        return $this->language->describe($this);
    }

    public function question(): string
    {
        return $this->language->question($this);
    }

    /**
     * The day the person chose within the period: "in the spring" becomes an appointment once they pick its day.
     */
    public function withDay(DateTimeInterface $day): self
    {
        $start = Calendar::day(Calendar::year($day), Calendar::month($day), Calendar::dayOfMonth($day), $this->start->getTimezone());
        $end = Calendar::addDays($start, 1);

        if ($start < $this->start || $end > $this->end) {
            throw new InvalidChoice(\sprintf('The day %s is not within "%s".', $start->format('Y-m-d'), $this->text));
        }

        return new self($this->text, $start, $end, Precision::Day, false, $this->language, $this->reference);
    }

    /**
     * The time the person chose on the day read: "tomorrow" or "tomorrow morning" becomes a moment.
     */
    public function withTime(int $hour, int $minute = 0): self
    {
        if ($this->isInterval || !\in_array($this->precision, [Precision::Day, Precision::PartOfDay], true)) {
            throw new InvalidChoice(\sprintf('"%s" names no single day to choose a time on.', $this->text));
        }

        if ($hour < 0 || $hour > 23 || $minute < 0 || $minute > 59) {
            throw new InvalidChoice(\sprintf('%d:%d is not a time of the day.', $hour, $minute));
        }

        $moment = Calendar::at(Calendar::dayOf($this->start), $hour * 60 + $minute);

        if (!$moment instanceof DateTimeImmutable || $moment < $this->start || $moment >= $this->end) {
            throw new InvalidChoice(\sprintf('%02d:%02d is not within "%s".', $hour, $minute, $this->text));
        }

        return new self($this->text, $moment, $moment->add(new DateInterval('PT1M')), Precision::Minute, false, $this->language, $this->reference);
    }

    /**
     * What the confirmation carries back, to tell that the person confirmed this very reading.
     */
    public function fingerprint(): string
    {
        return hash('sha256', json_encode([
            $this->start->format(DateTimeInterface::ATOM),
            $this->end->format(DateTimeInterface::ATOM),
            $this->start->getTimezone()->getName(),
            $this->precision->value,
            $this->isInterval,
            $this->text,
        ], \JSON_THROW_ON_ERROR));
    }

    /**
     * The reading the person confirmed, ready to store; refused when they confirmed another reading of the text.
     */
    public function confirm(string $fingerprint): ConfirmedDate
    {
        if (!hash_equals($this->fingerprint(), $fingerprint)) {
            throw new StaleConfirmation(\sprintf('The confirmation of "%s" was given for another reading: ask again.', $this->text));
        }

        return new ConfirmedDate($this->text, $this->start, $this->end, $this->precision, $this->isInterval);
    }
}
