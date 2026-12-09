<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Tests\Unit\Domain;

use Phil\TasksBundle\Domain\Exception\BoardNotFound;
use Phil\TasksBundle\Domain\Exception\ColumnNotFound;
use Phil\TasksBundle\Domain\Exception\TaskNotFound;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BoardNotFound::class)]
#[CoversClass(TaskNotFound::class)]
#[CoversClass(ColumnNotFound::class)]
final class ExceptionsTest extends TestCase
{
    public function testAnIdentifierNotFoundIsQuotedOnFortyCharactersOfValidUtf8(): void
    {
        $long = str_repeat('é', 41);
        $quoted = str_repeat('é', 40);

        self::assertSame('No board "'.$quoted.'".', BoardNotFound::of($long)->getMessage());
        self::assertSame('No task "'.$quoted.'".', TaskNotFound::of($long)->getMessage());
        self::assertSame('The board has no column "'.$quoted.'".', ColumnNotFound::of($long)->getMessage());
        self::assertSame('No board "?".', BoardNotFound::of("\xFF")->getMessage());
        self::assertSame('No task "?".', TaskNotFound::of("\xFF")->getMessage());
    }
}
