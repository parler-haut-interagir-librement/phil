<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Tests\Fixture;

use Closure;
use Override;
use Phil\InvoicingBundle\Application\Port\InvoiceSender;
use Phil\InvoicingBundle\Domain\Exception\InvoiceNotSent;
use Phil\InvoicingBundle\Domain\Model\Invoice;

/**
 * Records what it sends, and fails for the invoice numbers it is told to. Given a closure, it calls it once a reminder is
 * sent, before it is recorded.
 */
final class RecordingSender implements InvoiceSender
{
    /** @var list<string> */
    public array $sent = [];

    /** @var list<string> number and step */
    public array $reminded = [];

    /** @var list<Invoice> */
    public array $invoices = [];

    /**
     * @param list<string>                $failing
     * @param Closure(Invoice): void|null $onRemind
     */
    public function __construct(
        private readonly array $failing = [],
        public ?Closure $onRemind = null,
    ) {
    }

    #[Override]
    public function send(Invoice $invoice): void
    {
        $this->sent[] = (string) $invoice->number();
    }

    #[Override]
    public function remind(Invoice $invoice, int $step): void
    {
        if (\in_array($invoice->number(), $this->failing, true)) {
            throw InvoiceNotSent::because('The mail server is down.');
        }

        $this->reminded[] = $invoice->number().' #'.$step;
        $this->invoices[] = $invoice;
        ($this->onRemind ?? static fn (): null => null)($invoice);
    }
}
