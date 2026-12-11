<?php

declare(strict_types=1);

namespace Phil\Assessment\Tests\Unit\Format;

use Phil\Assessment\Definition\Behaviour;
use Phil\Assessment\Exception\InvalidDocument;
use Phil\Assessment\Format\AssessmentDocument;
use Phil\Assessment\Format\AssessmentFormat;
use Phil\Assessment\Format\Fields;
use Phil\Assessment\Format\QuestionFormat;
use Phil\Assessment\Interaction\AnswerPattern;
use Phil\Assessment\Interaction\ChoiceInteraction;
use Phil\Assessment\Interaction\ClozeInteraction;
use Phil\Assessment\Interaction\EssayInteraction;
use Phil\Assessment\Interaction\Gap;
use Phil\Assessment\Interaction\MatchingInteraction;
use Phil\Assessment\Interaction\NumericInteraction;
use Phil\Assessment\Interaction\OrderingInteraction;
use Phil\Assessment\Interaction\PartialCreditReader;
use Phil\Assessment\Interaction\ShortAnswerInteraction;
use Phil\Assessment\Interaction\TrueFalseInteraction;
use Phil\Assessment\Question\Choice;
use Phil\Assessment\Question\PartialCredit;
use Phil\Assessment\Question\Question;
use Phil\Assessment\Score\Decimal;
use Phil\Assessment\Tests\Fixtures\Samples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AssessmentDocument::class)]
#[CoversClass(QuestionFormat::class)]
#[CoversClass(AssessmentFormat::class)]
#[CoversClass(Fields::class)]
#[CoversClass(InvalidDocument::class)]
#[CoversClass(PartialCreditReader::class)]
#[CoversClass(ChoiceInteraction::class)]
#[CoversClass(TrueFalseInteraction::class)]
#[CoversClass(ShortAnswerInteraction::class)]
#[CoversClass(NumericInteraction::class)]
#[CoversClass(MatchingInteraction::class)]
#[CoversClass(OrderingInteraction::class)]
#[CoversClass(ClozeInteraction::class)]
#[CoversClass(EssayInteraction::class)]
final class AssessmentDocumentTest extends TestCase
{
    public function testADocumentReadsBackTheSame(): void
    {
        $document = new AssessmentDocument(
            [Samples::stimulus()],
            Samples::all(),
            [
                Samples::assessment(Behaviour::deferred(true), passMark: '1.5'),
                Samples::assessment(Behaviour::interactive(4, Decimal::of('0.1')), timeLimit: null, passMark: null),
            ],
        );
        $json = $document->toJson();
        $read = AssessmentDocument::fromJson($json);

        self::assertSame($json, $read->toJson());
        self::assertEquals($document, $read);
        self::assertStringStartsWith("{\n    \"format\": \"phil-assessment/1\",", $json);
        self::assertStringEndsWith("}\n", $json);
        self::assertStringContainsString('"Les Misérables?"', str_replace('Who wrote ', '"', $json));
        self::assertStringContainsString('"pass_mark": "1.5"', $json);
    }

