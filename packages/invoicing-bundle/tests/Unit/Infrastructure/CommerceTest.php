<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Tests\Unit\Infrastructure;

use Phil\CommerceBundle\Application\Contract\DocumentSeries;
use Phil\CommerceBundle\Application\DocumentRegister;
use Phil\CommerceBundle\Domain\Channel\Visibility;
use Phil\CommerceBundle\Domain\ValueObject\DocumentType;
use Phil\InvoicingBundle\Infrastructure\Commerce\InvoiceDocumentTypes;
use Phil\InvoicingBundle\Infrastructure\Commerce\RegisterInvoiceNumbers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InvoiceDocumentTypes::class)]
#[CoversClass(RegisterInvoiceNumbers::class)]
final class CommerceTest extends TestCase
{
    public function testTheInvoicesAreASeriesOfTheRegister(): void
    {
        $types = [...new InvoiceDocumentTypes()->documentTypes()];

        self::assertEquals([DocumentType::of('invoice', 'INV-', 8, Visibility::Unlisted)], $types);
        self::assertEquals([DocumentType::of('invoice', 'F-', 5, Visibility::Unlisted)], [...new InvoiceDocumentTypes('F-', 5)->documentTypes()]);
    }

    public function testTheNextNumberIsTakenFromTheRegister(): void
    {
        $series = new class implements DocumentSeries {
            private int $last = 0;

            public function nextIn(DocumentType $type): string
            {
                return $type->format(++$this->last);
            }
        };
        $numbers = new RegisterInvoiceNumbers(new DocumentRegister([new InvoiceDocumentTypes()], $series));

        self::assertSame('INV-00000001', $numbers->next());
        self::assertSame('INV-00000002', $numbers->next());
    }
}
