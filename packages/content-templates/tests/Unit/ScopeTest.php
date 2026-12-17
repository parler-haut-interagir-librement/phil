<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Tests\Unit;

use Phil\ContentTemplates\Exception\InvalidTemplate;
use Phil\ContentTemplates\Scope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Scope::class)]
#[CoversClass(InvalidTemplate::class)]
final class ScopeTest extends TestCase
{
    public function testTheGlobalScope(): void
    {
        $scope = Scope::global();

        self::assertTrue($scope->isGlobal());
        self::assertNull($scope->type);
        self::assertNull($scope->id);
        self::assertSame('*', $scope->key());
    }

    public function testAContainer(): void
    {
        $scope = Scope::container('book', '42');

        self::assertFalse($scope->isGlobal());
        self::assertSame('book', $scope->type);
        self::assertSame('42', $scope->id);
        self::assertSame('book:42', $scope->key());
        self::assertTrue($scope->equals(Scope::container('book', '42')));
        self::assertFalse($scope->equals(Scope::container('book', '43')));
        self::assertFalse($scope->equals(Scope::global()));
        self::assertTrue(Scope::global()->equals(Scope::global()));
    }

    public function testTheBoundsOfAContainer(): void
    {
        self::assertSame(str_repeat('a', 64), Scope::container(str_repeat('a', 64), 'x')->type);
        self::assertSame('0a.b-c_d', Scope::container('0a.b-c_d', 'x')->type);
        self::assertSame(str_repeat('é', 127).'a', Scope::container('queue', str_repeat('é', 127).'a')->id);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedTypes(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('a', 65)];
        yield 'upper case' => ['Book'];
        yield 'starts with a dot' => ['.book'];
        yield 'space' => ['help desk'];
        yield 'new line at the end' => ["book\n"];
    }

    #[DataProvider('refusedTypes')]
    public function testARefusedTypeThrows(string $type): void
    {
        $this->expectException(InvalidTemplate::class);
        $this->expectExceptionMessageIsOrContains('The container type is not 1 to 64 lower-case letters, digits, "-", "_" or ".".');

        Scope::container($type, '1');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedIdentifiers(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('a', 256)];
        yield 'nul' => ["a\x00"];
        yield 'unit separator' => ["a\x1F"];
        yield 'delete' => ["a\x7F"];
    }

    #[DataProvider('refusedIdentifiers')]
    public function testARefusedIdentifierThrows(string $id): void
    {
        $this->expectException(InvalidTemplate::class);
        $this->expectExceptionMessageIsOrContains('The container identifier is empty, longer than 255 bytes or holds a control character.');

        Scope::container('book', $id);
    }
}
