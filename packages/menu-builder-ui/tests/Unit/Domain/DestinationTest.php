<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Unit\Domain;

use Phil\MenuBuilderUi\Domain\Exception\InvalidOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\Destination;
use Phil\MenuBundle\Domain\InvalidMenu;
use Phil\MenuBundle\Domain\MenuItem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Destination::class)]
final class DestinationTest extends TestCase
{
    public function testARouteIsGivenToTheItem(): void
    {
        $destination = Destination::route('page:42', " About\u{202E} us ", 'app_page', ['slug' => 'about'], ' Pages ');
        $item = $destination->applyTo(MenuItem::of('a', 'A')->withUrl('/old'));

        self::assertSame(['page:42', 'About us', 'Pages'], [$destination->id, $destination->title, $destination->group]);
        self::assertSame(['app_page', ['slug' => 'about'], null], [$item->route, $item->routeParameters, $item->url]);
        self::assertTrue($destination->isTargetOf($item));
    }

    public function testAnAddressIsGivenToTheItem(): void
    {
        $destination = Destination::url('mastodon', 'Mastodon', 'https://social.example/@site');
        $item = $destination->applyTo(MenuItem::of('a', 'A')->withRoute('old'));

        self::assertNull($destination->group);
        self::assertSame(['https://social.example/@site', null], [$item->url, $item->route]);
        self::assertTrue($destination->isTargetOf($item));
        self::assertFalse($destination->isTargetOf($item->withUrl('/')));
        self::assertFalse($destination->isTargetOf(MenuItem::of('a', 'A')));
        self::assertFalse($destination->isTargetOf(MenuItem::of('a', 'A')->withRoute('home')));
    }

    /**
     * @return iterable<string, array{array<string, scalar>, array<string, scalar>, bool}>
     */
    public static function parameters(): iterable
    {
        yield 'a number and its text' => [['id' => 12], ['id' => '12'], true];
        yield 'a boolean and its text' => [['all' => true], ['all' => '1'], true];
        yield 'in another order' => [['a' => 1, 'b' => 2], ['b' => 2, 'a' => 1], true];
        yield 'another value' => [['id' => 12], ['id' => 13], false];
        yield 'one more' => [['id' => 12], ['id' => 12, 'page' => 2], false];
    }

    /**
     * @param array<string, scalar> $first
     * @param array<string, scalar> $second
     */
    #[DataProvider('parameters')]
    public function testARouteIsTheSameWithTheSameParameters(array $first, array $second, bool $isSame): void
    {
        $destination = Destination::route('a', 'A', 'app_page', $first);

        self::assertSame($isSame, $destination->isTargetOf(MenuItem::of('a', 'A')->withRoute('app_page', $second)));
        self::assertFalse($destination->isTargetOf(MenuItem::of('a', 'A')->withRoute('app_other', $first)));
        self::assertFalse(Destination::route('a', 'A', 'app_page')->isTargetOf(MenuItem::of('a', 'A')));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedAddresses(): iterable
    {
        yield 'a script' => ['javascript:alert(1)'];
        yield 'another host without a scheme' => ['//user@evil.example'];
        yield 'this machine' => ['http://localhost/admin'];
        yield 'nothing' => [''];
    }

    #[DataProvider('refusedAddresses')]
    public function testAnAddressIsOneOfTheMenus(string $url): void
    {
        try {
            Destination::url('a', 'A', $url);
            self::fail('It is refused.');
        } catch (InvalidOutline $invalidOutline) {
            self::assertSame('error.invalid', $invalidOutline->translationKey());
            self::assertSame('The address of the destination "a" is refused.', $invalidOutline->getMessage());
            self::assertInstanceOf(InvalidMenu::class, $invalidOutline->getPrevious());
        }
    }

    public function testThisMachineIsAcceptedInDevelopment(): void
    {
        $item = Destination::url('a', 'A', 'http://localhost/a', allowLocalhost: true)->applyTo(MenuItem::of('a', 'A'));

        self::assertSame('http://localhost/a', $item->url);
    }

    public function testARouteHasAName(): void
    {
        $this->expectExceptionObject(InvalidOutline::because('The destination "a" has no route.'));
        Destination::route('a', 'A', '');
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function ids(): iterable
    {
        yield 'every sign' => ['aZ0_.:/@-', true];
        yield '190' => [str_repeat('a', 190), true];
        yield '191' => [str_repeat('a', 191), false];
        yield 'none' => ['', false];
        yield 'a sign first' => ['/a', false];
        yield 'a space' => ['a b', false];
        yield 'a line end' => ["a\n", false];
        yield 'an accent' => ['é', false];
    }

    #[DataProvider('ids')]
    public function testAnIdentifierIsShortAndPlain(string $id, bool $isId): void
    {
        self::assertSame($isId, Destination::isId($id));

        if (!$isId) {
            $this->expectExceptionObject(InvalidOutline::because('The identifier of a destination is up to 190 letters, digits and "_", ".", ":", "/", "@", "-".'));
        }

        self::assertSame($id, Destination::route($id, 'A', 'app_a')->id);
    }

    public function testATitleIsCutAndNeverEmpty(): void
    {
        $destination = Destination::route('a', str_repeat('é', 201), 'app_a', group: str_repeat('à', 201));
        self::assertSame([str_repeat('é', 200), str_repeat('à', 200)], [$destination->title, $destination->group]);
        self::assertNull(Destination::route('a', 'A', 'app_a', group: ' ')->group);

        $this->expectExceptionObject(InvalidOutline::because('The destination "a" has no title.'));
        Destination::route('a', "\u{200B} ", 'app_a');
    }
}
