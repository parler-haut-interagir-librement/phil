<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Fixture;

use Phil\Bench\Attribute\ParamProviders;

final class ListProviderSubject
{
    /** @var list<int> */
    public static array $sizes = [];

    /**
     * @param array{int} $parameters
     */
    #[ParamProviders('sizes')]
    public function benchSize(array $parameters): void
    {
        self::$sizes[] = $parameters[0];
    }

    /**
     * @return list<array{int}>
     */
    public static function sizes(): array
    {
        return [[10], [20]];
    }
}
