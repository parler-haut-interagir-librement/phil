<?php

declare(strict_types=1);

namespace Phil\Assessment\Tests\Unit\Interaction;

use Phil\Assessment\Exception\InvalidAnswer;
use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Format\Fields;
use Phil\Assessment\Interaction\MatchingInteraction;
use Phil\Assessment\Interaction\OrderingInteraction;
use Phil\Assessment\Interaction\TextMatch;
use Phil\Assessment\Question\Answer;
use Phil\Assessment\Question\Choice;
use Phil\Assessment\Question\PartialCredit;
use Phil\Assessment\Question\QuestionType;
use Phil\Assessment\Score\Step;
use Phil\Assessment\Tests\Fixtures\Samples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MatchingInteraction::class)]
#[CoversClass(OrderingInteraction::class)]
#[CoversClass(TextMatch::class)]
final class ArrangementInteractionsTest extends TestCase
{
    public function testAMatchingQuestionMarksEachPremise(): void
    {
        $interaction = Samples::matching()->interaction;

        self::assertSame(QuestionType::Matching, $interaction->type());
        self::assertSame(PartialCredit::PerPart, $interaction->partialCredit());
        self::assertTrue($interaction->score($interaction->answer(['fr' => 'paris', 'it' => 'rome', 'es' => 'madrid']))->isFull());

        $part = $interaction->score($interaction->answer(['fr' => 'paris', 'it' => 'madrid', 'es' => '']));
        self::assertSame('1/3', $part->share?->toString());
        self::assertEquals([new Step('matching.right', ['count' => 1, 'of' => 3])], $part->steps);
        self::assertSame(['fr' => 'paris', 'it' => 'madrid'], $interaction->answer(['fr' => 'paris', 'it' => 'madrid', 'xx' => 'rome'])->value);
        self::assertTrue($interaction->score($interaction->answer(['fr' => 'rome']))->share?->isZero());
    }

    public function testAMatchingQuestionAllOrNothing(): void
    {
        $interaction = new MatchingInteraction([new Choice('a', 'A'), new Choice('b', 'B')], [new Choice('x', 'X'), new Choice('y', 'Y')], ['a' => 'x', 'b' => 'y']);

        self::assertTrue($interaction->score(new Answer(['a' => 'x']))->share?->isZero());
        self::assertTrue($interaction->score(new Answer(['a' => 'x', 'b' => 'y']))->isFull());
    }

    public function testPremisesOfDigitsAreMatchedAsTheOthers(): void
    {
        $interaction = new MatchingInteraction([new Choice('1', 'A'), new Choice('2', 'B')], [new Choice('1', 'X'), new Choice('2', 'Y')], ['1' => '2', '2' => '1']);

        self::assertTrue($interaction->score($interaction->answer(['1' => '2', '2' => '1']))->isFull());
        self::assertTrue($interaction->score(new Answer(['2', '1']))->share?->isZero());
    }

    public function testAMatchingAnswerNamesTheTargets(): void
    {
        $interaction = Samples::matching()->interaction;

        foreach ([['fr' => 'berlin'], ['fr' => ['paris']], 'paris', ['fr' => '', 'it' => '']] as $input) {
            try {
                $interaction->answer($input);
                self::fail('Not pairs of the question.');
            } catch (InvalidAnswer $invalidAnswer) {
                self::assertContains($invalidAnswer->reason, ['answer.unknown_target', 'answer.not_pairs', 'answer.no_pair']);
            }
        }

        try {
            $interaction->answer('paris');
            self::fail('Not pairs.');
        } catch (InvalidAnswer $invalidAnswer) {
            self::assertSame('answer.not_pairs', $invalidAnswer->reason);
        }
    }

    public function testAMatchingQuestionHasTwoToThirtyPremisesAndTargets(): void
    {
        $choices = static fn (string $prefix, int $count): array => array_map(static fn (int $index): Choice => new Choice($prefix.$index, 'C'), range(1, $count));
        $pairs = static fn (int $count): array => array_combine(array_map(static fn (int $index): string => 'p'.$index, range(1, $count)), array_fill(0, $count, 't1'));

        self::assertCount(30, new MatchingInteraction($choices('p', 30), $choices('t', 30), $pairs(30))->pairs);

        $refused = [
            ['A question has 2 to 30 premises.', static fn (): MatchingInteraction => new MatchingInteraction($choices('p', 1), $choices('t', 2), $pairs(1))],
            ['A question has 2 to 30 premises.', static fn (): MatchingInteraction => new MatchingInteraction($choices('p', 31), $choices('t', 2), $pairs(31))],
            ['A question has 2 to 30 targets.', static fn (): MatchingInteraction => new MatchingInteraction($choices('p', 2), $choices('t', 31), $pairs(2))],
        ];

        foreach ($refused as [$message, $build]) {
            try {
                $build();
                self::fail($message);
            } catch (InvalidQuestion $invalidQuestion) {
                self::assertSame($message, $invalidQuestion->getMessage());
            }
        }
    }

