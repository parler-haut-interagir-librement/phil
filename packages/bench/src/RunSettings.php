<?php

declare(strict_types=1);

namespace Phil\Bench;

use Phil\Bench\Exception\InvalidSetting;

/**
 * What a run measures, and what it replaces in the attributes of the benchmarks.
 */
final readonly class RunSettings
{
    public const float DEFAULT_THRESHOLD = 5.0;

    public const int DEFAULT_RETRIES = 2;

    /**
     * @param string       $filter            a part of the name of the variants to measure, whatever its case
     * @param list<string> $groups            the variants of any of these groups; every variant when empty
     * @param int|null     $revolutions       raised to one request for each tenant of a subject in worker mode
     * @param float        $threshold         the relative deviation, in percent, above which a series is measured again
     * @param int          $retries           how many more series an unstable variant may take
     * @param int          $minimumIterations raises the iterations of the subjects that have fewer; $iterations wins over it
     */
    public function __construct(
        public string $filter = '',
        public array $groups = [],
        public ?int $revolutions = null,
        public ?int $iterations = null,
        public ?int $warmup = null,
        public float $threshold = self::DEFAULT_THRESHOLD,
        public int $retries = self::DEFAULT_RETRIES,
        public int $minimumIterations = 1,
    ) {
        // A variant refuses the settings it cannot take: better now than after the first files are measured.
        new Variant('', '', '')->with($revolutions, $iterations, $warmup);
        InvalidSetting::unlessAtLeast(0, $threshold, 'The threshold');
        InvalidSetting::unlessAtLeast(0, $retries, 'The number of retries');
        InvalidSetting::unlessAtLeast(1, $minimumIterations, 'The minimum of iterations');
    }

    public function accepts(Variant $variant): bool
    {
        return ([] === $this->groups || [] !== array_intersect($this->groups, $variant->groups))
            && false !== mb_stripos($variant->name(), $this->filter);
    }

    public function applyTo(Variant $variant): Variant
    {
        $revolutions = null === $this->revolutions ? null : max($this->revolutions, \count($variant->workerMode->tenants ?? []));

        return $variant->with($revolutions, $this->iterations ?? max($variant->iterations, $this->minimumIterations), $this->warmup);
    }
}
