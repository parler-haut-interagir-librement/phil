<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Tests\Unit\Application;

use Phil\Assessment\Bank\InMemoryQuestionRepository;
use Phil\Assessment\Exception\AttemptRefused;
use Phil\Assessment\Exception\InvalidDocument;
use Phil\Assessment\Exception\UnknownQuestion;
use Phil\Assessment\Grading\QuestionStatistics;
use Phil\Assessment\Import\QuestionImportProfile;
use Phil\AssessmentBundle\Application\BankAdministration;
use Phil\AssessmentBundle\Application\Exception\AssessmentRefused;
use Phil\AssessmentBundle\Application\Marking;
use Phil\AssessmentBundle\Tests\Fixtures\Documents;
use Phil\AssessmentBundle\Tests\Fixtures\RefusingAttemptRepository;
use Phil\AssessmentBundle\Tests\Fixtures\Stage;
use Phil\ImportWizard\Exception\ImportWizardException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Marking::class)]
#[CoversClass(BankAdministration::class)]
final class MarkingAndBankTest extends TestCase
{
    public function testAnEssayIsMarkedByHandOnceTheAttemptEnded(): void
    {
        $stage = new Stage();
        $quiz = $stage->assessments->find('quiz');
        self::assertNotNull($quiz);
        $attempt = $stage->service->start($quiz, 'ada');
        $stage->service->answer($attempt->id, [8 => 'Light scatters.'], [], null, false);

        try {
            $stage->marking->mark($attempt->id, 8, '1', '', 'grace');
            self::fail('The attempt is open.');
        } catch (AttemptRefused $attemptRefused) {
            self::assertSame(AttemptRefused::NOT_ENDED, $attemptRefused->reason);
        }

        $stage->service->answer($attempt->id, [], [], null, true);

        foreach (['1.5', 'one', '-1'] as $mark) {
            try {
                $stage->marking->mark($attempt->id, 8, $mark, '', 'grace');
                self::fail('Out of range.');
            } catch (AttemptRefused $attemptRefused) {
                self::assertSame(AttemptRefused::MARK_OUT_OF_RANGE, $attemptRefused->reason);
            }
        }

        $stage->clock->modify('+1 hour');
        $marked = $stage->marking->mark($attempt->id, 8, ' 0,5 ', 'Short.', 'grace');

        self::assertSame('0.5', $marked->items[8]->manual?->mark->toString());
        self::assertSame('Short.', $marked->items[8]->manual->comment);
        self::assertSame('grace', $marked->items[8]->manual->marker);
        self::assertSame('2026-11-24 11:00:00', $marked->items[8]->manual->at->format('Y-m-d H:i:s'));
        self::assertSame('0.5', $stage->marking->grade($marked)->total->toString());
        self::assertSame('0.5', $stage->attempts->find($attempt->id)?->attempt->items[8]->manual?->mark->toString());

        $this->expectExceptionObject(new AssessmentRefused(AssessmentRefused::BUSY));

        $stage->marking->mark('missing', 8, '1', '', 'grace');
    }

    public function testAMarkIsWrittenAgainWhenTheAttemptChangedMeanwhile(): void
    {
        $stage = new Stage();
        $quiz = $stage->assessments->find('quiz');
        self::assertNotNull($quiz);
        $attempt = $stage->service->start($quiz, 'ada');
        $stage->service->answer($attempt->id, [8 => 'Light scatters.'], [], null, true);
        $repository = new RefusingAttemptRepository($stage->attempts);
        $marking = new Marking($repository, $stage->questions, $stage->clock);

        $repository->refusals = 2;
        self::assertSame('1', $marking->mark($attempt->id, 8, '1', '', 'grace')->items[8]->manual?->mark->toString(), 'the third write goes through');

        $repository->refusals = 3;

        try {
            $marking->mark($attempt->id, 8, '0.5', '', 'grace');
            self::fail('Busy.');
        } catch (AssessmentRefused $assessmentRefused) {
            self::assertSame(AssessmentRefused::BUSY, $assessmentRefused->reason);
        }

        $this->expectExceptionObject(UnknownQuestion::named('essay', 1));
        new Marking($stage->attempts, new InMemoryQuestionRepository(), $stage->clock)->mark($attempt->id, 8, '1', '', 'grace');
    }

