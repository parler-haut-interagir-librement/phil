<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Tests\Unit;

use Closure;
use Override;
use Phil\WebauthnStepUp\Confirmation;
use Phil\WebauthnStepUp\RelyingParty;
use Phil\WebauthnStepUp\SensitiveAction;
use Phil\WebauthnStepUp\StepUp;
use Phil\WebauthnStepUp\Symfony\LockedStore;
use Phil\WebauthnStepUp\Tests\Support\Credentials;
use Phil\WebauthnStepUp\Tests\Support\FileStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;
use Throwable;

/**
 * Requests made at once by separate processes on a store of files that reads then deletes, the locks in files beside
 * it.
 */
#[CoversClass(LockedStore::class)]
#[CoversClass(StepUp::class)]
#[RequiresPhpExtension('pcntl')]
final class LockedStoreConcurrencyTest extends TestCase
{
    private string $directory;

    private SensitiveAction $action;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-webauthn-step-up-'.bin2hex(random_bytes(6));
        mkdir($this->directory);
        $this->action = new SensitiveAction('site.delete', ['site' => 42], 0);
    }

    #[Override]
    protected function tearDown(): void
    {
        $files = glob($this->directory.'/*');

        foreach (false === $files ? [] : $files as $file) {
            unlink($file);
        }

        rmdir($this->directory);
    }

    public function testWithoutLockTwoRequestsAtOnceBothSpendOneConfirmation(): void
    {
        $this->confirmed();

        $outcomes = $this->atOnce(locked: false, work: [
            fn (StepUp $stepUp): string => $stepUp->spend('ada', $this->action) ? 'spent' : 'refused',
            fn (StepUp $stepUp): string => $stepUp->spend('ada', $this->action) ? 'spent' : 'refused',
        ]);

        self::assertSame(['spent', 'spent'], $outcomes);
    }

    public function testWithTheLockTheSecondOfTwoRequestsAtOnceFindsTheConfirmationSpent(): void
    {
        $this->confirmed();

        $outcomes = $this->atOnce(locked: true, work: [
            fn (StepUp $stepUp): string => $stepUp->spend('ada', $this->action) ? 'spent' : 'refused',
            fn (StepUp $stepUp): string => $stepUp->spend('ada', $this->action) ? 'spent' : 'refused',
        ]);

        sort($outcomes);
        self::assertSame(['refused', 'spent'], $outcomes);
    }

    public function testWithTheLockTheSecondOfTwoAnswersAtOnceFindsTheChallengeTaken(): void
    {
        new FileStore($this->directory)->put('key', 'challenge');

        $outcomes = $this->atOnce(locked: true, work: [
            static fn (StepUp $stepUp, LockedStore $store): string => $store->take('key') ?? 'gone',
            static fn (StepUp $stepUp, LockedStore $store): string => $store->take('key') ?? 'gone',
        ]);

        sort($outcomes);
        self::assertSame(['challenge', 'gone'], $outcomes);
    }

    private function confirmed(): void
    {
        new FileStore($this->directory)->save(new Confirmation('ada', $this->action->digest(), time(), 'id', false));
    }

    /**
     * Runs each work in a process of its own, started together, each with its own store and lock factory.
     *
     * @param list<Closure(StepUp, LockedStore): string> $work
     *
     * @return list<string> what each returned, or the class of what it threw, in the order of the work
     */
    private function atOnce(bool $locked, array $work): array
    {
        $children = [];

        foreach ($work as $index => $task) {
            $pid = pcntl_fork();

            if (0 === $pid) {
                // The child ends on the alarm, running nothing of PHPUnit's shutdown; the first alarm only guards a
                // child that hangs, the second ends it once its outcome is written.
                pcntl_signal(\SIGALRM, \SIG_DFL);
                pcntl_alarm(30);
                // Unlocked, both readers meet before either deletes, however loaded the machine. Locked, the second
                // never reads alongside the first, which holds the lock for the whole wait: a lock that let it in would
                // meet it there and spend twice.
                $files = new FileStore($this->directory, readers: \count($work), waitMicroseconds: $locked ? 300_000 : 10_000_000);
                $lockedStore = new LockedStore($files, $files, new LockFactory(new FlockStore($this->directory)));
                $store = $locked ? $lockedStore : $files;
                $stepUp = new StepUp(new RelyingParty('example.com', ['https://example.com'], 120), new Credentials(), $store, $store, new NativeClock());

                try {
                    $outcome = $task($stepUp, $lockedStore);
                } catch (Throwable $throwable) {
                    $outcome = $throwable::class;
                }

                file_put_contents($this->directory.'/outcome-'.$index, $outcome);
                pcntl_alarm(1);
                sleep(10);

                exit(1);
            }

            $children[$index] = $pid;
        }

        $outcomes = [];

        foreach ($children as $index => $pid) {
            pcntl_waitpid($pid, $status);
            $outcomes[] = (string) file_get_contents($this->directory.'/outcome-'.$index);
        }

        return $outcomes;
    }
}
