<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Phil\DddBundle\Domain\Exception\InvalidValue;

/**
 * A free note the cashier writes on one line of a cart — "gift wrap", "for Marie" —, printed under the line on the
 * receipt. It sits beside the options the catalogue declares, which the core prices; a note prices nothing.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_commerce_pos_line_note')]
final class LineNote
{
    /** Two lines of the narrowest roll, 32 columns. */
    public const int MAX_LENGTH = 64;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'order_number', length: 64)]
        public readonly string $orderNumber,
        // A sellable reference holds 178 characters at most: type, configuration fingerprint and id.
        #[ORM\Id]
        #[ORM\Column(name: 'line', length: 191)]
        public readonly string $line,
        #[ORM\Column(name: 'note', length: self::MAX_LENGTH)]
        private string $note,
    ) {
    }

    /**
     * @param string $line the value of the line's sellable reference
     */
    public static function of(string $orderNumber, string $line, string $note): self
    {
        return new self($orderNumber, $line, self::checked($note));
    }

    public function note(): string
    {
        return $this->note;
    }

    public function rewrite(string $note): void
    {
        $this->note = self::checked($note);
    }

    private static function checked(string $note): string
    {
        // A control character would move the thermal printer's head or switch its mode mid-receipt.
        if ('' === trim($note) || mb_strlen($note) > self::MAX_LENGTH || 1 !== preg_match('/^\P{Cc}+$/Du', $note)) {
            throw InvalidValue::because(\sprintf('A line note is 1 to %d characters on one line.', self::MAX_LENGTH));
        }

        return $note;
    }
}
