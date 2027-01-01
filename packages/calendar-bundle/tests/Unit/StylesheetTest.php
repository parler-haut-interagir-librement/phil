<?php

declare(strict_types=1);

namespace Phil\CalendarBundle\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class StylesheetTest extends TestCase
{
    private const string PACKAGE = __DIR__.'/../..';

    /**
     * A token PHIL UX does not declare leaves its fallback in every scheme, a light one in a dark page too.
     */
    public function testEveryTokenReadIsOneOfPhilUx(): void
    {
        $sheet = self::PACKAGE.'/../ux-css/dist/phil-ux.css';

        if (!is_file($sheet)) {
            self::markTestSkipped('phil/ux-css is not next to this bundle.');
        }

        preg_match_all('/var\((--phil-(?!calendar-)[a-z0-9-]+)/', (string) file_get_contents(self::PACKAGE.'/assets/styles/calendar.css'), $read);
        preg_match_all('/^\s*(--phil-[a-z0-9-]+):/m', (string) file_get_contents($sheet), $declared);

        self::assertNotSame([], $read[1]);
        self::assertSame([], array_values(array_diff(array_unique($read[1]), $declared[1])));
    }
}
