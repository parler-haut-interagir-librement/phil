<?php

declare(strict_types=1);

namespace Phil\AgeGate;

use DateTimeImmutable;
use DateTimeZone;
use Phil\AgeGate\Exception\InvalidAgeSignal;

/**
 * What is known of a visitor's age: a bracket, how it was obtained and when. Nothing else is kept, neither a date of
 * birth nor a link to the visitor's account or activity.
 */
final readonly class AgeSignal
{
    private const string MOMENT = 'Y-m-d\TH:i:s\Z';

    /** In UTC, to the second, so that the moment stored is the moment read back. */
    public DateTimeImmutable $observedAt;

    public function __construct(
        public AgeBracket $bracket,
        public AssuranceMethod $method,
        DateTimeImmutable $observedAt,
    ) {
        $this->observedAt = new DateTimeImmutable('@'.$observedAt->getTimestamp());
    }

    /**
     * Reads back what toArray() wrote, from a session or any other store, which is not trusted.
     *
     * @throws InvalidAgeSignal when the data is not exactly what toArray() writes
     */
    public static function fromArray(mixed $data): self
    {
        // In any order: a JSON column of MySQL or PostgreSQL gives the keys back in its own.
        if (!\is_array($data) || 3 !== \count($data) || !\array_key_exists('bracket', $data) || !\array_key_exists('method', $data) || !\array_key_exists('observedAt', $data)) {
            throw InvalidAgeSignal::malformed('the keys are bracket, method and observedAt');
        }

        if (!\is_string($data['bracket']) || !\is_string($data['method']) || !\is_string($data['observedAt'])) {
            throw InvalidAgeSignal::malformed('every value is a string');
        }

        $method = AssuranceMethod::tryFrom($data['method']) ?? throw InvalidAgeSignal::malformed('the method is unknown');
        $observedAt = DateTimeImmutable::createFromFormat(self::MOMENT, $data['observedAt'], new DateTimeZone('UTC'));

        // createFromFormat() rolls 2026-02-30 over to March: the moment must write back as it was read.
        if (false === $observedAt || $observedAt->format(self::MOMENT) !== $data['observedAt']) {
            throw InvalidAgeSignal::malformed('the moment is not written 2026-12-09T18:30:00Z');
        }

        return new self(AgeBracket::fromKey($data['bracket']), $method, $observedAt);
    }

    /**
     * @return array{bracket: string, method: string, observedAt: string}
     */
    public function toArray(): array
    {
        return [
            'bracket' => $this->bracket->key(),
            'method' => $this->method->value,
            'observedAt' => $this->observedAt->format(self::MOMENT),
        ];
    }
}
