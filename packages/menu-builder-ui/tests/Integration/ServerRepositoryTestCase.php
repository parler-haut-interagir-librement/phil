<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Integration;

use DateTimeImmutable;
use Override;
use Phil\MenuBuilderUi\Tests\Unit\Infrastructure\RepositoryTestCase;
use Symfony\Component\Process\Process;

/**
 * The outlines on a real server read from the environment, and two people who save at once.
 */
abstract class ServerRepositoryTestCase extends RepositoryTestCase
{
    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    #[Override]
    protected function url(): string
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        return $url;
    }

    public function testOfTwoSavesAtOnceOneIsTold(): void
    {
        self::assertSame(['conflict', 'saved 1'], $this->race(0));
        self::assertSame(['conflict', 'saved 2'], $this->race(1));

        $this->outlines->write('main', null, 2, new DateTimeImmutable());
        self::assertSame(['conflict', 'saved 4'], $this->race(3));
    }

    /**
     * @return list<string>
     */
    private function race(int $revision): array
    {
        $barrier = sys_get_temp_dir().'/phil-menu-builder-ui-barrier-'.bin2hex(random_bytes(8));
        $processes = array_map(function (string $key) use ($revision, $barrier): Process {
            $process = new Process([\PHP_BINARY, __DIR__.'/race.php', $this->url(), (string) $revision, $key, $barrier], timeout: 30.0);
            $process->start();

            return $process;
        }, ['a', 'b']);

        // Both connect, then save together once the barrier exists.
        foreach ($processes as $process) {
            $process->waitUntil(static fn (string $type, string $output): bool => str_contains($output, 'ready'));
        }

        touch($barrier);

        try {
            $outcomes = array_map(static function (Process $process): string {
                $process->wait();
                self::assertSame([0, ''], [$process->getExitCode(), $process->getErrorOutput()], $process->getOutput());

                return trim(substr($process->getOutput(), \strlen("ready\n")));
            }, $processes);
        } finally {
            unlink($barrier);
        }

        sort($outcomes);

        return $outcomes;
    }
}
