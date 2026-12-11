<?php

declare(strict_types=1);

namespace Phil\Assessment\Tests\Unit\Import;

use Phil\Assessment\Bank\InMemoryQuestionRepository;
use Phil\Assessment\Bank\QuestionBank;
use Phil\Assessment\Exception\InvalidRow;
use Phil\Assessment\Import\QuestionImportProfile;
use Phil\Assessment\Import\QuestionImportTarget;
use Phil\Assessment\Import\QuestionRowRule;
use Phil\Assessment\Import\QuestionRows;
use Phil\Assessment\Interaction\TrueFalseInteraction;
use Phil\Assessment\Question\Question;
use Phil\Assessment\Question\QuestionType;
use Phil\ImportWizard\Csv\CsvRowSource;
use Phil\ImportWizard\Exception\SourceRefused;
use Phil\ImportWizard\Import\Batch;
use Phil\ImportWizard\Import\Importer;
use Phil\ImportWizard\Output\RejectedRowsFile;
use Phil\ImportWizard\Plan\ImportPlanner;
use Phil\ImportWizard\Plan\NaturalKey;
use Phil\ImportWizard\Plan\PlannedRow;
use Phil\ImportWizard\Plan\RowAction;
use Phil\ImportWizard\Profile\Column;
use Phil\ImportWizard\Profile\ImportProfile;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(QuestionImportProfile::class)]
#[CoversClass(QuestionImportTarget::class)]
#[CoversClass(QuestionRowRule::class)]
#[CoversClass(QuestionRows::class)]
#[CoversClass(InvalidRow::class)]
final class QuestionImportTest extends TestCase
{
    private const string FILE = <<<'CSV'
        question_id,type,stem,choices,correct,tolerance,partial_credit,case_sensitive,feedback,stimulus,tags
        capital,single_choice,Capital of France?,Paris|Lyon|Nice,1,,,,Since 987.,,geography|europe
        primes,multiple_choice,Which are prime?,2|3|4|5,1|2|4,,right_minus_wrong,,,,
        earth,true_false,The Earth is round.,,vrai,,,,,,
        author,short_answer,Who wrote it?,,Victor Hugo|*Hugo=50,,per_part,no,,,
        pi,numeric,Pi to two places?,,"3,14",0.01,,,,,
        pairs,matching,Match them.,France = Paris|Italy = Rome|Spain = Madrid,,,per_part,,,passage,
        order,ordering,Order the planets.,Mercury|Venus|Earth,,,,,,passage,
        cloze,cloze,The [[1]] sky over [[2]].,,blue;azure|Paris,,per_part,yes,,,
        essay,essay,Explain.,,Look for scattering.,,,,,,
        CSV;

    public function testTheDryRunPreviewsEachRowThenTheBankKeepsTheQuestions(): void
    {
        $repository = new InMemoryQuestionRepository();
        $target = new QuestionImportTarget(new QuestionBank($repository));
        $plan = new ImportPlanner()->plan(CsvRowSource::fromString(self::FILE), QuestionImportProfile::profile(), $target);

        self::assertSame(9, $plan->creates());
        self::assertSame(0, $plan->refusals());

        $result = new Importer()->commit($plan, $target, $plan->fingerprint);

        self::assertSame(9, $result->created);
        self::assertSame([], $result->rejections);

        $capital = $repository->latest('capital');
        self::assertNotNull($capital);
        self::assertSame(QuestionType::SingleChoice, $capital->type());
        self::assertSame(['geography', 'europe'], $capital->tags);
        self::assertSame('Since 987.', $capital->feedback);
        self::assertTrue($capital->interaction->score($capital->interaction->answer('1'))->isFull());

        $primes = $repository->latest('primes');
        self::assertNotNull($primes);
        self::assertSame('2/3', $primes->interaction->score($primes->interaction->answer(['1', '2']))->share?->toString());

        $earth = $repository->latest('earth');
        self::assertNotNull($earth);
        self::assertEquals(new TrueFalseInteraction(true), $earth->interaction);

        $author = $repository->latest('author');
        self::assertNotNull($author);
        self::assertSame('1/2', $author->interaction->score($author->interaction->answer('V. Hugo'))->share?->toString());
        self::assertTrue($author->interaction->score($author->interaction->answer('victor hugo'))->isFull());

        $pi = $repository->latest('pi');
        self::assertNotNull($pi);
        self::assertSame(['expected' => '3.14', 'tolerance' => '0.01'], $pi->interaction->toArray());

        $pairs = $repository->latest('pairs');
        self::assertNotNull($pairs);
        self::assertSame('passage', $pairs->stimulus);
        self::assertTrue($pairs->interaction->score($pairs->interaction->answer(['1' => '1', '2' => '2', '3' => '3']))->isFull());
        self::assertSame([['id' => '1', 'text' => 'Paris'], ['id' => '2', 'text' => 'Rome'], ['id' => '3', 'text' => 'Madrid']], $pairs->interaction->toArray()['targets']);

        $order = $repository->latest('order');
        self::assertNotNull($order);
        self::assertTrue($order->interaction->score($order->interaction->answer(['1', '2', '3']))->isFull());

        $cloze = $repository->latest('cloze');
        self::assertNotNull($cloze);
        self::assertTrue($cloze->interaction->score($cloze->interaction->answer(['1' => 'azure', '2' => 'Paris']))->isFull());
        self::assertSame('1/2', $cloze->interaction->score($cloze->interaction->answer(['1' => 'blue', '2' => 'paris']))->share?->toString());

        $essay = $repository->latest('essay');
        self::assertNotNull($essay);
        self::assertSame(['max_length' => 10_000, 'guidance' => 'Look for scattering.'], $essay->interaction->toArray());
    }

