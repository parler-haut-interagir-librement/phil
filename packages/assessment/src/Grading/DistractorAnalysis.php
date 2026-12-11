<?php

declare(strict_types=1);

namespace Phil\Assessment\Grading;

use Phil\Assessment\Attempt\Attempt;
use Phil\Assessment\Bank\QuestionRepository;
use Phil\Assessment\Exception\UnknownQuestion;
use Phil\Assessment\Interaction\ChoiceInteraction;
use Phil\Assessment\Interaction\TrueFalseInteraction;
use Phil\Assessment\Question\Choice;
use Phil\Assessment\Score\Decimal;

/**
 * For each version of a choice or true-or-false question, which options the stronger and the weaker attempts chose,
 * read from attempts and changing nothing. An attempt's strength at a question is its total without that question's
 * mark, so that the question does not rank the attempts it is judged by. The groups are the 27 % of attempts at each
 * end, as for the discrimination, ties ordered by the attempt's identifier; no table below four attempts. Interactive
 * attempts count their first try: the later ones follow the feedback. A choice left out of an attempt's draw is
 * counted only among the attempts that were shown it.
 */
final class DistractorAnalysis
{
    private function __construct()
    {
    }

    /**
     * @param list<Attempt> $attempts
     *
     * @return list<DistractorTable> by question and version, in the order of their identifiers
     *
     * @throws UnknownQuestion when the bank lost a version an attempt showed
     */
    public static function of(array $attempts, QuestionRepository $questions): array
    {
        $grader = new Grader($questions);
        $answers = [];
        $shown = [];

        foreach ($attempts as $attempt) {
            $result = $grader->grade($attempt);

            foreach ($attempt->items as $position => $item) {
                // The grader has already refused a version the bank lost.
                $interaction = $questions->find($item->question, $item->version)?->interaction;

                if (!$interaction instanceof ChoiceInteraction && !$interaction instanceof TrueFalseInteraction) {
                    continue;
                }

                // Kept beside the key, which PHP turns into an integer for an identifier of digits alone.
                $shown[$item->question][$item->version] = [$item->question, $interaction];
                $answers[$item->question][$item->version][] = [
                    'rest' => $result->total->minus($result->items[$position]->mark ?? Decimal::zero())->millionths,
                    'attempt' => $attempt->id,
                    'chosen' => [] === $item->tries ? null : self::chosen($item->tries[0]->answer->value),
                    'shown' => $interaction instanceof ChoiceInteraction ? array_map(static fn (Choice $choice): string => $choice->id, $interaction->shown($attempt->seedFor($item->question))) : null,
                ];
            }
        }

        ksort($answers, \SORT_STRING);
        $tables = [];

        foreach ($answers as $question => $versions) {
            ksort($versions);

            foreach ($versions as $version => $ranked) {
                $count = \count($ranked);

                if ($count >= ItemStatistics::MINIMUM_ATTEMPTS) {
                    usort($ranked, static fn (array $a, array $b): int => [$b['rest'], $a['attempt']] <=> [$a['rest'], $b['attempt']]);
                    [$id, $interaction] = $shown[$question][$version];
                    $group = self::groupSize($count);
                    $upper = \array_slice($ranked, 0, $group);
                    $lower = \array_slice($ranked, $count - $group);
                    $choices = [];

                    foreach (self::options($interaction) as [$option, $correct]) {
                        $choices[] = new ChoiceCount($option->id, $option->text, $correct, self::chose($upper, $option->id), self::chose($lower, $option->id), self::saw($upper, $option->id), self::saw($lower, $option->id));
                    }

                    $tables[] = new DistractorTable($id, $version, $count, $group, $choices, self::omitted($upper), self::omitted($lower));
                }
            }
        }

        return $tables;
    }

    /**
     * The attempts in each group: 27 % of them, rounded half up.
     */
    public static function groupSize(int $attempts): int
    {
        return intdiv(27 * $attempts + 50, 100);
    }

    /**
     * @param string|list<string>|array<string, string> $value
     *
     * @return array<string>
     */
    private static function chosen(string|array $value): array
    {
        return \is_string($value) ? [$value] : $value;
    }

    /**
     * @return list<array{Choice, bool}>
     */
    private static function options(ChoiceInteraction|TrueFalseInteraction $interaction): array
    {
        if ($interaction instanceof TrueFalseInteraction) {
            return [[new Choice('true', 'true'), $interaction->correct], [new Choice('false', 'false'), !$interaction->correct]];
        }

        return array_map(static fn (Choice $choice): array => [$choice, \in_array($choice->id, $interaction->correct, true)], $interaction->choices);
    }

    /**
     * @param list<array{rest: int, attempt: string, chosen: ?array<string>, shown: ?list<string>}> $answers
     */
    private static function chose(array $answers, string $option): int
    {
        return \count(array_filter($answers, static fn (array $answer): bool => \in_array($option, $answer['chosen'] ?? [], true)));
    }

    /**
     * @param list<array{rest: int, attempt: string, chosen: ?array<string>, shown: ?list<string>}> $answers
     */
    private static function saw(array $answers, string $option): int
    {
        return \count(array_filter($answers, static fn (array $answer): bool => null === $answer['shown'] || \in_array($option, $answer['shown'], true)));
    }

    /**
     * @param list<array{rest: int, attempt: string, chosen: ?array<string>, shown: ?list<string>}> $answers
     */
    private static function omitted(array $answers): int
    {
        return \count(array_filter($answers, static fn (array $answer): bool => null === $answer['chosen']));
    }
}
