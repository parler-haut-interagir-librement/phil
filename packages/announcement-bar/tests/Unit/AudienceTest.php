<?php

declare(strict_types=1);

namespace Phil\AnnouncementBar\Tests\Unit;

use Phil\AnnouncementBar\Audience;
use Phil\AnnouncementBar\Exception\InvalidAnnouncement;
use Phil\AnnouncementBar\Visitor;
use Phil\AnnouncementBar\Visitors;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Audience::class)]
final class AudienceTest extends TestCase
{
    public function testAnEmptyAudienceTakesEveryone(): void
    {
        $audience = new Audience();

        self::assertSame(Visitors::Everyone, $audience->visitors);
        self::assertSame([], $audience->roles);
        self::assertSame([], $audience->paths);
        self::assertSame([], $audience->excludedPaths);
        self::assertSame([], $audience->locales);
        self::assertTrue($audience->matches(new Visitor('/')));
        self::assertTrue($audience->matches(new Visitor('/members', true, ['ROLE_USER'], 'fr-CA')));
    }

    public function testVisitorsBySignIn(): void
    {
        self::assertTrue(new Audience(Visitors::SignedIn)->matches(new Visitor('/', true)));
        self::assertFalse(new Audience(Visitors::SignedIn)->matches(new Visitor('/')));
        self::assertTrue(new Audience(Visitors::Guests)->matches(new Visitor('/')));
        self::assertFalse(new Audience(Visitors::Guests)->matches(new Visitor('/', true)));
    }

