<?php

declare(strict_types=1);

namespace Phil\TrustLevels;

use DateInterval;
use Phil\TrustLevels\Exception\InvalidTrustLadder;
use Phil\TrustLevels\Exception\InvalidTrustLevel;

/**
 * The levels of trust, from the entry level up, and the privileges each opens.
 *
 * The order of the list is the order of the levels: a level is above every level written before it. No number is
 * shown or kept; a privilege opens at a level and every level above it. The first level is where every member starts:
 * it asks for nothing and is never granted by hand.
 */
final readonly class TrustLadder
{
    public const int MAX_LEVELS = 16;

    public const int MAX_PRIVILEGES = 64;

    /** @var list<Level> */
    public array $levels;

    /** @var array<string, string> Privilege name => the lowest level that opens it */
    public array $privileges;

    public DateInterval $newcomerPeriod;

    public DateInterval $grace;

    /** @var array<string, int> */
    private array $ranks;

    /**
     * @param list<Level>           $levels         From the entry level up
     * @param array<string, string> $privileges     Privilege name => the lowest level that opens it
     * @param DateInterval|null     $newcomerPeriod How long a member is shown as new; three days when null
     * @param DateInterval|null     $grace          How long a level is kept once no longer met; thirty days when null
     */
    public function __construct(array $levels, array $privileges = [], ?DateInterval $newcomerPeriod = null, ?DateInterval $grace = null)
    {
        if ([] === $levels || \count($levels) > self::MAX_LEVELS) {
            throw InvalidTrustLadder::because(\sprintf('A ladder has 1 to %d levels.', self::MAX_LEVELS));
        }

        $ranks = [];

        foreach ($levels as $rank => $level) {
            if (isset($ranks[$level->name])) {
                throw InvalidTrustLadder::because(\sprintf('The ladder names the level "%s" twice.', $level->name));
            }

            $ranks[$level->name] = $rank;
        }

        if ($levels[0]->manual || [] !== $levels[0]->requires) {
            throw InvalidTrustLadder::because(\sprintf('The entry level "%s" is where every member starts: it asks for nothing and is not granted by hand.', $levels[0]->name));
        }

        if (\count($privileges) > self::MAX_PRIVILEGES) {
            throw InvalidTrustLadder::because(\sprintf('A ladder opens at most %d privileges.', self::MAX_PRIVILEGES));
        }

        foreach ($privileges as $privilege => $level) {
            Identifier::ladderName($privilege);

            if (!isset($ranks[$level])) {
                throw InvalidTrustLadder::because(\sprintf('The privilege "%s" opens at the level "%s", which the ladder does not have.', $privilege, $level));
            }
        }

        $this->levels = $levels;
        $this->privileges = $privileges;
        $this->ranks = $ranks;
        $this->newcomerPeriod = $newcomerPeriod ?? new DateInterval('P3D');
        $this->grace = $grace ?? new DateInterval('P30D');
    }

    /**
     * A ladder for a community: a new member posts text; links and images come after a day and one approved
     * contribution; groups after two weeks and ten; hiding a content and pseudonyms with regular recent activity, kept
     * with a margin and a month of grace; leaders are named by hand.
     */
    public static function default(): self
    {
        return new self(
            [
                new Level('newcomer'),
                new Level('basic', [Requirement::memberFor('P1D'), Requirement::atLeast('approved_contributions', 1)], []),
                new Level('member', [Requirement::memberFor('P14D'), Requirement::atLeast('approved_contributions', 10), Requirement::atMost('upheld_reports_90d', 0)], [Requirement::atMost('upheld_reports_90d', 2)]),
                new Level('regular', [Requirement::memberFor('P60D'), Requirement::atLeast('contributions_90d', 20), Requirement::atMost('upheld_reports_90d', 0)], [Requirement::atLeast('contributions_90d', 15), Requirement::atMost('upheld_reports_90d', 1)]),
                new Level('leader', manual: true),
            ],
            [
                Privilege::POST_LINKS => 'basic',
                Privilege::POST_IMAGES => 'basic',
                Privilege::CREATE_GROUP => 'member',
                Privilege::HIDE_CONTENT => 'regular',
                Privilege::PSEUDONYM => 'regular',
            ],
        );
    }

    /**
     * Reads a ladder from configuration, as a YAML or JSON file gives it:
     *
     *     newcomer_period: P3D
     *     grace: P30D
     *     levels:
     *       - { name: newcomer }
     *       - { name: basic, requires: { member_for: P1D, at_least: { approved_contributions: 1 } }, keeps: {} }
     *       - { name: leader, manual: true }
     *     privileges: { post_links: basic }
     *
     * @param array<array-key, mixed> $config
     */
    public static function fromArray(array $config): self
    {
        self::onlyKeys($config, ['levels', 'privileges', 'newcomer_period', 'grace'], 'The ladder');

        $levels = $config['levels'] ?? null;

        if (!\is_array($levels) || !array_is_list($levels)) {
            throw InvalidTrustLadder::because('The ladder lists its levels under "levels", from the entry level up.');
        }

        if (\count($levels) > self::MAX_LEVELS) {
            throw InvalidTrustLadder::because(\sprintf('A ladder has 1 to %d levels.', self::MAX_LEVELS));
        }

        $privileges = $config['privileges'] ?? [];

        if (!\is_array($privileges)) {
            throw InvalidTrustLadder::because('The privileges map each name to the lowest level that opens it.');
        }

        $opened = [];

        foreach ($privileges as $privilege => $level) {
            if (!\is_string($level)) {
                throw InvalidTrustLadder::because('The privileges map each name to the lowest level that opens it.');
            }

            $opened[Identifier::ladderName((string) $privilege)] = $level;
        }

        return new self(
            array_map(self::readLevel(...), $levels),
            $opened,
            self::readDuration($config, 'newcomer_period'),
            self::readDuration($config, 'grace'),
        );
    }

    public function entry(): Level
    {
        return $this->levels[0];
    }

    public function has(string $level): bool
    {
        return isset($this->ranks[$level]);
    }

    public function level(string $level): Level
    {
        return $this->levels[$this->rank($level)];
    }

    /**
     * Whether a level is the given one or above it.
     */
    public function isAtLeast(string $level, string $minimum): bool
    {
        return $this->rank($level) >= $this->rank($minimum);
    }

    public function above(string $level): ?Level
    {
        return $this->levels[$this->rank($level) + 1] ?? null;
    }

    public function below(string $level): ?Level
    {
        return $this->levels[$this->rank($level) - 1] ?? null;
    }

    /**
     * Whether the level opens the privilege. A privilege the ladder does not name opens at no level.
     */
    public function allows(string $level, string $privilege): bool
    {
        $minimum = $this->privileges[$privilege] ?? null;

        return null !== $minimum && $this->isAtLeast($level, $minimum);
    }

    public function minimumFor(string $privilege): ?string
    {
        return $this->privileges[$privilege] ?? null;
    }

    /**
     * The privileges the level opens, in the order of the configuration.
     *
     * @return list<string>
     */
    public function privilegesAt(string $level): array
    {
        $rank = $this->rank($level);
        $opened = [];

        foreach ($this->privileges as $privilege => $minimum) {
            if ($this->ranks[$minimum] <= $rank) {
                $opened[] = $privilege;
            }
        }

        return $opened;
    }

    public function graceOf(Level $level): DateInterval
    {
        return $level->grace ?? $this->grace;
    }

    private function rank(string $level): int
    {
        return $this->ranks[$level] ?? throw InvalidTrustLevel::unknownLevel($level);
    }

    private static function readLevel(mixed $config): Level
    {
        if (!\is_array($config)) {
            throw InvalidTrustLadder::because('Each level is a map with its "name".');
        }

        self::onlyKeys($config, ['name', 'requires', 'keeps', 'manual', 'grace'], 'A level');
        $name = $config['name'] ?? null;
        $manual = $config['manual'] ?? false;

        if (!\is_string($name) || !\is_bool($manual)) {
            throw InvalidTrustLadder::because('Each level is a map with its "name", and "manual" is true or false.');
        }

        return new Level(
            $name,
            self::readRequirements($config['requires'] ?? [], $name),
            \array_key_exists('keeps', $config) ? self::readRequirements($config['keeps'], $name) : null,
            $manual,
            self::readDuration($config, 'grace'),
        );
    }

    /**
     * @return list<Requirement>
     */
    private static function readRequirements(mixed $config, string $level): array
    {
        if (!\is_array($config)) {
            throw InvalidTrustLadder::because(\sprintf('The requirements of the level "%s" are a map.', $level));
        }

        self::onlyKeys($config, ['member_for', 'at_least', 'at_most'], \sprintf('The requirements of the level "%s"', $level));
        $requirements = [];

        if (\array_key_exists('member_for', $config)) {
            if (!\is_string($config['member_for'])) {
                throw InvalidTrustLadder::because('"member_for" is a duration in ISO 8601, as "P7D".');
            }

            $requirements[] = Requirement::memberFor($config['member_for']);
        }

        foreach (['at_least' => Requirement::atLeast(...), 'at_most' => Requirement::atMost(...)] as $key => $requirement) {
            $counts = $config[$key] ?? [];

            if (!\is_array($counts) || \count($counts) > Level::MAX_REQUIREMENTS) {
                throw InvalidTrustLadder::because(\sprintf('"%s" maps at most %d metrics to a count.', $key, Level::MAX_REQUIREMENTS));
            }

            foreach ($counts as $metric => $count) {
                if (!\is_int($count)) {
                    throw InvalidTrustLadder::because(\sprintf('"%s" maps each metric to a whole number.', $key));
                }

                $requirements[] = $requirement((string) $metric, $count);
            }
        }

        return $requirements;
    }

    /**
     * @param array<array-key, mixed> $config
     */
    private static function readDuration(array $config, string $key): ?DateInterval
    {
        if (!\array_key_exists($key, $config)) {
            return null;
        }

        if (!\is_string($config[$key])) {
            throw InvalidTrustLadder::because(\sprintf('"%s" is a duration in ISO 8601, as "P30D".', $key));
        }

        return Duration::of($config[$key]);
    }

    /**
     * @param array<array-key, mixed> $config
     * @param list<string>            $allowed
     */
    private static function onlyKeys(array $config, array $allowed, string $what): void
    {
        $unknown = array_diff(array_map(strval(...), array_keys($config)), $allowed);

        if ([] !== $unknown) {
            throw InvalidTrustLadder::because(\sprintf('%s takes only %s; "%s" is unknown.', $what, implode(', ', $allowed), mb_strimwidth(mb_scrub(reset($unknown), 'UTF-8'), 0, 40, '…', 'UTF-8')));
        }
    }
}