    public function testACorrectedRowBecomesTheNextVersionAndAnUnchangedOneAddsNothing(): void
    {
        $repository = new InMemoryQuestionRepository();
        $target = new QuestionImportTarget(new QuestionBank($repository));
        $planner = new ImportPlanner();
        $importer = new Importer();
        $importer->commit($planner->plan(CsvRowSource::fromString(self::FILE), QuestionImportProfile::profile(), $target), $target);

        $corrected = str_replace('Capital of France?', 'Which city is the capital of France?', self::FILE);
        $plan = $planner->plan(CsvRowSource::fromString($corrected), QuestionImportProfile::profile(), $target);

        self::assertSame(9, $plan->updates());

        $importer->commit($plan, $target);

        self::assertSame(2, $repository->latest('capital')?->version);
        self::assertSame('Capital of France?', $repository->find('capital', 1)?->stem);
        self::assertSame(1, $repository->latest('primes')?->version);
    }

    public function testARowThatIsNotAQuestionIsRefusedInThePreviewWithItsCell(): void
    {
        $file = <<<'CSV'
            id,type,question,options,answer,margin
            ok,true_false,Fine.,,true,
            one,single_choice,Two right?,A|B,1|2,
            far,single_choice,Unknown?,A|B,3,
            tf,true_false,Yes?,,maybe,
            num,numeric,Number?,,abc,
            tol,numeric,Number?,,2,x
            pair,matching,Pairs?,A-B|C = D,,
            gap,cloze,No gap.,,x,
            bad,essay,  ,,,
            mixed,single_choice,Long?,A|B,1,
            CSV;
        $file = str_replace('mixed,single_choice,Long?,A|B,1,', 'mixed,single_choice,Long?,'.str_repeat('a', 1001).'|B,1,', $file);

        $repository = new InMemoryQuestionRepository();
        $target = new QuestionImportTarget(new QuestionBank($repository));
        $plan = new ImportPlanner()->plan(CsvRowSource::fromString($file), QuestionImportProfile::profile(), $target);

        self::assertSame(1, $plan->creates());

        $errors = [];

        foreach ($plan->rejections as $rejection) {
            $errors[$rejection->line] = $plan->describe($rejection->errors[0]);
        }

        self::assertSame([
            3 => 'correct: is refused — A single choice has exactly one right choice.',
            4 => 'correct: is refused — The right choices are distinct choices of the question, one at least.',
            5 => 'correct: is refused — A true or false question is answered "true" or "false".',
            6 => 'correct: is refused — This is not a decimal of at most 9 digits before the point and 6 after it.',
            7 => 'tolerance: is not a decimal number',
            8 => 'choices: is refused — Each pair of a matching question is written "premise = target".',
            9 => 'correct: is refused — Each of the 1 to 30 gaps of a cloze question is written once in its text as [[id]], and declared.',
            10 => 'stem: is required',
            11 => 'choices: is refused — The text of a choice must be non-empty and 1000 characters at most.',
        ], array_map(static fn (string $message): string => str_replace(['answer:', 'options:', 'question:', 'margin:'], ['correct:', 'choices:', 'stem:', 'tolerance:'], $message), $errors));

        $rejected = RejectedRowsFile::csv($plan);
        self::assertStringContainsString('import_line', $rejected);
        self::assertStringContainsString('A single choice has exactly one right choice.', $rejected);
    }

