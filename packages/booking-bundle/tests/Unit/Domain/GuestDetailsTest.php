<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Domain;

use Phil\BookingBundle\Domain\Exception\InvalidDefinition;
use Phil\BookingBundle\Domain\ValueObject\GuestDetails;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(GuestDetails::class)]
final class GuestDetailsTest extends TestCase
{
    public function testWhatIsTypedIsTrimmed(): void
    {
        $guest = new GuestDetails(' Ada Lovelace ', ' ada@example.org ', "  Ring\r\ntwice \n");

        self::assertSame(['Ada Lovelace', 'ada@example.org', "Ring\ntwice", 'en'], [$guest->name, $guest->email, $guest->note, $guest->locale]);
        self::assertNull(new GuestDetails('Ada', 'ada@example.org', ' ')->note);
        self::assertNull(new GuestDetails('Ada', 'ada@example.org')->note);
    }

    public function testTheBoundsAreTaken(): void
    {
        $email = str_repeat('a', 64).'@'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 58).'.ca';
        self::assertSame(254, \strlen($email));
        // As a browser counts it: a line break is one character.
        $guest = new GuestDetails(str_repeat('é', 120), $email, str_repeat("é\r\n", 499).'éé', 'zh_Hant_TW');

        self::assertSame([120, 1_000, 'zh_Hant_TW'], [mb_strlen($guest->name), mb_strlen((string) $guest->note), $guest->locale]);
        self::assertSame(['fr-CA', 'ast'], [new GuestDetails('Ada', 'zoé@example.org', locale: 'fr-CA')->locale, new GuestDetails('A', 'a@example.org', locale: 'ast')->locale]);
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function refused(): iterable
    {
        $name = 'A name has from 1 to 120 characters, on one line.';
        yield 'no name' => [['name' => ' '], $name];
        yield 'a name of 121' => [['name' => str_repeat('é', 121)], $name];
        yield 'a name on two lines' => [['name' => "Ada\nBcc: x"], $name];
        yield 'a name that is not UTF-8' => [['name' => "Ad\xE9"], $name];
        $email = 'An email address is needed to reach the person who books.';
        yield 'no address' => [['email' => ''], $email];
        yield 'no domain' => [['email' => 'ada'], $email];
        yield 'an address of 255' => [['email' => str_repeat('a', 64).'@'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 59).'.ca'], $email];
        $note = 'A note has at most 1000 characters.';
        yield 'a note of 1001' => [['note' => str_repeat('é', 1_001)], $note];
        yield 'a note that is not UTF-8' => [['note' => "caf\xE9"], $note];
        $locale = 'A locale is a language tag, such as "fr" or "fr_CA".';
        yield 'no locale' => [['locale' => ''], $locale];
        yield 'a path' => [['locale' => '../fr'], $locale];
        yield 'a line after the locale' => [['locale' => "fr\n"], $locale];
        yield 'one letter' => [['locale' => 'f'], $locale];
    }

    /**
     * @param array<string, string> $values
     */
    #[DataProvider('refused')]
    public function testWhatIsRefused(array $values, string $message): void
    {
        $this->expectExceptionObject(InvalidDefinition::because($message));

        new GuestDetails($values['name'] ?? 'Ada', $values['email'] ?? 'ada@example.org', $values['note'] ?? null, $values['locale'] ?? 'en');
    }
}
