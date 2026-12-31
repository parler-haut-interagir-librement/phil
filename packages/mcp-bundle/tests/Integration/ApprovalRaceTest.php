<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Integration;

use Override;
use Phil\McpBundle\Application\Approvals;
use Phil\McpBundle\Domain\Caller;
use Phil\McpBundle\Domain\Exception\ToolCallRefused;
use Phil\McpBundle\Infrastructure\Cache\CacheApprovalStore;
use Phil\McpBundle\Infrastructure\Lock\LockFactoryApprovalLock;
use Phil\McpBundle\Tests\Fixture\CountingLock;
use Phil\McpBundle\Tests\Fixture\ExampleTool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;
use Symfony\Component\Process\Process;

/**
 * Identical calls made at the same instant, each in its own process, on approvals kept in files: the one approval a
 * person gave runs one of them, never two. The same race without the lock shows the test sees the double run.
 */
#[CoversClass(Approvals::class)]
#[CoversClass(LockFactoryApprovalLock::class)]
#[CoversClass(CacheApprovalStore::class)]
final class ApprovalRaceTest extends TestCase
{
    /** What a racer prints once it only waits for the start. */
    public const string READY = "ready\n";

    private const int RACERS = 4;

    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-mcp-race-'.bin2hex(random_bytes(6));
        new Filesystem()->mkdir([$this->directory.'/cache', $this->directory.'/locks']);
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    public static function approvals(string $directory, bool $locked): Approvals
    {
        $clock = new NativeClock();
        $store = new SlowApprovalStore(new CacheApprovalStore(new FilesystemAdapter('approvals', 0, $directory.'/cache'), $clock), 400_000);
        $lock = $locked ? new LockFactoryApprovalLock(new LockFactory(new FlockStore($directory.'/locks'))) : new CountingLock();

        return new Approvals($store, $lock, $clock);
    }

    public static function call(Approvals $approvals): void
    {
        $approvals->settle(ExampleTool::writing()->definition(), ['id' => 7], new Caller('api_token:t1', ['mcp'], 'ana'));
    }

    public function testRacingCallsRunTheApprovedCallOnce(): void
    {
        self::assertSame([...array_fill(0, self::RACERS - 1, 'approval_required'), 'ran'], $this->race(true));
    }

    public function testWithoutTheLockTheRaceRunsTheCallMoreThanOnce(): void
    {
        self::assertGreaterThan(1, \count(array_keys($this->race(false), 'ran', true)));
    }

    /**
     * @return list<string> what each racer printed, sorted
     */
    private function race(bool $locked): array
    {
        $approvals = self::approvals($this->directory, $locked);

        try {
            self::call($approvals);
            self::fail('The call ran without an approval.');
        } catch (ToolCallRefused $toolCallRefused) {
            $approvals->approve((string) $toolCallRefused->approvalId);
        }

        $processes = [];

        for ($racer = 0; $racer < self::RACERS; ++$racer) {
            $process = new Process([\PHP_BINARY, __DIR__.'/settle.php', $this->directory, $locked ? 'locked' : 'unlocked']);
            // Only against a process that hangs: on a busy machine, starting one can take over a minute.
            $process->setTimeout(300);
            $process->start();
            $processes[] = $process;
        }

        foreach ($processes as $process) {
            self::assertTrue($process->waitUntil(static fn (): bool => str_starts_with($process->getOutput(), self::READY)), $process->getErrorOutput());
        }

        // However long the processes took to start, they all leave from here.
        new Filesystem()->touch($this->directory.'/go');
        $answers = [];

        foreach ($processes as $process) {
            $process->wait();
            $answers[] = trim(substr($process->getOutput(), \strlen(self::READY))).trim($process->getErrorOutput());
        }

        sort($answers);

        return $answers;
    }
}
