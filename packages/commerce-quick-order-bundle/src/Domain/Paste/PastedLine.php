<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Domain\Paste;

use Phil\CommerceQuickOrderBundle\Domain\LineStatus;

/**
 * One line of a paste as it was read, before any catalogue is asked: its number in the text, the code and quantity it
 * gives, or the reason it gives none. The text of an unreadable line is not kept: the buyer finds it by its number.
 */
final readonly class PastedLine
{
    private function __construct(
        public int $number,
        public ?string $code,
        public ?int $quantity,
        public ?LineStatus $problem,
    ) {
    }

    public static function read(int $number, string $code, int $quantity): self
    {
        return new self($number, $code, $quantity, null);
    }

    public static function unreadable(int $number): self
    {
        return new self($number, null, null, LineStatus::Unreadable);
    }

    public static function quantityRefused(int $number, string $code): self
    {
        return new self($number, $code, null, LineStatus::QuantityRefused);
    }
}
