<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Tests\Unit\Domain;

use Closure;
use DateTimeImmutable;
use Phil\LiveStreamBundle\Domain\Exception\InvalidQuestion;
use Phil\LiveStreamBundle\Domain\Model\QuestionBoard;
use Phil\LiveStreamBundle\Domain\Service\SimilarQuestions;
use Phil\LiveStreamBundle\Domain\ValueObject\Question;
use Phil\LiveStreamBundle\Domain\ValueObject\SimilarPair;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(QuestionBoard::class)]
#[CoversClass(Question::class)]
#[CoversClass(SimilarPair::class)]
#[CoversClass(InvalidQuestion::class)]
final class QuestionBoardTest extends TestCase
{
    public function testSimilarQuestionsAreProposedSideBySideAsWritten(): void
    {
        $board = $this->board();

        $pairs = $board->suggestions(new SimilarQuestions());

        self::assertEquals([
            new SimilarPair($this->question('q2'), $this->question('q4'), 100),
            new SimilarPair($this->question('q1'), $this->question('q3'), 97),
        ], $pairs);
        self::assertSame('Qui présente Léa ?', $pairs[0]->first->text);
        self::assertSame('Qui Léa présente ?', $pairs[0]->second->text);
    }

    public function testAPairAtTheThresholdIsProposed(): void
    {
        self::assertCount(2, self::board()->suggestions(new SimilarQuestions(97)));
        self::assertCount(1, self::board()->suggestions(new SimilarQuestions(98)));
    }

    public function testJoiningOneTurnAgainChangesNothing(): void
    {
        $board = self::board();
        $board->answerTogether('q1', 'q3');
        $board->markAnswered('q1');
        $board->answerTogether('q3', 'q1');

        self::assertSame([['q2'], ['q4'], ['q5']], self::turns($board));
    }

    public function testKeptApartInTheOrderOfTheBoard(): void
    {
        $board = self::board();
        $board->keepApart('q1', 'q3');

        self::assertSame([['q2', 'q4']], array_map(static fn (SimilarPair $pair): array => [$pair->first->id, $pair->second->id], $board->suggestions(new SimilarQuestions())));
    }

    public function testEqualScoresKeepTheOrderOfTheBoard(): void
    {
        $board = new QuestionBoard();
        $board->ask(new Question('a', 'salle douze', new DateTimeImmutable()));
        $board->ask(new Question('b', 'douze salle', new DateTimeImmutable()));
        $board->ask(new Question('c', 'Pause ?', new DateTimeImmutable()));
        $board->ask(new Question('d', 'pause', new DateTimeImmutable()));

        self::assertSame([['a', 'b'], ['c', 'd']], array_map(static fn (SimilarPair $pair): array => [$pair->first->id, $pair->second->id], $board->suggestions(new SimilarQuestions())));
    }

    public function testAnsweredTogetherTheyAreOneTurn(): void
    {
        $board = $this->board();
        $board->answerTogether('q3', 'q1');

        self::assertSame([['q1', 'q3'], ['q2'], ['q4'], ['q5']], $this->turns($board));
        self::assertSame(['q2'], array_map(static fn (SimilarPair $pair): string => $pair->first->id, $board->suggestions(new SimilarQuestions())));

        $board->answerTogether('q1', 'q3');
        self::assertSame([['q1', 'q3'], ['q2'], ['q4'], ['q5']], $this->turns($board));
    }

    public function testATurnJoinsAnother(): void
    {
        $board = $this->board();
        $board->answerTogether('q1', 'q3');
        $board->answerTogether('q5', 'q1');

        self::assertSame([['q1', 'q3', 'q5'], ['q2'], ['q4']], $this->turns($board));
    }

    /**
     * The moderator reads that one asks who presents Léa, the other whom Léa presents: two turns.
     */
    public function testKeptApartTheyAreNotProposedAgain(): void
    {
        $board = $this->board();
        $board->keepApart('q4', 'q2');

        self::assertSame([['q1', 'q3']], array_map(static fn (SimilarPair $pair): array => [$pair->first->id, $pair->second->id], $board->suggestions(new SimilarQuestions())));
        self::assertSame([['q1'], ['q2'], ['q3'], ['q4'], ['q5']], $this->turns($board));
    }

    public function testKeepingApartIsPerPair(): void
    {
        $board = $this->board();
        $board->keepApart('q2', 'q3');

        self::assertCount(2, $board->suggestions(new SimilarQuestions()));
    }

    public function testATurnIsAnsweredAsAWhole(): void
    {
        $board = $this->board();
        $board->answerTogether('q1', 'q3');
        $board->markAnswered('q3');

        self::assertSame([['q2'], ['q4'], ['q5']], $this->turns($board));
        self::assertCount(1, $board->suggestions(new SimilarQuestions()));

        $board->markAnswered('q2');
        self::assertSame([], $board->suggestions(new SimilarQuestions()));
    }