    public function testTheRowRuleOnItsOwn(): void
    {
        $rule = QuestionRowRule::fromArray([]);

        self::assertSame('assessment-question', QuestionRowRule::name());
        self::assertSame([], $rule->toArray());
        self::assertSame([], $rule->check(['question_id' => 'q', 'type' => 'true_false', 'stem' => 'S', 'correct' => 'false']));

        $errors = $rule->check(['question_id' => 'q', 'type' => 'hotspot', 'stem' => 'S']);
        self::assertSame('type', $errors[0]->column);
        self::assertSame('This is not a type of question.', $errors[0]->detail);

        self::assertSame('partial_credit', $rule->check(['question_id' => 'q', 'type' => 'true_false', 'stem' => 'S', 'correct' => 'true', 'partial_credit' => 'half'])[0]->column);
        self::assertSame('correct', $rule->check(['question_id' => 'q', 'type' => 'ordering', 'stem' => 'S', 'choices' => 'A|B', 'partial_credit' => 'right_minus_wrong'])[0]->column);
        self::assertNull($rule->check(['question_id' => 'Q', 'type' => 'true_false', 'stem' => 'S', 'correct' => 'true'])[0]->column);
        self::assertSame('choices', $rule->check(['question_id' => 'q', 'type' => 'ordering', 'stem' => 'S', 'choices' => 'A'])[0]->column);
        self::assertSame('choices', $rule->check(['question_id' => 'q', 'type' => 'matching', 'stem' => 'S', 'choices' => 'A = B'])[0]->column);
        self::assertSame([], $rule->check(['question_id' => 'q', 'type' => 'true_false', 'stem' => 'S', 'correct' => 'FAUX', 'case_sensitive' => true, 'tags' => ' a | | b ']));
    }

    public function testTheRowsReadEachCellAsTheQuestionNeedsIt(): void
    {
        $question = QuestionRows::question(['question_id' => ' q ', 'type' => 'matching', 'stem' => 'S', 'choices' => 'A = X|B = X|C = Y', 'tags' => 'a| b ', 'stimulus' => '']);

        self::assertSame('q', $question->id);
        self::assertSame(['a', 'b'], $question->tags);
        self::assertNull($question->stimulus);
        self::assertSame(['1' => '1', '2' => '1', '3' => '2'], $question->interaction->toArray()['pairs']);
        self::assertSame([['id' => '1', 'text' => 'X'], ['id' => '2', 'text' => 'Y']], $question->interaction->toArray()['targets']);

        $short = QuestionRows::question(['question_id' => 'q', 'type' => 'short_answer', 'stem' => 'S', 'correct' => 'NaCl', 'case_sensitive' => true]);
        self::assertTrue($short->interaction->toArray()['case_sensitive']);

        $numeric = QuestionRows::question(['question_id' => 'q', 'type' => 'numeric', 'stem' => 'S', 'correct' => '2']);
        self::assertSame(['expected' => '2', 'tolerance' => '0'], $numeric->interaction->toArray());

        $cloze = QuestionRows::question(['question_id' => 'q', 'type' => 'cloze', 'stem' => '[[1]]', 'correct' => ' a ; ;b ']);
        self::assertSame(['1' => ['accepted' => ['a', 'b'], 'case_sensitive' => false]], $cloze->interaction->toArray()['gaps']);
    }

