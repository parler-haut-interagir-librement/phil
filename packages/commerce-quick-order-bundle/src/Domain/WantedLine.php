<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Domain;

use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceQuickOrderBundle\Domain\Paste\PastedLine;

/**
 * One line asked for, whatever it came from: a pasted code still to look up, or the reference of a shopping list or a
 * past order, already known.
 *
 * @internal what QuickOrder reads from a paste, a list or an order
 */
final readonly class WantedLine
{
    /**
     * @param list<SellableReference>|null $candidates null while the code is still to look up
     */
    private function __construct(
        public int $number,
        public string $code,
        public ?int $quantity,
        public ?array $candidates,
        public ?LineStatus $problem,
        public string $key = '',
    ) {
    }

    public static function pasted(PastedLine $line): self
    {
        return new self($line->number, $line->code ?? '', $line->quantity, null, $line->problem);
    }

    public static function of(int $number, SellableReference $reference, int $quantity): self
    {
        return new self($number, $reference->value(), $quantity, [$reference], null);
    }

    public static function refused(int $number, SellableReference $reference, int $quantity, LineStatus $problem): self
    {
        return new self($number, $reference->value(), $quantity, [$reference], $problem);
    }

    /**
     * The lines of a paste, each with a key made of its code and its quantity, and of its place among the lines that
     * are the same: a line edited, or a twin added or taken away, has another key.
     *
     * @param list<self> $lines
     *
     * @return list<self>
     */
    public static function keyed(array $lines): array
    {
        $texts = array_map(static fn (self $line): string => hash('xxh128', $line->code."\n".$line->quantity), $lines);
        $twins = array_count_values($texts);
        $seen = [];

        return array_map(static function (self $line, string $text) use ($twins, &$seen): self {
            $seen[$text] = ($seen[$text] ?? 0) + 1;

            return new self($line->number, $line->code, $line->quantity, $line->candidates, $line->problem, \sprintf('%s-%d-%d', $text, $seen[$text], $twins[$text]));
        }, $lines, $texts);
    }

    /**
     * @param list<SellableReference> $candidates
     */
    public function lookedUp(array $candidates): self
    {
        return new self($this->number, $this->code, $this->quantity, $candidates, $this->problem, $this->key);
    }
}