    public function testTheScreenGetsTheTargetsInTheOrderOfTheSeed(): void
    {
        $interaction = Samples::matching()->interaction;
        $first = $interaction->presentation('attempt-1');

        self::assertSame($first, $interaction->presentation('attempt-1'));
        self::assertSame([['id' => 'fr', 'text' => 'France'], ['id' => 'it', 'text' => 'Italy'], ['id' => 'es', 'text' => 'Spain']], $first['premises']);
        self::assertIsArray($first['targets']);
        self::assertCount(4, $first['targets']);
        self::assertEqualsCanonicalizing(['paris', 'rome', 'madrid', 'lisbon'], array_column($first['targets'], 'id'));
        self::assertSame(['pairs' => ['fr' => 'paris', 'it' => 'rome', 'es' => 'madrid']], $interaction->solution());
        self::assertSame(['fr' => 'paris', 'it' => 'rome', 'es' => 'madrid'], $interaction->toArray()['pairs']);
        self::assertSame('per_part', $interaction->toArray()['partial_credit']);
        $targets = $interaction->toArray()['targets'];
        self::assertIsArray($targets);
        self::assertSame(['paris', 'rome', 'madrid', 'lisbon'], array_column($targets, 'id'));
        self::assertSame([['id' => 'fr', 'text' => 'France'], ['id' => 'it', 'text' => 'Italy'], ['id' => 'es', 'text' => 'Spain']], $interaction->toArray()['premises']);

        $orders = [];

        foreach (range(1, 20) as $seed) {
            $presented = $interaction->presentation('seed-'.$seed)['targets'];
            self::assertIsArray($presented);
            $orders[json_encode(array_column($presented, 'id'), \JSON_THROW_ON_ERROR)] = true;
        }

        self::assertGreaterThan(1, \count($orders));
    }

    public function testTheRulesOfAMatchingQuestion(): void
    {
        $premises = [new Choice('a', 'A'), new Choice('b', 'B')];
        $targets = [new Choice('x', 'X'), new Choice('y', 'Y')];

        foreach ([
            'a premise without a target' => static fn (): MatchingInteraction => new MatchingInteraction($premises, $targets, ['a' => 'x']),
            'an unknown premise' => static fn (): MatchingInteraction => new MatchingInteraction($premises, $targets, ['a' => 'x', 'b' => 'y', 'c' => 'x']),
            'an unknown target' => static fn (): MatchingInteraction => new MatchingInteraction($premises, $targets, ['a' => 'x', 'b' => 'z']),
            'partial credit' => static fn (): MatchingInteraction => new MatchingInteraction($premises, $targets, ['a' => 'x', 'b' => 'y'], PartialCredit::RightMinusWrong),
            'one target' => static fn (): MatchingInteraction => new MatchingInteraction($premises, [new Choice('x', 'X')], ['a' => 'x', 'b' => 'x']),
        ] as $case => $build) {
            try {
                $build();
                self::fail($case);
            } catch (InvalidQuestion $invalidQuestion) {
                self::assertNotSame('', $invalidQuestion->getMessage());
            }
        }

        self::assertCount(2, new MatchingInteraction($premises, $targets, ['b' => 'y', 'a' => 'y'])->pairs);

        $this->expectExceptionMessageIsOrContains('Each premise of a matching question is paired with one of its targets.');

        new MatchingInteraction($premises, $targets, ['a' => 'x']);
    }

    public function testAnOrderingQuestionMarksEachPosition(): void
    {
        $interaction = Samples::ordering()->interaction;

        self::assertSame(QuestionType::Ordering, $interaction->type());
        self::assertSame(PartialCredit::PerPart, $interaction->partialCredit());
        self::assertTrue($interaction->score($interaction->answer(['mercury', 'venus', 'earth', 'mars']))->isFull());

        $half = $interaction->score($interaction->answer(['mercury', 'venus', 'mars', 'earth']));
        self::assertSame('1/2', $half->share?->toString());
        self::assertEquals([new Step('ordering.right', ['count' => 2, 'of' => 4])], $half->steps);
        self::assertTrue($interaction->score($interaction->answer(['venus', 'mercury', 'mars', 'earth']))->share?->isZero());
        self::assertTrue(new OrderingInteraction([new Choice('a', 'A'), new Choice('b', 'B'), new Choice('c', 'C')])->score(new Answer(['a', 'c', 'b']))->share?->isZero());
        self::assertTrue(new OrderingInteraction([new Choice('a', 'A'), new Choice('b', 'B'), new Choice('c', 'C')])->score(new Answer(['a', 'b', 'c']))->isFull());
    }

