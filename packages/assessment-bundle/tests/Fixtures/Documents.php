<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Tests\Fixtures;

/**
 * A document of the exchange format for the tests: a stimulus, one question of each type, a deferred assessment with a
 * time limit and an interactive one.
 */
final class Documents
{
    private function __construct()
    {
    }

    public static function json(string $capitalStem = 'Which city is the capital of France?'): string
    {
        return json_encode([
            'format' => 'phil-assessment/1',
            'stimuli' => [['id' => 'passage', 'title' => 'The solar system', 'text' => 'The planets go round the Sun.']],
            'questions' => [
                ['id' => 'capital', 'type' => 'single_choice', 'stem' => $capitalStem, 'feedback' => 'Paris has been the capital since 987.', 'choices' => [['id' => 'paris', 'text' => 'Paris'], ['id' => 'lyon', 'text' => 'Lyon']], 'correct' => ['paris']],
                ['id' => 'author', 'type' => 'short_answer', 'stem' => 'Who wrote Les Misérables?', 'patterns' => [['pattern' => 'Victor Hugo']]],
                ['id' => 'pi', 'type' => 'numeric', 'stem' => 'Give pi to two decimals.', 'expected' => '3.14159', 'tolerance' => '0.01'],
                ['id' => 'order', 'type' => 'ordering', 'stem' => 'Put the planets in order from the Sun.', 'stimulus' => 'passage', 'items' => [['id' => 'mercury', 'text' => 'Mercury'], ['id' => 'venus', 'text' => 'Venus'], ['id' => 'earth', 'text' => 'Earth']]],
                ['id' => 'pairs', 'type' => 'matching', 'stem' => 'Match each planet to its moon count.', 'stimulus' => 'passage', 'premises' => [['id' => 'earth', 'text' => 'Earth'], ['id' => 'mars', 'text' => 'Mars']], 'targets' => [['id' => 'one', 'text' => 'One'], ['id' => 'two', 'text' => 'Two']], 'pairs' => ['earth' => 'one', 'mars' => 'two'], 'partial_credit' => 'per_part'],
                ['id' => 'cloze', 'type' => 'cloze', 'stem' => 'Fill the gap.', 'text' => 'The sky is [[colour]].', 'gaps' => ['colour' => ['accepted' => ['azurine']]]],
                ['id' => 'earth', 'type' => 'true_false', 'stem' => 'The Earth is round.', 'correct' => true],
                ['id' => 'primes', 'type' => 'multiple_choice', 'stem' => 'Which are prime?', 'choices' => [['id' => 'a', 'text' => 'Two'], ['id' => 'b', 'text' => 'Four'], ['id' => 'c', 'text' => 'Five']], 'correct' => ['a', 'c'], 'partial_credit' => 'right_minus_wrong'],
                ['id' => 'essay', 'type' => 'essay', 'stem' => 'Explain why the sky is blue.', 'guidance' => 'Expect Rayleigh scattering.'],
            ],
            'assessments' => [
                ['id' => 'quiz', 'title' => 'General knowledge', 'items' => array_map(static fn (string $id): array => ['question' => $id, 'points' => '1'], ['capital', 'author', 'pi', 'order', 'pairs', 'cloze', 'earth', 'primes', 'essay']), 'behaviour' => ['mode' => 'deferred'], 'time_limit' => 600, 'max_attempts' => 2, 'pass_mark' => '4'],
                ['id' => 'drill', 'title' => 'Drill', 'items' => [['question' => 'capital', 'points' => '2'], ['question' => 'pi', 'points' => '2']], 'behaviour' => ['mode' => 'interactive', 'max_tries' => 2, 'penalty' => '0.5']],
                ['id' => 'sure', 'title' => 'Sure', 'items' => [['question' => 'earth', 'points' => '1']], 'behaviour' => ['mode' => 'deferred', 'certainty' => true]],
            ],
        ], \JSON_THROW_ON_ERROR);
    }
}