    public function testTheTargetAnswersForItsTypeOnly(): void
    {
        $repository = new InMemoryQuestionRepository();
        $repository->add(new Question('known', 1, 'S', new TrueFalseInteraction(true)));

        $target = new QuestionImportTarget(new QuestionBank($repository));

        self::assertSame('assessment-question', $target->type());
        self::assertEquals([new NaturalKey(['known'])], $target->existing('assessment-question', [new NaturalKey(['new']), new NaturalKey(['known'])]));
        self::assertSame([], $target->existing('person', [new NaturalKey(['known'])]));
    }

    public function testTheTargetRefusesEachRowThatIsNotAQuestion(): void
    {
        $target = new QuestionImportTarget(new QuestionBank(new InMemoryQuestionRepository()));
        $row = static fn (int $line, array $values): PlannedRow => new PlannedRow($line, RowAction::Create, new NaturalKey(['q'.$line]), $values, [], []);
        $refused = $target->write(new Batch('assessment-question', 1, [
            $row(2, ['question_id' => 'q2', 'type' => 'hotspot', 'stem' => 'S']),
            $row(3, ['question_id' => 'q3', 'type' => 'true_false', 'stem' => 'S', 'correct' => 'true']),
            $row(4, ['question_id' => 'q4', 'type' => 'true_false', 'stem' => 'S', 'correct' => 'maybe']),
        ]));

        self::assertSame([2, 4], array_keys($refused));
        self::assertSame('type', $refused[2][0]->column);
        self::assertSame('This is not a type of question.', $refused[2][0]->detail);
        self::assertSame('correct', $refused[4][0]->column);
    }

    public function testTheBankRefusesAQuestionOfAnotherType(): void
    {
        $repository = new InMemoryQuestionRepository();
        $repository->add(new Question('capital', 1, 'S', new TrueFalseInteraction(true)));

        $target = new QuestionImportTarget(new QuestionBank($repository));
        $plan = new ImportPlanner()->plan(CsvRowSource::fromString(self::FILE), QuestionImportProfile::profile(), $target);
        $result = new Importer()->commit($plan, $target);

        self::assertCount(1, $result->rejections);
        self::assertSame(2, $result->rejections[0]->line);
        self::assertSame('type', $result->rejections[0]->errors[0]->column);
        self::assertSame('The bank holds this question with another type: a question of another type is another question.', $result->rejections[0]->errors[0]->detail);
    }

    public function testTheProfileReadsTheUsualHeadersAndReadsBackTheSame(): void
    {
        $profile = QuestionImportProfile::profile();

        self::assertSame('assessment-question', $profile->type);
        self::assertSame(['question_id'], $profile->naturalKey);
        self::assertSame(['question_id', 'type', 'stem', 'choices', 'correct', 'tolerance', 'unit', 'equivalent_units', 'draw', 'partial_credit', 'case_sensitive', 'feedback', 'stimulus', 'tags'], array_map(static fn (Column $column): string => $column->name, $profile->columns));
        self::assertEquals($profile, ImportProfile::fromJson($profile->toJson(), [QuestionRowRule::class]));
        // Every column as a template and a mapping read it: its type, whether it is required, its headers and bounds.
        self::assertJsonStringEqualsJsonFile(\dirname(__DIR__, 2).'/Fixtures/question-import-profile.json', $profile->toJson());

        $plan = new ImportPlanner()->plan(CsvRowSource::fromString("identifiant;type de question;énoncé;bonne réponse\nq;true_false;Oui?;vrai\n"), $profile, new QuestionImportTarget(new QuestionBank(new InMemoryQuestionRepository())));

        self::assertSame(1, $plan->creates());
        self::assertSame(RowAction::Create, $plan->preview()[0]->action);
    }

    public function testTheFileIsReadWithinTheBoundsOfAFileOfQuestions(): void
    {
        $limits = QuestionImportProfile::limits();

        self::assertSame(1024 * 1024, $limits->maxBytes);
        self::assertSame(500, $limits->maxRows);
        self::assertSame(32, $limits->maxColumns);

        $rows = "question_id,type,stem,correct\n".str_repeat("q,true_false,Yes?,true\n", 500);

        self::assertCount(500, iterator_to_array(CsvRowSource::fromString($rows, limits: $limits)->rows(), false));

        $this->expectException(SourceRefused::class);
        iterator_to_array(CsvRowSource::fromString($rows."q,true_false,Yes?,true\n", limits: $limits)->rows(), false);
    }
}
