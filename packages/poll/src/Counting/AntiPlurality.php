<?php

declare(strict_types=1);

namespace Phil\Poll\Counting;

use Override;
use Phil\Poll\BallotKind;
use Phil\Poll\Contract\CountingMethod;
use Phil\Poll\Exception\InvalidPoll;
use Phil\Poll\PollRules;
use Phil\Poll\Result;

/**
 * Ranked ballots counted by their last places: the option fewest ballots put last comes first, an option acceptable to
 * the most. A ballot gives a last place when its ranking is complete, or leaves out a single option, which is then
 * last; a shorter ranking does not say which option is last and gives none. The score is the count of last places;
 * ties share their place, for the group to settle.
 */
final readonly class AntiPlurality implements CountingMethod
{
    public const string NAME = 'anti_plurality';

    #[Override]
    public function name(): string
    {
        return self::NAME;
    }

    #[Override]
    public function supports(BallotKind $kind): bool
    {
        return BallotKind::Ranked === $kind;
    }

    #[Override]
    public function count(PollRules $rules, iterable $ballots): Result
    {
        if (!$this->supports($rules->kind)) {
            throw InvalidPoll::because('The anti-plurality count counts ranked ballots only.');
        }

        $index = Choices::index($rules);
        $options = \count($rules->options);
        $lastPlaces = array_fill(0, $options, 0);
        $counted = 0;
        $abstentions = 0;

        foreach ($ballots as $ballot) {
            ++$counted;

            if ($ballot->isAbstention()) {
                ++$abstentions;

                continue;
            }

            $ranked = Choices::indexes($ballot, $index);

            if (\count($ranked) === $options) {
                ++$lastPlaces[$ranked[$options - 1]];
            } elseif (\count($ranked) === $options - 1) {
                // The option left out is the index missing from the sum of all of them.
                ++$lastPlaces[intdiv($options * ($options - 1), 2) - array_sum($ranked)];
            }
        }

        return new Result(self::NAME, $counted, $abstentions, Places::of($rules->options, $lastPlaces, $lastPlaces));
    }
}
