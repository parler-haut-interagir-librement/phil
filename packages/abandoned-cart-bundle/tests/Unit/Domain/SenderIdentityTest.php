<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit\Domain;

use Phil\AbandonedCartBundle\Domain\Exception\InvalidAbandonedCart;
use Phil\AbandonedCartBundle\Domain\SenderIdentity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SenderIdentity::class)]
final class SenderIdentityTest extends TestCase
{
    public function testTheThreePartsAreKept(): void
    {
        $sender = new SenderIdentity('Dice Shop', '1 Main St, Montréal QC', 'https://shop.example/contact');

        self::assertSame('Dice Shop', $sender->name);
        self::assertSame('1 Main St, Montréal QC', $sender->mailingAddress);
        self::assertSame('https://shop.example/contact', $sender->contact);
    }

    public function testFiveHundredCharactersAreTaken(): void
    {
        self::assertSame(500, mb_strlen(new SenderIdentity(str_repeat('é', 500), 'a', 'b')->name));
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function refused(): iterable
    {
        yield 'no name' => ['', 'a', 'b', 'name'];
        yield 'a blank mailing address' => ['a', '  ', 'b', 'mailing address'];
        yield 'no contact' => ['a', 'b', '', 'contact'];
        yield 'a name too long' => [str_repeat('é', 501), 'a', 'b', 'name'];
        yield 'a contact not UTF-8' => ['a', 'b', "\xFF", 'contact'];
    }

    #[DataProvider('refused')]
    public function testAPartEmptyTooLongOrNotUtf8IsRefused(string $name, string $mailingAddress, string $contact, string $part): void
    {
        $this->expectException(InvalidAbandonedCart::class);
        $this->expectExceptionMessageIs(\sprintf('The %s of the sender is UTF-8 text of 1 to 500 characters.', $part));

        new SenderIdentity($name, $mailingAddress, $contact);
    }
}
