<?php

declare(strict_types=1);

namespace Phil\SpacedRepetition;

use Closure;
use DateTimeImmutable;
use JsonException;
use Phil\SpacedRepetition\Exception\InvalidEncoding;
use Phil\SpacedRepetition\Exception\InvalidInput;

/**
 * Cards and review logs as versioned JSON, for a column, a cache or an export: instants as Unix seconds, the algorithm
 * named, every field checked on the way back.
 *
 * Decoding refuses what it does not know — another version or algorithm, a missing or unknown field, a value out of
 * its bounds — with InvalidEncoding, and reads at most `maxBytes` bytes.
 */
final readonly class JsonCodec
{
    public const int VERSION = 1;

    public const string ALGORITHM = 'fsrs-6';

    public const int MAX_BYTES = 4_096;

    /** 9999-12-31T23:59:59Z. */
    private const int MAX_TIMESTAMP = 253_402_300_799;

    private const array CARD_FIELDS = ['v', 'algorithm', 'id', 'state', 'due', 'stability', 'difficulty', 'last_review', 'step', 'reps', 'lapses'];

    private const array LOG_FIELDS = ['v', 'card', 'rating', 'reviewed_at', 'state_before', 'state_after', 'elapsed_days', 'due', 'stability', 'difficulty', 'duration_ms'];

    public function __construct(
        private int $maxBytes = self::MAX_BYTES,
    ) {
        if ($maxBytes < 256 || $maxBytes > 1_048_576) {
            throw InvalidInput::because('A codec reads from 256 to 1,048,576 bytes.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function cardToArray(Card $card): array
    {
        return [
            'v' => self::VERSION,
            'algorithm' => self::ALGORITHM,
            'id' => $card->id,
            'state' => $card->state->value,
            'due' => $card->due->getTimestamp(),
            'stability' => $card->stability,
            'difficulty' => $card->difficulty,
            'last_review' => $card->lastReview?->getTimestamp(),
            'step' => $card->step,
            'reps' => $card->reps,
            'lapses' => $card->lapses,
        ];
    }

    /**
     * @param array<mixed> $data
     */
    public function cardFromArray(array $data): Card
    {
        $this->checkShape($data, self::CARD_FIELDS, 'card');

        if (self::ALGORITHM !== $data['algorithm']) {
            throw InvalidEncoding::because('The card was scheduled by another algorithm.');
        }

        return $this->build(static fn (): Card => new Card(
            self::string($data, 'id'),
            self::state($data, 'state'),
            self::instant($data, 'due'),
            self::nullableFloat($data, 'stability'),
            self::nullableFloat($data, 'difficulty'),
            null === $data['last_review'] ? null : self::instant($data, 'last_review'),
            null === $data['step'] ? null : self::int($data, 'step'),
            self::int($data, 'reps'),
            self::int($data, 'lapses'),
        ));
    }

    public function encodeCard(Card $card): string
    {
        return json_encode($this->cardToArray($card), \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }

    public function decodeCard(string $json): Card
    {
        return $this->cardFromArray($this->decode($json));
    }

    /**
     * @return array<string, mixed>
     */
    public function logToArray(ReviewLog $log): array
    {
        return [
            'v' => self::VERSION,
            'card' => $log->cardId,
            'rating' => $log->rating->value,
            'reviewed_at' => $log->reviewedAt->getTimestamp(),
            'state_before' => $log->stateBefore->value,
            'state_after' => $log->stateAfter->value,
            'elapsed_days' => $log->elapsedDays,
            'due' => $log->due->getTimestamp(),
            'stability' => $log->stability,
            'difficulty' => $log->difficulty,
            'duration_ms' => $log->durationMs,
        ];
    }

    /**
     * @param array<mixed> $data
     */
    public function logFromArray(array $data): ReviewLog
    {
        $this->checkShape($data, self::LOG_FIELDS, 'review log');

        $rating = Rating::tryFrom(self::int($data, 'rating'));

        if (null === $rating) {
            throw InvalidEncoding::because('The field "rating" is from 1 to 4.');
        }

        return $this->build(static fn (): ReviewLog => new ReviewLog(
            self::string($data, 'card'),
            $rating,
            self::instant($data, 'reviewed_at'),
            self::state($data, 'state_before'),
            self::state($data, 'state_after'),
            self::int($data, 'elapsed_days'),
            self::instant($data, 'due'),
            self::float($data, 'stability'),
            self::float($data, 'difficulty'),
            null === $data['duration_ms'] ? null : self::int($data, 'duration_ms'),
        ));
    }

    public function encodeLog(ReviewLog $log): string
    {
        return json_encode($this->logToArray($log), \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }

    public function decodeLog(string $json): ReviewLog
    {
        return $this->logFromArray($this->decode($json));
    }

    /**
     * @return array<mixed>
     */
    private function decode(string $json): array
    {
        if (\strlen($json) > $this->maxBytes) {
            throw InvalidEncoding::because(\sprintf('The codec reads at most %d bytes.', $this->maxBytes));
        }

        try {
            $data = json_decode($json, true, 2, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidEncoding::because('The value is not a flat JSON object.', $jsonException);
        }

        if (!\is_array($data)) {
            throw InvalidEncoding::because('The value is not a flat JSON object.');
        }

        return $data;
    }

    /**
     * @param array<mixed> $data
     * @param list<string> $fields
     */
    private function checkShape(array $data, array $fields, string $kind): void
    {
        $keys = array_keys($data);
        sort($keys);
        $expected = $fields;
        sort($expected);

        if ($keys !== $expected) {
            throw InvalidEncoding::because(\sprintf('A %s holds exactly the fields %s.', $kind, implode(', ', $fields)));
        }

        if (self::VERSION !== $data['v']) {
            throw InvalidEncoding::because(\sprintf('The %s is of another version.', $kind));
        }
    }

    /**
     * @template T
     *
     * @param Closure(): T $build
     *
     * @return T
     */
    private function build(Closure $build): mixed
    {
        try {
            return $build();
        } catch (InvalidInput $invalidInput) {
            throw InvalidEncoding::because($invalidInput->getMessage(), $invalidInput);
        }
    }

    /**
     * @param array<mixed> $data
     */
    private static function string(array $data, string $field): string
    {
        $value = $data[$field];

        if (!\is_string($value)) {
            throw InvalidEncoding::because(\sprintf('The field "%s" is a string.', $field));
        }

        return $value;
    }

    /**
     * @param array<mixed> $data
     */
    private static function int(array $data, string $field): int
    {
        $value = $data[$field];

        if (!\is_int($value)) {
            throw InvalidEncoding::because(\sprintf('The field "%s" is an integer.', $field));
        }

        return $value;
    }

    /**
     * @param array<mixed> $data
     */
    private static function float(array $data, string $field): float
    {
        $value = $data[$field];

        if (!\is_float($value) && !\is_int($value)) {
            throw InvalidEncoding::because(\sprintf('The field "%s" is a number.', $field));
        }

        return (float) $value;
    }

    /**
     * @param array<mixed> $data
     */
    private static function nullableFloat(array $data, string $field): ?float
    {
        return null === $data[$field] ? null : self::float($data, $field);
    }

    /**
     * @param array<mixed> $data
     */
    private static function state(array $data, string $field): CardState
    {
        return CardState::tryFrom(self::string($data, $field))
            ?? throw InvalidEncoding::because(\sprintf('The field "%s" is new, learning, review or relearning.', $field));
    }

    /**
     * @param array<mixed> $data
     */
    private static function instant(array $data, string $field): DateTimeImmutable
    {
        $value = self::int($data, $field);

        if ($value < 0 || $value > self::MAX_TIMESTAMP) {
            throw InvalidEncoding::because(\sprintf('The field "%s" is a Unix time from 0 to the end of year 9999.', $field));
        }

        return new DateTimeImmutable('@'.$value);
    }
}
