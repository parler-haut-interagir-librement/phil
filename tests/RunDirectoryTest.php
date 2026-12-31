<?php

declare(strict_types=1);

namespace Phil\Tests;

use Ergebnis\PHPUnit\SlowTestDetector\Attribute\MaximumDuration;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

/**
 * Each run is a PHP process of its own, on a checkout and a temporary directory made for the test.
 */
#[CoversNothing]
final class RunDirectoryTest extends TestCase
{
    private const int SIGKILL = 9;

    private string $directory;

    private string $checkout;

    private string $base;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-run-directory-'.bin2hex(random_bytes(6));
        $this->checkout = $this->directory.'/checkout';
        mkdir($this->checkout, recursive: true);
        mkdir($this->directory.'/tmp');
        $this->base = $this->baseOf($this->checkout);
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    #[MaximumDuration(5000)]
    public function testARunThatFailsRemovesItsDirectoriesAndNothingElse(): void
    {
        $outside = $this->directory.'/outside';
        mkdir($outside);
        touch($outside.'/kept');
        mkdir($this->base.'-other');
        mkdir($this->base.'-3');

        $run = $this->start(<<<'PHP'
            mkdir($directory.'/cache/closed', recursive: true);
            touch($directory.'/cache/closed/file');
            chmod($directory.'/cache/closed', 0);
            symlink($argument, $directory.'/link');
            register_shutdown_function(static fn () => touch($directory.'/late'));
            exit(3);
            PHP, argument: $outside);

        self::assertSame(3, $run->wait(), $run->getErrorOutput());
        self::assertSame([basename($this->base).'-other', basename($this->base).'.lock'], $this->left());
        self::assertFileExists($outside.'/kept');
    }

    #[MaximumDuration(5000)]
    public function testTheNextRunRemovesWhatAKilledOneLeft(): void
    {
        $killed = $this->start($this->waiting(), '2', input: new InputStream());
        $this->waitUntilReady($killed);
        $killed->stop(0, self::SIGKILL);
        self::assertFileExists($this->base.'-2/file');

        $next = $this->start('echo is_file($directory."-2/file") ? "left" : "removed";');

        self::assertSame(0, $next->wait(), $next->getErrorOutput());
        self::assertSame('removed', $next->getOutput());
        self::assertSame([basename($this->base).'.lock'], $this->left());
    }

    #[MaximumDuration(5000)]
    public function testTheLastOfTwoRunsRemovesTheDirectories(): void
    {
        $input = new InputStream();
        $first = $this->start($this->waiting(), '1', input: $input);
        $this->waitUntilReady($first);

        $second = $this->start('touch($directory."/file");', '2');
        self::assertSame(0, $second->wait(), $second->getErrorOutput());
        self::assertFileExists($this->base.'-1/file');
        self::assertFileExists($this->base.'-2/file');

        $input->close();
        self::assertSame(0, $first->wait(), $first->getErrorOutput());
        self::assertSame([basename($this->base).'.lock'], $this->left());
    }

    #[MaximumDuration(5000)]
    public function testAProcessOfARunLeavesTheRemovalToIt(): void
    {
        mkdir($this->base);
        $worker = $this->start('touch($directory."/file");', '1', [RunDirectory::RUN_VARIABLE => $this->base]);

        self::assertSame(0, $worker->wait(), $worker->getErrorOutput());
        self::assertFileExists($this->base.'-1/file');
        self::assertFileDoesNotExist($this->base.'.lock');
    }

    #[MaximumDuration(5000)]
    #[RequiresPhpExtension('pcntl')]
    public function testAForkOfARunLeavesTheRemovalToIt(): void
    {
        $run = $this->start(<<<'PHP'
            touch($directory.'/file');
            $fork = pcntl_fork();
            if (0 === $fork) {
                exit;
            }
            pcntl_waitpid($fork, $status);
            echo is_file($directory.'/file') ? 'kept' : 'removed';
            PHP);

        self::assertSame(0, $run->wait(), $run->getErrorOutput());
        self::assertSame('kept', $run->getOutput());
        self::assertSame([basename($this->base).'.lock'], $this->left());
    }

    #[MaximumDuration(5000)]
    public function testTheDirectoriesOfACheckoutThatIsGoneAreRemoved(): void
    {
        $gone = $this->baseOf($this->directory.'/gone');
        $present = $this->baseOf($this->directory.'/tmp');
        $claimed = $this->directory.'/tmp/claimed-12345678';

        foreach ([$gone => '/gone', $present => '/tmp', $claimed => '/gone'] as $base => $checkout) {
            mkdir($base);
            mkdir($base.'-1');
            file_put_contents($base.'.lock', $this->directory.$checkout);
        }

        $run = $this->start('');

        self::assertSame(0, $run->wait(), $run->getErrorOutput());
        $kept = [basename($this->base).'.lock'];

        foreach ([$present, $claimed] as $base) {
            $kept[] = basename($base);
            $kept[] = basename($base).'-1';
            $kept[] = basename($base).'.lock';
        }

        sort($kept);
        self::assertSame($kept, $this->left());
    }

    /**
     * @param array<string, string|false> $environment
     */
    private function start(string $code, string $token = '', array $environment = [RunDirectory::RUN_VARIABLE => false], string $argument = '', ?InputStream $input = null): Process
    {
        $process = new Process([
            \PHP_BINARY,
            '-r',
            'require $argv[1]; $directory = '.RunDirectory::class.'::open($argv[2], $argv[3], $argv[4]); $argument = $argv[5]; '.$code,
            '--',
            __DIR__.'/RunDirectory.php',
            $this->checkout,
            $token,
            $this->directory.'/tmp',
            $argument,
        ], env: $environment, input: $input);
        $process->start();

        return $process;
    }

    /**
     * Code that writes a file, says so, then waits for the end of its input.
     */
    private function waiting(): string
    {
        return 'touch($directory."/file"); echo "ready"; stream_get_contents(STDIN);';
    }

    private function waitUntilReady(Process $process): void
    {
        self::assertTrue($process->waitUntil(static fn (string $type, string $output): bool => str_contains($output, 'ready')), $process->getErrorOutput());
    }

    private function baseOf(string $checkout): string
    {
        return $this->directory.'/tmp/'.basename($checkout).'-'.hash('crc32b', $checkout);
    }

    /**
     * @return list<string>
     */
    private function left(): array
    {
        $names = scandir($this->directory.'/tmp');
        self::assertIsArray($names);

        return array_values(array_diff($names, ['.', '..']));
    }
}