    public function testAnOrderingQuestionMayMarkEachTransition(): void
    {
        $cycle = new OrderingInteraction([new Choice('write', 'Write'), new Choice('revise', 'Revise'), new Choice('print', 'Print'), new Choice('hand_out', 'Hand out')], PartialCredit::Transitions);

        $credit = $cycle->score(new Answer(['print', 'hand_out', 'write', 'revise']));
        self::assertSame('2/3', $credit->share?->toString());
        self::assertEquals([new Step('ordering.transitions', ['count' => 2, 'of' => 3, 'after' => '1,3'])], $credit->steps);

        self::assertTrue($cycle->score(new Answer(['write', 'revise', 'print', 'hand_out']))->isFull());
        self::assertEquals([new Step('ordering.transitions', ['count' => 0, 'of' => 3, 'after' => ''])], $cycle->score(new Answer(['hand_out', 'print', 'revise', 'write']))->steps);
        self::assertSame('1/3', $cycle->score(new Answer(['revise', 'print', 'write', 'hand_out']))->share?->toString());
        self::assertSame(PartialCredit::Transitions, OrderingInteraction::fromFields(new Fields($cycle->toArray(), 'question'))->partialCredit);
        self::assertTrue(new OrderingInteraction([new Choice('a', 'A'), new Choice('b', 'B')], PartialCredit::Transitions)->score(new Answer(['b', 'a']))->share?->isZero());
    }

    public function testAnOrderingAnswerHoldsEveryItemOnce(): void
    {
        $interaction = Samples::ordering()->interaction;

        foreach ([['mercury', 'venus', 'earth'], ['mercury', 'venus', 'earth', 'earth'], ['mercury', 'venus', 'earth', 'mars', 'pluto'], ['m' => 'mercury'], 'mercury', ['mercury', 'venus', 'earth', 4]] as $input) {
            try {
                $interaction->answer($input);
                self::fail('Not an order.');
            } catch (InvalidAnswer $invalidAnswer) {
                self::assertSame('answer.not_an_order', $invalidAnswer->reason);
            }
        }
    }

    public function testTheScreenNeverShowsTheRightOrder(): void
    {
        $interaction = new OrderingInteraction([new Choice('a', 'A'), new Choice('b', 'B')]);

        foreach (range(1, 40) as $seed) {
            $presented = $interaction->presentation('seed-'.$seed);
            self::assertSame([['id' => 'b', 'text' => 'B'], ['id' => 'a', 'text' => 'A']], $presented['items']);
        }

        $planets = Samples::ordering()->interaction;

        foreach (range(1, 40) as $seed) {
            $items = $planets->presentation('seed-'.$seed)['items'];
            self::assertIsArray($items);
            self::assertNotSame(['mercury', 'venus', 'earth', 'mars'], array_column($items, 'id'));
            self::assertEqualsCanonicalizing(['mercury', 'venus', 'earth', 'mars'], array_column($items, 'id'));
            self::assertSame($items, $planets->presentation('seed-'.$seed)['items']);
        }

        self::assertSame(['order' => ['mercury', 'venus', 'earth', 'mars']], $planets->solution());
        self::assertSame('per_part', $planets->toArray()['partial_credit']);
        self::assertSame([['id' => 'mercury', 'text' => 'Mercury'], ['id' => 'venus', 'text' => 'Venus'], ['id' => 'earth', 'text' => 'Earth'], ['id' => 'mars', 'text' => 'Mars']], $planets->toArray()['items']);
    }

    public function testTheShuffleFollowsTheSeedAndKeepsDigits(): void
    {
        self::assertSame(TextMatch::shuffle(['1', '2', '3'], 's'), TextMatch::shuffle(['3', '1', '2'], 's'));
        self::assertContainsOnlyString(TextMatch::shuffle(['1', '2', '3'], 's'));
        self::assertEqualsCanonicalizing(['1', '2', '3'], TextMatch::shuffle(['1', '2', '3'], 's'));
        // The order of a seed is part of what an attempt stored: it never changes from one version to the next.
        self::assertSame(['b', 'a', 'e', 'd', 'f', 'c'], TextMatch::shuffle(['a', 'b', 'c', 'd', 'e', 'f'], 'seed'));
        self::assertSame(['f', 'e', 'c', 'b', 'd', 'a'], TextMatch::shuffle(['a', 'b', 'c', 'd', 'e', 'f'], "seed\0"));
    }

    public function testTheRulesOfAnOrderingQuestion(): void
    {
        $this->expectExceptionMessageIsOrContains('An ordering question does not share its points as "right_minus_wrong".');

        new OrderingInteraction([new Choice('a', 'A'), new Choice('b', 'B')], PartialCredit::RightMinusWrong);
    }

    public function testAnOrderingQuestionHasTwoToThirtyItems(): void
    {
        self::assertCount(30, new OrderingInteraction(array_map(static fn (int $index): Choice => new Choice('i'.$index, 'I'), range(1, 30)))->items);

        $this->expectExceptionMessageIsOrContains('A question has 2 to 30 items.');

        new OrderingInteraction(array_map(static fn (int $index): Choice => new Choice('i'.$index, 'I'), range(1, 31)));
    }
}
