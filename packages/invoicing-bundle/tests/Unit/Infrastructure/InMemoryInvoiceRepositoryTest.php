<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\InvoicingBundle\Domain\Repository\InvoiceRepository;
use Phil\InvoicingBundle\Infrastructure\Memory\ImmediateTransactions;
use Phil\InvoicingBundle\Infrastructure\Memory\InMemoryInvoiceRepository;
use Phil\InvoicingBundle\Infrastructure\Memory\SequentialInvoiceNumbers;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryInvoiceRepository::class)]
#[CoversClass(SequentialInvoiceNumbers::class)]
#[CoversClass(ImmediateTransactions::class)]
final class InMemoryInvoiceRepositoryTest extends InvoiceRepositoryContract
{
    public function testAResetForgetsEveryInvoice(): void
    {
        $repository = new InMemoryInvoiceRepository();
        $repository->save($this->invoice('I-1', 'C-1', null, null));
        $repository->reset();

        self::assertNull($repository->find('I-1'));
    }

    public function testNumbersCountFromOne(): void
    {
        $numbers = new SequentialInvoiceNumbers();
        self::assertSame('INV-00000001', $numbers->next());
        self::assertSame('INV-00000002', $numbers->next());
        $numbers->reset();
        self::assertSame('INV-00000001', $numbers->next());
        self::assertSame('F1', new SequentialInvoiceNumbers('F', 1)->next());
    }

    public function testATransactionRunsTheChangeAtOnce(): void
    {
        self::assertSame(42, new ImmediateTransactions()->run(static fn (): int => 42));
    }

    #[Override]
    protected function repository(): InvoiceRepository
    {
        return new InMemoryInvoiceRepository();
    }
}