    public function testDefaultsAreFilledWhenFieldsAreLeftOut(): void
    {
        $document = AssessmentDocument::fromJson(json_encode(['format' => 'phil-assessment/1', 'questions' => [
            ['id' => 'q1', 'type' => 'single_choice', 'stem' => 'S', 'choices' => [['id' => 'a', 'text' => 'A'], ['id' => 'b', 'text' => 'B']], 'correct' => ['a']],
            ['id' => 'q2', 'type' => 'numeric', 'stem' => 'S', 'expected' => '2'],
            ['id' => 'q3', 'type' => 'short_answer', 'stem' => 'S', 'patterns' => [['pattern' => 'x']]],
            ['id' => 'q4', 'type' => 'essay', 'stem' => 'S'],
            ['id' => 'q5', 'type' => 'cloze', 'stem' => 'S', 'text' => '[[0]] [[1]]', 'gaps' => [['accepted' => ['a']], ['accepted' => ['b'], 'case_sensitive' => true]]],
        ], 'assessments' => [
            ['id' => 'a1', 'title' => 'A', 'items' => [['question' => 'q1', 'points' => '1']], 'behaviour' => ['mode' => 'interactive']],
        ]], \JSON_THROW_ON_ERROR));

        self::assertSame([], $document->stimuli);
        self::assertSame(1, $document->questions[0]->version);
        self::assertSame('', $document->questions[0]->feedback);
        self::assertNull($document->questions[0]->stimulus);
        self::assertSame([], $document->questions[0]->tags);
        self::assertSame(PartialCredit::AllOrNothing, $document->questions[0]->interaction->partialCredit());
        self::assertSame(['expected' => '2', 'tolerance' => '0'], $document->questions[1]->interaction->toArray());
        self::assertSame(['patterns' => [['pattern' => 'x', 'percent' => 100]], 'case_sensitive' => false, 'max_length' => 200, 'partial_credit' => 'all_or_nothing'], $document->questions[2]->interaction->toArray());
        self::assertSame(['max_length' => 10_000, 'guidance' => ''], $document->questions[3]->interaction->toArray());
        self::assertTrue($document->questions[4]->interaction->score($document->questions[4]->interaction->answer(['a', 'b']))->isFull());
        self::assertSame(3, $document->assessments[0]->behaviour->maxTries);
        self::assertSame('0', $document->assessments[0]->behaviour->penalty->toString());
        self::assertNull($document->assessments[0]->timeLimit);
        self::assertNull($document->assessments[0]->maxAttempts);
    }

