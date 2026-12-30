<?php

declare(strict_types=1);

namespace Phil\CoursesBundle\Tests\Unit\Import;

use LogicException;
use Override;
use Phil\CoursesBundle\Application\Enrollments;
use Phil\CoursesBundle\Application\Import\ResultImporter;
use Phil\CoursesBundle\Application\Import\ScormStatus;
use Phil\CoursesBundle\Domain\Exception\InvalidCourse;
use Phil\CoursesBundle\Domain\Model\Progress;
use Phil\CoursesBundle\Domain\ValueObject\CourseId;
use Phil\CoursesBundle\Domain\ValueObject\LearnerId;
use Phil\CoursesBundle\Infrastructure\Console\ImportResultsCommand;
use Phil\CoursesBundle\Tests\Unit\Fixture\EnrollmentsDecorator;
use Phil\CoursesBundle\Tests\Unit\Fixture\Packages;
use Phil\CoursesBundle\Tests\Unit\Fixture\Store;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;

#[CoversClass(ScormStatus::class)]
#[CoversClass(ResultImporter::class)]
#[CoversClass(ImportResultsCommand::class)]
final class ResultsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, ?string, bool, ?bool, ?float}>
     */
    public static function statuses(): iterable
    {
        yield 'passed' => ['passed', '85', false, true, 0.85];
        yield 'failed' => ['Failed', '40.5', false, false, 0.405];
        yield 'completed' => ['completed', null, true, null, null];
        yield 'incomplete' => ['incomplete', '', false, null, null];
        yield 'browsed' => ['browsed', null, false, null, null];
        yield 'not attempted' => ['not attempted', null, false, null, null];
        yield 'not_attempted' => ['not_attempted', null, false, null, null];
        yield 'unknown' => ['unknown', null, false, null, null];
        yield '2004 pair' => ['completed+passed', '100', true, true, 1.0];
        yield '2004 failed' => [' completed + failed ', '0', true, false, 0.0];
        yield 'empty' => ['', null, false, null, null];
    }

    #[DataProvider('statuses')]
    public function testAStatusOfScormIsRead(string $status, ?string $score, bool $completed, ?bool $success, ?float $scaled): void
    {
        $outcome = ScormStatus::outcome($status, $score);

        self::assertSame($completed, $outcome->completed);
        self::assertSame($success, $outcome->success);
        self::assertSame($scaled, $outcome->score?->scaled);
    }

    public function testAWrongStatusOrScoreIsRefused(): void
    {
        foreach ([['done', null, '"done" is not a status SCORM writes.'], ['passed', 'high', 'A score is a number out of a hundred.'], ['passed', '101', 'A score out of a hundred is between 0 and 100.']] as [$status, $score, $message]) {
            try {
                ScormStatus::outcome($status, $score);
                self::fail('The status is accepted.');
            } catch (InvalidCourse $invalidCourse) {
                self::assertSame($message, $invalidCourse->getMessage());
            }
        }
    }

    public function testTheResultsOfAnotherPlatformAreImported(): void
    {
        $store = new Store();
        $course = $store->importer->import(Packages::zip(Packages::scorm12Files()))->course;

        $result = $store->results->import($course, [
            2 => ['learner' => 'ada', 'item' => 'intro', 'status' => 'completed', 'score' => '', 'date' => '2025-06-01T09:30:00-04:00'],
            3 => ['learner' => 'ada', 'item' => 'saws', 'status' => 'passed', 'score' => '90', 'date' => '2025-06-02'],
            4 => ['learner' => 'bob', 'item' => 'outro', 'status' => 'incomplete'],
            5 => ['learner' => 'cy', 'item' => 'missing', 'status' => 'passed'],
            6 => ['learner' => 'cy@example.org', 'item' => 'intro', 'status' => 'passed'],
            7 => ['learner' => 'cy', 'item' => 'intro', 'status' => 'passed', 'date' => 'yesterday'],
            8 => ['learner' => 'cy', 'item' => 'intro', 'status' => 'passed', 'date' => '2025-02-30'],
            9 => ['learner' => 'dee', 'item' => 'intro', 'status' => 'completed', 'date' => '2025-06-03 10:00:00'],
            10 => ['learner' => 'eve', 'item' => 'intro', 'status' => 'completed', 'date' => '2025-06-03T10:00:00.250+02:00'],
            11 => ['learner' => 'fay', 'item' => 'intro', 'status' => 'completed', 'date' => '2025-06-03T10:00:00'],
        ]);

        self::assertSame(6, $result['imported']);
        self::assertSame([5, 6, 7, 8], array_keys($result['refused']));
        self::assertSame('No activity of the course comes from the item "missing".', $result['refused'][5]);
        self::assertStringStartsWith('A learner identifier', $result['refused'][6]);
        self::assertSame('"yesterday" is not a moment in ISO 8601.', $result['refused'][7]);
        self::assertSame('"2025-02-30" is not a moment in ISO 8601.', $result['refused'][8]);

        $ada = $store->enrollments->of($course, LearnerId::of('ada'));
        self::assertNotNull($ada);
        $progresses = $store->enrollments->progresses($ada);
        $activities = [];

        foreach ($store->courses->outline($course)->activities() as $activity) {
            $activities[(string) $activity->source] = $activity->id->value;
        }

        self::assertSame('2025-06-01T13:30:00+00:00', $progresses[$activities['intro']]->satisfiedAt?->format(\DATE_ATOM));
        self::assertTrue($progresses[$activities['saws']]->success);
        self::assertSame(0.9, $progresses[$activities['saws']]->score?->scaled);
        self::assertSame('2025-06-02T00:00:00+00:00', $progresses[$activities['saws']]->updatedAt->format(\DATE_ATOM));
        $bob = $store->enrollments->of($course, LearnerId::of('bob'));
        self::assertNotNull($bob);
        self::assertSame([], $store->enrollments->progresses($bob));
        self::assertSame('2025-06-03T10:00:00+00:00', array_first($store->enrollments->progresses($store->enrollments->of($course, LearnerId::of('dee')) ?? $ada))?->updatedAt->format(\DATE_ATOM));
        self::assertSame('2025-06-03T08:00:00+00:00', array_first($store->enrollments->progresses($store->enrollments->of($course, LearnerId::of('eve')) ?? $ada))?->updatedAt->format(\DATE_ATOM));
        self::assertSame('2025-06-03T10:00:00+00:00', array_first($store->enrollments->progresses($store->enrollments->of($course, LearnerId::of('fay')) ?? $ada))?->updatedAt->format(\DATE_ATOM));
    }

    public function testAResultWithoutADateIsOfNow(): void
    {
        $store = new Store();
        $course = $store->importer->import(Packages::zip(Packages::scorm12Files()))->course;

        self::assertSame(1, $store->results->import($course, [['learner' => 'ada', 'item' => 'intro', 'status' => 'completed']])['imported']);
        $ada = $store->enrollments->of($course, LearnerId::of('ada'));
        self::assertNotNull($ada);
        self::assertSame('2026-11-13T10:00:00+00:00', array_first($store->enrollments->progresses($ada))?->updatedAt->format(\DATE_ATOM));
    }

    public function testAFileImportedAgainCountsNothingTwice(): void
    {
        $store = new Store();
        $course = $store->importer->import(Packages::zip(Packages::scorm12Files()))->course;
        $failed = ['learner' => 'ada', 'item' => 'saws', 'status' => 'failed', 'score' => '40', 'date' => '2025-06-02T09:00:00-04:00'];
        $rows = [2 => $failed, 3 => $failed, 4 => ['learner' => 'bob'] + $failed];
        $failures = static fn (string $learner): int => array_first($store->enrollments->progresses($store->enrollments->of($course, LearnerId::of($learner)) ?? throw new LogicException('Not enrolled.')))->failures ?? 0;

        self::assertSame(['imported' => 3, 'repeated' => 0, 'refused' => []], $store->results->import($course, $rows));
        self::assertSame([2, 1], [$failures('ada'), $failures('bob')], 'The same line twice is two results.');

        // The same moment and status written otherwise, and a line that is new.
        $rows[2] = ['status' => ' FAILED ', 'date' => '2025-06-02T13:00:00+00:00'] + $failed;
        $rows[5] = ['date' => '2025-06-03'] + $failed;
        self::assertSame(['imported' => 1, 'repeated' => 3, 'refused' => []], $store->results->import($course, $rows));
        self::assertSame([3, 1], [$failures('ada'), $failures('bob')]);
    }

    public function testTheSameResultOfTwoLearnersIsOneOfEach(): void
    {
        $store = new Store();
        $course = $store->importer->import(Packages::zip(Packages::scorm12Files()))->course;
        $row = ['item' => 'saws', 'status' => 'failed', 'score' => '40', 'date' => '2025-06-02'];
        $store->results->import($course, [2 => ['learner' => 'ada'] + $row, 3 => ['learner' => 'bob'] + $row]);

        self::assertSame(['imported' => 0, 'repeated' => 1, 'refused' => []], $store->results->import($course, [2 => ['learner' => 'bob'] + $row]));
    }

    public function testAResultThatCouldNotBeKeptIsImportedByTheNextFile(): void
    {
        $store = new Store();
        $course = $store->importer->import(Packages::zip(Packages::scorm12Files()))->course;
        $refusing = new class($store->enrollmentStore) extends EnrollmentsDecorator {
            public bool $down = true;

            #[Override]
            public function saveProgress(Progress $progress): void
            {
                if ($this->down) {
                    throw InvalidCourse::because('The database is down.');
                }

                parent::saveProgress($progress);
            }
        };
        $importer = new ResultImporter($store->courses, new Enrollments($store->courseStore, $refusing, $store->clock), $refusing, $store->clock);
        $rows = [2 => ['learner' => 'ada', 'item' => 'intro', 'status' => 'completed']];

        self::assertSame([2 => 'The database is down.'], $importer->import($course, $rows)['refused']);
        $refusing->down = false;
        self::assertSame(['imported' => 1, 'repeated' => 0, 'refused' => []], $importer->import($course, $rows));
    }

    public function testALineWithoutAStatusEnrollsNobody(): void
    {
        $store = new Store();
        $course = $store->importer->import(Packages::zip(Packages::scorm12Files()))->course;

        self::assertSame(['imported' => 0, 'repeated' => 0, 'refused' => [2 => 'The line has no status.', 3 => 'The line has no status.']], $store->results->import($course, [2 => ['learner' => 'ada', 'item' => 'intro'], 3 => ['learner' => 'ada', 'item' => 'intro', 'status' => null]]));
        self::assertNull($store->enrollments->of($course, LearnerId::of('ada')));
        self::assertSame(1, $store->results->import($course, [2 => ['learner' => 'ada', 'item' => 'intro', 'status' => '']])['imported']);
    }

    /**
     * @param list<string> $said
     */
    #[TestWith(["item,status\nintro,passed\n", ['The first line lacks the column "learner"', 'it reads: item, status.']])]
    #[TestWith(["learner,status\nada,passed\n", ['The first line lacks the column "item"']])]
    #[TestWith(["learner,item\nada,intro\n", ['The first line lacks the column "status"']])]
    #[TestWith(["learner,item,status,Status,status\nada,intro,passed,,failed\n", ['The first line names the column "status" twice.']])]
    #[TestWith(["learner,item,status,date,date\nada,intro,passed,,\n", ['The first line names the column "date" twice.']])]
    #[TestWith(["learner;item;status\nada;intro;passed\n", ['The first line lacks the column "learner"', 'it reads: learner;item;status.']])]
    #[TestWith(['', ['The file is empty: its first line names the columns.']])]
    public function testAFileWhoseFirstLineIsNotUnderstoodEnrollsNobody(string $csv, array $said): void
    {
        $store = new Store();
        $course = $store->importer->import(Packages::zip(Packages::scorm12Files()))->course;
        [$status, $display] = $this->command($store, $course, $csv);

        self::assertSame(Command::FAILURE, $status);

        foreach ($said as $words) {
            self::assertStringContainsString($words, $display);
        }

        self::assertNull($store->enrollments->of($course, LearnerId::of('ada')));
    }

    public function testAFileOfExcelIsReadAndAnotherColumnIsLeft(): void
    {
        $store = new Store();
        $course = $store->importer->import(Packages::zip(Packages::scorm12Files()))->course;

        foreach (["\u{FEFF}learner,item,status,office\nada,intro,completed,North\n", "\u{FEFF}\"learner\",item,status\nbob,intro,completed\n"] as $csv) {
            [$status, $display] = $this->command($store, $course, $csv);
            self::assertSame(Command::SUCCESS, $status, $display);
            self::assertStringNotContainsString('imported before', $display);
        }

        self::assertCount(1, $store->enrollments->progresses($store->enrollments->of($course, LearnerId::of('bob')) ?? throw new LogicException('Not enrolled.')));
        [$status, $display] = $this->command($store, $course, "learner,item,status\nada,intro,completed\n");
        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('0 results imported.', $display);
        self::assertStringContainsString('1 results left: they were imported before.', $display);
        [$status, $display] = $this->command($store, $course, "learner,item,status\ncy,intro\n");
        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('Line 2: The line has no status.', $display);
    }

    public function testTheCellsAreTrimmedAndALongFirstLineIsCut(): void
    {
        $store = new Store();
        $course = $store->importer->import(Packages::zip(Packages::scorm12Files()))->course;
        [$status, $display] = $this->command($store, $course, " learner , item , status \n ada , intro , completed \n");
        self::assertSame(Command::SUCCESS, $status, $display);
        self::assertNotNull($store->enrollments->of($course, LearnerId::of('ada')));

        $display = $this->command($store, $course, str_repeat('a', 250)."\n")[1];
        self::assertStringContainsString('itreads:'.str_repeat('a', 199).'…', str_replace(' ', '', $display));
        self::assertStringNotContainsString('The file cannot be read', $display);
    }

    public function testAFileThatCannotBeOpenedIsSaidSo(): void
    {
        $store = new Store();
        $output = new BufferedOutput();

        self::assertSame(Command::FAILURE, new ImportResultsCommand($store->results)(new SymfonyStyle(new ArrayInput([]), $output), $store->courses->create('C')->id->value, '/nowhere/results.csv'));
        self::assertStringContainsString('The file cannot be read:', $output->fetch());
    }

    public function testTwoResultsGivenTwiceAreFour(): void
    {
        $store = new Store();
        $course = $store->importer->import(Packages::zip(Packages::scorm12Files()))->course;
        $first = ['learner' => 'ada', 'item' => 'saws', 'status' => 'failed', 'score' => '40', 'date' => '2025-06-02'];
        $second = ['date' => '2025-06-03'] + $first;

        self::assertSame(['imported' => 4, 'repeated' => 0, 'refused' => []], $store->results->import($course, [2 => $first, 3 => $first, 4 => $second, 5 => $second]));
    }

    public function testTheRowsAreBounded(): void
    {
        $store = new Store();
        $course = $store->importer->import(Packages::zip(Packages::scorm12Files()))->course;
        $rows = (static function (): iterable {
            for ($index = 1; $index <= ResultImporter::MAX_ROWS + 5; ++$index) {
                yield $index => ['learner' => 'ada', 'item' => 'missing'];
            }
        })();

        $result = $store->results->import($course, $rows);

        self::assertSame(0, $result['imported']);
        self::assertCount(ResultImporter::MAX_ROWS + 1, $result['refused']);
        self::assertSame('Past 100000 rows, the rest is left out.', $result['refused'][ResultImporter::MAX_ROWS + 1]);
    }

    /**
     * @return array{int, string} the exit code and what is said, on one line
     */
    private function command(Store $store, CourseId $course, string $csv): array
    {
        $file = tempnam(sys_get_temp_dir(), 'phil-courses-results-');
        self::assertIsString($file);
        file_put_contents($file, $csv);
        $output = new BufferedOutput();

        try {
            $status = new ImportResultsCommand($store->results)(new SymfonyStyle(new ArrayInput([]), $output), $course->value, $file);
        } finally {
            unlink($file);
        }

        return [$status, (string) preg_replace('/\s+/', ' ', $output->fetch())];
    }
}