    public function testAnAnsweredQuestionJoinsNoTurn(): void
    {
        $board = $this->board();
        $board->markAnswered('q1');

        $this->expectExceptionObject(InvalidQuestion::because('An answered question joins no other turn.'));

        $board->answerTogether('q3', 'q1');
    }

    public function testAnOpenQuestionJoinsNoAnsweredTurn(): void
    {
        $board = $this->board();
        $board->markAnswered('q1');

        $this->expectException(InvalidQuestion::class);

        $board->answerTogether('q1', 'q3');
    }

    public function testTwoQuestionsOfOneTurnAreNotKeptApart(): void
    {
        $board = $this->board();
        $board->answerTogether('q1', 'q3');

        $this->expectExceptionObject(InvalidQuestion::because('Two questions answered together are not kept apart.'));

        $board->keepApart('q3', 'q1');
    }

    public function testAQuestionIsAskedOnce(): void
    {
        $board = $this->board();

        $this->expectExceptionObject(InvalidQuestion::because('The question "q1" is already on the board.'));

        $board->ask($this->question('q1'));
    }

    /**
     * @return iterable<string, array{Closure(QuestionBoard): void}>
     */
    public static function unknownQuestions(): iterable
    {
        yield 'answered' => [static fn (QuestionBoard $board) => $board->markAnswered('q9')];
        yield 'joined first' => [static fn (QuestionBoard $board) => $board->answerTogether('q9', 'q1')];
        yield 'joined second' => [static fn (QuestionBoard $board) => $board->answerTogether('q1', 'q9')];
        yield 'kept apart' => [static fn (QuestionBoard $board) => $board->keepApart('q1', 'q9')];
    }

    /**
     * @param Closure(QuestionBoard): void $decision
     */
    #[DataProvider('unknownQuestions')]
    public function testADecisionNamesQuestionsOfTheBoard(Closure $decision): void
    {
        $this->expectExceptionObject(InvalidQuestion::because('No question "q9" on the board.'));

        $decision($this->board());
    }

    public function testTheBoardIsBounded(): void
    {
        $board = new QuestionBoard();

        for ($index = 0; $index < QuestionBoard::MAX_QUESTIONS; ++$index) {
            $board->ask(new Question('q'.$index, 'Question '.$index, new DateTimeImmutable()));
        }

        self::assertCount(QuestionBoard::MAX_QUESTIONS, $board->openTurns());

        $this->expectExceptionObject(InvalidQuestion::because('A board holds 1000 questions at most.'));

        $board->ask(new Question('last', 'One more', new DateTimeImmutable()));
    }

    public function testAQuestionAsWritten(): void
    {
        $at = new DateTimeImmutable('2026-12-12T19:15:00-05:00');
        $question = new Question('q-1_A', "  Peut-on\n enregistrer ?  ", $at);

        self::assertSame('q-1_A', $question->id);
        self::assertSame('Peut-on enregistrer ?', $question->text);
        self::assertSame($at, $question->askedAt);
        self::assertSame(str_repeat('é', 500), new Question(str_repeat('a', 64), str_repeat('é', 500), $at)->text);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function badQuestions(): iterable
    {
        $id = 'A question identifier is 1 to 64 letters, digits, "-" or "_".';
        $text = 'A question is 1 to 500 characters of UTF-8.';

        yield 'an empty identifier' => ['', 'Why?', $id];
        yield 'a long identifier' => [str_repeat('a', 65), 'Why?', $id];
        yield 'an identifier with a newline after' => ["a\n", 'Why?', $id];
        yield 'an identifier with a dot' => ['a.b', 'Why?', $id];
        yield 'blank' => ['a', " \t", $text];
        yield 'too long' => ['a', str_repeat('é', 501), $text];
        yield 'not UTF-8' => ['a', "Caf\xE9", $text];
    }

    #[DataProvider('badQuestions')]
    public function testABadQuestion(string $id, string $text, string $message): void
    {
        $this->expectExceptionObject(InvalidQuestion::because($message));

        new Question($id, $text, new DateTimeImmutable());
    }

    private function board(): QuestionBoard
    {
        $board = new QuestionBoard();

        foreach (['q1', 'q2', 'q3', 'q4', 'q5'] as $id) {
            $board->ask($this->question($id));
        }

        return $board;
    }

    private function question(string $id): Question
    {
        return new Question($id, match ($id) {
            'q1' => 'Peut-on enregistrer cet atelier ?',
            'q2' => 'Qui présente Léa ?',
            'q3' => 'Cet atelier, peut-on l’enregistrer ?',
            'q4' => 'Qui Léa présente ?',
            default => 'Où sont les toilettes ?',
        }, new DateTimeImmutable('2026-12-12T19:1'.substr($id, 1).':00-05:00'));
    }

    /**
     * @return list<list<string>>
     */
    private function turns(QuestionBoard $board): array
    {
        return array_map(static fn (array $turn): array => array_map(static fn (Question $question): string => $question->id, $turn), $board->openTurns());
    }
}