    public function testMapsWrittenAsListsReadBackByTheirIndexes(): void
    {
        $question = new Question('m', 1, 'Match.', new MatchingInteraction(
            [new Choice('0', 'A'), new Choice('1', 'B')],
            [new Choice('x', 'X'), new Choice('y', 'Y')],
            ['0' => 'x', '1' => 'y'],
        ));
        $json = new AssessmentDocument([], [$question])->toJson();

        self::assertStringContainsString('"pairs": [', $json);
        self::assertEquals($question, AssessmentDocument::fromJson($json)->questions[0]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalid(): iterable
    {
        $question = ['id' => 'q', 'type' => 'true_false', 'stem' => 'S', 'correct' => true];

        yield 'not JSON' => ['{', 'The document is not JSON within a depth of 32.'];
        yield 'not an object' => ['"x"', 'document: must be an object'];
        yield 'another format' => ['{"format":"qti"}', 'document.format: is not phil-assessment/1'];
        yield 'questions not a list' => ['{"format":"phil-assessment/1","questions":{"a":1}}', 'document.questions: must be a list'];
        yield 'question not an object' => ['{"format":"phil-assessment/1","questions":[1]}', 'document.questions[0]: must be an object'];
        yield 'unknown type' => [self::document([[...$question, 'type' => 'hotspot']]), 'document.questions[0].type: is not a type of question'];
        yield 'missing stem' => [self::document([['id' => 'q', 'type' => 'true_false', 'correct' => true]]), 'document.questions[0].stem: must be a string'];
        yield 'missing truth' => [self::document([[...$question, 'correct' => 'yes']]), 'document.questions[0].correct: must be true or false'];
        yield 'broken rule' => [self::document([[...$question, 'id' => 'Q']]), 'document.questions[0]: The question identifier must be'];
        yield 'version not whole' => [self::document([[...$question, 'version' => '1']]), 'document.questions[0].version: must be a whole number'];
        yield 'tags not strings' => [self::document([[...$question, 'tags' => [1]]]), 'document.questions[0].tags[0]: must be a string'];
        yield 'unknown partial credit' => [self::document([['id' => 'q', 'type' => 'ordering', 'stem' => 'S', 'items' => [['id' => 'a', 'text' => 'A'], ['id' => 'b', 'text' => 'B']], 'partial_credit' => 'half']]), 'document.questions[0].partial_credit: is not a partial credit'];
        yield 'choice not an object' => [self::document([['id' => 'q', 'type' => 'ordering', 'stem' => 'S', 'items' => ['a', 'b']]]), 'document.questions[0].items[0]: must be an object'];
        yield 'decimal as a number' => [self::document([['id' => 'q', 'type' => 'numeric', 'stem' => 'S', 'expected' => 2]]), 'document.questions[0].expected: must be a string'];
        yield 'bad decimal' => [self::document([['id' => 'q', 'type' => 'numeric', 'stem' => 'S', 'expected' => '2e3']]), 'document.questions[0].expected: must be a decimal written as a string, such as "1.5"'];
        yield 'pairs not strings' => [self::document([['id' => 'q', 'type' => 'matching', 'stem' => 'S', 'premises' => [], 'targets' => [], 'pairs' => ['a' => 1]]]), 'document.questions[0].pairs.a: must be a string'];
        yield 'pairs not an object' => [self::document([['id' => 'q', 'type' => 'matching', 'stem' => 'S', 'premises' => [['id' => 'a', 'text' => 'A']], 'targets' => [], 'pairs' => 'x']]), 'document.questions[0].pairs: must be an object'];
        yield 'gap not an object' => [self::document([['id' => 'q', 'type' => 'cloze', 'stem' => 'S', 'text' => '[[a]]', 'gaps' => ['a' => 'x']]]), 'document.questions[0].gaps.a: must be an object'];
        yield 'case not a flag' => [self::document([['id' => 'q', 'type' => 'short_answer', 'stem' => 'S', 'patterns' => [['pattern' => 'x']], 'case_sensitive' => 'no']]), 'document.questions[0].case_sensitive: must be true or false'];
        yield 'pattern not an object' => [self::document([['id' => 'q', 'type' => 'short_answer', 'stem' => 'S', 'patterns' => ['x']]]), 'document.questions[0].patterns[0]: must be an object'];
        yield 'stimulus broken' => ['{"format":"phil-assessment/1","stimuli":[{"id":"s","text":""}]}', 'document.stimuli[0]: The text of a stimulus must be'];
        yield 'stimulus title' => ['{"format":"phil-assessment/1","stimuli":[{"id":"s","text":"t","title":1}]}', 'document.stimuli[0].title: must be a string'];
        yield 'mode unknown' => ['{"format":"phil-assessment/1","assessments":[{"id":"a","title":"A","items":[{"question":"q","points":"1"}],"behaviour":{"mode":"live"}}]}', 'document.assessments[0].behaviour.mode: is "deferred" or "interactive"'];
        yield 'behaviour missing' => ['{"format":"phil-assessment/1","assessments":[{"id":"a","title":"A","items":[{"question":"q","points":"1"}]}]}', 'document.assessments[0].behaviour: must be an object'];
        yield 'item not an object' => ['{"format":"phil-assessment/1","assessments":[{"id":"a","title":"A","items":["q"],"behaviour":{"mode":"deferred"}}]}', 'document.assessments[0].items[0]: must be an object'];
        yield 'assessment rule' => ['{"format":"phil-assessment/1","assessments":[{"id":"a","title":"A","items":[{"question":"q","points":"0"}],"behaviour":{"mode":"deferred"}}]}', 'document.assessments[0]: A question of an assessment is worth more than 0'];
        yield 'certainty not a flag' => ['{"format":"phil-assessment/1","assessments":[{"id":"a","title":"A","items":[{"question":"q","points":"1"}],"behaviour":{"mode":"deferred","certainty":1}}]}', 'document.assessments[0].behaviour.certainty: must be true or false'];
        yield 'too deep' => [str_repeat('[', 40).str_repeat(']', 40), 'The document is not JSON within a depth of 32.'];
    }

    #[DataProvider('invalid')]
    public function testAnInvalidDocumentNamesThePathOfItsFault(string $json, string $message): void
    {
        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessageIsOrContains($message);

        AssessmentDocument::fromJson($json);
    }

    public function testADocumentIsBounded(): void
    {
        try {
            AssessmentDocument::fromJson(str_repeat(' ', AssessmentDocument::MAX_BYTES + 1));
            self::fail('Too large.');
        } catch (InvalidDocument $invalidDocument) {
            self::assertSame('A document is 4194304 bytes at most.', $invalidDocument->getMessage());
        }

        try {
            AssessmentDocument::fromJson(str_repeat(' ', AssessmentDocument::MAX_BYTES));
            self::fail('Not JSON.');
        } catch (InvalidDocument $invalidDocument) {
            self::assertSame('The document is not JSON within a depth of 32.', $invalidDocument->getMessage(), 'a document of the largest size is read');
        }

        foreach (['stimuli', 'questions'] as $key) {
            try {
                AssessmentDocument::fromJson(json_encode(['format' => 'phil-assessment/1', $key => array_fill(0, 5000, 1)], \JSON_THROW_ON_ERROR));
                self::fail('Not '.$key);
            } catch (InvalidDocument $invalidDocument) {
                self::assertSame('document.'.$key.'[0]: must be an object', $invalidDocument->getMessage(), 'the largest number of '.$key.' is read');
            }
        }

        foreach (['stimuli' => 5001, 'questions' => 5001, 'assessments' => 201] as $key => $count) {
            try {
                AssessmentDocument::fromJson(json_encode(['format' => 'phil-assessment/1', $key => array_fill(0, $count, 1)], \JSON_THROW_ON_ERROR));
                self::fail('Too many '.$key);
            } catch (InvalidDocument $invalidDocument) {
                self::assertSame('A document holds 5000 stimuli, 5000 questions and 200 assessments at most.', $invalidDocument->getMessage());
            }
        }

        $this->expectExceptionMessageIsOrContains('document.assessments[199]: must be an object');

        AssessmentDocument::fromJson(json_encode(['format' => 'phil-assessment/1', 'assessments' => [...array_fill(0, 199, ['id' => 'a', 'title' => 'A', 'items' => [['question' => 'q', 'points' => '1']], 'behaviour' => ['mode' => 'deferred']]), 1]], \JSON_THROW_ON_ERROR));
    }

    public function testAStimulusIsWrittenWithEachOfItsFields(): void
    {
        $stimulus = QuestionFormat::stimulusFromArray(['id' => 's', 'text' => 'Text']);

        self::assertSame(1, $stimulus->version);
        self::assertSame(['id' => 's', 'version' => 1, 'title' => '', 'text' => 'Text'], QuestionFormat::stimulusToArray($stimulus));
    }

    public function testAnAccommodationReadsBackTheSame(): void
    {
        $accommodation = AssessmentFormat::accommodationFromArray(['person' => 'ada', 'extra_seconds' => 60]);

        self::assertSame(['person' => 'ada', 'extra_seconds' => 60, 'extra_tries' => 0], AssessmentFormat::accommodationToArray($accommodation));
        self::assertSame(['person' => 'ada', 'extra_seconds' => 0, 'extra_tries' => 2], AssessmentFormat::accommodationToArray(AssessmentFormat::accommodationFromArray(['person' => 'ada', 'extra_tries' => 2])));
        self::assertEquals($accommodation, AssessmentFormat::accommodationFromArray(AssessmentFormat::accommodationToArray($accommodation)));

        $this->expectExceptionMessageIsOrContains('accommodation: An accommodation gives 0 to 86400 extra seconds and 0 to 10 extra tries.');

        AssessmentFormat::accommodationFromArray(['person' => 'ada', 'extra_seconds' => -1]);
    }

    public function testEachInteractionReadsBackTheSame(): void
    {
        foreach ([
            new ChoiceInteraction([new Choice('a', 'A'), new Choice('b', 'B')], ['a', 'b'], true, PartialCredit::RightMinusWrong),
            new TrueFalseInteraction(false),
            new ShortAnswerInteraction([new AnswerPattern('x', 40)], true, 30, PartialCredit::PerPart),
            new NumericInteraction(Decimal::of('-1.5'), Decimal::of('0.5')),
            new OrderingInteraction([new Choice('a', 'A'), new Choice('b', 'B')], PartialCredit::PerPart),
            new ClozeInteraction('[[g]]', ['g' => new Gap(['x', 'y'], true)], PartialCredit::PerPart),
            new EssayInteraction(500, 'Guidance'),
        ] as $interaction) {
            $question = new Question('q', 3, 'Stem', $interaction, 'Feedback', 's', ['t']);

            self::assertEquals($question, QuestionFormat::fromArray(QuestionFormat::toArray($question)));
        }
    }

    /**
     * @param list<array<string, mixed>> $questions
     */
    private static function document(array $questions): string
    {
        return json_encode(['format' => 'phil-assessment/1', 'questions' => $questions], \JSON_THROW_ON_ERROR);
    }
}
