<?php

declare(strict_types=1);

namespace Phil\Reputation;

use DateInvalidTimeZoneException;
use DateTimeZone;
use Phil\Reputation\Exception\InvalidReputation;
use Phil\Reputation\Exception\InvalidReputationRules;

/**
 * How reputation is earned: the kinds of recognition and their points, where every member starts, the floor no member
 * falls under, the daily cap on capped points, the number of recognitions from one peer in a day that marks serial
 * voting, and the time zone in which a day starts.
 */
final readonly class ReputationRules
{
    public const int MAX_KINDS = 32;

    public const int MAX_STARTING_POINTS = 1000;

    public const int MAX_DAILY_CAP = 100_000;

    public const int MIN_SERIAL_THRESHOLD = 2;

    public const int MAX_SERIAL_THRESHOLD = 100;

    /** The largest correction a moderator makes at once, up or down. */
    public const int MAX_CORRECTION = 100_000;

    private const array KEYS = ['starting_points', 'floor', 'daily_cap', 'serial_threshold', 'timezone', 'kinds'];

    private const array KIND_KEYS = ['points', 'capped'];

    /** @var array<string, RecognitionKind> */
    public array $kinds;

    /**
     * @param list<RecognitionKind> $kinds
     */
    public function __construct(
        array $kinds,
        public int $startingPoints = 1,
        public int $floor = 1,
        public int $dailyCap = 200,
        public int $serialThreshold = 5,
        public DateTimeZone $timezone = new DateTimeZone('UTC'),
    ) {
        if ([] === $kinds || \count($kinds) > self::MAX_KINDS) {
            throw InvalidReputationRules::because(\sprintf('The rules name 1 to %d kinds of recognition.', self::MAX_KINDS));
        }

        if ($startingPoints < 0 || $startingPoints > self::MAX_STARTING_POINTS) {
            throw InvalidReputationRules::because(\sprintf('A member starts with 0 to %d points.', self::MAX_STARTING_POINTS));
        }

        if ($floor < 0 || $floor > $startingPoints) {
            throw InvalidReputationRules::because('The floor is from zero up to the starting points.');
        }

        if ($dailyCap < 1 || $dailyCap > self::MAX_DAILY_CAP) {
            throw InvalidReputationRules::because(\sprintf('The daily cap is 1 to %d points.', self::MAX_DAILY_CAP));
        }

        if ($serialThreshold < self::MIN_SERIAL_THRESHOLD || $serialThreshold > self::MAX_SERIAL_THRESHOLD) {
            throw InvalidReputationRules::because(\sprintf('The serial voting threshold is %d to %d recognitions.', self::MIN_SERIAL_THRESHOLD, self::MAX_SERIAL_THRESHOLD));
        }

        $byName = [];

        foreach ($kinds as $kind) {
            if (isset($byName[$kind->name])) {
                throw InvalidReputationRules::because(\sprintf('The kind "%s" is named twice.', $kind->name));
            }

            $byName[$kind->name] = $kind;
        }

        $this->kinds = $byName;
    }

    /**
     * Rules for a community of questions and answers: a helpful contribution earns 10 points, an accepted answer 15
     * outside the cap, an approved edit 2; 200 capped points a day at most, five recognitions from one peer in a day
     * mark serial voting.
     */
    public static function default(): self
    {
        return new self([
            new RecognitionKind('helpful', 10),
            new RecognitionKind('accepted', 15, capped: false),
            new RecognitionKind('edit_approved', 2),
        ]);
    }

    /**
     * Reads rules from a YAML or JSON configuration, strictly: an unknown key, a value of the wrong type or out of its
     * bounds is refused.
     *
     * @param array<array-key, mixed> $config
     */
    public static function fromArray(array $config): self
    {
        foreach (array_keys($config) as $key) {
            if (!\in_array($key, self::KEYS, true)) {
                throw InvalidReputationRules::because(\sprintf('The rules have no key "%s".', mb_strimwidth(mb_scrub((string) $key, 'UTF-8'), 0, 80, '…', 'UTF-8')));
            }
        }

        $kinds = $config['kinds'] ?? null;

        if (!\is_array($kinds) || [] === $kinds) {
            throw InvalidReputationRules::because('The rules name their kinds of recognition under "kinds".');
        }

        if (\count($kinds) > self::MAX_KINDS) {
            throw InvalidReputationRules::because(\sprintf('The rules name 1 to %d kinds of recognition.', self::MAX_KINDS));
        }

        $read = [];

        foreach ($kinds as $name => $kind) {
            $read[] = self::kindFrom((string) $name, $kind);
        }

        return new self(
            $read,
            self::integer($config, 'starting_points', 1),
            self::integer($config, 'floor', 1),
            self::integer($config, 'daily_cap', 200),
            self::integer($config, 'serial_threshold', 5),
            self::timezone($config['timezone'] ?? 'UTC'),
        );
    }

    public function kind(string $name): RecognitionKind
    {
        return $this->kinds[$name] ?? throw InvalidReputation::unknownKind($name);
    }

    private static function kindFrom(string $name, mixed $kind): RecognitionKind
    {
        Identifier::kind($name);

        if (\is_int($kind)) {
            return new RecognitionKind($name, $kind);
        }

        if (!\is_array($kind)) {
            throw InvalidReputationRules::because(\sprintf('The kind "%s" gives its points, or a map of "points" and "capped".', $name));
        }

        foreach (array_keys($kind) as $key) {
            if (!\in_array($key, self::KIND_KEYS, true)) {
                throw InvalidReputationRules::because(\sprintf('The kind "%s" has no key "%s".', $name, mb_strimwidth(mb_scrub((string) $key, 'UTF-8'), 0, 80, '…', 'UTF-8')));
            }
        }

        $points = $kind['points'] ?? null;
        $capped = $kind['capped'] ?? true;

        if (!\is_int($points)) {
            throw InvalidReputationRules::because(\sprintf('The kind "%s" gives its "points" as a whole number.', $name));
        }

        if (!\is_bool($capped)) {
            throw InvalidReputationRules::because(\sprintf('The key "capped" of the kind "%s" is true or false.', $name));
        }

        return new RecognitionKind($name, $points, $capped);
    }

    /**
     * @param array<array-key, mixed> $config
     */
    private static function integer(array $config, string $key, int $default): int
    {
        $value = $config[$key] ?? $default;

        if (!\is_int($value)) {
            throw InvalidReputationRules::because(\sprintf('The key "%s" is a whole number.', $key));
        }

        return $value;
    }

    private static function timezone(mixed $name): DateTimeZone
    {
        if (!\is_string($name) || '' === $name || \strlen($name) > 64) {
            throw InvalidReputationRules::because('The key "timezone" names a time zone, such as "UTC" or "America/Toronto".');
        }

        try {
            return new DateTimeZone($name);
        } catch (DateInvalidTimeZoneException) {
            throw InvalidReputationRules::because(\sprintf('The time zone "%s" is unknown.', mb_strimwidth(mb_scrub($name, 'UTF-8'), 0, 64, '…', 'UTF-8')));
        }
    }
}
