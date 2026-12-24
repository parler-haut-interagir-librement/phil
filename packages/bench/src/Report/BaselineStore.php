<?php

declare(strict_types=1);

namespace Phil\Bench\Report;

use Phil\Bench\Exception\BenchExceptionInterface;
use Phil\Bench\Exception\InvalidBaseline;
use Phil\Bench\Measurement;
use Phil\Bench\Result;
use Phil\Bench\Series;
use Phil\Bench\Worker\Message;

/**
 * Keeps the series later runs are compared with, in one file per machine and php.ini settings.
 */
final readonly class BaselineStore
{
    public const string DEFAULT_DIRECTORY = 'var/bench';

    public string $file;

    public function __construct(private Environment $environment, private string $directory = self::DEFAULT_DIRECTORY)
    {
        // No machine name holds a plus sign, so none can be taken for a name followed by settings.
        $this->file = $directory.'/baseline-'.$environment->machine.('' === $environment->settings ? '' : '+'.$environment->settings).'.json';
    }

    /**
     * Replaces the subjects measured and keeps the others, so that a run of one package does not lose those of the rest;
     * a baseline of another PHP version, or that cannot be read, is replaced whole.
     *
     * @param list<Result> $results
     */
    public function save(array $results): void
    {
        try {
            $baseline = $this->load();
        } catch (InvalidBaseline) {
            $baseline = [];
        }

        foreach ($results as $result) {
            $baseline[$result->variant->name()] = $result->series;
        }

        ksort($baseline);
        $subjects = [];

        foreach ($baseline as $name => $series) {
            $subjects[] = ['name' => $name, 'measurements' => $series->measurements];
        }

        $this->write(Message::encode(['environment' => $this->environment->description, 'subjects' => $subjects]));
    }

    /**
     * @return array<string, Series> by the name of their variant
     */
    public function load(): array
    {
        if (!is_file($this->file)) {
            throw new InvalidBaseline(\sprintf('No baseline of this machine with these settings at "%s": measure it with --baseline.', $this->file));
        }

        try {
            $message = Message::decode((string) file_get_contents($this->file));
            $environment = $message->string('environment');
            $baseline = [];

            foreach ($message->objects('subjects') as $subject) {
                $baseline[$subject->string('name')] = new Series(array_map(static fn (Message $measurement): Measurement => $measurement->measurement(), $subject->objects('measurements')));
            }
        } catch (BenchExceptionInterface $benchException) {
            throw new InvalidBaseline(\sprintf('The baseline "%s" cannot be read, measure it again with --baseline: %s', $this->file, $benchException->getMessage()), previous: $benchException);
        }

        if ($environment !== $this->environment->description) {
            throw new InvalidBaseline(\sprintf('The baseline was measured on %s, and this run is on %s: measure it again with --baseline.', $environment, $this->environment->description));
        }

        return $baseline;
    }

    /**
     * Writes beside the file, then renames: a run stopped halfway leaves the previous baseline whole.
     */
    private function write(string $json): void
    {
        @mkdir($this->directory, recursive: true);

        if (!is_dir($this->directory)) {
            throw new InvalidBaseline(\sprintf('The directory "%s" cannot be created.', $this->directory));
        }

        $temporary = \sprintf('%s.new', $this->file);

        if (false === @file_put_contents($temporary, $json) || !@rename($temporary, $this->file)) {
            throw new InvalidBaseline(\sprintf('The baseline "%s" cannot be written.', $this->file));
        }
    }
}
