<?php

declare(strict_types=1);

namespace Phil\Enums\Tests\Benchmark;

use Generator;
use Phil\Bench\Attribute\BeforeMethods;
use Phil\Bench\Attribute\ParamProviders;
use Phil\Bench\Attribute\Revs;
use Phil\Enums\Collection\EnumSet;
use Phil\Enums\Tests\Benchmark\Fixture\Region;
use Phil\Enums\Tests\Fixture\Permission;
use Phil\Enums\Tests\Fixture\Planet;
use UnitEnum;

/**
 * The sets a form field, a permission check or a stored column builds and combines: small ones, which enums usually
 * are, and one of sixty cases.
 */
#[BeforeMethods('setUp')]
#[Revs(500)]
final class EnumSetBench
{
    /** @var class-string<UnitEnum> */
    private string $enum;

    /** @var EnumSet<UnitEnum> */
    private EnumSet $all;

    /** @var EnumSet<UnitEnum> */
    private EnumSet $half;

    /** @var list<int|string> */
    private array $values;

    private UnitEnum $last;

    public function __construct()
    {
        $this->setUp([]);
    }

    /**
     * @param array{enum?: class-string<UnitEnum>} $params
     */
    public function setUp(array $params): void
    {
        $this->enum = $params['enum'] ?? Planet::class;
        $cases = $this->enum::cases();
        $this->all = EnumSet::all($this->enum);
        $this->half = EnumSet::of($this->enum, ...\array_slice($cases, intdiv(\count($cases), 2)));
        $this->values = $this->half->values();
        $this->last = $cases[\count($cases) - 1];
    }

    #[ParamProviders('enums')]
    public function benchContainsLast(): bool
    {
        return $this->all->contains($this->last);
    }

    #[ParamProviders('enums')]
    public function benchFromValues(): void
    {
        EnumSet::fromValues($this->enum, $this->values);
    }

    #[ParamProviders('enums')]
    public function benchUnion(): void
    {
        $this->all->union($this->half);
    }

    #[ParamProviders('enums')]
    public function benchIsSubsetOf(): void
    {
        $this->half->isSubsetOf($this->all);
    }

    public function benchBitmaskRoundTrip(): void
    {
        EnumSet::fromBitmask(Permission::class, EnumSet::all(Permission::class)->toBitmask());
    }

    /**
     * @return Generator<string, array{enum: class-string<UnitEnum>}>
     */
    public function enums(): Generator
    {
        yield '5 cases' => ['enum' => Planet::class];
        yield '60 cases' => ['enum' => Region::class];
    }
}
