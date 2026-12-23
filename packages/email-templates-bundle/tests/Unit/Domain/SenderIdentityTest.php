<?php

declare(strict_types=1);

namespace Phil\EmailTemplatesBundle\Tests\Unit\Domain;

use Phil\EmailTemplatesBundle\Domain\Exception\InvalidTemplate;
use Phil\EmailTemplatesBundle\Domain\ValueObject\SenderIdentity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SenderIdentity::class)]
final class SenderIdentityTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function refused(): iterable
    {
        yield 'a blank name' => [' ', 'a', 'c', 'The name of a sender is UTF-8 text of 1 to 500 characters.'];
        yield 'a blank address' => ['n', "\n", 'c', 'The mailing address of a sender is UTF-8 text of 1 to 500 characters.'];
        yield 'no contact' => ['n', 'a', '', 'The contact of a sender is UTF-8 text of 1 to 500 characters.'];
        yield 'an address too long' => ['n', str_repeat('é', 501), 'c', 'The mailing address of a sender is UTF-8 text of 1 to 500 characters.'];
        yield 'a name that is not UTF-8' => ["\xE9", 'a', 'c', 'The name of a sender is UTF-8 text of 1 to 500 characters.'];
    }

    #[DataProvider('refused')]
    public function testItIsRefusedUnlessEachPartIsGiven(string $name, string $address, string $contact, string $message): void
    {
        $this->expectExceptionObject(InvalidTemplate::because($message));

        new SenderIdentity($name, $address, $contact);
    }

    public function testATextNamesItInFullWhateverItsLinesAndSpaces(): void
    {
        $sender = new SenderIdentity(str_repeat('é', 500), "1 Main Street\nMontréal QC", '514 555-0100');

        self::assertSame(['name' => str_repeat('é', 500), 'mailing_address' => "1 Main Street\nMontréal QC", 'contact' => '514 555-0100'], $sender->toArray());
        self::assertSame(str_repeat('é', 500)."\n1 Main Street\nMontréal QC\n514 555-0100", $sender->toText());
        self::assertTrue($sender->isIn('From '.str_repeat('é', 500).", 1  Main\u{00A0}Street\r\nMontréal QC (514\u{202F}555-0100)."));
        self::assertFalse($sender->isIn(str_repeat('é', 500).', 1 Main Street Montréal QC'));
        self::assertFalse($sender->isIn('1 Main Street Montréal QC 514 555-0100'));
    }
}
