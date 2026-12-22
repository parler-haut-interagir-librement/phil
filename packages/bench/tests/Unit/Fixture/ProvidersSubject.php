<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Fixture;

use Closure;
use Generator;
use Phil\Bench\Attribute\ParamProviders;

final class ProvidersSubject
{
    /** @var list<array<array-key, mixed>> */
    public static array $received = [];

    /**
     * @param array{size: int, call: Closure(): int} $parameters
     */
    #[ParamProviders('sizes', 'calls')]
    public function benchCombined(array $parameters): void
    {
        self::$received[] = ['size' => $parameters['size'], 'called' => $parameters['call']()];
    }

    /**
     * @return Generator<string, array{size: int}>
     */
    public function sizes(): Generator
    {
        yield 'small' => ['size' => 1];
        yield 'large' => ['size' => 100];
    }

    /**
     * @return list<array{call: Closure(): int}>
     */
    public static function calls(): array
    {
        return [['call' => static fn (): int => 10], ['call' => static fn (): int => 20]];
    }
}
