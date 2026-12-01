<?php

declare(strict_types=1);

namespace Phil\Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * The rules of phpstan-system-time.neon, run on their witnesses: every read of the system's time in
 * tests/Witnesses/SystemTime/Reads.php is reported, and nothing in tests/Witnesses/SystemTime/Accepted.php.
 */
#[CoversNothing]
final class SystemTimeRuleTest extends TestCase
{
    public function testEachReadOfTheSystemTimeIsReportedAndNothingElse(): void
    {
        $root = \dirname(__DIR__);
        $directory = $root.'/var/phpstan-system-time';

        if (!is_dir($directory) && !mkdir($directory, 0o777, true) && !is_dir($directory)) {
            self::fail('The directory of the analysis cannot be created.');
        }

        $configuration = $directory.'/phpstan.neon';
        file_put_contents($configuration, \sprintf("includes:\n    - %s/phpstan-system-time.neon\nparameters:\n    level: 0\n    tmpDir: %s/cache\n    reportUnmatchedIgnoredErrors: false\n", $root, $directory));

        $process = new Process([$root.'/vendor-bin/phpstan/vendor/bin/phpstan', 'analyse', '--configuration='.$configuration, '--error-format=json', '--no-progress', '--no-ansi', $root.'/tests/Witnesses/SystemTime'], $root, timeout: 300);
        $process->run();

        /** @var array{files: array<string, array{messages: list<array{line: int, identifier?: string}>}>} $report */
        $report = json_decode($process->getOutput(), true, flags: \JSON_THROW_ON_ERROR);
        $reported = [];

        foreach ($report['files'] as $file => $errors) {
            foreach ($errors['messages'] as $message) {
                $reported[basename($file)][] = [$message['line'], $message['identifier'] ?? ''];
            }
        }

        self::assertSame(['Reads.php' => array_map(static fn (int $line): array => [$line, 'phil.systemTime'], range(19, 30))], $reported);
    }
}
