<?php

declare(strict_types=1);

namespace Phil\QrMenu\Tests\Unit;

use Phil\QrMenu\Diet;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Diet::class)]
final class DietTest extends TestCase
{
    public function testEachDietIsARestrictedDietOfSchemaOrg(): void
    {
        self::assertSame(
            [
                'https://schema.org/VegetarianDiet',
                'https://schema.org/VeganDiet',
                'https://schema.org/GlutenFreeDiet',
                'https://schema.org/LowLactoseDiet',
                'https://schema.org/HalalDiet',
                'https://schema.org/KosherDiet',
            ],
            array_map(static fn (Diet $diet): string => $diet->schemaOrg(), Diet::cases()),
        );
    }
}
