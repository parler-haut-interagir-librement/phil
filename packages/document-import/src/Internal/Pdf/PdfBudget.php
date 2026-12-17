<?php

declare(strict_types=1);

namespace Phil\DocumentImport\Internal\Pdf;

use Phil\DocumentImport\Exception\LimitExceeded;

/**
 * The work a PDF may ask for, counted across its pages: each content operator run — those of a form XObject each time
 * the form is drawn —, and each run of text a link annotation is checked against. A file of a few kilobytes whose
 * forms draw one another, or whose thousands of links each cover the whole page, is refused instead of keeping the
 * reader busy for minutes.
 *
 * The text its pages show is counted too, before it is kept: the bytes of each string shown — a form drawn again
 * shows its strings again —, and the bytes of text their codes give, which a `ToUnicode` CMap can make many times
 * longer than the codes.
 *
 * @internal
 */
final class PdfBudget
{
    private int $spent = 0;

    private int $shown = 0;

    public function __construct(
        private readonly int $operations,
        private readonly int $textBytes,
    ) {
    }

    /**
     * @throws LimitExceeded when the work of the document goes past the limit
     */
    public function spend(int $operations): void
    {
        $this->spent += $operations;

        if ($this->spent > $this->operations) {
            throw LimitExceeded::because(\sprintf('The PDF asks for more than %d operations to read its pages.', $this->operations));
        }
    }

    /**
     * @throws LimitExceeded when the text the pages show goes past the limit
     */
    public function show(int $bytes): void
    {
        $this->shown += $bytes;

        if ($this->shown > $this->textBytes) {
            throw LimitExceeded::because(\sprintf('The pages of the PDF show more than %d bytes of text.', $this->textBytes));
        }
    }
}
