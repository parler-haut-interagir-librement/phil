<?php

declare(strict_types=1);

namespace Phil\DelegatedAccountsBundle\Tests\Unit\Doctrine;

use InvalidArgumentException;
use Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\TableName;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TableName::class)]
final class TableNameTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function names(): iterable
    {
        yield 'lowercase words' => ['phil_delegation'];
        yield 'a leading underscore' => ['_delegation2'];
        yield 'sixty-three characters' => [str_repeat('a', 63)];
    }

    #[DataProvider('names')]
    public function testANameOfTheRightFormIsKept(string $name): void
    {
        self::assertSame($name, TableName::checked($name));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notNames(): iterable
    {
        yield 'a leading digit' => ['1delegation'];
        yield 'a trailing hyphen' => ['delegation-'];
        yield 'a trailing newline' => ["delegation\n"];
        yield 'a capital' => ['Delegation'];
        yield 'sixty-four characters' => [str_repeat('a', 64)];
        yield 'nothing' => [''];
    }

    #[DataProvider('notNames')]
    public function testAnyOtherNameIsRefused(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('is not a table name: up to 63 lowercase letters, digits or "_", not starting with a digit.');

        TableName::checked($name);
    }
}
