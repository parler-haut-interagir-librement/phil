<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Domain;

/**
 * Where an invoice stands. A draft has no number and changes freely; an open invoice is numbered, sent and owed until
 * its payments settle it; a paid or void invoice never changes again.
 */
enum InvoiceStatus: string
{
    case Draft = 'draft';
    case Open = 'open';
    case Paid = 'paid';
    case Void = 'void';
}
