<?php

declare(strict_types=1);

namespace Phil\FraudSignals\Tests\Unit;

use Phil\FraudSignals\DomainList;
use Phil\FraudSignals\Exception\InvalidConfiguration;
use Phil\FraudSignals\Exception\InvalidList;
use Phil\FraudSignals\Weight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DomainList::class)]
#[CoversClass(InvalidList::class)]
#[CoversClass(Weight::class)]
final class DomainListTest extends TestCase
{
    public function testADomainCoversItselfAndItsSubdomains(): void
    {
        $list = DomainList::fromText(<<<'TXT'
            # Disposable services
            Mailinator.com.
              trash-mail.example  # since 2026
            xn--bcher-kva.example
            mailinator.com

            TXT);

        self::assertSame(3, $list->count());
        self::assertTrue($list->containsEmail('ana@mailinator.com'));
        self::assertTrue($list->containsEmail('ana@EU.Mailinator.com.'));
        self::assertTrue($list->containsEmail('ana@a.b.trash-mail.example'));
        self::assertTrue($list->containsEmail('ana@xn--bcher-kva.example'));
        self::assertFalse($list->containsEmail('ana@notmailinator.com'));
        self::assertFalse($list->containsEmail('ana@mailinator.co'));
        self::assertFalse($list->containsEmail('ana@com'));
        self::assertFalse($list->containsEmail('mailinator.com'));
        self::assertFalse($list->containsEmail('x.mailinator.com'));
        self::assertFalse($list->containsEmail('ana@'));
    }

    public function testAnEmailWithManyAtSignsReadsItsLastDomain(): void
    {
        $list = DomainList::fromText('example.org');

        self::assertTrue($list->containsEmail('"a@b"@example.org'));
        self::assertFalse($list->containsEmail('ana@example.org@other.test'));
    }

    public function testATopLevelDomainCoversEverythingUnderIt(): void
    {
        self::assertTrue(DomainList::fromText('test')->containsEmail('ana@shop.test'));
    }

    public function testADomainIsMatchedByWholeLabels(): void
    {
        $list = DomainList::fromText("om\nample.org");

        self::assertFalse($list->containsEmail('ana@com'));
        self::assertFalse($list->containsEmail('ana@example.org'));
        self::assertFalse($list->containsEmail('ana@shop.example.org'));
        self::assertTrue($list->containsEmail('ana@om'));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function unreadableLists(): iterable
    {
        yield 'a space inside' => ["example.org\nexa mple.org\nbad_domain.org", 3];
        yield 'an underscore' => ['bad_domain.org', 1];
        yield 'an empty label' => ['bad..example', 1];
        yield 'a leading dot' => ['.example.org', 1];
        yield 'a newline at the end' => ["example.org\r\nbad!", 2];
        yield 'too long' => [str_repeat('a', 254), 1];
    }

    #[DataProvider('unreadableLists')]
    public function testAnUnreadableLineIsNamed(string $text, int $line): void
    {
        try {
            DomainList::fromText($text);
            self::fail('The list was read.');
        } catch (InvalidList $invalidList) {
            self::assertSame(\sprintf('Line %d holds no domain.', $line), $invalidList->getMessage());
            self::assertSame($line, $invalidList->listLine);
        }
    }

    public function testTheBoundsOfAList(): void
    {
        self::assertSame(1, DomainList::fromText(str_repeat('a', 253))->count());

        $exactly = str_repeat('#', DomainList::MAX_BYTES);
        self::assertSame(0, DomainList::fromText($exactly)->count());

        try {
            DomainList::fromText($exactly.'#');
            self::fail('The list was read.');
        } catch (InvalidList $invalidList) {
            self::assertSame('The list is longer than 4194304 bytes.', $invalidList->getMessage());
        }

        self::assertSame(2, DomainList::fromText("a.test\nb.test\na.test", 2)->count());

        try {
            DomainList::fromText("a.test\nb.test\nc.test", 2);
            self::fail('The list was read.');
        } catch (InvalidList $invalidList) {
            self::assertSame('The list holds more than 2 domains.', $invalidList->getMessage());
            self::assertSame(0, $invalidList->listLine);
        }

        foreach ([0, 200_001] as $bound) {
            try {
                DomainList::fromText('', $bound);
                self::fail('The bound was accepted.');
            } catch (InvalidConfiguration $invalidConfiguration) {
                self::assertSame('The bound of the domains of a list is 1 to 200000.', $invalidConfiguration->getMessage());
            }
        }
    }
}
