<?php

declare(strict_types=1);

namespace Phil\Bench\Worker;

use Override;
use Phil\Bench\Contract\Worker;
use Phil\Bench\Exception\InvalidSetting;
use Phil\Bench\Exception\WorkerFailed;
use Phil\Bench\Measurement;
use Phil\Bench\Variant;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Starts a PHP process for each file described and each iteration measured: no measurement inherits the memory, the
 * loaded classes or the static state of another, and a fatal error ends one process only.
 */
final readonly class IsolatedWorker implements Worker
{
    public const float DEFAULT_TIMEOUT = 60.0;

    private const string SCRIPT = __DIR__.'/../../resources/worker.php';

    private string $bootstrap;

    /**
     * @param string                $bootstrap          the file each process requires first, the autoloader of the project as a rule
     * @param array<string, string> $ini                php.ini settings of each process, such as opcache.enable_cli
     * @param float                 $timeout            the seconds a process may take
     * @param string                $temporaryDirectory where the answers are written, the one of the system when empty
     */
    public function __construct(
        string $bootstrap,
        private array $ini = [],
        private float $timeout = self::DEFAULT_TIMEOUT,
        private string $phpBinary = \PHP_BINARY,
        private string $temporaryDirectory = '',
    ) {
        InvalidSetting::unlessAtLeast(0.001, $timeout, 'The timeout');

        $file = realpath($bootstrap);

        if (false === $file || !is_file($file)) {
            throw new InvalidSetting(\sprintf('No bootstrap file at "%s".', $bootstrap));
        }

        $this->bootstrap = $file;
    }

    #[Override]
    public function describe(string $file): array
    {
        return array_map(static fn (Message $variant): Variant => $variant->variant(), $this->ask(['file' => $file])->objects('variants'));
    }

    #[Override]
    public function measure(Variant $variant): Measurement
    {
        return $this->ask(['variant' => $variant])->object('measurement')->measurement();
    }

    /**
     * @param array<string, mixed> $request
     */
    private function ask(array $request): Message
    {
        // The answer has a file of its own: a benchmark may print anything, or end the process.
        $answerFile = tempnam($this->temporaryDirectory, 'phil-bench-');

        if (false === $answerFile) {
            throw new WorkerFailed('No temporary file could be created for the answer of the process.');
        }

        try {
            $process = $this->process($answerFile);
            $process->setInput(Message::encode($request));
            $process->run();
            $answer = (string) file_get_contents($answerFile);
        } catch (ProcessTimedOutException $processTimedOutException) {
            throw new WorkerFailed(\sprintf('The process took more than %s seconds.', $this->timeout), previous: $processTimedOutException);
        } finally {
            unlink($answerFile);
        }

        if ('' === $answer) {
            $output = trim($process->getErrorOutput());

            throw new WorkerFailed(\sprintf('The process ended before its answer, with the exit code %s%s', $process->getExitCode(), '' === $output ? '.' : ': '.$output));
        }

        $message = Message::decode($answer);

        return $message->has('error') ? throw new WorkerFailed($message->string('error')) : $message;
    }

    private function process(string $answerFile): Process
    {
        $command = [$this->phpBinary, '-d', 'display_errors=stderr', '-d', 'log_errors=0'];

        foreach ($this->ini as $name => $value) {
            $command[] = '-d';
            // Quoted: php.ini gives a meaning to characters such as =, ; or | outside of quotes.
            $command[] = \sprintf('%s="%s"', $name, addcslashes($value, '"\\'));
        }

        // The mode of Xdebug in the environment wins over php.ini: tracing or coverage would be measured with the subject.
        return new Process([...$command, self::SCRIPT, $this->bootstrap, $answerFile], env: ['XDEBUG_MODE' => 'off'], timeout: $this->timeout);
    }
}