    public function testTheEndedAttemptsAndTheStatistics(): void
    {
        $stage = new Stage();
        $drill = $stage->assessments->find('drill');
        self::assertNotNull($drill);

        foreach (['ada' => 'paris', 'bob' => 'lyon', 'cy' => 'paris', 'di' => 'lyon'] as $person => $answer) {
            $attempt = $stage->service->start($drill, $person);
            $stage->clock->modify('+1 second');
            $stage->service->answer($attempt->id, [$answer], [], null, true);
        }

        $open = $stage->service->start($drill, 'eve');
        $ended = $stage->marking->ended($drill);

        self::assertCount(4, $ended);
        self::assertSame('di', $ended[0]['attempt']->person);
        self::assertSame('0', $ended[0]['result']->total->toString());
        self::assertNotContains($open->id, array_map(static fn (array $row): string => $row['attempt']->id, $ended));

        $statistics = $stage->marking->statistics($ended);
        self::assertSame(['capital', 'pi'], array_map(static fn (QuestionStatistics $statistic): string => $statistic->question, $statistics));
        self::assertSame('0.5', $statistics[0]->facility->toString());
        self::assertSame('1', $statistics[0]->discrimination?->toString());
    }

    public function testTheStatisticsLeaveOutTheAttemptsWaitingForAMark(): void
    {
        $stage = new Stage();
        $quiz = $stage->assessments->find('quiz');
        self::assertNotNull($quiz);
        $attempt = $stage->service->start($quiz, 'ada');
        $stage->service->answer($attempt->id, [8 => 'Text'], [], null, true);

        self::assertSame([], $stage->marking->statistics($stage->marking->ended($quiz)));
    }

    public function testADocumentIsImportedAsNewVersions(): void
    {
        $stage = new Stage(false);
        $report = $stage->administration->importDocument(Documents::json());

        self::assertSame(['passage' => 1], $report['stimuli']);
        self::assertSame(1, $report['questions']['capital']);
        self::assertSame(['quiz', 'drill', 'sure'], $report['assessments']);

        $again = $stage->administration->importDocument(Documents::json('Changed?'));
        self::assertSame(2, $again['questions']['capital']);
        self::assertSame(1, $again['questions']['pi']);

        $changed = str_replace('"type":"true_false"', '"type":"essay"', Documents::json());

        try {
            $stage->administration->importDocument($changed);
            self::fail('A question of another type.');
        } catch (InvalidDocument $invalidDocument) {
            self::assertStringContainsString('a question of another type is another question', $invalidDocument->getMessage());
        }
    }

    public function testACsvFileIsPlannedThenImportedAsPreviewed(): void
    {
        $stage = new Stage();
        $csv = "question_id,type,stem,choices,correct\nnew,true_false,New?,,true\ncapital,single_choice,Capital now?,Paris|Lyon,1\n";
        $plan = $stage->administration->plan($csv);

        self::assertSame(1, $plan->creates());
        self::assertSame(1, $plan->updates());

        $result = $stage->administration->import($csv, $plan->fingerprint);
        self::assertSame(1, $result->created);
        self::assertSame(1, $result->updated);
        self::assertSame(2, $stage->questions->latest('capital')?->version);

        try {
            $stage->administration->import($csv."other,true_false,O?,,false\n", $plan->fingerprint);
            self::fail('The plan changed.');
        } catch (AssessmentRefused $assessmentRefused) {
            self::assertSame(AssessmentRefused::PLAN_CHANGED, $assessmentRefused->reason);
        }

        $this->expectException(ImportWizardException::class);

        $stage->administration->plan(str_repeat("a,b\n", 502));
    }

    public function testACsvFileHoldsFiveHundredRowsAtMost(): void
    {
        $stage = new Stage();
        $rows = "question_id,type,stem,correct\n";

        for ($row = 1; $row <= 500; ++$row) {
            $rows .= 'q'.$row.",true_false,Yes?,true\n";
        }

        self::assertSame(500, $stage->administration->plan($rows)->creates());

        $this->expectException(ImportWizardException::class);
        $stage->administration->plan($rows."q501,true_false,Yes?,true\n");
    }

