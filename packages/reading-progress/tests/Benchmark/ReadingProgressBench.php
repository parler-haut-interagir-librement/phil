<?php

declare(strict_types=1);

namespace Phil\ReadingProgress\Tests\Benchmark;

use DateTimeImmutable;
use Phil\ReadingProgress\Block;
use Phil\ReadingProgress\Document;
use Phil\ReadingProgress\Position;
use Phil\ReadingProgress\Progress;

/**
 * The hot paths of a long book of 5,000 paragraphs: the document built from its blocks, a position recorded and its
 * progress stored again, as on each scroll a page reports; and the last position found again after the paragraph it
 * was in is gone, the worst case of resuming, which searches every block for the quote.
 */
final readonly class ReadingProgressBench
{
    /** @var list<Block> */
    private array $blocks;

    private Document $document;

    private string $stored;

    private Position $gone;

    public function __construct()
    {
        $blocks = [];

        for ($i = 0; $i < 5_000; ++$i) {
            $blocks[] = new Block('p'.$i, str_repeat('Lorem ipsum dolor sit amet, consectetur adipiscing elit. ', 6).$i);
        }

        $this->blocks = $blocks;
        $this->document = new Document('book', $blocks);
        $this->stored = Progress::none()->record($this->document, 'reader', $this->document->positionAt('p2500', 40), new DateTimeImmutable('@1800000000'))->progress->toString();
        $this->gone = new Position('gone', 40, 'elit. 4999');
    }

    public function benchBuildTheDocument(): int
    {
        return new Document('book', $this->blocks)->length;
    }

    public function benchRecordAndStore(): int
    {
        $update = Progress::fromString($this->stored)->record($this->document, 'reader', new Position('p2600', 12), new DateTimeImmutable('@1800000060'));

        return \strlen($update->progress->toString()) + \count($update->events);
    }

    public function benchResumeAfterTheParagraphIsGone(): int
    {
        return $this->document->locate($this->gone)->position->offset ?? -1;
    }
}
