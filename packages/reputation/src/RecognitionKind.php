<?php

declare(strict_types=1);

namespace Phil\Reputation;

use Phil\Reputation\Exception\InvalidReputationRules;

/**
 * A way peers recognize a contribution — found it helpful, accepted it as the answer, approved an edit — and the
 * points it earns its author. Points are positive only: no recognition takes reputation away.
 */
final readonly class RecognitionKind
{
    public const int MAX_POINTS = 1000;

    /**
     * @param bool $capped Whether the points count toward the daily cap; an accepted answer usually does not
     */
    public function __construct(
        public string $name,
        public int $points,
        public bool $capped = true,
    ) {
        Identifier::kind($name);

        if ($points < 1 || $points > self::MAX_POINTS) {
            throw InvalidReputationRules::because(\sprintf('The kind "%s" earns 1 to %d points.', $name, self::MAX_POINTS));
        }
    }
}