    public function testACsvTextLargerThanOneMebibyteIsRefusedForItsSize(): void
    {
        $stage = new Stage();
        $header = "question_id,type,stem,correct\nq,true_false,Yes?,true\n";
        $padded = $header.str_repeat(' ', QuestionImportProfile::MAX_BYTES - \strlen($header));

        self::assertSame(1, $stage->administration->plan($padded)->creates());

        try {
            $stage->administration->plan($padded.' ');
            self::fail('The text is too large.');
        } catch (AssessmentRefused $assessmentRefused) {
            self::assertSame(AssessmentRefused::FILE_TOO_LARGE, $assessmentRefused->reason);
        }

        $this->expectExceptionObject(new AssessmentRefused(AssessmentRefused::FILE_TOO_LARGE));
        $stage->administration->import($padded.' ', 'any');
    }

    public function testAFileSentIsReadOneMebibyteAndOneByteAtMost(): void
    {
        $stage = new Stage();
        $small = $this->file("question_id,type,stem,correct\nq,true_false,Yes?,true\n");
        self::assertSame("question_id,type,stem,correct\nq,true_false,Yes?,true\n", $stage->administration->readFile($small));
        unlink($small);

        $path = $this->file(str_repeat('a', QuestionImportProfile::MAX_BYTES));
        self::assertSame(QuestionImportProfile::MAX_BYTES, \strlen($stage->administration->readFile($path)));

        file_put_contents($path, 'a', \FILE_APPEND);

        try {
            $stage->administration->readFile($path);
            self::fail('The file is too large.');
        } catch (AssessmentRefused $assessmentRefused) {
            self::assertSame(AssessmentRefused::FILE_TOO_LARGE, $assessmentRefused->reason);
        } finally {
            unlink($path);
        }

        $this->expectExceptionObject(new AssessmentRefused(AssessmentRefused::FILE_INCOMPLETE));
        $stage->administration->readFile($path);
    }

    public function testAFileOfEightMebibytesIsRefusedWithoutFillingTheMemory(): void
    {
        $stage = new Stage();
        $path = $this->file('');
        $handle = fopen($path, 'w');
        self::assertIsResource($handle);
        $chunk = str_repeat("q,true_false,Yes?,true\n", 4096);

        while (ftell($handle) < 8 * 1024 * 1024) {
            fwrite($handle, $chunk);
        }

        fclose($handle);
        unset($chunk);
        memory_reset_peak_usage();
        $before = memory_get_usage();

        try {
            $stage->administration->readFile($path);
            self::fail('The file is too large.');
        } catch (AssessmentRefused $assessmentRefused) {
            self::assertSame(AssessmentRefused::FILE_TOO_LARGE, $assessmentRefused->reason);
        } finally {
            unlink($path);
        }

        self::assertLessThan(4 * 1024 * 1024, memory_get_peak_usage() - $before);
    }

    public function testADirectoryIsNoFileSent(): void
    {
        $this->expectExceptionObject(new AssessmentRefused(AssessmentRefused::FILE_INCOMPLETE));

        new Stage()->administration->readFile(sys_get_temp_dir());
    }

    public function testAFileThatCannotBeReadIsNoFileSent(): void
    {
        $path = $this->file('question_id');
        chmod($path, 0o200);

        try {
            new Stage()->administration->readFile($path);
            self::fail('The file cannot be read.');
        } catch (AssessmentRefused $assessmentRefused) {
            self::assertSame(AssessmentRefused::FILE_INCOMPLETE, $assessmentRefused->reason);
        } finally {
            unlink($path);
        }
    }

    public function testADocumentWithoutStimuliStillReportsEachKind(): void
    {
        $report = new Stage()->administration->importDocument('{"format":"phil-assessment/1","stimuli":[],"questions":[],"assessments":[]}');

        self::assertSame(['questions' => [], 'stimuli' => [], 'assessments' => []], $report);
    }

    private function file(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'phil-assessment');
        self::assertIsString($path);
        file_put_contents($path, $content);

        return $path;
    }
}
