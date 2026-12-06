<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Domain;

use Phil\WikiBundle\Domain\Exception\InvalidWiki;
use Phil\WikiBundle\Domain\Identifier;
use Phil\WikiBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Identifier::class)]
#[CoversClass(InvalidWiki::class)]
final class IdentifierTest extends TestCase
{
    use AssertsThrown;

    public function testAMember(): void
    {
        self::assertSame('alice', Identifier::member('alice'));
        self::assertSame(str_repeat('a', 191), Identifier::member(str_repeat('a', 191)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badMembers(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield 'too long' => [str_repeat('a', 192)];
        yield 'not UTF-8' => ["\xff"];
        yield 'control' => ["a\nb"];
        yield 'email' => ['a@b.example'];
    }

    #[DataProvider('badMembers')]
    public function testABadMember(string $member): void
    {
        self::assertThrown(InvalidWiki::class, 'A member is a stable identifier of 1 to 191 bytes', static fn (): string => Identifier::member($member));
    }

    public function testAnIdentifier(): void
    {
        self::assertSame('01JKP00000000000000000000A', Identifier::id('01JKP00000000000000000000A', 'page'));
        self::assertThrown(InvalidWiki::class, 'The page identifier is a ULID of 26 characters; "01JKP" is not.', static fn (): string => Identifier::id('01JKP', 'page'));
        self::assertThrown(InvalidWiki::class, 'The revision identifier', static fn (): string => Identifier::id('01JKP00000000000000000000A ', 'revision'));
        self::assertThrown(InvalidWiki::class, '"'.str_repeat('x', 40).'" is not', static fn (): string => Identifier::id(str_repeat('x', 41), 'page'));
    }

    public function testAWiki(): void
    {
        self::assertSame('course-1/ch.2:a_b', Identifier::wiki('course-1/ch.2:a_b'));
        self::assertSame(str_repeat('w', 191), Identifier::wiki(str_repeat('w', 191)));

        foreach (['', '-start', str_repeat('w', 192), 'a b', "a\n"] as $bad) {
            self::assertThrown(InvalidWiki::class, 'A wiki is 1 to 191 letters', static fn (): string => Identifier::wiki($bad));
        }
    }

    public function testATitle(): void
    {
        self::assertSame('Économie du savoir', Identifier::title('  Économie du savoir '));
        self::assertSame(str_repeat('é', 191), Identifier::title(str_repeat('é', 191)));

        foreach (['', '  ', str_repeat('é', 192), "a\tb", "\xff", 'a[b', 'a]b', 'a{b', 'a}b', 'a|b', 'a#b', 'a<b', 'a>b'] as $bad) {
            self::assertThrown(InvalidWiki::class, 'A title is 1 to 191 characters of printable UTF-8 on one line, without any of "[]{}|#<>".', static fn (): string => Identifier::title($bad));
        }
    }

    public function testASlug(): void
    {
        self::assertSame('a-1-b', Identifier::slug('a-1-b'));
        self::assertSame(str_repeat('a', 191), Identifier::slug(str_repeat('a', 191)));

        foreach (['', 'A', 'a--b', '-a', 'a-', 'a_b', str_repeat('a', 192)] as $bad) {
            self::assertThrown(InvalidWiki::class, 'A slug is 1 to 191 lowercase ASCII', static fn (): string => Identifier::slug($bad));
        }
    }

    public function testASummary(): void
    {
        self::assertSame('', Identifier::summary('  '));
        self::assertSame('Fixed a typo', Identifier::summary(' Fixed a typo '));
        self::assertSame(str_repeat('s', 500), Identifier::summary(str_repeat('s', 500)));

        foreach ([str_repeat('s', 501), "a\nb", "\xff"] as $bad) {
            self::assertThrown(InvalidWiki::class, 'A summary is at most 500 characters', static fn (): string => Identifier::summary($bad));
        }
    }

    public function testACategory(): void
    {
        self::assertSame('Algèbre', Identifier::category(' Algèbre '));
        self::assertSame(str_repeat('c', 100), Identifier::category(str_repeat('c', 100)));

        foreach (['', str_repeat('c', 101), "a\nb", "\xff", 'a|b', 'a]'] as $bad) {
            self::assertThrown(InvalidWiki::class, 'A category is 1 to 100 characters', static fn (): string => Identifier::category($bad));
        }
    }

    public function testCategoriesDropTheirDuplicatesWhateverTheCase(): void
    {
        self::assertSame(['Algèbre', 'Géométrie'], Identifier::categories(['Algèbre', ' Géométrie', 'ALGÈBRE']));
        self::assertCount(30, Identifier::categories(array_map(static fn (int $i): string => 'c'.$i, range(1, 30))));
        self::assertCount(30, Identifier::categories([...array_map(static fn (int $i): string => 'c'.$i, range(1, 30)), 'C1']));
        self::assertThrown(InvalidWiki::class, 'at most 30 categories', static fn (): array => Identifier::categories(array_map(static fn (int $i): string => 'c'.$i, range(1, 31))));
    }

    public function testAPage(): void
    {
        Identifier::page(1, 0);
        Identifier::page(200, 5);

        foreach ([[0, 0], [201, 0], [1, -1]] as [$limit, $offset]) {
            self::assertThrown(InvalidWiki::class, 'A listing returns 1 to 200 rows', static fn () => Identifier::page($limit, $offset));
        }
    }
}
