<?php

declare(strict_types=1);

namespace Phil\Competencies;

use Phil\Competencies\Exception\InvalidScale;

/**
 * The ordered levels a competency is rated on, from the lowest to the highest: from 2 to 20 levels with distinct codes,
 * the proficient ones at the top. A level is reached by any level at or above it.
 */
final readonly class Scale
{
    public const int MIN_LEVELS = 2;

    public const int MAX_LEVELS = 20;

    /** @var list<ScaleLevel> */
    public array $levels;

    /** @var array<string, int> the position of each level by its code */
    private array $ranks;

    private ScaleLevel $firstProficient;

    /**
     * @param list<ScaleLevel> $levels from the lowest to the highest
     */
    public function __construct(
        public string $id,
        array $levels,
    ) {
        $problem = Text::identifierProblem($id);

        if (null !== $problem) {
            throw InvalidScale::because(\sprintf('its identifier %s', $problem));
        }

        if (\count($levels) < self::MIN_LEVELS || \count($levels) > self::MAX_LEVELS) {
            throw InvalidScale::because(\sprintf('the scale "%s" holds %d levels; a scale holds from %d to %d', $id, \count($levels), self::MIN_LEVELS, self::MAX_LEVELS));
        }

        $ranks = [];
        $firstProficient = null;

        foreach ($levels as $rank => $level) {
            if (isset($ranks[$level->code])) {
                throw InvalidScale::because(\sprintf('the scale "%s" holds the level "%s" twice', $id, $level->code));
            }

            if ($level->proficient) {
                $firstProficient ??= $level;
            } elseif ($firstProficient instanceof ScaleLevel) {
                throw InvalidScale::because(\sprintf('the level "%s" of the scale "%s" is not proficient but above a proficient one; the proficient levels are the highest', $level->code, $id));
            }

            $ranks[$level->code] = $rank;
        }

        if (!$firstProficient instanceof ScaleLevel) {
            throw InvalidScale::because(\sprintf('the scale "%s" has no proficient level', $id));
        }

        $this->levels = $levels;
        $this->ranks = $ranks;
        $this->firstProficient = $firstProficient;
    }

    /**
     * Two levels: `not-yet`, then `proficient`.
     */
    public static function binary(): self
    {
        return new self('binary', [
            new ScaleLevel('not-yet', 'Not yet proficient'),
            new ScaleLevel('proficient', 'Proficient', true),
        ]);
    }

    public function has(string $code): bool
    {
        return isset($this->ranks[$code]);
    }

    public function level(string $code): ScaleLevel
    {
        return $this->levels[$this->rankOf($code)];
    }

    /**
     * The position of a level, 0 for the lowest.
     *
     * @throws InvalidScale when the scale does not hold the level
     */
    public function rankOf(string $code): int
    {
        return $this->ranks[$code] ?? throw InvalidScale::unknownLevel($this->id, $code);
    }

    public function isProficient(string $code): bool
    {
        return $this->level($code)->proficient;
    }

    /**
     * The lowest proficient level: the level a competency made proficient by its children reaches.
     */
    public function firstProficient(): ScaleLevel
    {
        return $this->firstProficient;
    }

    /**
     * Whether a person rated at `$level` reaches `$required`: the same level or a higher one.
     */
    public function reaches(string $level, string $required): bool
    {
        return $this->rankOf($level) >= $this->rankOf($required);
    }
}
