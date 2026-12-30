<?php

declare(strict_types=1);

namespace Phil\CoursesBundle\Application\Import;

use DateTimeImmutable;
use DateTimeZone;
use Phil\CoursesBundle\Application\Courses;
use Phil\CoursesBundle\Application\Enrollments;
use Phil\CoursesBundle\Domain\Contract\EnrollmentRepository;
use Phil\CoursesBundle\Domain\Exception\CoursesException;
use Phil\CoursesBundle\Domain\Exception\InvalidCourse;
use Phil\CoursesBundle\Domain\Model\Activity;
use Phil\CoursesBundle\Domain\ValueObject\CourseId;
use Phil\CoursesBundle\Domain\ValueObject\LearnerId;
use Psr\Clock\ClockInterface;
use Throwable;

/**
 * Imports the results a previous platform exported for an imported course, row by row: the learner's stable
 * identifier, the identifier the item or unit had in its package, its SCORM status, a score out of a hundred and the
 * moment, in ISO 8601 or as a UTC date. The learner is enrolled when they are not; a row that cannot be read is
 * reported by its number and left out, the others imported. Each result is noted, so that a file imported again counts
 * only its new ones; the same line twice in one file is two results.
 */
final readonly class ResultImporter
{
    public const int MAX_ROWS = 100_000;

    private const array FORMATS = [\DATE_ATOM, 'Y-m-d\TH:i:s.vP', 'Y-m-d\TH:i:sP', 'Y-m-d H:i:s', 'Y-m-d\TH:i:s', '!Y-m-d'];

    public function __construct(
        private Courses $courses,
        private Enrollments $enrollments,
        private EnrollmentRepository $store,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param iterable<int, array{learner?: ?string, item?: ?string, status?: ?string, score?: ?string, date?: ?string}> $rows
     *
     * @return array{imported: int, repeated: int, refused: array<int, string>} the rows imported before, and the rows refused, by number, with the reason
     */
    public function import(CourseId $course, iterable $rows): array
    {
        $activities = [];

        foreach ($this->courses->outline($course)->activities() as $activity) {
            if (null !== $activity->source) {
                $activities[$activity->source] = $activity;
            }
        }

        $read = 0;
        $imported = 0;
        $repeated = 0;
        $seen = [];
        $refused = [];

        foreach ($rows as $number => $row) {
            if ($read++ >= self::MAX_ROWS) {
                $refused[$number] = \sprintf('Past %d rows, the rest is left out.', self::MAX_ROWS);

                break;
            }

            try {
                if ($this->row($course, $activities, $row, $seen)) {
                    ++$imported;
                } else {
                    ++$repeated;
                }
            } catch (CoursesException $coursesException) {
                $refused[$number] = $coursesException->getMessage();
            }
        }

        return ['imported' => $imported, 'repeated' => $repeated, 'refused' => $refused];
    }

    /**
     * @param array<string, Activity>                                                                     $activities
     * @param array{learner?: ?string, item?: ?string, status?: ?string, score?: ?string, date?: ?string} $row
     * @param array<string, string>                                                                       $seen       the last fingerprint of each result this file gave
     *
     * @return bool false when the result was imported before
     */
    private function row(CourseId $course, array $activities, array $row, array &$seen): bool
    {
        $status = $row['status'] ?? throw InvalidCourse::because('The line has no status.');
        $item = $row['item'] ?? '';
        $activity = $activities[$item] ?? throw InvalidCourse::because(\sprintf('No activity of the course comes from the item "%s".', mb_substr($item, 0, 120)));
        $outcome = ScormStatus::outcome($status, $row['score'] ?? null);
        $at = $this->moment($row['date'] ?? '');
        $enrollment = $this->enrollments->enroll($course, LearnerId::of(trim($row['learner'] ?? '')));

        if ($outcome->isEmpty()) {
            return true;
        }

        $result = [$enrollment->id->value, $activity->id->value, strtolower(trim($status)), $outcome->score?->scaled, $at?->getTimestamp()];
        $first = $this->fingerprint($result);
        // The same line twice in one file is two results: the second is known by the fingerprint of the first.
        $fingerprint = isset($seen[$first]) ? $this->fingerprint([$seen[$first]]) : $first;
        $seen[$first] = $fingerprint;

        if (!$this->store->claimImport($enrollment->id, $fingerprint, $this->clock->now())) {
            return false;
        }

        try {
            $this->enrollments->record($enrollment, $activity, $outcome, $at);
        } catch (Throwable $throwable) {
            $this->store->releaseImport($enrollment->id, $fingerprint);

            throw $throwable;
        }

        return true;
    }

    /**
     * @param list<float|int|string|null> $values
     */
    private function fingerprint(array $values): string
    {
        return hash('sha256', json_encode($values, \JSON_THROW_ON_ERROR));
    }

    private function moment(string $date): ?DateTimeImmutable
    {
        $date = trim($date);

        if ('' === $date) {
            return null;
        }

        foreach (self::FORMATS as $format) {
            $moment = DateTimeImmutable::createFromFormat($format, $date, new DateTimeZone('UTC'));

            // The last errors are false when the reading raised neither error nor warning, such as a day past the month.
            if (false !== $moment && false === DateTimeImmutable::getLastErrors()) {
                return $moment;
            }
        }

        throw InvalidCourse::because(\sprintf('"%s" is not a moment in ISO 8601.', mb_substr($date, 0, 40)));
    }
}
