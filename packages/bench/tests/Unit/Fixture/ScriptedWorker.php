<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Fixture;

use Override;
use Phil\Bench\Contract\Worker;
use Phil\Bench\Measurement;
use Phil\Bench\Variant;
use RuntimeException;

/**
 * Answers with the variants and the nanoseconds it is given, and keeps the variants it was asked to measure.
 */
final class ScriptedWorker implements Worker
{
    /** @var list<Variant> */
    public array $measured = [];

    /**
     * @param array<string, list<Variant>> $files
     * @param list<int>                    $nanoseconds the time of each iteration, in turn; the script ends with an exception
     */
    public function __construct(private readonly array $files, private array $nanoseconds)
    {
    }

    #[Override]
    public function describe(string $file): array
    {
        return $this->files[$file] ?? throw new RuntimeException('Unreadable: '.$file);
    }

    #[Override]
    public function measure(Variant $variant): Measurement
    {
        $this->measured[] = $variant;

        return new Measurement(array_shift($this->nanoseconds) ?? throw new RuntimeException('End of the script'), 1, 1024);
    }
}
