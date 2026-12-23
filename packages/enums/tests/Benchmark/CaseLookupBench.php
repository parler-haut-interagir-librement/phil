<?php

declare(strict_types=1);

namespace Phil\Enums\Tests\Benchmark;

use Generator;
use Phil\Bench\Attribute\ParamProviders;
use Phil\Bench\Attribute\Revs;
use Phil\Enums\Attribute\Label;
use Phil\Enums\Meta\Reflection;
use Phil\Enums\Tests\Benchmark\Fixture\Region;

/**
 * A case found from what a request, an import or a template holds: a value, a name, a label. The input names the last
 * of sixty cases, the longest search, or none of them.
 */
#[Revs(200)]
final class CaseLookupBench
{
    /**
     * @param array{input: string, ignoreCase: bool} $params
     */
    #[ParamProviders('inputs')]
    public function benchParse(array $params): void
    {
        Reflection::parse(Region::class, $params['input'], $params['ignoreCase']);
    }

    public function benchTryFromMeta(): void
    {
        Region::tryFromMeta(Label::make('Region 60'));
    }

    public function benchAccessor(): mixed
    {
        return Region::R60->label();
    }

    public function benchRandom(): void
    {
        Region::random();
    }

    /**
     * @return Generator<string, array{input: string, ignoreCase: bool}>
     */
    public function inputs(): Generator
    {
        yield 'value' => ['input' => 'r60', 'ignoreCase' => false];
        yield 'value, any case' => ['input' => 'R60', 'ignoreCase' => true];
        yield 'name' => ['input' => 'R60', 'ignoreCase' => false];
        yield 'unknown' => ['input' => 'elsewhere', 'ignoreCase' => false];
    }
}
