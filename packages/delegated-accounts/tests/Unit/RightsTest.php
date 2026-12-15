<?php

declare(strict_types=1);

namespace Phil\DelegatedAccounts\Tests\Unit;

use Phil\DelegatedAccounts\Exception\InvalidDelegation;
use Phil\DelegatedAccounts\Rights;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Rights::class)]
final class RightsTest extends TestCase
{
    public function testItSortsAndDropsDuplicates(): void
    {
        self::assertSame(['a.b', 'orders.view', 'x_y-z'], Rights::normalize(['orders.view', 'x_y-z', 'a.b', 'orders.view']));
        self::assertSame([], Rights::normalize([]));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badNames(): iterable
    {
        yield 'uppercase' => ['Orders'];
        yield 'empty' => [''];
        yield 'leading dot' => ['.orders'];
        yield 'trailing dot' => ['orders.'];
        yield 'double dot' => ['orders..view'];
        yield 'pattern' => ['orders.*'];
        yield 'space' => ['orders view'];
        yield 'trailing newline' => ["orders\n"];
        yield 'leading text' => ['x orders'];
    }

    #[DataProvider('badNames')]
    public function testItRefusesAName(string $name): void
    {
        $this->expectExceptionObject(InvalidDelegation::because(\sprintf('the right "%s" is not a lowercase dotted name', $name)));

        Rights::normalize(['ok', $name]);
    }

    public function testItNamesTheRightsTheGrantorLacks(): void
    {
        self::assertSame(['payment', 'refunds.issue'], Rights::missing(['refunds.issue', 'orders.view', 'payment', 'payment'], ['orders.view']));
        self::assertSame([], Rights::missing(['orders.view'], ['orders.view', 'payment']));
    }

    public function testAPatternListsRightsForDisplayOnly(): void
    {
        $rights = ['orders.refund', 'orders.view', 'ordersview', 'profile.edit'];

        self::assertSame(['orders.refund', 'orders.view'], Rights::matching('orders.*', $rights));
        self::assertSame(['profile.edit'], Rights::matching('profile.edit', $rights));
        self::assertSame($rights, Rights::matching('*', $rights));
        self::assertSame([], Rights::matching('orders', $rights));
        self::assertSame([], Rights::matching('view', $rights));
        self::assertSame(['orders.view'], Rights::matching('*.view', $rights));
        self::assertSame([], Rights::matching('orders/view', ['orders/view.x']));
    }
}
