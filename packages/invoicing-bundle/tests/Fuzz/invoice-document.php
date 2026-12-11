<?php

declare(strict_types=1);

/*
 * A stored invoice, as the stores keep it in its JSON document, read strictly: any input is refused with InvalidInvoice
 * alone, or read as an invoice that writes itself back the same, and whose balance is never below zero.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\InvoicingBundle\Domain\Exception\InvalidInvoice;
use Phil\InvoicingBundle\Infrastructure\Storage\InvoiceDocument;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $invoice = InvoiceDocument::decode('I-1', $input);
    } catch (InvalidInvoice) {
        return;
    }

    $written = InvoiceDocument::encode($invoice);

    if (InvoiceDocument::encode(InvoiceDocument::decode('I-1', $written)) !== $written) {
        throw new LogicException('An invoice does not read back what it wrote.');
    }

    if ($invoice->balance()->isNegative()) {
        throw new LogicException('An invoice kept owes less than nothing.');
    }
});
