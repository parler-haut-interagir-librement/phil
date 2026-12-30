<?php

declare(strict_types=1);

namespace Phil\CoursesBundle\Infrastructure\Console;

use Generator;
use Phil\CoursesBundle\Application\Import\ResultImporter;
use Phil\CoursesBundle\Domain\Exception\CoursesException;
use Phil\CoursesBundle\Domain\Exception\InvalidCourse;
use Phil\CoursesBundle\Domain\ValueObject\CourseId;
use SplFileObject;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

/**
 * `phil:courses:import-results`: imports the results another platform exported for an imported course, from a CSV
 * file whose first line names the columns `learner`, `item`, `status`, and optionally `score` and `date`. A
 * file whose first line lacks one of the three, or names a column twice, is refused before anyone is enrolled.
 */
#[AsCommand(name: 'phil:courses:import-results', description: 'Imports the results exported from another platform for an imported course.')]
final readonly class ImportResultsCommand
{
    private const array REQUIRED = ['learner', 'item', 'status'];

    private const array COLUMNS = [...self::REQUIRED, 'score', 'date'];

    public function __construct(
        private ResultImporter $importer,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('The identifier of the imported course.')]
        string $course,
        #[Argument('The CSV file of the results.')]
        string $file,
    ): int {
        try {
            $result = $this->importer->import(CourseId::of($course), $this->rows(new SplFileObject($file, 'r')));
        } catch (CoursesException $coursesException) {
            $io->error($coursesException->getMessage());

            return Command::FAILURE;
        } catch (Throwable $throwable) {
            $io->error(\sprintf('The file cannot be read: %s', $throwable->getMessage()));

            return Command::FAILURE;
        }

        $io->success(\sprintf('%d results imported.', $result['imported']));

        if (0 < $result['repeated']) {
            $io->note(\sprintf('%d results left: they were imported before.', $result['repeated']));
        }

        foreach ($result['refused'] as $line => $reason) {
            $io->warning(\sprintf('Line %d: %s', $line, $reason));
        }

        return [] === $result['refused'] ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * @return Generator<int, array{learner?: ?string, item?: ?string, status?: ?string, score?: ?string, date?: ?string}>
     */
    private function rows(SplFileObject $file): Generator
    {
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::READ_AHEAD);
        $columns = null;

        foreach ($file as $index => $values) {
            if (!\is_array($values)) {
                continue;
            }

            $cells = [];

            foreach ($values as $value) {
                $cells[] = \is_string($value) ? trim($value) : '';
            }

            if (null === $columns) {
                $columns = $this->columns($cells);

                continue;
            }

            $row = [];

            foreach (self::COLUMNS as $name) {
                $row[$name] = isset($columns[$name]) ? $cells[$columns[$name]] ?? null : null;
            }

            yield $index + 1 => $row;
        }

        if (null === $columns) {
            throw InvalidCourse::because('The file is empty: its first line names the columns.');
        }
    }

    /**
     * @param list<string> $names the values of the first line
     *
     * @return array<string, int> the position of each column
     *
     * @throws InvalidCourse when a required column is missing, or one is named twice
     */
    private function columns(array $names): array
    {
        // Excel begins a UTF-8 file with a byte order mark, before the quotes of the first name if it has any.
        $names[0] = trim(str_replace("\u{FEFF}", '', $names[0] ?? ''), ' "');
        $columns = [];

        foreach (self::COLUMNS as $column) {
            $position = array_search($column, $names, true);

            if (1 < \count(array_keys($names, $column, true))) {
                throw InvalidCourse::because(\sprintf('The first line names the column "%s" twice.', $column));
            }

            if (false !== $position) {
                $columns[$column] = $position;
            } elseif (\in_array($column, self::REQUIRED, true)) {
                throw InvalidCourse::because(\sprintf('The first line lacks the column "%s"; separated by commas, it reads: %s.', $column, mb_strimwidth(implode(', ', $names), 0, 200, '…')));
            }
        }

        return $columns;
    }
}
