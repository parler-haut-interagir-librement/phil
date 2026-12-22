<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Fixture;

use Phil\Bench\Attribute\AfterMethods;
use Phil\Bench\Attribute\BeforeMethods;
use Phil\Bench\Attribute\ParamProviders;

final class RecordingSubject
{
    /** @var list<string> */
    public static array $calls = [];

    /**
     * @param array{name: string} $parameters
     */
    #[ParamProviders('names')]
    #[BeforeMethods('first', 'second')]
    #[AfterMethods('last')]
    public function benchRecord(array $parameters): void
    {
        self::$calls[] = 'bench '.$parameters['name'];
    }

    /**
     * @param array{name: string} $parameters
     */
    public function first(array $parameters): void
    {
        self::$calls[] = 'first '.$parameters['name'];
    }

    public function second(): void
    {
        self::$calls[] = 'second';
    }

    /**
     * @param array{name: string} $parameters
     */
    public function last(array $parameters): void
    {
        self::$calls[] = 'last '.$parameters['name'];
    }

    /**
     * @return array<string, array{name: string}>
     */
    public static function names(): array
    {
        return ['a' => ['name' => 'Ada'], 'b' => ['name' => 'Grace']];
    }
}
