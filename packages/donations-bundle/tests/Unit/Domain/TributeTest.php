<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Domain;

use Phil\DonationsBundle\Domain\Donation\Tribute;
use Phil\DonationsBundle\Domain\Donation\TributeKind;
use Phil\DonationsBundle\Tests\Unit\AssertsRefusal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Tribute::class)]
final class TributeTest extends TestCase
{
    use AssertsRefusal;

    public function testATribute(): void
    {
        $tribute = new Tribute(TributeKind::Memory, 'Jeanne Lévesque', 'famille@example.org');

        self::assertSame(TributeKind::Memory, $tribute->kind);
        self::assertSame('Jeanne Lévesque', $tribute->name);
        self::assertSame('famille@example.org', $tribute->notify);
        self::assertNull(new Tribute(TributeKind::Honour, 'J')->notify);
    }

    public function testTheLongestNameAndAddress(): void
    {
        $address = str_repeat('a', 64).'@'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 61);

        self::assertSame(254, \strlen($address));
        self::assertSame(120, mb_strlen(new Tribute(TributeKind::Honour, str_repeat('é', 120), $address)->name));
    }

    #[DataProvider('names')]
    public function testANameWithDotsIsNoWebAddress(string $name): void
    {
        self::assertSame($name, new Tribute(TributeKind::Honour, $name)->name);
        self::assertSame($name, Tribute::spaced($name));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function names(): iterable
    {
        yield 'initials' => ['J.R.R. Tolkien'];
        yield 'a title' => ['Dr. Lévesque'];
        yield 'a number' => ['Équipe no.7'];
        yield 'an ellipsis' => ['Jeanne...toujours'];
        yield 'www in a word' => ['Awww.'];
    }

    public function testTheSpaceAfterADot(): void
    {
        self::assertSame('J. Robert et x. ca', Tribute::spaced('J.Robert et x.ca'));
        self::assertSame('example。 com', Tribute::spaced('example。com'));
        self::assertSame('a. éb', Tribute::spaced('a.éb'));
        self::assertFalse(Tribute::holdsWebAddress(Tribute::spaced('a.bc.de')));
    }

    #[DataProvider('refused')]
    public function testRefused(string $name, ?string $notify, string $message): void
    {
        self::assertRefused(static fn (): mixed => new Tribute(TributeKind::Honour, $name, $notify), $message);
    }

    /**
     * @return iterable<string, array{string, ?string, string}>
     */
    public static function refused(): iterable
    {
        yield 'an empty name' => ['', null, 'The name a gift is made in is 1 to 120 characters'];
        yield 'a padded name' => [' Jeanne', null, 'The name'];
        yield 'a name padded after' => ['Jeanne ', null, 'The name'];
        yield 'a name too long' => [str_repeat('é', 121), null, 'The name'];
        yield 'a control character' => ["Jea\x07nne", null, 'The name'];
        yield 'a new line at its end' => ["Jeanne\n", null, 'The name'];
        yield 'a link' => ['https://example', null, 'The name a gift is made in holds no web address: put a space after a dot, as in "J. Robert".'];
        yield 'a domain' => ['Gagnez à example.com', null, 'no web address'];
        yield 'a domain in capitals' => ['EXAMPLE.COM', null, 'no web address'];
        yield 'a domain of one letter' => ['x.ca', null, 'no web address'];
        yield 'a domain that begins with a digit' => ['9.ca', null, 'no web address'];
        yield 'a domain in another script' => ['пример.рф', null, 'no web address'];
        yield 'an ideographic full stop' => ['example。com', null, 'no web address'];
        yield 'www' => ['WWW.9', null, 'no web address'];
        yield 'an e-mail address' => ['jeanne@localhost', null, 'no web address'];
        yield 'not an address' => ['Jeanne', 'jeanne', 'an e-mail address of 254 characters at most'];
        yield 'an address too long' => ['Jeanne', str_repeat('a', 64).'@'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 62), 'an e-mail address'];
    }
}
