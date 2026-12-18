<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Tests\Unit\Domain;

use Phil\ExpensesBundle\Domain\Claim\ReceiptFile;
use Phil\ExpensesBundle\Domain\Exception\ExpenseRefused;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReceiptFile::class)]
final class ReceiptFileTest extends TestCase
{
    public function testAReceipt(): void
    {
        $file = new ReceiptFile(str_repeat('k', 255), 'Reçu du café, été 2026.jpeg', 'image/jpeg');

        self::assertSame([255, 'Reçu du café, été 2026.jpeg', 'image/jpeg'], [\strlen($file->reference), $file->name, $file->mediaType]);
        self::assertSame(255, mb_strlen(new ReceiptFile('k', str_repeat('é', 255), 'application/pdf')->name));
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function wrongReceipts(): iterable
    {
        yield 'no reference' => ['', 'a.pdf', 'application/pdf', 'receipt reference'];
        yield 'a reference too long' => [str_repeat('k', 256), 'a.pdf', 'application/pdf', 'receipt reference'];
        yield 'a reference with a line' => ["files/a\n", 'a.pdf', 'application/pdf', 'receipt reference'];
        yield 'a reference with a delete' => ["files/a\x7F", 'a.pdf', 'application/pdf', 'receipt reference'];
        yield 'no name' => ['k', '', 'application/pdf', 'receipt name'];
        yield 'a blank name' => ['k', '   ', 'application/pdf', 'receipt name'];
        yield 'a name with a space before' => ['k', ' a.pdf', 'application/pdf', 'receipt name'];
        yield 'a name with a space after' => ['k', 'a.pdf ', 'application/pdf', 'receipt name'];
        yield 'a name too long' => ['k', str_repeat('é', 256), 'application/pdf', 'receipt name'];
        yield 'a path' => ['k', '../a.pdf', 'application/pdf', 'receipt name'];
        yield 'a Windows path' => ['k', 'c:\\a.pdf', 'application/pdf', 'receipt name'];
        yield 'a control character' => ['k', "a\x00.pdf", 'application/pdf', 'receipt name'];
        yield 'an invisible character' => ['k', "a\u{200E}.pdf", 'application/pdf', 'receipt name'];
        yield 'invalid UTF-8' => ['k', "a\xFF.pdf", 'application/pdf', 'receipt name'];
        yield 'a page' => ['k', 'a.html', 'text/html', 'receipt type'];
    }

    #[DataProvider('wrongReceipts')]
    public function testAWrongReceiptIsRefused(string $reference, string $name, string $mediaType, string $what): void
    {
        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('The '.$what.' is invalid');

        new ReceiptFile($reference, $name, $mediaType);
    }

    public function testTheTypesAccepted(): void
    {
        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('The receipt type is invalid: it is one of application/pdf, image/heic, image/jpeg, image/png, image/webp.');

        new ReceiptFile('k', 'a', 'image/gif');
    }

    public function testEveryTypeAPhoneOrASupplierSendsIsAccepted(): void
    {
        foreach (ReceiptFile::MEDIA_TYPES as $type) {
            self::assertSame($type, new ReceiptFile('k', 'a', $type)->mediaType);
        }
    }
}
