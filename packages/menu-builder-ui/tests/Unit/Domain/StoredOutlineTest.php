<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Unit\Domain;

use DateTimeImmutable;
use Doctrine\ORM\Mapping\Column;
use Phil\MenuBuilderUi\Domain\Model\StoredOutline;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

#[CoversClass(StoredOutline::class)]
final class StoredOutlineTest extends TestCase
{
    public function testTheColumnsHoldTheLongestNameAndNoOutline(): void
    {
        $stored = new StoredOutline('main', null, 3, new DateTimeImmutable('2026-12-25 12:00:00 America/Toronto'));

        self::assertSame(['main', null, 3], [$stored->menu(), $stored->outline(), $stored->revision()]);
        self::assertSame('2026-12-25T12:00:00+00:00', $stored->updatedAt()->format('c'), 'The time of the database is read as UTC.');
        self::assertSame(100, $this->column('menu')->length);
        self::assertTrue($this->column('outline')->nullable);
    }

    private function column(string $property): Column
    {
        return new ReflectionProperty(StoredOutline::class, $property)->getAttributes(Column::class)[0]->newInstance();
    }
}
