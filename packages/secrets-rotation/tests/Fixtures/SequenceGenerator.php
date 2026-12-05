<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Tests\Fixtures;

use Phil\SecretsRotation\Generator\GeneratorInterface;

/**
 * Materials a test can name: "material-0001" padded to 32 bytes, then 0002….
 */
final class SequenceGenerator implements GeneratorInterface
{
    private int $count = 0;

    public static function material(int $number): string
    {
        return str_pad(\sprintf('material-%04d', $number), 32, '.');
    }

    public function generate(): string
    {
        return self::material(++$this->count);
    }
}