    public function testAnyRoleIsEnoughForASignedInVisitor(): void
    {
        $audience = new Audience(roles: ['ROLE_VOLUNTEER', 'ROLE_STAFF']);

        self::assertTrue($audience->matches(new Visitor('/', true, ['ROLE_USER', 'ROLE_STAFF'])));
        self::assertTrue($audience->matches(new Visitor('/', true, ['ROLE_VOLUNTEER'])));
        self::assertFalse($audience->matches(new Visitor('/', true, ['ROLE_USER'])));
        self::assertFalse($audience->matches(new Visitor('/', true)));
        self::assertFalse($audience->matches(new Visitor('/', false, ['ROLE_STAFF'])), 'roles count only once signed in');
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function providePaths(): iterable
    {
        yield 'the path itself' => ['/events', true];
        yield 'under it' => ['/events/2027/schedule', true];
        yield 'with a query' => ['/events?page=2', true];
        yield 'with a fragment' => ['/events#today', true];
        yield 'a longer segment' => ['/eventsx', false];
        yield 'another path' => ['/market', false];
        yield 'the home page' => ['/', false];
        yield 'under the second path' => ['/news/today', true];
        yield 'excluded' => ['/events/admin', false];
        yield 'under the excluded path' => ['/events/admin/users', false];
        yield 'beside the excluded path' => ['/events/administration', true];
    }

    #[DataProvider('providePaths')]
    public function testPaths(string $path, bool $expected): void
    {
        $audience = new Audience(paths: ['/events', '/news/'], excludedPaths: ['/events/admin']);

        self::assertSame($expected, $audience->matches(new Visitor($path)));
    }

    public function testTheRootPathTakesEveryPage(): void
    {
        $audience = new Audience(paths: ['/']);

        self::assertTrue($audience->matches(new Visitor('/')));
        self::assertTrue($audience->matches(new Visitor('/anything/at/all')));
        self::assertFalse(new Audience(excludedPaths: ['/'])->matches(new Visitor('/market')));
    }

    /**
     * @return iterable<string, array{string|null, bool}>
     */
    public static function provideLocales(): iterable
    {
        yield 'the language' => ['fr', true];
        yield 'a variant' => ['fr-CA', true];
        yield 'another variant, underscored' => ['fr_BE', true];
        yield 'the exact tag' => ['en-gb', true];
        yield 'another variant of a tag given in full' => ['en-US', false];
        yield 'another language' => ['de', false];
        yield 'a language that starts the same' => ['fro', false];
        yield 'no locale' => [null, false];
    }

    #[DataProvider('provideLocales')]
    public function testLocales(?string $locale, bool $expected): void
    {
        $audience = new Audience(locales: ['FR', 'en_GB']);

        self::assertSame(['fr', 'en-gb'], $audience->locales);
        self::assertSame($expected, $audience->matches(new Visitor('/', locale: $locale)));
    }

    public function testEveryConditionMustHold(): void
    {
        $audience = new Audience(Visitors::SignedIn, ['ROLE_STAFF'], ['/backstage'], [], ['fr']);

        self::assertTrue($audience->matches(new Visitor('/backstage', true, ['ROLE_STAFF'], 'fr')));
        self::assertFalse($audience->matches(new Visitor('/backstage', true, ['ROLE_STAFF'], 'en')));
        self::assertFalse($audience->matches(new Visitor('/front', true, ['ROLE_STAFF'], 'fr')));
        self::assertFalse($audience->matches(new Visitor('/backstage', true, [], 'fr')));
        self::assertFalse($audience->matches(new Visitor('/backstage', false, ['ROLE_STAFF'], 'fr')));
    }

    public function testDuplicatesAreDroppedInTheOrderGiven(): void
    {
        self::assertSame(['42', '7'], new Audience(roles: ['42', '7', '42'])->roles);

        $audience = new Audience(roles: ['B', 'A', 'B'], paths: ['/b', '/a?x', '/b'], excludedPaths: ['/c#x', '/c'], locales: ['fr-CA', 'FR_ca', 'en']);

        self::assertSame(['B', 'A'], $audience->roles);
        self::assertSame(['/b', '/a'], $audience->paths);
        self::assertSame(['/c'], $audience->excludedPaths);
        self::assertSame(['fr-ca', 'en'], $audience->locales);
    }

    public function testListsAreBounded(): void
    {
        $paths = array_map(static fn (int $i): string => '/p'.$i, range(1, Audience::MAX_ENTRIES));

        self::assertCount(Audience::MAX_ENTRIES, new Audience(paths: $paths)->paths);

        $this->expectExceptionObject(InvalidAnnouncement::because('An audience has at most 50 entries of each kind; 51 excluded paths were given.'));

        new Audience(excludedPaths: [...$paths, '/one-more']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRefusedPaths(): iterable
    {
        yield 'relative' => ['events'];
        yield 'only a query' => ['?x=1'];
        yield 'a space' => ['/my events'];
        yield 'empty' => [''];
        yield 'too long' => ['/'.str_repeat('a', Audience::MAX_PATH_LENGTH)];
    }

    #[DataProvider('provideRefusedPaths')]
    public function testRefusedPaths(string $path): void
    {
        $this->expectException(InvalidAnnouncement::class);

        new Audience(paths: [$path]);
    }

    public function testThePathMessageNamesThePath(): void
    {
        $this->expectExceptionObject(InvalidAnnouncement::because('The path "events" starts with "/".'));

        Audience::path('events?x');
    }

    public function testAPathAtTheLengthLimit(): void
    {
        $path = '/'.str_repeat('a', Audience::MAX_PATH_LENGTH - 1);

        self::assertSame($path, Audience::path($path));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRefusedLocales(): iterable
    {
        yield 'one letter' => ['f'];
        yield 'four letters' => ['fran'];
        yield 'empty subtag' => ['fr-'];
        yield 'long subtag' => ['fr-abcdefghi'];
        yield 'five subtags' => ['zh-hant-tw-a-b-c'];
        yield 'a digit first' => ['1r'];
        yield 'a space' => ['fr CA'];
        yield 'a line after' => ["fr\n"];
    }

    #[DataProvider('provideRefusedLocales')]
    public function testRefusedLocales(string $locale): void
    {
        $this->expectExceptionObject(InvalidAnnouncement::because(\sprintf('The locale "%s" is a language tag such as "fr" or "fr-CA".', $locale)));

        new Audience(locales: [$locale]);
    }

    public function testTheLongestLocales(): void
    {
        self::assertSame(['zh-hant-tw-abcdefgh-x'], new Audience(locales: ['zh-Hant-TW-abcdefgh-x'])->locales);
        self::assertSame(['ast'], new Audience(locales: ['ast'])->locales);
    }

    public function testRefusedRoles(): void
    {
        self::assertSame([str_repeat('R', Audience::MAX_ROLE_LENGTH)], new Audience(roles: [str_repeat('R', Audience::MAX_ROLE_LENGTH)])->roles);

        $this->expectExceptionObject(InvalidAnnouncement::because('The role is 1 to 100 visible ASCII characters, without spaces.'));

        new Audience(roles: [str_repeat('R', Audience::MAX_ROLE_LENGTH + 1)]);
    }
}
