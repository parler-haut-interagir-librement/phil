<?php

declare(strict_types=1);

namespace Phil\NaturalDates;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Phil\NaturalDates\Exception\ImpreciseDate;
use Phil\NaturalDates\Exception\InvalidStoredDate;

/**
 * A reading the person confirmed: the text they typed and the period they agreed it means, kept together.
 */
final readonly class ConfirmedDate
{
    private const string FORMAT = 'Y-m-d\TH:i:sP';

    private const int MAX_TEXT_LENGTH = 200;

    /**
     * Built by Reading::confirm(), or read back by fromArray().
     */
    public function __construct(
        public string $text,
        public DateTimeImmutable $start,
        public DateTimeImmutable $end,
        public Precision $precision,
        public bool $isInterval,
    ) {
    }

    public function isMoment(): bool
    {
        return Precision::Minute === $this->precision && !$this->isInterval;
    }

    public function moment(): DateTimeImmutable
    {
        if (!$this->isMoment()) {
            throw new ImpreciseDate(\sprintf('"%s" names a period, not a moment.', $this->text));
        }

        return $this->start;
    }

    /**
     * @return array{text: string, start: string, end: string, timezone: string, precision: string, interval: bool}
     */
    public function toArray(): array
    {
        return [
            'text' => $this->text,
            'start' => $this->start->format(self::FORMAT),
            'end' => $this->end->format(self::FORMAT),
            'timezone' => $this->start->getTimezone()->getName(),
            'precision' => $this->precision->value,
            'interval' => $this->isInterval,
        ];
    }

    /**
     * Reads back what toArray() wrote, strictly: any other key, type or value is refused with its key.
     *
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $keys = ['text', 'start', 'end', 'timezone', 'precision', 'interval'];

        foreach (array_keys($data) as $key) {
            if (!\in_array($key, $keys, true)) {
                throw new InvalidStoredDate((string) $key, 'unknown key');
            }
        }

        $text = self::string($data, 'text');

        if (!mb_check_encoding($text, 'UTF-8') || '' === trim($text) || mb_strlen($text) > self::MAX_TEXT_LENGTH) {
            throw new InvalidStoredDate('text', \sprintf('not 1 to %d characters of UTF-8', self::MAX_TEXT_LENGTH));
        }

        $timezone = self::string($data, 'timezone');

        try {
            $timezone = new DateTimeZone($timezone);
        } catch (Exception) {
            throw new InvalidStoredDate('timezone', 'not a timezone');
        }

        $start = self::storedMoment($data, 'start', $timezone);
        $end = self::storedMoment($data, 'end', $timezone);

        if ($end <= $start) {
            throw new InvalidStoredDate('end', 'not after the start');
        }

        $precision = Precision::tryFrom(self::string($data, 'precision'))
            ?? throw new InvalidStoredDate('precision', 'not a precision');

        if (!\is_bool($data['interval'] ?? null)) {
            throw new InvalidStoredDate('interval', 'not a boolean');
        }

        return new self($text, $start, $end, $precision, $data['interval']);
    }

    /**
     * @param array<mixed> $data
     */
    private static function string(array $data, string $key): string
    {
        if (!\is_string($data[$key] ?? null)) {
            throw new InvalidStoredDate($key, 'not a string');
        }

        return $data[$key];
    }

    /**
     * @param array<mixed> $data
     */
    private static function storedMoment(array $data, string $key, DateTimeZone $timezone): DateTimeImmutable
    {
        $written = self::string($data, $key);
        $moment = DateTimeImmutable::createFromFormat(self::FORMAT, $written);

        if (false === $moment || $moment->format(self::FORMAT) !== $written) {
            throw new InvalidStoredDate($key, 'not a date and time of ISO 8601 with its offset');
        }

        $moment = $moment->setTimezone($timezone);

        if ($moment->format(self::FORMAT) !== $written) {
            throw new InvalidStoredDate($key, 'not at the offset of the timezone');
        }

        return $moment;
    }
}
